<?php
/**
 * File Manager tools — browse, read, search, edit, upload, rename, copy, move, delete (trash),
 * restore, zip and unzip files anywhere inside the WordPress install (ABSPATH).
 *
 * Same feature set as the popular "WP File Manager" plugin, built natively on WordPress core
 * file APIs (it exposes no PHP API to call), so these tools work whether or not that plugin is
 * installed.
 *
 * Write access to the install is code execution, so:
 *  - every tool is OFF by default; reads need `manage_options`, writes need `edit_plugins`
 *    (core maps it to do_not_allow under DISALLOW_FILE_EDIT / DISALLOW_FILE_MODS and for
 *    non-super-admins on multisite); on multisite every tool needs a super admin;
 *  - EVERY caller-supplied path goes through wsp_fm_resolve() — the single choke point that
 *    rejects traversal, hidden files, symlink escapes and the always-blocked locations
 *    (wp-config.php, wp-admin/, wp-includes/, server config files) — see wsp_fm_check_rules();
 *  - writes may not touch this plugin's own folder, the root core files, or put executable
 *    files (php, phtml, phar, …) anywhere under uploads/;
 *  - overwritten files are backed up, deletes go to a trash folder with a non-executable
 *    `.trash` suffix, and zip extraction validates every entry before writing anything.
 *
 * @package WSP_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WSP_FM_MAX_READ', MB_IN_BYTES );             // per read_file call
define( 'WSP_FM_MAX_WRITE', 10 * MB_IN_BYTES );       // per write_file call
define( 'WSP_FM_MAX_UPLOAD', 100 * MB_IN_BYTES );     // per upload_from_url call
define( 'WSP_FM_MAX_ARCHIVE_FILES', 2000 );           // zip / unzip / copy entry ceiling
define( 'WSP_FM_MAX_ARCHIVE_BYTES', 100 * MB_IN_BYTES ); // uncompressed ceiling (zip-bomb guard)
define( 'WSP_FM_SEARCH_SCAN_MAX', 5000 );             // files visited per search
define( 'WSP_FM_SEARCH_CONTENT_MAX', MB_IN_BYTES );   // largest file content-searched
define( 'WSP_FM_HASH_MAX', 50 * MB_IN_BYTES );        // largest file hashed

/* ======================================================================
 * Paths and rules
 * ==================================================================== */

/** Real, normalized install root (no trailing slash). */
function wsp_fm_root() {
	$real = realpath( ABSPATH );
	return untrailingslashit( wp_normalize_path( false === $real ? ABSPATH : $real ) );
}

/** Path of $abs relative to the install root, or null when it lies outside it. */
function wsp_fm_rel_of( $abs ) {
	$real = realpath( $abs );
	$abs  = untrailingslashit( wp_normalize_path( false === $real ? $abs : $real ) );
	$root = wsp_fm_root();
	if ( $abs === $root ) {
		return '';
	}
	if ( 0 !== strpos( $abs . '/', $root . '/' ) ) {
		return null;
	}
	return ltrim( substr( $abs, strlen( $root ) ), '/' );
}

/** Absolute uploads base directory. */
function wsp_fm_uploads_dir() {
	$up = wp_upload_dir( null, false );
	return untrailingslashit( wp_normalize_path( $up['basedir'] ) );
}

/** Plugin-owned base folders (trash + backups) — blocked for writes through the tools. */
function wsp_fm_internal_bases() {
	return array( wsp_fm_uploads_dir() . '/wsp-mcp-file-trash', wsp_fm_uploads_dir() . '/wsp-mcp-file-backups' );
}

/**
 * Random per-site folder name under each base. Trash and backups live in uploads/, which is
 * web-served; servers that ignore .htaccess (nginx) would otherwise serve a backup's source to
 * anyone who guesses its path (original path + timestamp). Option wsp_mcp_fm_secret, removed
 * in uninstall.php.
 */
function wsp_fm_secret() {
	$secret = get_option( 'wsp_mcp_fm_secret' );
	if ( ! is_string( $secret ) || ! preg_match( '/^[a-z0-9]{24}$/', $secret ) ) {
		$secret = strtolower( wp_generate_password( 24, false ) );
		update_option( 'wsp_mcp_fm_secret', $secret, false );
	}
	return $secret;
}

function wsp_fm_trash_dir() {
	$bases = wsp_fm_internal_bases();
	return $bases[0] . '/' . wsp_fm_secret();
}

function wsp_fm_backup_dir() {
	$bases = wsp_fm_internal_bases();
	return $bases[1] . '/' . wsp_fm_secret();
}

/** Extensions a web server may execute. Never written under uploads/. */
function wsp_fm_exec_extensions() {
	return array( 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'shtml', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp' );
}

/** True when any extension of $name (e.g. shell.php.jpg) is executable. */
function wsp_fm_is_exec_name( $name ) {
	$parts = explode( '.', strtolower( basename( $name ) ) );
	array_shift( $parts );
	return (bool) array_intersect( $parts, wsp_fm_exec_extensions() );
}

/** True when $name should be PHP-syntax-checked before writing. */
function wsp_fm_is_php_name( $name ) {
	return in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'php', 'phtml', 'php5', 'php7', 'php8' ), true );
}

/** Does relative path $rel equal or sit inside relative folder $dir? */
function wsp_fm_within( $rel, $dir ) {
	if ( null === $dir ) {
		return false;
	}
	$rel = strtolower( $rel );
	$dir = strtolower( $dir );
	return '' === $dir || $rel === $dir || 0 === strpos( $rel, $dir . '/' );
}

/**
 * Normalize a caller path to a clean install-relative path.
 * Accepts "wp-content/x", "/wp-content/x" and the absolute install path; '' is the root.
 */
