<?php
/**
 * Native MCP server (Milestone M1 + M2).
 *
 * Implements the Model Context Protocol over a single Streamable-HTTP REST
 * endpoint, with no dependency on the WordPress MCP Adapter. Speaks JSON-RPC
 * 2.0: initialize, tools/list, tools/call, ping. Tools are contributed by the
 * native tool registry, which wraps the plugin's existing wsp_execute_*
 * callbacks.
 *
 * @package WSP_MCP
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WSP_MCP_Server {

	/** @var array<string,array> name => tool spec. */
	private static $tools = array();

	/** MCP protocol versions this server recognizes. */
	const SUPPORTED_PROTOCOLS = array( '2024-11-05', '2025-03-26', '2025-06-18', '2025-11-25' );
	const DEFAULT_PROTOCOL     = '2025-06-18';

	/** Rate limit: requests per window per authenticated user (Claude egresses from a rotating IP pool, so IP is useless). */
	const RATE_MAX    = 120;
	const RATE_WINDOW = 60;

	/** Failed-auth attempts per window per IP (brute-force guard only). */
	const RATE_FAIL_MAX = 30;

	/** Boot: register tools and the REST route. */
	public static function init() {
		wsp_mcp_register_native_tools();
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		// Discards any stray output another active plugin/theme printed during
		// this request (see includes/response-guard.php) the instant before WP
		// core echoes the real JSON-RPC body — a no-op on every REST response
		// that isn't ours, so this is safe to leave unconditional site-wide.
		add_filter( 'rest_pre_echo_response', array( __CLASS__, 'flush_output_guard' ) );
	}

	/** @see wsp_mcp_output_guard_flush() */
	public static function flush_output_guard( $result ) {
		wsp_mcp_output_guard_flush();
		return $result;
	}

	/**
	 * Register a tool.
	 *
	 * @param string $name MCP tool name (a-z0-9_).
	 * @param array  $spec {
	 *     @type string   $description Human/agent-facing description.
	 *     @type array    $inputSchema JSON Schema for arguments.
	 *     @type callable $callback    fn(array $args): array|WP_Error.
	 *     @type string   $capability  Required capability ('' = authenticated only).
	 *     @type string   $enable_key  Registry key for the admin on/off toggle.
	 *     @type callable $active_callback Optional fn(): bool — when set, the tool is
	 *                                 advertised/callable only while it returns true
	 *                                 (used by tools driven by a non-registry switch,
	 *                                 e.g. the Site Context feature).
	 * }
	 */
	public static function register_tool( $name, array $spec ) {
		$spec = wp_parse_args( $spec, array(
			'description' => '',
			'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
			'callback'    => null,
			'capability'  => '',
			'enable_key'  => '',
			'active_callback' => null,
		) );
		$spec['description'] = __( $spec['description'], 'wsp-mcp-ai-agents-connector' );
		$spec['inputSchema'] = self::localize_schema_descriptions( $spec['inputSchema'] );
		self::$tools[ $name ] = $spec;
	}

	/**
	 * Localize human-readable JSON Schema descriptions without changing API keys or enum values.
	 *
	 * @param mixed $schema Schema value.
	 * @return mixed
	 */
	private static function localize_schema_descriptions( $schema ) {
		if ( ! is_array( $schema ) ) {
			return $schema;
		}

		foreach ( $schema as $key => $value ) {
			if ( 'description' === $key && is_string( $value ) ) {
				$schema[ $key ] = __( $value, 'wsp-mcp-ai-agents-connector' );
			} elseif ( is_array( $value ) ) {
				$schema[ $key ] = self::localize_schema_descriptions( $value );
			}
		}

		return $schema;
	}

	/**
	 * Localize tool result messages while leaving returned site content untouched.
	 *
	 * @param array $result Tool result.
	 * @return array
	 */
	private static function localize_tool_result_messages( $result ) {
		foreach ( array( 'message', 'error', 'warning', 'notice', 'hint', 'reason' ) as $key ) {
			if ( isset( $result[ $key ] ) && is_string( $result[ $key ] ) ) {
				$result[ $key ] = self::localize_message( $result[ $key ] );
			}
		}
		if ( isset( $result['skipped'] ) && is_array( $result['skipped'] ) ) {
			foreach ( $result['skipped'] as $index => $item ) {
				if ( is_array( $item ) && isset( $item['reason'] ) && is_string( $item['reason'] ) ) {
					$result['skipped'][ $index ]['reason'] = self::localize_message( $item['reason'] );
				}
			}
		}
		return $result;
	}

	/**
	 * Localize fixed messages and known English prefixes before dynamic values.
	 *
	 * @param string $message Tool message.
	 * @return string
	 */
	private static function localize_message( $message ) {
		$translated = __( $message, 'wsp-mcp-ai-agents-connector' );
		if ( $translated !== $message ) {
			return $translated;
		}

		$dynamic_messages = array(
			'/^Block #([0-9]+) is not an object\.$/' => 'Block #%s is not an object.',
			'/^Block #([0-9]+) has an invalid blockName \(expected e\.g\. "core\/paragraph"\)\.$/' => 'Block #%s has an invalid blockName (expected e.g. "core/paragraph").',
			'/^Block type \'(.+)\' is not registered\. Use wsp_list_block_types to see available types\.$/' => 'Block type \'%s\' is not registered. Use wsp_list_block_types to see available types.',
			'/^innerContent of block #([0-9]+) may only hold strings and nulls\.$/' => 'innerContent of block #%s may only hold strings and nulls.',
			'/^innerContent of block #([0-9]+) needs exactly one null per inner block \(([0-9]+)\)\.$/' => 'innerContent of block #%s needs exactly one null per inner block (%s).',
			'/^Object (.+) was not found\.$/' => 'Object %s was not found.',
			'/^Object (.+) is a \'(.+)\', which this tool cannot modify\.$/' => 'Object %s is a \'%s\', which this tool cannot modify.',
			'/^Object (.+) is a \'(.+)\', which this tool cannot delete\.$/' => 'Object %s is a \'%s\', which this tool cannot delete.',
			'/^You do not have permission to set status \'(.+)\' on object (.+)\.$/' => 'You do not have permission to set status \'%s\' on object %s.',
			'/^No scheduled event for hook \'([^\']+)\'\.$/' => 'No scheduled event for hook \'%s\'.',
			'/^No scheduled event for hook \'([^\']+)\' with key \'([^\']+)\'\.$/' => 'No scheduled event for hook \'%s\' with key \'%s\'.',
			'/^Hook \'([^\']+)\' has ([0-9]+) scheduled instances; pass key \(from wsp_get_cron_event\) to pick one\. Keys: (.+)$/' => 'Hook \'%s\' has %s scheduled instances; pass key (from wsp_get_cron_event) to pick one. Keys: %s',
			'/^Invalid status\. Allowed values: (.+)\.$/' => 'Invalid status. Allowed values: %s.',
			'/^Invalid status\. Allowed values: (.+)$/' => 'Invalid status. Allowed values: %s',
			'/^Could not parse date \'(.+)\'\. Use ISO 8601, e\.g\. 2026-12-01T09:00:00 \(site timezone\) or 2026-12-01T09:00:00Z \(UTC\)\.$/' => 'Could not parse date \'%s\'. Use ISO 8601, e.g. 2026-12-01T09:00:00 (site timezone) or 2026-12-01T09:00:00Z (UTC).',
			'/^Status \'future\' needs a \'date\' in the future \(site timezone: (.+)\); otherwise WordPress publishes immediately\.$/' => 'Status \'future\' needs a \'date\' in the future (site timezone: %s); otherwise WordPress publishes immediately.',
			'/^Taxonomy "(.+)" does not exist\.$/' => 'Taxonomy "%s" does not exist.',
			'/^Post type "(.+)" is not searchable\.$/' => 'Post type "%s" is not searchable.',
			'/^Post type \'(.+)\' has no block content\.$/' => 'Post type \'%s\' has no block content.',
			'/^Post type "(.+)" cannot be audited\.$/' => 'Post type "%s" cannot be audited.',
			'/^You do not have permission to create terms in (.+)\.$/' => 'You do not have permission to create terms in %s.',
			'/^Parent term not found in (.+)\.$/' => 'Parent term not found in %s.',
			'/^A redirect from (.+) already exists \(id ([0-9]+)\)\. Delete it first to replace it\.$/' => 'A redirect from %s already exists (id %s). Delete it first to replace it.',
			'/^This redirect would loop back to (.+) \(directly or through other redirects\)\.$/' => 'This redirect would loop back to %s (directly or through other redirects).',
			'/^The redirect limit \(([0-9]+)\) is reached\. Delete unused redirects first\.$/' => 'The redirect limit (%s) is reached. Delete unused redirects first.',
			'/^Redirect (.+) was not found\.$/' => 'Redirect %s was not found.',
			'/^404 entry (.+) was not found\.$/' => '404 entry %s was not found.',
			'/^Revision (.+) was not found\.$/' => 'Revision %s was not found.',
			'/^WordPress could not restore revision (.+)\.$/' => 'WordPress could not restore revision %s.',
			'/^Redirects from (.+) are not allowed \(it would break admin login or the API\)\.$/' => 'Redirects from %s are not allowed (it would break admin login or the API).',
			'/^source is longer than ([0-9]+) characters\.$/' => 'source is longer than %s characters.',
			'/^destination points to another domain \((.+)\)\. Pass allow_external=true if that is intended\.$/' => 'destination points to another domain (%s). Pass allow_external=true if that is intended.',
			'/^content is too long\. The limit per document is ([0-9]+) characters\. Nothing was saved\.$/' => 'content is too long. The limit per document is %d characters. Nothing was saved.',
			'/^Invalid path "(.+)": use a path relative to the WordPress root, e\.g\. "wp-content\/themes\/twentytwentyfive\/style\.css"\.$/' => 'Invalid path "%s": use a path relative to the WordPress root, e.g. "wp-content/themes/twentytwentyfive/style.css".',
			'/^Invalid path "(.+)": no empty segments, no "\.\.", and no hidden \(dot\) files or folders\.$/' => 'Invalid path "%s": no empty segments, no "..", and no hidden (dot) files or folders.',
			'/^Invalid name "(.+)": use letters, digits, spaces and \. _ - \( \) @ \+ , ~ & = \[ \]\.$/' => 'Invalid name "%s": use letters, digits, spaces and . _ - ( ) @ + , ~ & = [ ].',
			'/^Move of (.+) to (.+) failed\.$/' => 'Move of %s to %s failed.',
			'/^Copy of (.+) to (.+) failed\.$/' => 'Copy of %s to %s failed.',
			'/^You do not have permission \((.+)\) to call this tool\.$/' => 'You do not have permission (%s) to call this tool.',
		);
		foreach ( $dynamic_messages as $pattern => $template ) {
			if ( preg_match( $pattern, $message, $matches ) ) {
				return vsprintf( __( $template, 'wsp-mcp-ai-agents-connector' ), array_slice( $matches, 1 ) );
			}
		}

		$prefixes = array(
			'Archive is too large to extract (limit ',
			'Blocks are nested more than ',
			'Could not create ',
			'Could not create the theme archive: ',
			'Could not back up the existing theme (',
			'Could not delete ',
			'Could not delete block ',
			'Could not move ',
			'Could not read ',
			'Could not resolve ',
			'Could not restore ',
			'Could not write ',
			'Content is larger than ',
			'Could not set brands: ',
			'Download failed: ',
			'Downloaded file is larger than ',
			'Executable files (',
			'File is larger than ',
			'File not found in theme: ',
			'File not found: ',
			'File would exceed ',
			'Folder is too large (limit ',
			'Folder not found: ',
			'Invalid name "',
			'Invalid path "',
			'More than ',
			'No trash item ',
			'No scheduled event for hook ',
			'Not found: ',
			'Object ',
			'Parent term not found in ',
			'Plugin not found: ',
			'Product ',
			'Post type "',
			'Redirect ',
			'Review status updated to: ',
			'Revision ',
			'Hook ',
			'Could not parse date ',
			'You cannot edit meta key ',
			'You cannot delete meta key ',
			'Could not update meta key ',
			'Nothing was deleted for meta key ',
			'Taxonomy "',
			'The archive contains a symbolic link (',
			'The archive contains an unsafe path (',
			'The folder contains a symbolic link (',
			'The redirect limit (',
			'The theme archive exceeds ',
			'The theme was installed but cannot be activated: ',
			'Theme not found: ',
			'These files already exist: ',
			'This redirect would loop back to ',
			'Too much to zip (limit ',
			'Trash item ',
			'Unknown theme location: ',
			'WordPress could not restore revision ',
			'Restore with wsp_fm_restore trash_id=',
			'You do not have permission to create terms in ',
			'You do not have permission to delete object ',
			'You do not have permission to edit object ',
			'You do not have permission to read object ',
			'You do not have permission to set status \'',
			'Zip file not found: ',
			'area must be one of: ',
			'innerContent of block #',
			'Entry ',
			'Block #',
			'404 entry ',
			'A redirect from ',
			'Invalid status. Allowed values: ',
			'Status ',
		);
		foreach ( $prefixes as $prefix ) {
			if ( 0 === strpos( $message, $prefix ) ) {
				$localized_prefix = __( $prefix, 'wsp-mcp-ai-agents-connector' );
				if ( $localized_prefix !== $prefix ) {
					$message = $localized_prefix . substr( $message, strlen( $prefix ) );
					break;
				}
			}
		}

		$fragments = array(
			' was not found.' => __( ' was not found.', 'wsp-mcp-ai-agents-connector' ),
			' not found.' => __( ' not found.', 'wsp-mcp-ai-agents-connector' ),
			' does not exist.' => __( ' does not exist.', 'wsp-mcp-ai-agents-connector' ),
			' already exists.' => __( ' already exists.', 'wsp-mcp-ai-agents-connector' ),
			' is a folder.' => __( ' is a folder.', 'wsp-mcp-ai-agents-connector' ),
			' levels deep.' => __( ' levels deep.', 'wsp-mcp-ai-agents-connector' ),
			' blocks.' => __( ' blocks.', 'wsp-mcp-ai-agents-connector' ),
			' is a folder — use wsp_fm_list.' => __( ' is a folder — use wsp_fm_list.', 'wsp-mcp-ai-agents-connector' ),
			' is an existing folder. Give the full destination path including the new name, e.g. ' => __( ' is an existing folder. Give the full destination path including the new name, e.g. ', 'wsp-mcp-ai-agents-connector' ),
			' is a file; "destination" must be a folder.' => __( ' is a file; "destination" must be a folder.', 'wsp-mcp-ai-agents-connector' ),
			' exists again; move or delete it first, then restore.' => __( ' exists again; move or delete it first, then restore.', 'wsp-mcp-ai-agents-connector' ),
			' is not registered. Use wsp_list_block_types to see available types.' => __( ' is not registered. Use wsp_list_block_types to see available types.', 'wsp-mcp-ai-agents-connector' ),
			' is not an object.' => __( ' is not an object.', 'wsp-mcp-ai-agents-connector' ),
			' has an invalid blockName (expected e.g. "core/paragraph").' => __( ' has an invalid blockName (expected e.g. "core/paragraph").', 'wsp-mcp-ai-agents-connector' ),
			' may only hold strings and nulls.' => __( ' may only hold strings and nulls.', 'wsp-mcp-ai-agents-connector' ),
			' needs exactly one null per inner block (' => __( ' needs exactly one null per inner block (', 'wsp-mcp-ai-agents-connector' ),
			' successfully.' => __( ' successfully.', 'wsp-mcp-ai-agents-connector' ),
			' was created but the brand could not be set: ' => __( ' was created but the brand could not be set: ', 'wsp-mcp-ai-agents-connector' ),
			' was installed but cannot be activated: ' => __( ' was installed but cannot be activated: ', 'wsp-mcp-ai-agents-connector' ),
			' was installed, but you do not have permission to activate themes (switch_themes).' => __( ' was installed, but you do not have permission to activate themes (switch_themes).', 'wsp-mcp-ai-agents-connector' ),
			' already exists. Pass overwrite=true to replace it (a backup is kept).' => __( ' already exists. Pass overwrite=true to replace it (a backup is kept).', 'wsp-mcp-ai-agents-connector' ),
			' already exists. Pass overwrite=true to replace it.' => __( ' already exists. Pass overwrite=true to replace it.', 'wsp-mcp-ai-agents-connector' ),
			' to the trash.' => __( ' to the trash.', 'wsp-mcp-ai-agents-connector' ),
			' from the archive after extracting ' => __( ' from the archive after extracting ', 'wsp-mcp-ai-agents-connector' ),
			' files.' => __( ' files.', 'wsp-mcp-ai-agents-connector' ),
			' (broken link?).' => __( ' (broken link?).', 'wsp-mcp-ai-agents-connector' ),
			' to append to it.' => __( ' to append to it.', 'wsp-mcp-ai-agents-connector' ),
			' — use wsp_fm_upload_from_url or mode=append in pieces.' => __( ' — use wsp_fm_upload_from_url or mode=append in pieces.', 'wsp-mcp-ai-agents-connector' ),
			') cannot be written anywhere under the uploads folder.' => __( ') cannot be written anywhere under the uploads folder.', 'wsp-mcp-ai-agents-connector' ),
			' cannot be written anywhere under the uploads folder.' => __( ' cannot be written anywhere under the uploads folder.', 'wsp-mcp-ai-agents-connector' ),
			' is a symbolic link; the File Manager tools do not modify links.' => __( ' is a symbolic link; the File Manager tools do not modify links.', 'wsp-mcp-ai-agents-connector' ),
			' is a symbolic link; the File Manager tools do not copy or move links.' => __( ' is a symbolic link; the File Manager tools do not copy or move links.', 'wsp-mcp-ai-agents-connector' ),
			' is a WordPress structural folder (or the active theme) and cannot be moved or renamed.' => __( ' is a WordPress structural folder (or the active theme) and cannot be moved or renamed.', 'wsp-mcp-ai-agents-connector' ),
			' is a WordPress structural folder (or the active theme) and cannot be deleted.' => __( ' is a WordPress structural folder (or the active theme) and cannot be deleted.', 'wsp-mcp-ai-agents-connector' ),
			' holds credentials or server configuration).' => __( ' holds credentials or server configuration).', 'wsp-mcp-ai-agents-connector' ),
			' points outside the WordPress install.' => __( ' points outside the WordPress install.', 'wsp-mcp-ai-agents-connector' ),
			' is a WordPress core file and cannot be changed through the File Manager tools.' => __( ' is a WordPress core file and cannot be changed through the File Manager tools.', 'wsp-mcp-ai-agents-connector' ),
			' is never accessible through the File Manager tools (it holds credentials or server configuration).' => __( ' is never accessible through the File Manager tools (it holds credentials or server configuration).', 'wsp-mcp-ai-agents-connector' ),
			' already exists (id ' => __( ' already exists (id ', 'wsp-mcp-ai-agents-connector' ),
			'). Delete it first to replace it.' => __( '). Delete it first to replace it.', 'wsp-mcp-ai-agents-connector' ),
			' (directly or through other redirects).' => __( ' (directly or through other redirects).', 'wsp-mcp-ai-agents-connector' ),
			') is reached. Delete unused redirects first.' => __( ') is reached. Delete unused redirects first.', 'wsp-mcp-ai-agents-connector' ),
			' is missing its content.' => __( ' is missing its content.', 'wsp-mcp-ai-agents-connector' ),
			' has an unreadable manifest.' => __( ' has an unreadable manifest.', 'wsp-mcp-ai-agents-connector' ),
			'. Call wsp_fm_restore without trash_id to list the trash.' => __( '. Call wsp_fm_restore without trash_id to list the trash.', 'wsp-mcp-ai-agents-connector' ),
			'. Use wsp_get_themes to list installed themes.' => __( '. Use wsp_get_themes to list installed themes.', 'wsp-mcp-ai-agents-connector' ),
			' was not found' => __( ' was not found', 'wsp-mcp-ai-agents-connector' ),
			' has ' => __( ' has ', 'wsp-mcp-ai-agents-connector' ),
			' scheduled instances; pass key (from wsp_get_cron_event) to pick one. Keys: ' => __( ' scheduled instances; pass key (from wsp_get_cron_event) to pick one. Keys: ', 'wsp-mcp-ai-agents-connector' ),
			' with key ' => __( ' with key ', 'wsp-mcp-ai-agents-connector' ),
			' is a ' => __( ' is a ', 'wsp-mcp-ai-agents-connector' ),
			', which this tool cannot modify.' => __( ', which this tool cannot modify.', 'wsp-mcp-ai-agents-connector' ),
			', which this tool cannot delete.' => __( ', which this tool cannot delete.', 'wsp-mcp-ai-agents-connector' ),
			' is not searchable.' => __( ' is not searchable.', 'wsp-mcp-ai-agents-connector' ),
			' has no block content.' => __( ' has no block content.', 'wsp-mcp-ai-agents-connector' ),
			' needs a ' => __( ' needs a ', 'wsp-mcp-ai-agents-connector' ),
			' in the future (site timezone: ' => __( ' in the future (site timezone: ', 'wsp-mcp-ai-agents-connector' ),
			'); otherwise WordPress publishes immediately.' => __( '); otherwise WordPress publishes immediately.', 'wsp-mcp-ai-agents-connector' ),
			'. Use ISO 8601, e.g. 2026-12-01T09:00:00 (site timezone) or 2026-12-01T09:00:00Z (UTC).' => __( '. Use ISO 8601, e.g. 2026-12-01T09:00:00 (site timezone) or 2026-12-01T09:00:00Z (UTC).', 'wsp-mcp-ai-agents-connector' ),
			' is protected meta and cannot be read.' => __( ' is protected meta and cannot be read.', 'wsp-mcp-ai-agents-connector' ),
			'. Protected keys (leading underscore) are not editable.' => __( '. Protected keys (leading underscore) are not editable.', 'wsp-mcp-ai-agents-connector' ),
			'. Protected keys (leading underscore) are not deletable.' => __( '. Protected keys (leading underscore) are not deletable.', 'wsp-mcp-ai-agents-connector' ),
			' does not exist on object ' => __( ' does not exist on object ', 'wsp-mcp-ai-agents-connector' ),
			' (no row matched the given value).' => __( ' (no row matched the given value).', 'wsp-mcp-ai-agents-connector' ),
			' Use wsp_get_cron_event to see available instances.' => __( ' Use wsp_get_cron_event to see available instances.', 'wsp-mcp-ai-agents-connector' ),
			' is empty after sanitization.' => __( ' is empty after sanitization.', 'wsp-mcp-ai-agents-connector' ),
			'; copy or move it on the server instead.' => __( '; copy or move it on the server instead.', 'wsp-mcp-ai-agents-connector' ),
			'. Nothing was extracted.' => __( '. Nothing was extracted.', 'wsp-mcp-ai-agents-connector' ),
			'. Pass overwrite=true to replace them (backups are kept). Nothing was extracted.' => __( '. Pass overwrite=true to replace them (backups are kept). Nothing was extracted.', 'wsp-mcp-ai-agents-connector' ),
			'. Delete unused redirects first.' => __( '. Delete unused redirects first.', 'wsp-mcp-ai-agents-connector' ),
		);
		$message = strtr( $message, $fragments );
		$separator = strpos( $message, ': ' );
		if ( false !== $separator && $separator < 200 ) {
			$prefix          = substr( $message, 0, $separator + 2 );
			$detail           = substr( $message, $separator + 2 );
			$localized_detail = self::localize_message( $detail );
			if ( $localized_detail !== $detail ) {
				$message = $prefix . $localized_detail;
			}
		}

		return $message;
	}

	/** Register the MCP REST endpoint. Auth is enforced inside the handler. */
	public static function register_routes() {
		register_rest_route( 'wsp-mcp/v1', '/mcp', array(
			'methods'             => array( 'GET', 'POST', 'DELETE', 'OPTIONS' ),
			'callback'            => array( __CLASS__, 'handle' ),
			'permission_callback' => '__return_true', // Auth handled in WSP_MCP_Auth.
		) );
	}

	/** Tools enabled by the admin toggles, keyed by name. */
	private static function enabled_tools() {
		$enabled = array();
		foreach ( self::$tools as $name => $spec ) {
			if ( is_callable( $spec['active_callback'] ) ) {
				if ( call_user_func( $spec['active_callback'] ) ) {
					$enabled[ $name ] = $spec;
				}
				continue;
			}
			if ( '' === $spec['enable_key'] || wsp_mcp_is_enabled( $spec['enable_key'] ) ) {
				$enabled[ $name ] = $spec;
			}
		}
		return $enabled;
	}

	/** Main dispatch by HTTP method. */
	public static function handle( WP_REST_Request $request ) {
		$method = $request->get_method();

		if ( 'OPTIONS' === $method ) {
			return self::cors_preflight();
		}

		$origin = self::validate_origin( $request );
		if ( true !== $origin ) {
			WSP_MCP_Audit_Log::log_rejection( 'origin_blocked', 'Origin rejected on ' . $method . ' /mcp.' );
			return $origin;
		}

		if ( 'GET' === $method ) {
			// SSE not hosted here; tell clients to use POST (spec-compliant 405).
			$resp = self::rpc_error( null, -32600, 'Use HTTP POST for MCP communication.', 405 );
			$resp->header( 'Allow', 'POST, DELETE, OPTIONS' );
			return $resp;
		}

		if ( 'DELETE' === $method ) {
			return self::handle_delete( $request );
		}

		return self::handle_post( $request );
	}

	/** Handle a JSON-RPC POST. */
	private static function handle_post( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! isset( $body['jsonrpc'] ) || '2.0' !== $body['jsonrpc'] ) {
			return self::rpc_error( null, -32600, 'Invalid JSON-RPC request.', 400 );
		}

		$rpc_method = isset( $body['method'] ) ? $body['method'] : '';
		$params     = isset( $body['params'] ) && is_array( $body['params'] ) ? $body['params'] : array();
		$id         = isset( $body['id'] ) ? $body['id'] : null;

		// Authenticate every request.
		$auth = self::authenticate_and_limit( $request );
		if ( true !== $auth ) {
			return $auth;
		}

		// Notifications (no id) need no response.
		if ( in_array( $rpc_method, array( 'notifications/initialized', 'initialized' ), true ) ) {
			return new WP_REST_Response( null, 202 );
		}

		if ( 'initialize' === $rpc_method ) {
			return self::do_initialize( $request, $params, $id );
		}

		// All other methods require a valid, credential-bound session.
		$session_check = self::validate_session( $request, $id );
		if ( true !== $session_check ) {
			return $session_check;
		}

		switch ( $rpc_method ) {
			case 'tools/list':
				return self::do_tools_list( $id );
			case 'tools/call':
				return self::do_tools_call( $id, $params );
			case 'ping':
				return self::rpc_result( $id, new stdClass() );
			case 'resources/list':
				return self::rpc_result( $id, array( 'resources' => wsp_mcp_context_resources() ) );
			case 'resources/read':
				$content = wsp_mcp_context_read_resource( isset( $params['uri'] ) && is_string( $params['uri'] ) ? $params['uri'] : '' );
				if ( null === $content ) {
					return self::rpc_error( $id, -32002, __( 'Resource not found.', 'wsp-mcp-ai-agents-connector' ), 200 );
				}
				return self::rpc_result( $id, array( 'contents' => array( $content ) ) );
			case 'prompts/list':
				return self::rpc_result( $id, array( 'prompts' => array() ) );
			default:
				return self::rpc_error( $id, -32601, sprintf( __( 'Method not found: %s', 'wsp-mcp-ai-agents-connector' ), $rpc_method ), 200 );
		}
	}

	/** initialize: negotiate protocol, open a session. */
	private static function do_initialize( WP_REST_Request $request, $params, $id ) {
		$requested = isset( $params['protocolVersion'] ) ? $params['protocolVersion'] : '';
		$protocol  = in_array( $requested, self::SUPPORTED_PROTOCOLS, true ) ? $requested : self::DEFAULT_PROTOCOL;

		$session_id  = bin2hex( random_bytes( 16 ) );
		$fingerprint = WSP_MCP_Auth::fingerprint( $request );
		WSP_MCP_Session_Store::create_session( $session_id, $fingerprint );

		$result = array(
			'protocolVersion' => $protocol,
			'serverInfo'      => array(
				'name'    => 'WebSensePro MCP',
				'version' => defined( 'WSP_MCP_VERSION' ) ? WSP_MCP_VERSION : '2.0.0',
			),
			'capabilities'    => array(
				'tools' => new stdClass(),
			),
		);

		// Site Context (MCP > Context): hand the agent the admin's AGENTS.md /
		// CHANGELOG.md up front. Absent entirely unless the admin enabled it.
		$instructions = wsp_mcp_context_instructions();
		if ( '' !== $instructions ) {
			$result['instructions']             = $instructions;
			$result['capabilities']['resources'] = new stdClass();
		}

		$response = self::rpc_result( $id, $result );
		$response->header( 'Mcp-Session-Id', $session_id );
		return $response;
	}

	/** tools/list: advertise enabled tools. */
	private static function do_tools_list( $id ) {
		$tools = array();
		foreach ( self::enabled_tools() as $name => $spec ) {
			$tools[] = array(
				'name'        => $name,
				'description' => $spec['description'],
				'inputSchema' => $spec['inputSchema'],
			);
		}
		return self::rpc_result( $id, array( 'tools' => $tools ) );
	}

	/** tools/call: capability-gate then invoke the wrapped callback. */
	private static function do_tools_call( $id, $params ) {
		$name  = isset( $params['name'] ) ? $params['name'] : '';
		$args  = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
		$start = microtime( true );

		$enabled = self::enabled_tools();
		if ( ! isset( $enabled[ $name ] ) ) {
			WSP_MCP_Audit_Log::log( $name, WSP_MCP_Audit_Log::STATUS_ERROR, __( 'Unknown or disabled tool.', 'wsp-mcp-ai-agents-connector' ), self::elapsed_ms( $start ), '' );
			return self::rpc_error( $id, -32602, sprintf( __( 'Unknown or disabled tool: %s', 'wsp-mcp-ai-agents-connector' ), $name ), 200 );
		}
		$spec     = $enabled[ $name ];
		$category = self::tool_category( $spec );

		$cap = WSP_MCP_Auth::require_cap( $spec['capability'] );
		if ( is_wp_error( $cap ) ) {
			$cap_message = self::localize_message( $cap->get_error_message() );
			WSP_MCP_Audit_Log::log( $name, WSP_MCP_Audit_Log::STATUS_DENIED, $cap_message, self::elapsed_ms( $start ), $category );
			return self::tool_text( $id, __( 'Error:', 'wsp-mcp-ai-agents-connector' ) . ' ' . $cap_message, true );
		}

		if ( ! is_callable( $spec['callback'] ) ) {
			WSP_MCP_Audit_Log::log( $name, WSP_MCP_Audit_Log::STATUS_ERROR, __( 'Tool has no handler.', 'wsp-mcp-ai-agents-connector' ), self::elapsed_ms( $start ), $category );
			return self::tool_text( $id, __( 'Error: tool has no handler.', 'wsp-mcp-ai-agents-connector' ), true );
		}

		self::arm_fatal_guard( $id, $name, $category, $start );
		try {
			$result = call_user_func( $spec['callback'], $args );
		} catch ( \Throwable $e ) {
			$error_message = __( 'An internal error occurred while running this tool. Check the server error log for details.', 'wsp-mcp-ai-agents-connector' );
			error_log( sprintf( 'WSP MCP tool exception in %s: %s', $name, $e->getMessage() ) );
			WSP_MCP_Audit_Log::log( $name, WSP_MCP_Audit_Log::STATUS_ERROR, $error_message, self::elapsed_ms( $start ), $category );
			return self::tool_text( $id, $error_message, true );
		}

		self::$fatal_armed = false;

		if ( is_wp_error( $result ) ) {
			// Object-level guards (guard.php, acf.php, yoast.php, rankmath.php, …)
			// return WP_Error( 'forbidden', … ) when the caller lacks permission
			// on the specific object — log those as authorization denials, not
			// generic errors, so they surface correctly for security auditing.
			$status = ( 'forbidden' === $result->get_error_code() ) ? WSP_MCP_Audit_Log::STATUS_DENIED : WSP_MCP_Audit_Log::STATUS_ERROR;
			$error_message = self::localize_message( $result->get_error_message() );
			WSP_MCP_Audit_Log::log( $name, $status, $error_message, self::elapsed_ms( $start ), $category );
			return self::tool_text( $id, __( 'Error:', 'wsp-mcp-ai-agents-connector' ) . ' ' . $error_message, true );
		}

		if ( is_array( $result ) ) {
			$result = self::localize_tool_result_messages( $result );
		}

		WSP_MCP_Audit_Log::log( $name, WSP_MCP_Audit_Log::STATUS_SUCCESS, '', self::elapsed_ms( $start ), $category );
		wsp_mcp_review_record_success();
		return self::tool_text( $id, wp_json_encode( $result, JSON_PRETTY_PRINT ), false );
	}

	/** True while a tool callback is running (see arm_fatal_guard()). */
	private static $fatal_armed = false;

	/**
	 * A tool (e.g. a theme upload that leaves broken PHP behind) can hit a true
	 * PHP fatal, which try/catch cannot intercept and which would surface as a
	 * bare 500/502. On shutdown after such a fatal, log it and answer with a
	 * proper JSON-RPC tool error so the client stays connected.
	 */
	private static function arm_fatal_guard( $id, $name, $category, $start ) {
		self::$fatal_armed = true;
		register_shutdown_function( function () use ( $id, $name, $category, $start ) {
			if ( ! self::$fatal_armed ) {
				return;
			}
			$err = error_get_last();
			if ( ! $err || ! in_array( $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
				return;
			}
			error_log( sprintf( 'WSP MCP fatal tool error in %s: %s', $name, $err['message'] ) );
			WSP_MCP_Audit_Log::log( $name, WSP_MCP_Audit_Log::STATUS_ERROR, __( 'An internal error occurred while running this tool. Check the server error log for details.', 'wsp-mcp-ai-agents-connector' ), self::elapsed_ms( $start ), $category );
			while ( ob_get_level() > 0 ) {
				ob_end_clean();
			}
			if ( ! headers_sent() ) {
				status_header( 200 );
				header( 'Content-Type: application/json; charset=utf-8' );
			}
			echo wp_json_encode( array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'content' => array( array( 'type' => 'text', 'text' => __( 'An internal error occurred while running this tool. Check the server error log for details.', 'wsp-mcp-ai-agents-connector' ) ) ),
					'isError' => true,
				),
			) );
		} );
	}

	/** Milliseconds elapsed since $start (a microtime(true) value), rounded to the nearest int. */
	private static function elapsed_ms( $start ) {
		return (int) round( ( microtime( true ) - $start ) * 1000 );
	}

	/**
	 * Map a registered tool spec to its ability-registry group (e.g. "Elementor",
	 * "WooCommerce", "Posts") for the Analytics usage breakdown. Falls back to ''
	 * (displayed as "Uncategorized") when the registry is unavailable or the tool
	 * has no matching entry.
	 */
	private static function tool_category( array $spec ) {
		$enable_key = isset( $spec['enable_key'] ) ? $spec['enable_key'] : '';
		if ( '' === $enable_key || ! function_exists( 'wsp_mcp_ability_registry' ) ) {
			return '';
		}
		static $registry = null;
		if ( null === $registry ) {
			$registry = wsp_mcp_ability_registry();
		}
		return isset( $registry[ $enable_key ]['group'] ) ? $registry[ $enable_key ]['group'] : '';
	}

	/** DELETE: terminate a session. */
	private static function handle_delete( WP_REST_Request $request ) {
		$auth = self::authenticate_and_limit( $request );
		if ( true !== $auth ) {
			return $auth;
		}
		$session_id = $request->get_header( 'mcp-session-id' );
		if ( is_string( $session_id ) && '' !== $session_id ) {
			WSP_MCP_Session_Store::delete_session( $session_id );
		}
		return self::with_headers( new WP_REST_Response( null, 200 ) );
	}

	/**
	 * Validate the Mcp-Session-Id header against the store and its fingerprint.
	 *
	 * @return true|WP_REST_Response
	 */
	private static function validate_session( WP_REST_Request $request, $id ) {
		$session_id = $request->get_header( 'mcp-session-id' );
		if ( ! is_string( $session_id ) || '' === $session_id ) {
			return self::rpc_error( $id, -32600, 'Mcp-Session-Id header required. Call initialize first.', 400 );
		}
		$prefix = substr( $session_id, 0, 8 );
		if ( ! WSP_MCP_Session_Store::touch_session( $session_id ) ) {
			WSP_MCP_Audit_Log::log_rejection( 'session_expired', 'Unknown or expired session ' . $prefix . '… (404, client should re-initialize).' );
			return self::rpc_error( $id, -32600, 'Session not found or expired. Re-initialize.', 404 );
		}
		$stored = WSP_MCP_Session_Store::get_fingerprint( $session_id );
		if ( '' !== $stored && ! hash_equals( $stored, WSP_MCP_Auth::fingerprint( $request ) ) ) {
			// 404, not 403: per the MCP spec a 404 tells the client the session is
			// gone and to send a fresh initialize. Clients do not recover from 403.
			WSP_MCP_Audit_Log::log_rejection( 'session_mismatch', 'Session ' . $prefix . '… belongs to a different user (404, client should re-initialize).' );
			return self::rpc_error( $id, -32600, 'Session not found or expired. Re-initialize.', 404 );
		}
		return true;
	}

	/**
	 * Authenticate, then apply the per-user rate limit. Failed authentication is
	 * throttled per IP (brute-force guard) and audit-logged by WSP_MCP_Auth.
	 *
	 * @return true|WP_REST_Response
	 */
	private static function authenticate_and_limit( WP_REST_Request $request ) {
		$auth = WSP_MCP_Auth::authenticate( $request );
		if ( true !== $auth ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
			if ( true !== self::bump_rate( 'wsp_mcp_rate_fail_' . md5( $ip ), self::RATE_FAIL_MAX ) ) {
				WSP_MCP_Audit_Log::log_rejection( 'rate_limited', 'Too many failed authentication attempts from one IP (429).' );
				return self::rpc_error( null, -32600, 'Rate limit exceeded.', 429 );
			}
			return $auth;
		}
		$user_id = get_current_user_id();
		if ( true !== self::bump_rate( 'wsp_mcp_rate_u_' . $user_id, self::RATE_MAX ) ) {
			WSP_MCP_Audit_Log::log_rejection( 'rate_limited', 'User ' . $user_id . ' exceeded ' . self::RATE_MAX . ' requests/' . self::RATE_WINDOW . 's (429).' );
			return self::rpc_error( null, -32600, 'Rate limit exceeded.', 429 );
		}
		return true;
	}

	/* ---------- Origin / rate limiting ---------- */

	private static function validate_origin( WP_REST_Request $request ) {
		$origin = $request->get_header( 'origin' );
		if ( empty( $origin ) ) {
			return true; // Non-browser MCP client.
		}
		$host = wp_parse_url( $origin, PHP_URL_HOST );
		if ( ! $host ) {
			return self::rpc_error( null, -32600, 'Invalid Origin header.', 400 );
		}
		$allowed = apply_filters( 'wsp_mcp_allowed_origins', array(
			wp_parse_url( home_url(), PHP_URL_HOST ),
			'localhost', '127.0.0.1', '::1',
			'claude.ai', 'www.claude.ai', 'chatgpt.com', 'chat.openai.com',
		) );
		if ( ! in_array( $host, $allowed, true ) ) {
			return self::rpc_error( null, -32600, 'Origin not allowed.', 403 );
		}
		return true;
	}

	/** Count one hit against a transient bucket. @return true|false false when over $max. */
	private static function bump_rate( $key, $max ) {
		$data = get_transient( $key );
		if ( false === $data || ! is_array( $data ) ) {
			set_transient( $key, array( 'count' => 1, 'start' => time() ), self::RATE_WINDOW );
			return true;
		}
		$data['count']++;
		// Keep the original window: remaining TTL, not a fresh one.
		$left = max( 1, self::RATE_WINDOW - ( time() - (int) $data['start'] ) );
		set_transient( $key, $data, $left );
		return $data['count'] <= $max;
	}

	/* ---------- Response helpers ---------- */

	private static function cors_preflight() {
		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS' );
		$response->header( 'Access-Control-Allow-Headers', 'Content-Type, Accept, Authorization, Mcp-Session-Id, X-WSP-MCP-API-Key' );
		$response->header( 'Access-Control-Max-Age', '86400' );
		return $response;
	}

	private static function with_headers( WP_REST_Response $response ) {
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Access-Control-Expose-Headers', 'Mcp-Session-Id' );
		return $response;
	}

	private static function rpc_result( $id, $result ) {
		return self::with_headers( new WP_REST_Response( array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		), 200 ) );
	}

	private static function rpc_error( $id, $code, $message, $status = 200 ) {
		$message = self::localize_message( $message );
		return self::with_headers( new WP_REST_Response( array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array( 'code' => $code, 'message' => $message ),
		), $status ) );
	}

	/** Wrap a tool result as an MCP content block. */
	private static function tool_text( $id, $text, $is_error ) {
		$result = array(
			'content' => array( array( 'type' => 'text', 'text' => (string) $text ) ),
		);
		if ( $is_error ) {
			$result['isError'] = true;
		}
		return self::rpc_result( $id, $result );
	}
}