function wsp_fm_normalize( $path, $allow_root = false ) {
	if ( ! is_string( $path ) ) {
		return new WP_Error( 'invalid_path', __( 'Path must be a string.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$path = str_replace( '\\', '/', trim( $path ) );
	if ( false !== strpos( $path, "\0" ) || preg_match( '#^[a-z]:#i', $path ) || preg_match( '#^[a-z][a-z0-9+.-]*://#i', $path ) ) {
		return new WP_Error( 'invalid_path', sprintf( /* translators: 1: value. */ __( 'Invalid path "%s": use a path relative to the WordPress root, e.g. "wp-content/themes/twentytwentyfive/style.css".', 'wsp-mcp-ai-agents-connector' ), $path ) );
	}
	$root = wsp_fm_root();
	if ( 0 === strpos( $path . '/', $root . '/' ) ) {
		$path = substr( $path, strlen( $root ) );
	}
	$path = trim( preg_replace( '#^(\./)+#', '', ltrim( $path, '/' ) ), '/' );

	if ( '' === $path ) {
		return $allow_root ? '' : new WP_Error( 'invalid_path', __( 'A file or folder path is required.', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( strlen( $path ) > 1024 ) {
		return new WP_Error( 'invalid_path', __( 'Path is too long (max 1024 characters).', 'wsp-mcp-ai-agents-connector' ) );
	}
	foreach ( explode( '/', $path ) as $segment ) {
		if ( '' === $segment || '.' === $segment[0] ) {
			return new WP_Error( 'invalid_path', sprintf( /* translators: 1: value. */ __( 'Invalid path "%s": no empty segments, no "..", and no hidden (dot) files or folders.', 'wsp-mcp-ai-agents-connector' ), $path ) );
		}
		if ( strlen( $segment ) > 255 || ! preg_match( '/^[\p{L}\p{N} ._()@+,~&=\[\]-]+$/u', $segment ) || ' ' === substr( $segment, -1 ) ) {
			return new WP_Error( 'invalid_path', sprintf( /* translators: 1: value. */ __( 'Invalid name "%s": use letters, digits, spaces and . _ - ( ) @ + , ~ & = [ ].', 'wsp-mcp-ai-agents-connector' ), $segment ) );
		}
	}
	return $path;
}

/**
 * Location rules. Returns true or WP_Error. Applied to the requested path AND to the
 * symlink-resolved path, so a link can't smuggle a blocked target in.
 */
function wsp_fm_check_rules( $rel, $for_write ) {
	$lower = strtolower( $rel );
	$first = strtok( $lower, '/' );
	$base  = basename( $lower );

	if ( in_array( $first, array( 'wp-admin', 'wp-includes' ), true ) ) {
		return new WP_Error( 'blocked_path', __( 'WordPress core folders (wp-admin, wp-includes) are not accessible through the File Manager tools.', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( in_array( $base, array( 'wp-config.php', 'wp-config-sample.php', 'php.ini', 'web.config' ), true ) ) {
		return new WP_Error( 'blocked_path', sprintf( /* translators: 1: value. */ __( '%s is never accessible through the File Manager tools (it holds credentials or server configuration).', 'wsp-mcp-ai-agents-connector' ), $base ) );
	}
	if ( ! $for_write ) {
		return true;
	}

	if ( false === strpos( $lower, '/' ) && ( preg_match( '/^wp-.*\.php$/', $lower ) || in_array( $lower, array( 'index.php', 'xmlrpc.php' ), true ) ) ) {
		return new WP_Error( 'blocked_path', sprintf( /* translators: 1: value. */ __( '%s is a WordPress core file and cannot be changed through the File Manager tools.', 'wsp-mcp-ai-agents-connector' ), $rel ) );
	}
	if ( wsp_fm_within( $rel, wsp_fm_rel_of( WSP_MCP_DIR ) ) ) {
		return new WP_Error( 'blocked_path', __( 'The WSP MCP plugin\'s own folder cannot be changed through its own tools.', 'wsp-mcp-ai-agents-connector' ) );
	}
	foreach ( wsp_fm_internal_bases() as $internal ) {
		if ( wsp_fm_within( $rel, wsp_fm_rel_of( $internal ) ) ) {
			return new WP_Error( 'blocked_path', __( 'The File Manager trash and backup folders are managed by the plugin. Use wsp_fm_restore to restore a deleted item.', 'wsp-mcp-ai-agents-connector' ) );
		}
	}
	if ( wsp_fm_within( $rel, wsp_fm_rel_of( wsp_fm_uploads_dir() ) ) && wsp_fm_is_exec_name( $rel ) ) {
		return new WP_Error( 'blocked_path', sprintf( /* translators: 1: value. */ __( 'Executable files (%s) cannot be written anywhere under the uploads folder.', 'wsp-mcp-ai-agents-connector' ), implode( ', ', wsp_fm_exec_extensions() ) ) );
	}
	return true;
}

/**
 * THE path choke point. Validates a caller path and returns
 * array( rel, abs, exists, is_dir, is_link ) or WP_Error.
 *
 * - normalizes and rejects traversal / hidden segments (wsp_fm_normalize);
 * - applies wsp_fm_check_rules() to the requested path;
 * - resolves symlinks via the nearest existing ancestor and requires the real location to
 *   stay inside the install, then re-applies the rules to the real path;
 * - for writes, refuses to act on a symlink itself.
 */
function wsp_fm_resolve( $path, $for_write = false, $allow_root = false ) {
	$rel = wsp_fm_normalize( $path, $allow_root );
	if ( is_wp_error( $rel ) ) {
		return $rel;
	}
	// Long-lived PHP workers keep stat/realpath caches across requests; a path renamed or
	// trashed moments ago can otherwise still look present and fail to resolve.
	clearstatcache( true );
	$root = wsp_fm_root();
	if ( '' === $rel ) {
		return array( 'rel' => '', 'abs' => $root, 'exists' => true, 'is_dir' => true, 'is_link' => false );
	}
	$ok = wsp_fm_check_rules( $rel, $for_write );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}

	$abs     = $root . '/' . $rel;
	$is_link = is_link( $abs );
	if ( $for_write && $is_link ) {
		return new WP_Error( 'symlink', sprintf( /* translators: 1: value. */ __( '%s is a symbolic link; the File Manager tools do not modify links.', 'wsp-mcp-ai-agents-connector' ), $rel ) );
	}

	$probe = $abs;
	$tail  = '';
	while ( ! file_exists( $probe ) && $probe !== $root && strlen( $probe ) > strlen( $root ) ) {
		$tail  = '/' . basename( $probe ) . $tail;
		$probe = dirname( $probe );
	}
	$real = realpath( $probe );
	if ( false === $real ) {
		return new WP_Error( 'invalid_path', sprintf( /* translators: 1: value. */ __( 'Could not resolve %s (broken link?).', 'wsp-mcp-ai-agents-connector' ), $rel ) );
	}
	$real = untrailingslashit( wp_normalize_path( $real ) );
	if ( $real !== $root && 0 !== strpos( $real . '/', $root . '/' ) ) {
		return new WP_Error( 'outside_root', sprintf( /* translators: 1: value. */ __( '%s points outside the WordPress install.', 'wsp-mcp-ai-agents-connector' ), $rel ) );
	}
	$real_abs = $real . $tail;
	$real_rel = ltrim( substr( $real_abs, strlen( $root ) ), '/' );
	if ( '' !== $real_rel && strtolower( $real_rel ) !== strtolower( $rel ) ) {
		$ok = wsp_fm_check_rules( $real_rel, $for_write );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
	}
	return array(
		'rel'     => $rel,
		'abs'     => $real_abs,
		'exists'  => file_exists( $real_abs ),
		'is_dir'  => is_dir( $real_abs ),
		'is_link' => $is_link,
	);
}

/** Folders that may be written inside but never deleted, moved or renamed themselves. */
function wsp_fm_is_protected_dir( $rel ) {
	$protected = array( '' );
	foreach ( array( WP_CONTENT_DIR, WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root(), wsp_fm_uploads_dir(), get_stylesheet_directory(), get_template_directory() ) as $dir ) {
		$r = wsp_fm_rel_of( $dir );
		if ( null !== $r ) {
			$protected[] = strtolower( $r );
		}
	}
	return in_array( strtolower( $rel ), $protected, true );
}

/* ======================================================================
 * Shared helpers
 * ==================================================================== */

/** Clamp an integer input. */
function wsp_fm_int( $input, $key, $default, $min, $max ) {
	$v = isset( $input[ $key ] ) ? (int) $input[ $key ] : $default;
	return max( $min, min( $max, $v ) );
}

/** Boolean input. */
function wsp_fm_bool( $input, $key ) {
	return ! empty( $input[ $key ] ) && 'false' !== $input[ $key ];
}

/** On multisite the install is shared by every site: super admin only. */
function wsp_fm_network_guard() {
	if ( is_multisite() && ! is_super_admin() ) {
		return new WP_Error( 'forbidden', __( 'On multisite only a network (super) administrator can use the File Manager tools — the files are shared by every site.', 'wsp-mcp-ai-agents-connector' ) );
	}
	return true;
}

/** Guard for write tools: network admin, file mods allowed, filesystem available. Returns WP_Filesystem_Base or WP_Error. */
function wsp_fm_write_guard() {
	$ok = wsp_fm_network_guard();
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	if ( ! wp_is_file_mod_allowed( 'wsp_mcp_file_manager' ) ) {
		return new WP_Error( 'file_mods_disabled', __( 'File changes are disabled on this site (DISALLOW_FILE_MODS).', 'wsp-mcp-ai-agents-connector' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( ! WP_Filesystem() ) {
		return new WP_Error( 'filesystem_unavailable', __( 'WordPress cannot write files on this server without FTP/SSH credentials.', 'wsp-mcp-ai-agents-connector' ) );
	}
	global $wp_filesystem;
	return $wp_filesystem;
}

/**
 * Create a plugin-owned folder and lock it and its base down (deny-all .htaccess + empty
 * index.php in both, so the secret folder name can't leak through a directory listing).
 */
function wsp_fm_protect_dir( $dir ) {
	if ( ! wp_mkdir_p( $dir ) ) {
		return false;
	}
	global $wp_filesystem;
	foreach ( array( dirname( $dir ), $dir ) as $d ) {
		if ( ! file_exists( $d . '/.htaccess' ) ) {
			$wp_filesystem->put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\n", FS_CHMOD_FILE );
		}
		if ( ! file_exists( $d . '/index.php' ) ) {
			$wp_filesystem->put_contents( $d . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
	}
	return true;
}

/** Back up an existing file before it is overwritten. Returns install-relative backup path, or null. */
function wsp_fm_backup( $abs ) {
	if ( ! is_file( $abs ) ) {
		return null;
	}
	global $wp_filesystem;
	$rel = wsp_fm_rel_of( $abs );
	$bd  = wsp_fm_backup_dir();
	if ( null === $rel || ! wsp_fm_protect_dir( $bd ) ) {
		return null;
	}
	$dest = $bd . '/' . $rel . '.' . gmdate( 'Ymd-His' ) . '.bak';
	if ( ! wp_mkdir_p( dirname( $dest ) ) || ! $wp_filesystem->copy( $abs, $dest, true ) ) {
		return null;
	}
	return wsp_fm_rel_of( $dest );
}

/** Syntax-check PHP source. Returns true, 'skipped' (no tokenizer) or WP_Error. */
function wsp_fm_php_lint( $code, $label ) {
	if ( ! function_exists( 'token_get_all' ) || ! defined( 'TOKEN_PARSE' ) ) {
		return 'skipped';
	}
	try {
		token_get_all( $code, TOKEN_PARSE );
	} catch ( \ParseError $e ) {
		return new WP_Error( 'php_syntax_error', sprintf( /* translators: 1: label, 2: e getLine, 3: e getMessage. */ __( 'PHP syntax error in %1$s on line %2$d: %3$s. Nothing was written.', 'wsp-mcp-ai-agents-connector' ), $label, $e->getLine(), $e->getMessage() ) );
	}
	return true;
}

/** Write bytes to an absolute path (parents created), invalidating opcache for PHP. */
function wsp_fm_put( $abs, $bytes ) {
	global $wp_filesystem;
	if ( ! wp_mkdir_p( dirname( $abs ) ) || ! $wp_filesystem->put_contents( $abs, $bytes, FS_CHMOD_FILE ) ) {
		return new WP_Error( 'write_failed', sprintf( /* translators: 1: value. */ __( 'Could not write %s.', 'wsp-mcp-ai-agents-connector' ), wsp_fm_rel_of( dirname( $abs ) ) . '/' . basename( $abs ) ) );
	}
	if ( function_exists( 'opcache_invalidate' ) && wsp_fm_is_php_name( $abs ) ) {
		opcache_invalidate( $abs, true );
	}
	return true;
}

/**
 * Walk a folder (links not followed). Calls $fn( SplFileInfo, $rel_inside ) per entry;
 * returning false stops. Returns false when stopped early. When $prune_rel (the folder's
 * install-relative path) is given, hidden and read-blocked folders are not descended into.
 */
function wsp_fm_walk( $dir, $fn, $prune_rel = null ) {
	$it = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			function ( $f ) use ( $dir, $prune_rel ) {
				if ( $f->isDir() && $f->isLink() ) {
					return false;
				}
				if ( null !== $prune_rel && $f->isDir() ) {
					$inside = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) );
					$rel    = '' === $prune_rel ? $inside : $prune_rel . '/' . $inside;
					return '.' !== $f->getFilename()[0] && ! is_wp_error( wsp_fm_check_rules( $rel, false ) );
				}
				return true;
			}
		),
		RecursiveIteratorIterator::SELF_FIRST
	);
	foreach ( $it as $f ) {
		$inside = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) );
		if ( false === $fn( $f, $inside ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Summarize a tree before copying/moving it: file count, bytes, and whether it contains
 * links, executable names, or blocked names (checked against the destination's rules).
 */
function wsp_fm_scan_tree( $abs, $dest_rel ) {
	$s = array( 'files' => 0, 'bytes' => 0, 'error' => null );
	if ( ! is_dir( $abs ) ) {
		$s['files'] = 1;
		$s['bytes'] = (int) filesize( $abs );
		return $s;
	}
	wsp_fm_walk( $abs, function ( $f, $inside ) use ( &$s, $dest_rel ) {
		if ( $f->isLink() ) {
			$s['error'] = new WP_Error( 'symlink', sprintf( /* translators: 1: value. */ __( 'The folder contains a symbolic link (%s); copy or move it on the server instead.', 'wsp-mcp-ai-agents-connector' ), $inside ) );
			return false;
		}
		$ok = wsp_fm_check_rules( $dest_rel . '/' . $inside, true );
		if ( is_wp_error( $ok ) ) {
			$s['error'] = new WP_Error( 'blocked_path', sprintf( /* translators: 1: value, 2: value. */ __( '%1$s: %2$s', 'wsp-mcp-ai-agents-connector' ), $inside, $ok->get_error_message() ) );
			return false;
		}
		if ( $f->isFile() ) {
			++$s['files'];
			$s['bytes'] += $f->getSize();
			if ( $s['files'] > WSP_FM_MAX_ARCHIVE_FILES || $s['bytes'] > WSP_FM_MAX_ARCHIVE_BYTES ) {
				$s['error'] = new WP_Error( 'too_large', sprintf( /* translators: 1: value, 2: value. */ __( 'Folder is too large (limit %1$s files / %2$s).', 'wsp-mcp-ai-agents-connector' ), WSP_FM_MAX_ARCHIVE_FILES, size_format( WSP_FM_MAX_ARCHIVE_BYTES ) ) );
				return false;
			}
		}
	} );
	return $s;
}

/** Describe one entry for listings. */
function wsp_fm_entry( $abs, $rel ) {
	$is_link = is_link( $abs );
	$is_dir  = is_dir( $abs );
	$exists  = file_exists( $abs ); // false for a broken link, which has no size or mtime.
	$mtime   = $exists ? filemtime( $abs ) : false;
	return array(
		'name'     => basename( $rel ),
		'path'     => $rel,
		'type'     => $is_link ? 'link' : ( $is_dir ? 'dir' : 'file' ),
		'size'     => ( $exists && ! $is_dir && ! $is_link ) ? (int) filesize( $abs ) : null,
		'modified' => $mtime ? gmdate( 'c', $mtime ) : null,
	);
}

/** Move a file or folder, falling back to copy+delete across devices. */
function wsp_fm_move_path( $from, $to ) {
	global $wp_filesystem;
	if ( ! wp_mkdir_p( dirname( $to ) ) ) {
		return false;
	}
	if ( $wp_filesystem->move( $from, $to, false ) ) {
		return true;
	}
	if ( is_dir( $from ) ) {
		if ( ! $wp_filesystem->mkdir( $to ) || is_wp_error( copy_dir( $from, $to ) ) ) {
			return false;
		}
		return $wp_filesystem->delete( $from, true );
	}
	return $wp_filesystem->copy( $from, $to, false ) && $wp_filesystem->delete( $from );
}

/* ======================================================================
 * Read tools
 * ==================================================================== */

function wsp_execute_fm_list( $input ) {
	$ok = wsp_fm_network_guard();
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '', false, true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( ! $r['exists'] || ! $r['is_dir'] ) {
		return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'Folder not found: %s', 'wsp-mcp-ai-agents-connector' ), '' === $r['rel'] ? '/' : $r['rel'] ) );
	}
	$limit     = wsp_fm_int( $input, 'limit', 500, 1, 2000 );
	$recursive = wsp_fm_bool( $input, 'recursive' );
	$prefix    = '' === $r['rel'] ? '' : $r['rel'] . '/';
	$entries   = array();
	$truncated = false;

	if ( $recursive ) {
		wsp_fm_walk( $r['abs'], function ( $f, $inside ) use ( &$entries, &$truncated, $limit, $prefix ) {
			$rel = $prefix . $inside;
			if ( false !== strpos( '/' . $inside, '/.' ) || is_wp_error( wsp_fm_check_rules( $rel, false ) ) ) {
				return null;
			}
			if ( count( $entries ) >= $limit ) {
				$truncated = true;
				return false;
			}
			$entries[] = wsp_fm_entry( $f->getPathname(), $rel );
		}, $r['rel'] );
	} else {
		foreach ( new DirectoryIterator( $r['abs'] ) as $f ) {
			$name = $f->getFilename();
			if ( $f->isDot() || '.' === $name[0] || is_wp_error( wsp_fm_check_rules( $prefix . $name, false ) ) ) {
				continue;
			}
			$entries[] = wsp_fm_entry( $f->getPathname(), $prefix . $name );
		}
		usort( $entries, function ( $a, $b ) {
			if ( ( 'dir' === $a['type'] ) !== ( 'dir' === $b['type'] ) ) {
				return 'dir' === $a['type'] ? -1 : 1;
			}
			return strcasecmp( $a['name'], $b['name'] );
		} );
		if ( count( $entries ) > $limit ) {
			$entries   = array_slice( $entries, 0, $limit );
			$truncated = true;
		}
	}

	return array(
		'path'      => $r['rel'],
		'entries'   => $entries,
		'total'     => count( $entries ),
		'truncated' => $truncated,
		'note'      => __( 'Hidden (dot) files and blocked locations (wp-admin, wp-includes, wp-config.php) are not shown.', 'wsp-mcp-ai-agents-connector' ),
	);
}

function wsp_execute_fm_read_file( $input ) {
	$ok = wsp_fm_network_guard();
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '' );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( ! $r['exists'] || $r['is_dir'] ) {
		$message = $r['is_dir']
			? sprintf( /* translators: 1: value. */ __( 'File not found: %s is a folder — use wsp_fm_list.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] )
			: sprintf( /* translators: 1: value. */ __( 'File not found: %s', 'wsp-mcp-ai-agents-connector' ), $r['rel'] );
		return new WP_Error( 'not_found', $message );
	}
	$size     = (int) filesize( $r['abs'] );
	$offset   = wsp_fm_int( $input, 'offset', 0, 0, PHP_INT_MAX );
	$length   = wsp_fm_int( $input, 'length', WSP_FM_MAX_READ, 1, WSP_FM_MAX_READ );
	$encoding = isset( $input['encoding'] ) ? (string) $input['encoding'] : 'auto';

	$bytes = file_get_contents( $r['abs'], false, null, min( $offset, $size ), $length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( false === $bytes ) {
		return new WP_Error( 'read_failed', sprintf( /* translators: 1: value. */ __( 'Could not read %s.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}

	$is_text = false === strpos( substr( $bytes, 0, 8192 ), "\0" );
	if ( 'base64' !== $encoding && $is_text && function_exists( 'mb_strcut' ) && $offset + strlen( $bytes ) < $size ) {
		// Don't cut a multibyte character in half at the chunk boundary.
		$bytes = mb_strcut( $bytes, 0, strlen( $bytes ), 'UTF-8' );
	}
	$as_text = 'base64' !== $encoding && $is_text && wp_check_invalid_utf8( $bytes ) === $bytes;

	$read = strlen( $bytes );
	$out  = array(
		'path'        => $r['rel'],
		'size'        => $size,
		'offset'      => $offset,
		'read_bytes'  => $read,
		'eof'         => $offset + $read >= $size,
		'next_offset' => $offset + $read < $size ? $offset + $read : null,
		'encoding'    => $as_text ? 'text' : 'base64',
		'content'     => $as_text ? $bytes : base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary file transport.
	);
	if ( 'text' === $encoding && ! $as_text ) {
		$out['note'] = 'File is not valid UTF-8 text, so it was returned base64-encoded.';
	}
	if ( 0 === $offset && $size <= WSP_FM_HASH_MAX ) {
		$out['sha256'] = hash_file( 'sha256', $r['abs'] );
	}
	return $out;
}

function wsp_execute_fm_get_info( $input ) {
	$ok = wsp_fm_network_guard();
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '', false, true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( ! $r['exists'] ) {
		return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'Not found: %s', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	$abs  = $r['abs'];
	$info = wsp_fm_entry( $abs, $r['rel'] );
	if ( $r['is_link'] ) {
		$info['type']        = 'link';
		$info['link_target'] = wsp_fm_rel_of( $abs );
	}
	$info['permissions'] = substr( sprintf( '%o', fileperms( $abs ) ), -4 );
	$info['readable']    = is_readable( $abs );
	$info['writable']    = wp_is_writable( $abs );
	$info['protected']   = $r['is_dir'] && wsp_fm_is_protected_dir( $r['rel'] );
	$info['write_allowed'] = '' === $r['rel'] ? null : ! is_wp_error( wsp_fm_check_rules( $r['rel'], true ) );

	if ( $r['is_dir'] ) {
		$files = 0;
		$bytes = 0;
		$done  = wsp_fm_walk( $abs, function ( $f ) use ( &$files, &$bytes ) {
			if ( $f->isFile() && ! $f->isLink() ) {
				++$files;
				$bytes += $f->getSize();
			}
			return $files < 20000 ? null : false;
		} );
		$info['file_count']  = $files;
		$info['total_bytes'] = $bytes;
		$info['size_human']  = size_format( $bytes );
		$info['counted_all'] = (bool) $done;
	} else {
		$info['size_human'] = size_format( (int) $info['size'] );
		$ft                 = wp_check_filetype( $abs );
		$info['mime']       = $ft['type'] ? $ft['type'] : null;
		if ( $info['size'] <= WSP_FM_HASH_MAX ) {
			$info['sha256'] = hash_file( 'sha256', $abs );
		}
	}
	return $info;
}

function wsp_execute_fm_search( $input ) {
	$ok = wsp_fm_network_guard();
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '', false, true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( ! $r['exists'] || ! $r['is_dir'] ) {
		return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'Folder not found: %s', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	$name     = isset( $input['name'] ) ? strtolower( trim( (string) $input['name'] ) ) : '';
	$contains = isset( $input['contains'] ) ? (string) $input['contains'] : '';
	if ( '' === $name && '' === $contains ) {
		return new WP_Error( 'invalid_input', __( 'Give "name" (a glob such as *.php or header*) and/or "contains" (text to find inside files).', 'wsp-mcp-ai-agents-connector' ) );
	}
	$limit   = wsp_fm_int( $input, 'limit', 50, 1, 200 );
	$prefix  = '' === $r['rel'] ? '' : $r['rel'] . '/';
	$matches = array();
	$scanned = 0;
	$stopped = '';

	wsp_fm_walk( $r['abs'], function ( $f, $inside ) use ( &$matches, &$scanned, &$stopped, $limit, $prefix, $name, $contains ) {
		$rel = $prefix . $inside;
		if ( false !== strpos( '/' . $inside, '/.' ) || is_wp_error( wsp_fm_check_rules( $rel, false ) ) ) {
			return null;
		}
		if ( ! $f->isFile() || $f->isLink() ) {
			return null;
		}
		if ( ++$scanned > WSP_FM_SEARCH_SCAN_MAX ) {
			$stopped = 'scan_limit';
			return false;
		}
		if ( '' !== $name && ! fnmatch( $name, strtolower( $f->getFilename() ) ) ) {
			return null;
		}
		$hit = array( 'path' => $rel, 'size' => $f->getSize() );
		if ( '' !== $contains ) {
			if ( $f->getSize() > WSP_FM_SEARCH_CONTENT_MAX ) {
				return null;
			}
			$text = file_get_contents( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $text || false !== strpos( substr( $text, 0, 8192 ), "\0" ) ) {
				return null;
			}
			$pos = stripos( $text, $contains );
			if ( false === $pos ) {
				return null;
			}
			$line_start   = strrpos( substr( $text, 0, $pos ), "\n" );
			$line_start   = false === $line_start ? 0 : $line_start + 1;
			$line_end     = strpos( $text, "\n", $pos );
			$line         = substr( $text, $line_start, ( false === $line_end ? strlen( $text ) : $line_end ) - $line_start );
			$hit['line']  = substr_count( $text, "\n", 0, $pos ) + 1;
			$hit['match'] = wp_check_invalid_utf8( mb_substr( trim( $line ), 0, 200 ), true );
		}
		$matches[] = $hit;
		if ( count( $matches ) >= $limit ) {
			$stopped = 'result_limit';
			return false;
		}
	}, $r['rel'] );

	return array(
		'path'          => $r['rel'],
		'matches'       => $matches,
		'total'         => count( $matches ),
		'files_scanned' => min( $scanned, WSP_FM_SEARCH_SCAN_MAX ),
		'truncated'     => '' !== $stopped,
		'stopped_by'    => '' === $stopped ? null : $stopped,
	);
}

/* ======================================================================
 * Write tools
 * ==================================================================== */

function wsp_execute_fm_create_folder( $input ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '', true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( $r['exists'] ) {
		return new WP_Error( 'exists', sprintf( /* translators: 1: value. */ __( '%s already exists.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	if ( ! wp_mkdir_p( $r['abs'] ) ) {
		return new WP_Error( 'write_failed', sprintf( /* translators: 1: value. */ __( 'Could not create %s.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	return array( 'success' => true, 'path' => $r['rel'], 'created' => true );
}

function wsp_execute_fm_write_file( $input ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '', true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( $r['is_dir'] ) {
		return new WP_Error( 'is_folder', sprintf( /* translators: 1: value. */ __( '%s is a folder.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	$has_content = isset( $input['content'] ) && is_string( $input['content'] );
	$has_data    = isset( $input['data'] ) && is_string( $input['data'] ) && '' !== $input['data'];
	if ( $has_content === $has_data ) {
		return new WP_Error( 'invalid_input', __( 'Give exactly one of "content" (text) or "data" (base64 for binary files).', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( $has_data ) {
		$bytes = wsp_theme_b64_decode( $input['data'] );
		if ( false === $bytes ) {
			return new WP_Error( 'invalid_base64', __( '"data" is not valid base64.', 'wsp-mcp-ai-agents-connector' ) );
		}
	} else {
		$bytes = $input['content'];
	}
	if ( strlen( $bytes ) > WSP_FM_MAX_WRITE ) {
		return new WP_Error( 'too_large', sprintf( /* translators: 1: value. */ __( 'Content is larger than %s — use wsp_fm_upload_from_url or mode=append in pieces.', 'wsp-mcp-ai-agents-connector' ), size_format( WSP_FM_MAX_WRITE ) ) );
	}
	$mode = isset( $input['mode'] ) ? (string) $input['mode'] : 'replace';
	if ( ! in_array( $mode, array( 'replace', 'append' ), true ) ) {
		return new WP_Error( 'invalid_input', __( 'mode must be "replace" or "append".', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( 'replace' === $mode && $r['exists'] && ! wsp_fm_bool( $input, 'overwrite' ) ) {
		return new WP_Error( 'exists', sprintf( /* translators: 1: value. */ __( '%s already exists. Pass overwrite=true to replace it (a backup is kept).', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}

	$final = $bytes;
	if ( 'append' === $mode && $r['exists'] ) {
		$current = file_get_contents( $r['abs'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $current ) {
			return new WP_Error( 'read_failed', sprintf( /* translators: 1: value. */ __( 'Could not read %s to append to it.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
		}
		$final = $current . $bytes;
		if ( strlen( $final ) > WSP_FM_MAX_UPLOAD ) {
			return new WP_Error( 'too_large', sprintf( /* translators: 1: value. */ __( 'File would exceed %s.', 'wsp-mcp-ai-agents-connector' ), size_format( WSP_FM_MAX_UPLOAD ) ) );
		}
	}

	$lint = true;
	if ( wsp_fm_is_php_name( $r['rel'] ) ) {
		$lint = wsp_fm_php_lint( $final, $r['rel'] );
		if ( is_wp_error( $lint ) ) {
			return $lint;
		}
	}
	$backup = $r['exists'] ? wsp_fm_backup( $r['abs'] ) : null;
	$put    = wsp_fm_put( $r['abs'], $final );
	if ( is_wp_error( $put ) ) {
		return $put;
	}
	return array(
		'success'    => true,
		'path'       => $r['rel'],
		'created'    => ! $r['exists'],
		'mode'       => $mode,
		'bytes'      => strlen( $final ),
		'sha256'     => hash( 'sha256', $final ),
		'php_lint'   => wsp_fm_is_php_name( $r['rel'] ) ? ( true === $lint ? 'passed' : $lint ) : null,
		'backup'     => $backup,
	);
}

function wsp_execute_fm_upload_from_url( $input ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$url = isset( $input['url'] ) ? esc_url_raw( trim( (string) $input['url'] ), array( 'http', 'https' ) ) : '';
	if ( '' === $url || ! wp_http_validate_url( $url ) ) {
		return new WP_Error( 'invalid_url', __( '"url" must be a public http(s) URL.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '', true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( $r['is_dir'] ) {
		return new WP_Error( 'is_folder', __( '"path" must be the destination file path, not a folder (e.g. wp-content/uploads/report.pdf).', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( $r['exists'] && ! wsp_fm_bool( $input, 'overwrite' ) ) {
		return new WP_Error( 'exists', sprintf( /* translators: 1: value. */ __( '%s already exists. Pass overwrite=true to replace it (a backup is kept).', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}

	// download_url() fetches through wp_safe_remote_get(): private / loopback hosts are refused.
	$tmp = download_url( $url, 300 );
	if ( is_wp_error( $tmp ) ) {
		return new WP_Error( 'download_failed', sprintf( /* translators: 1: value. */ __( 'Download failed: %s', 'wsp-mcp-ai-agents-connector' ), $tmp->get_error_message() ) );
	}
	$size = (int) filesize( $tmp );
	if ( $size > WSP_FM_MAX_UPLOAD ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'too_large', sprintf( /* translators: 1: value. */ __( 'Downloaded file is larger than %s.', 'wsp-mcp-ai-agents-connector' ), size_format( WSP_FM_MAX_UPLOAD ) ) );
	}
	if ( wsp_fm_is_php_name( $r['rel'] ) ) {
		$lint = wsp_fm_php_lint( (string) file_get_contents( $tmp ), $r['rel'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( is_wp_error( $lint ) ) {
			wp_delete_file( $tmp );
			return $lint;
		}
	}
	$backup = $r['exists'] ? wsp_fm_backup( $r['abs'] ) : null;
	$ok     = wp_mkdir_p( dirname( $r['abs'] ) ) && $fs->copy( $tmp, $r['abs'], true, FS_CHMOD_FILE );
	$sha    = $ok ? hash_file( 'sha256', $r['abs'] ) : null;
	wp_delete_file( $tmp );
	if ( ! $ok ) {
		return new WP_Error( 'write_failed', sprintf( /* translators: 1: value. */ __( 'Could not write %s.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	if ( function_exists( 'opcache_invalidate' ) && wsp_fm_is_php_name( $r['abs'] ) ) {
		opcache_invalidate( $r['abs'], true );
	}
	return array( 'success' => true, 'path' => $r['rel'], 'created' => ! $r['exists'], 'bytes' => $size, 'sha256' => $sha, 'backup' => $backup );
}

/**
 * Shared copy/move. $move = true moves. Destination is the full target path.
 */
function wsp_fm_copy_or_move( $input, $move ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$src = wsp_fm_resolve( isset( $input['source'] ) ? $input['source'] : '', $move );
	if ( is_wp_error( $src ) ) {
		return $src;
	}
	if ( ! $src['exists'] ) {
		return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'Not found: %s', 'wsp-mcp-ai-agents-connector' ), $src['rel'] ) );
	}
	if ( $src['is_link'] ) {
		return new WP_Error( 'symlink', sprintf( /* translators: 1: value. */ __( '%s is a symbolic link; the File Manager tools do not copy or move links.', 'wsp-mcp-ai-agents-connector' ), $src['rel'] ) );
	}
	if ( $move && $src['is_dir'] && wsp_fm_is_protected_dir( $src['rel'] ) ) {
		return new WP_Error( 'protected', sprintf( /* translators: 1: value. */ __( '%s is a WordPress structural folder (or the active theme) and cannot be moved or renamed.', 'wsp-mcp-ai-agents-connector' ), $src['rel'] ) );
	}
	$dst = wsp_fm_resolve( isset( $input['destination'] ) ? $input['destination'] : '', true );
	if ( is_wp_error( $dst ) ) {
		return $dst;
	}
	if ( wsp_fm_within( $dst['rel'], $src['rel'] ) ) {
		return new WP_Error( 'invalid_destination', __( 'Destination is the source itself or inside it.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$overwrite = wsp_fm_bool( $input, 'overwrite' );
	if ( $dst['exists'] ) {
		if ( $dst['is_dir'] ) {
			return new WP_Error( 'exists', sprintf( /* translators: 1: value, 2: value. */ __( '%1$s is an existing folder. Give the full destination path including the new name, e.g. %2$s.', 'wsp-mcp-ai-agents-connector' ), $dst['rel'], $dst['rel'] . '/' . basename( $src['rel'] ) ) );
		}
		if ( $src['is_dir'] || ! $overwrite ) {
			$message = $src['is_dir']
				? sprintf( /* translators: 1: value. */ __( '%s already exists.', 'wsp-mcp-ai-agents-connector' ), $dst['rel'] )
				: sprintf( /* translators: 1: value. */ __( '%s already exists. Pass overwrite=true to replace it (a backup is kept).', 'wsp-mcp-ai-agents-connector' ), $dst['rel'] );
			return new WP_Error( 'exists', $message );
		}
	}

	$scan = wsp_fm_scan_tree( $src['abs'], $dst['rel'] );
	if ( $scan['error'] ) {
		return $scan['error'];
	}
	$backup = $dst['exists'] ? wsp_fm_backup( $dst['abs'] ) : null;
	if ( $dst['exists'] ) {
		$fs->delete( $dst['abs'] );
	}

	if ( $move ) {
		$ok = wsp_fm_move_path( $src['abs'], $dst['abs'] );
	} elseif ( $src['is_dir'] ) {
		$ok = wp_mkdir_p( $dst['abs'] ) && ! is_wp_error( copy_dir( $src['abs'], $dst['abs'] ) );
	} else {
		$ok = wp_mkdir_p( dirname( $dst['abs'] ) ) && $fs->copy( $src['abs'], $dst['abs'], true, FS_CHMOD_FILE );
	}
	if ( ! $ok ) {
		$message = $move
			? sprintf( /* translators: 1: value, 2: value. */ __( 'Move of %1$s to %2$s failed.', 'wsp-mcp-ai-agents-connector' ), $src['rel'], $dst['rel'] )
			: sprintf( /* translators: 1: value, 2: value. */ __( 'Copy of %1$s to %2$s failed.', 'wsp-mcp-ai-agents-connector' ), $src['rel'], $dst['rel'] );
		return new WP_Error( 'write_failed', $message );
	}
	return array(
		'success'     => true,
		'action'      => $move ? 'moved' : 'copied',
		'source'      => $src['rel'],
		'destination' => $dst['rel'],
		'type'        => $src['is_dir'] ? 'dir' : 'file',
		'files'       => $scan['files'],
		'bytes'       => $scan['bytes'],
		'backup'      => $backup,
	);
}

function wsp_execute_fm_copy( $input ) {
	return wsp_fm_copy_or_move( $input, false );
}

function wsp_execute_fm_move( $input ) {
	return wsp_fm_copy_or_move( $input, true );
}

function wsp_execute_fm_rename( $input ) {
	$new = isset( $input['new_name'] ) ? trim( (string) $input['new_name'] ) : '';
	if ( '' === $new || false !== strpbrk( $new, '/\\' ) ) {
		return new WP_Error( 'invalid_input', __( '"new_name" must be a plain file or folder name (no slashes). Use wsp_fm_move to move between folders.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$path = wsp_fm_normalize( isset( $input['path'] ) ? $input['path'] : '' );
	if ( is_wp_error( $path ) ) {
		return $path;
	}
	$parent = dirname( $path );
	return wsp_fm_copy_or_move(
		array(
			'source'      => $path,
			'destination' => ( '.' === $parent ? '' : $parent . '/' ) . $new,
			'overwrite'   => false,
		),
		true
	);
}

function wsp_execute_fm_delete( $input ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$r = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '', true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( ! $r['exists'] ) {
		return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'Not found: %s', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	if ( $r['is_dir'] && wsp_fm_is_protected_dir( $r['rel'] ) ) {
		return new WP_Error( 'protected', sprintf( /* translators: 1: value. */ __( '%s is a WordPress structural folder (or the active theme) and cannot be deleted.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	$scan = wsp_fm_scan_tree( $r['abs'], $r['rel'] );
	if ( $scan['error'] && 'too_large' !== $scan['error']->get_error_code() ) {
		return $scan['error'];
	}

	if ( wsp_fm_bool( $input, 'permanent' ) ) {
		if ( ! $fs->delete( $r['abs'], true ) ) {
			return new WP_Error( 'delete_failed', sprintf( /* translators: 1: value. */ __( 'Could not delete %s.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
		}
		return array( 'success' => true, 'path' => $r['rel'], 'deleted' => 'permanent' );
	}

	$id   = gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 6, false ) );
	$base = wsp_fm_trash_dir();
	if ( ! wsp_fm_protect_dir( $base ) || ! wp_mkdir_p( $base . '/' . $id ) ) {
		return new WP_Error( 'write_failed', __( 'Could not create the trash folder.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$item = $base . '/' . $id . '/' . ( $r['is_dir'] ? 'item' : 'item.trash' );
	if ( ! wsp_fm_move_path( $r['abs'], $item ) ) {
		$fs->delete( $base . '/' . $id, true );
		return new WP_Error( 'delete_failed', sprintf( /* translators: 1: value. */ __( 'Could not move %s to the trash.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	// Neutralize every file inside a trashed folder so nothing in the trash can execute.
	if ( $r['is_dir'] ) {
		$files = array();
		wsp_fm_walk( $item, function ( $f ) use ( &$files ) {
			if ( $f->isFile() ) {
				$files[] = $f->getPathname();
			}
		} );
		foreach ( $files as $file ) {
			$fs->move( $file, $file . '.trash' );
		}
	}
	$fs->put_contents(
		$base . '/' . $id . '/manifest.json',
		wp_json_encode( array( 'original' => $r['rel'], 'type' => $r['is_dir'] ? 'dir' : 'file', 'deleted_at' => gmdate( 'c' ), 'user' => get_current_user_id() ) ),
		FS_CHMOD_FILE
	);
	return array( 'success' => true, 'path' => $r['rel'], 'deleted' => 'trash', 'trash_id' => $id, 'hint' => sprintf( /* translators: 1: value. */ __( 'Restore with wsp_fm_restore trash_id=%s.', 'wsp-mcp-ai-agents-connector' ), $id ) );
}

function wsp_execute_fm_restore( $input ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$base = wsp_fm_trash_dir();
	$id   = isset( $input['trash_id'] ) ? trim( (string) $input['trash_id'] ) : '';

	if ( '' === $id ) {
		$items = array();
		foreach ( is_dir( $base ) ? (array) glob( $base . '/*/manifest.json' ) : array() as $mf ) {
			$m = json_decode( (string) file_get_contents( $mf ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $m ) ) {
				$items[] = array( 'trash_id' => basename( dirname( $mf ) ), 'original' => $m['original'], 'type' => $m['type'], 'deleted_at' => $m['deleted_at'] );
			}
		}
		usort( $items, function ( $a, $b ) {
			return strcmp( $b['trash_id'], $a['trash_id'] );
		} );
		return array( 'trash' => array_slice( $items, 0, 200 ), 'total' => count( $items ), 'hint' => __( 'Pass trash_id to restore an item to its original location.', 'wsp-mcp-ai-agents-connector' ) );
	}

	if ( ! preg_match( '/^\d{8}-\d{6}-[a-z0-9]{6}$/', $id ) || ! is_file( $base . '/' . $id . '/manifest.json' ) ) {
		return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'No trash item %s. Call wsp_fm_restore without trash_id to list the trash.', 'wsp-mcp-ai-agents-connector' ), $id ) );
	}
	$m = json_decode( (string) file_get_contents( $base . '/' . $id . '/manifest.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( ! is_array( $m ) || empty( $m['original'] ) ) {
		return new WP_Error( 'corrupt', sprintf( /* translators: 1: value. */ __( 'Trash item %s has an unreadable manifest.', 'wsp-mcp-ai-agents-connector' ), $id ) );
	}
	$r = wsp_fm_resolve( $m['original'], true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	if ( $r['exists'] ) {
		return new WP_Error( 'exists', sprintf( /* translators: 1: value. */ __( '%s exists again; move or delete it first, then restore.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	$is_dir = 'dir' === $m['type'];
	$item   = $base . '/' . $id . '/' . ( $is_dir ? 'item' : 'item.trash' );
	if ( ! file_exists( $item ) ) {
		return new WP_Error( 'corrupt', sprintf( /* translators: 1: value. */ __( 'Trash item %s is missing its content.', 'wsp-mcp-ai-agents-connector' ), $id ) );
	}
	if ( $is_dir ) {
		$files = array();
		wsp_fm_walk( $item, function ( $f ) use ( &$files ) {
			if ( $f->isFile() && '.trash' === substr( $f->getFilename(), -6 ) ) {
				$files[] = $f->getPathname();
			}
		} );
		foreach ( $files as $file ) {
			$fs->move( $file, substr( $file, 0, -6 ) );
		}
	}
	if ( ! wsp_fm_move_path( $item, $r['abs'] ) ) {
		return new WP_Error( 'write_failed', sprintf( /* translators: 1: value. */ __( 'Could not restore %s.', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
	}
	$fs->delete( $base . '/' . $id, true );
	return array( 'success' => true, 'restored' => $r['rel'], 'type' => $m['type'] );
}

/* ======================================================================
 * Archives
 * ==================================================================== */

function wsp_execute_fm_zip( $input ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$paths = isset( $input['paths'] ) && is_array( $input['paths'] ) ? array_values( array_filter( $input['paths'], 'is_string' ) ) : array();
	if ( ! $paths || count( $paths ) > 100 ) {
		return new WP_Error( 'invalid_input', __( '"paths" must list 1–100 files or folders to put in the zip.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$dst = wsp_fm_resolve( isset( $input['destination'] ) ? $input['destination'] : '', true );
	if ( is_wp_error( $dst ) ) {
		return $dst;
	}
	if ( 'zip' !== strtolower( pathinfo( $dst['rel'], PATHINFO_EXTENSION ) ) ) {
		return new WP_Error( 'invalid_input', __( '"destination" must end in .zip.', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( $dst['exists'] && ( $dst['is_dir'] || ! wsp_fm_bool( $input, 'overwrite' ) ) ) {
		$message = $dst['is_dir']
			? sprintf( /* translators: 1: value. */ __( '%s already exists.', 'wsp-mcp-ai-agents-connector' ), $dst['rel'] )
			: sprintf( /* translators: 1: value. */ __( '%s already exists. Pass overwrite=true to replace it.', 'wsp-mcp-ai-agents-connector' ), $dst['rel'] );
		return new WP_Error( 'exists', $message );
	}

	// Collect entries: zip name => absolute path.
	$entries = array();
	$bytes   = 0;
	$skipped = 0;
	foreach ( $paths as $p ) {
		$r = wsp_fm_resolve( $p );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( ! $r['exists'] ) {
			return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'Not found: %s', 'wsp-mcp-ai-agents-connector' ), $r['rel'] ) );
		}
		$top = basename( $r['rel'] );
		if ( ! $r['is_dir'] ) {
			$entries[ $top ] = $r['abs'];
			$bytes          += (int) filesize( $r['abs'] );
			continue;
		}
		$prefix = $r['rel'];
		wsp_fm_walk( $r['abs'], function ( $f, $inside ) use ( &$entries, &$bytes, &$skipped, $top, $prefix ) {
			if ( ! $f->isFile() || $f->isLink() || false !== strpos( '/' . $inside, '/.' ) || is_wp_error( wsp_fm_check_rules( $prefix . '/' . $inside, false ) ) ) {
				if ( $f->isFile() ) {
					++$skipped;
				}
				return null;
			}
			$entries[ $top . '/' . $inside ] = $f->getPathname();
			$bytes                          += $f->getSize();
			return count( $entries ) <= WSP_FM_MAX_ARCHIVE_FILES && $bytes <= WSP_FM_MAX_ARCHIVE_BYTES ? null : false;
		} );
	}
	unset( $entries[ basename( $dst['rel'] ) ] );
	if ( ! $entries ) {
		return new WP_Error( 'empty', __( 'Nothing to zip.', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( count( $entries ) > WSP_FM_MAX_ARCHIVE_FILES || $bytes > WSP_FM_MAX_ARCHIVE_BYTES ) {
		return new WP_Error( 'too_large', sprintf( /* translators: 1: value, 2: value. */ __( 'Too much to zip (limit %1$s files / %2$s).', 'wsp-mcp-ai-agents-connector' ), WSP_FM_MAX_ARCHIVE_FILES, size_format( WSP_FM_MAX_ARCHIVE_BYTES ) ) );
	}

	$tmp = wp_tempnam( 'wsp-fm-zip' );
	if ( class_exists( 'ZipArchive' ) ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'zip_failed', __( 'Could not create the archive.', 'wsp-mcp-ai-agents-connector' ) );
		}
		foreach ( $entries as $name => $abs ) {
			$zip->addFile( $abs, $name );
		}
		$ok = $zip->close();
	} else {
		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		wp_delete_file( $tmp );
		$archive = new PclZip( $tmp );
		$ok      = true;
		foreach ( $entries as $name => $abs ) {
			$res = $archive->add( $abs, PCLZIP_OPT_REMOVE_ALL_PATH, PCLZIP_OPT_ADD_PATH, trim( dirname( $name ), '.' ) );
			if ( 0 === $res ) {
				$ok = false;
				break;
			}
		}
	}
	if ( ! $ok ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'zip_failed', __( 'Could not create the archive.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$moved = wp_mkdir_p( dirname( $dst['abs'] ) ) && $fs->copy( $tmp, $dst['abs'], true, FS_CHMOD_FILE );
	wp_delete_file( $tmp );
	if ( ! $moved ) {
		return new WP_Error( 'write_failed', sprintf( /* translators: 1: value. */ __( 'Could not write %s.', 'wsp-mcp-ai-agents-connector' ), $dst['rel'] ) );
	}
	return array(
		'success'       => true,
		'path'          => $dst['rel'],
		'files'         => count( $entries ),
		'source_bytes'  => $bytes,
		'zip_bytes'     => (int) filesize( $dst['abs'] ),
		'skipped_files' => $skipped,
	);
}

/** List a zip's entries: array of [ name, size, is_dir, is_link, index ] or WP_Error. */
function wsp_fm_zip_entries( $abs ) {
	$out = array();
	if ( class_exists( 'ZipArchive' ) ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $abs ) ) {
			return new WP_Error( 'invalid_zip', __( 'Not a readable zip archive.', 'wsp-mcp-ai-agents-connector' ) );
		}
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$st = $zip->statIndex( $i );
			if ( ! $st ) {
				continue;
			}
			$opsys   = 0;
			$attr    = 0;
			$zip->getExternalAttributesIndex( $i, $opsys, $attr );
			$is_link = ZipArchive::OPSYS_UNIX === $opsys && 0120000 === ( ( $attr >> 16 ) & 0170000 );
			$out[]   = array( 'name' => $st['name'], 'size' => (int) $st['size'], 'is_dir' => '/' === substr( $st['name'], -1 ), 'is_link' => $is_link, 'index' => $i );
		}
		$zip->close();
		return $out;
	}
	require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
	$archive = new PclZip( $abs );
	$list    = $archive->listContent();
	if ( ! is_array( $list ) ) {
		return new WP_Error( 'invalid_zip', __( 'Not a readable zip archive.', 'wsp-mcp-ai-agents-connector' ) );
	}
	foreach ( $list as $e ) {
		$out[] = array( 'name' => $e['filename'], 'size' => (int) $e['size'], 'is_dir' => ! empty( $e['folder'] ), 'is_link' => false, 'index' => (int) $e['index'] );
	}
	return $out;
}

/** Read one zip entry's bytes. */
function wsp_fm_zip_read( $abs, $index ) {
	if ( class_exists( 'ZipArchive' ) ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $abs ) ) {
			return false;
		}
		$bytes = $zip->getFromIndex( $index );
		$zip->close();
		return $bytes;
	}
	$archive = new PclZip( $abs );
	$res     = $archive->extractByIndex( $index, PCLZIP_OPT_EXTRACT_AS_STRING );
	return is_array( $res ) && isset( $res[0]['content'] ) ? $res[0]['content'] : false;
}

function wsp_execute_fm_unzip( $input ) {
	$fs = wsp_fm_write_guard();
	if ( is_wp_error( $fs ) ) {
		return $fs;
	}
	$src = wsp_fm_resolve( isset( $input['path'] ) ? $input['path'] : '' );
	if ( is_wp_error( $src ) ) {
		return $src;
	}
	if ( ! $src['exists'] || $src['is_dir'] ) {
		return new WP_Error( 'not_found', sprintf( /* translators: 1: value. */ __( 'Zip file not found: %s', 'wsp-mcp-ai-agents-connector' ), $src['rel'] ) );
	}
	$dst = wsp_fm_resolve( isset( $input['destination'] ) ? $input['destination'] : '', true );
	if ( is_wp_error( $dst ) ) {
		return $dst;
	}
	if ( $dst['exists'] && ! $dst['is_dir'] ) {
		return new WP_Error( 'invalid_destination', sprintf( /* translators: 1: value. */ __( '%s is a file; "destination" must be a folder.', 'wsp-mcp-ai-agents-connector' ), $dst['rel'] ) );
	}
	$entries = wsp_fm_zip_entries( $src['abs'] );
	if ( is_wp_error( $entries ) ) {
		return $entries;
	}
	$overwrite = wsp_fm_bool( $input, 'overwrite' );

	// Validate EVERYTHING before writing anything (zip-slip / zip-bomb guard).
	$plan      = array();
	$skipped   = array();
	$conflicts = array();
	$bytes     = 0;
	foreach ( $entries as $e ) {
		$name = str_replace( '\\', '/', $e['name'] );
		if ( '' === trim( $name, '/' ) ) {
			continue;
		}
		if ( $e['is_link'] ) {
			return new WP_Error( 'unsafe_zip', sprintf( /* translators: 1: value. */ __( 'The archive contains a symbolic link (%s). Nothing was extracted.', 'wsp-mcp-ai-agents-connector' ), $name ) );
		}
		$segments = explode( '/', trim( $name, '/' ) );
		if ( '/' === $name[0] || preg_match( '#^[a-z]:#i', $name ) || in_array( '..', $segments, true ) ) {
			return new WP_Error( 'unsafe_zip', sprintf( /* translators: 1: value. */ __( 'The archive contains an unsafe path (%s). Nothing was extracted.', 'wsp-mcp-ai-agents-connector' ), $name ) );
		}
		if ( 0 === strpos( $name, '__MACOSX/' ) || preg_grep( '/^\./', $segments ) ) {
			$skipped[] = $name;
			continue;
		}
		$target = wsp_fm_resolve( $dst['rel'] . '/' . trim( $name, '/' ), true );
		if ( is_wp_error( $target ) ) {
			return new WP_Error( $target->get_error_code(), sprintf( /* translators: 1: name, 2: target get error message. */ __( '%1$s: %2$s Nothing was extracted.', 'wsp-mcp-ai-agents-connector' ), $name, $target->get_error_message() ) );
		}
		if ( $e['is_dir'] ) {
			$plan[] = array( 'dir' => true, 'target' => $target );
			continue;
		}
		if ( $target['exists'] && ( $target['is_dir'] || ! $overwrite ) ) {
			$conflicts[] = $target['rel'];
		}
		$bytes += $e['size'];
		$plan[] = array( 'dir' => false, 'target' => $target, 'index' => $e['index'] );
	}
	$file_count = count( array_filter( $plan, function ( $p ) {
		return ! $p['dir'];
	} ) );
	if ( $file_count > WSP_FM_MAX_ARCHIVE_FILES || $bytes > WSP_FM_MAX_ARCHIVE_BYTES ) {
		return new WP_Error( 'too_large', sprintf( /* translators: 1: value, 2: value. */ __( 'Archive is too large to extract (limit %1$s files / %2$s uncompressed). Nothing was extracted.', 'wsp-mcp-ai-agents-connector' ), WSP_FM_MAX_ARCHIVE_FILES, size_format( WSP_FM_MAX_ARCHIVE_BYTES ) ) );
	}
	if ( $conflicts ) {
		return new WP_Error( 'exists', sprintf( /* translators: 1: file names, 2: suffix when more files are omitted. */ __( 'These files already exist: %1$s%2$s. Pass overwrite=true to replace them (backups are kept). Nothing was extracted.', 'wsp-mcp-ai-agents-connector' ), implode( ', ', array_slice( $conflicts, 0, 20 ) ), count( $conflicts ) > 20 ? ' …' : '' ) );
	}

	$written = 0;
	$backups = 0;
	foreach ( $plan as $p ) {
		if ( $p['dir'] ) {
			wp_mkdir_p( $p['target']['abs'] );
			continue;
		}
		$bytes_e = wsp_fm_zip_read( $src['abs'], $p['index'] );
		if ( false === $bytes_e ) {
			return new WP_Error( 'unzip_failed', sprintf( /* translators: 1: value, 2: value. */ __( 'Could not read %1$s from the archive after extracting %2$s files.', 'wsp-mcp-ai-agents-connector' ), $p['target']['rel'], $written ) );
		}
		if ( $p['target']['exists'] && wsp_fm_backup( $p['target']['abs'] ) ) {
			++$backups;
		}
		$put = wsp_fm_put( $p['target']['abs'], $bytes_e );
		if ( is_wp_error( $put ) ) {
			return new WP_Error( 'unzip_failed', sprintf( /* translators: 1: put get error message, 2: written. */ __( '%1$s (after extracting %2$s files).', 'wsp-mcp-ai-agents-connector' ), $put->get_error_message(), $written ) );
		}
		++$written;
	}
	if ( ! $written && ! is_dir( $dst['abs'] ) ) {
		wp_mkdir_p( $dst['abs'] );
	}
	return array(
		'success'      => true,
		'destination'  => $dst['rel'],
		'files'        => $written,
		'bytes'        => $bytes,
		'backups'      => $backups,
		'skipped'      => array_slice( $skipped, 0, 50 ),
		'skipped_note' => $skipped ? 'Hidden files and __MACOSX metadata are not extracted.' : null,
	);
}
