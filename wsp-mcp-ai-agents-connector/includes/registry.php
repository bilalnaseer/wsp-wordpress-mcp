<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Helper to check if Advanced Custom Fields is active.
 * Defined here defensively in case registry.php loads before acf.php.
 */
if ( ! function_exists( 'wsp_acf_is_active' ) ) {
    function wsp_acf_is_active() {
        return class_exists( 'ACF' ) || function_exists( 'get_field' );
    }
}


/**
 * Helper to check if Ultimate Addons for Elementor is active.
 * Defined here defensively in case registry.php loads before uae.php.
 */
if ( ! function_exists( 'wsp_uae_is_active' ) ) {
    function wsp_uae_is_active() {
        return defined( 'UAEL_FILE' )
            || defined( 'UAEL_VER' )
            || defined( 'UAE_VER' )
            || class_exists( '\Elementor\Plugin' )
            || class_exists( 'UAEL_Loader' );
    }
}

if ( ! function_exists( 'wsp_gravity_is_active' ) ) {
    function wsp_gravity_is_active() {
        return class_exists( 'GFAPI' ) || class_exists( 'GFCommon' );
    }
}

if ( ! function_exists( 'wsp_cf7_is_active' ) ) {
    function wsp_cf7_is_active() {
        return class_exists( 'WPCF7_ContactForm' );
    }
}

if ( ! function_exists( 'wsp_wpforms_is_active' ) ) {
    function wsp_wpforms_is_active() {
        return function_exists( 'wpforms' ) || class_exists( 'WPForms' );
    }
}

/**
 * Display label for a tool group. Group names stay English internally (array keys, audit log);
 * translate them only when shown.
 */
function wsp_mcp_group_label( $group ) {
    $labels = array(
        'Posts' => __( 'Posts', 'wsp-mcp-ai-agents-connector' ),
        'Pages' => __( 'Pages', 'wsp-mcp-ai-agents-connector' ),
        'Taxonomy' => __( 'Taxonomy', 'wsp-mcp-ai-agents-connector' ),
        'Comments' => __( 'Comments', 'wsp-mcp-ai-agents-connector' ),
        'Media' => __( 'Media', 'wsp-mcp-ai-agents-connector' ),
        'Users' => __( 'Users', 'wsp-mcp-ai-agents-connector' ),
        'Search' => __( 'Search', 'wsp-mcp-ai-agents-connector' ),
        'Site' => __( 'Site', 'wsp-mcp-ai-agents-connector' ),
        'Themes' => __( 'Themes', 'wsp-mcp-ai-agents-connector' ),
        'Custom Post Types' => __( 'Custom Post Types', 'wsp-mcp-ai-agents-connector' ),
        'Menus' => __( 'Menus', 'wsp-mcp-ai-agents-connector' ),
        'Site Editor' => __( 'Site Editor', 'wsp-mcp-ai-agents-connector' ),
        'Widgets' => __( 'Widgets', 'wsp-mcp-ai-agents-connector' ),
        'Revisions' => __( 'Revisions', 'wsp-mcp-ai-agents-connector' ),
        'Post Meta' => __( 'Post Meta', 'wsp-mcp-ai-agents-connector' ),
        'Blocks' => __( 'Blocks', 'wsp-mcp-ai-agents-connector' ),
        'Redirects & 404' => __( 'Redirects & 404', 'wsp-mcp-ai-agents-connector' ),
        'Site Health & Cron' => __( 'Site Health & Cron', 'wsp-mcp-ai-agents-connector' ),
        'Yoast SEO' => __( 'Yoast SEO', 'wsp-mcp-ai-agents-connector' ),
        'Rank Math SEO' => __( 'Rank Math SEO', 'wsp-mcp-ai-agents-connector' ),
        'File Manager' => __( 'File Manager', 'wsp-mcp-ai-agents-connector' ),
        'WooCommerce' => __( 'WooCommerce', 'wsp-mcp-ai-agents-connector' ),
        'Elementor' => __( 'Elementor', 'wsp-mcp-ai-agents-connector' ),
        'Advanced Custom Fields' => __( 'Advanced Custom Fields', 'wsp-mcp-ai-agents-connector' ),
        'Gravity Forms' => __( 'Gravity Forms', 'wsp-mcp-ai-agents-connector' ),
        'Ultimate Addons Elementor' => __( 'Ultimate Addons Elementor', 'wsp-mcp-ai-agents-connector' ),
        'Contact Form 7' => __( 'Contact Form 7', 'wsp-mcp-ai-agents-connector' ),
        'WPForms' => __( 'WPForms', 'wsp-mcp-ai-agents-connector' ),
        'Protocol' => __( 'Protocol', 'wsp-mcp-ai-agents-connector' ),
    );
    return isset( $labels[ $group ] ) ? $labels[ $group ] : $group;
}

function wsp_mcp_ability_registry() {
    $abilities = array(
        // POSTS
        'wsp/get-posts'    => array( 'label' => __( 'Read Posts', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'List published blog posts (title, URL, date, excerpt, categories, tags).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Posts',    'access' => 'read',  'default' => true  ),
        'wsp/get-post'     => array( 'label' => __( 'Read Post', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Get a single post by ID with full content, any status (draft/publish/etc).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Posts',    'access' => 'read',  'default' => false ),
        'wsp/create-post'  => array( 'label' => __( 'Create Post', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Create a new blog post (title, content, status, categories, tags, slug).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Posts',    'access' => 'write', 'default' => false ),
        'wsp/update-post'  => array( 'label' => __( 'Update Post', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Update an existing post by ID.', 'wsp-mcp-ai-agents-connector' ),                                            'group' => 'Posts',    'access' => 'write', 'default' => false ),
        'wsp/delete-post'  => array( 'label' => __( 'Delete Post', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Move a post to trash by ID.', 'wsp-mcp-ai-agents-connector' ),                                               'group' => 'Posts',    'access' => 'write', 'default' => false ),
        // PAGES
        'wsp/get-pages'    => array( 'label' => __( 'Read Pages', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'List published pages (title, URL, parent, status).', 'wsp-mcp-ai-agents-connector' ),                        'group' => 'Pages',    'access' => 'read',  'default' => true  ),
        'wsp/create-page'  => array( 'label' => __( 'Create Page', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Create a new WordPress page (title, content, status, parent, slug).', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Pages',    'access' => 'write', 'default' => false ),
        'wsp/update-page'  => array( 'label' => __( 'Update Page', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Update an existing page by ID.', 'wsp-mcp-ai-agents-connector' ),                                            'group' => 'Pages',    'access' => 'write', 'default' => false ),
        'wsp/delete-page'  => array( 'label' => __( 'Delete Page', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Move a page to trash by ID.', 'wsp-mcp-ai-agents-connector' ),                                               'group' => 'Pages',    'access' => 'write', 'default' => false ),
        // TAXONOMY
        'wsp/get-categories'  => array( 'label' => __( 'Read Categories', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'List all post categories with IDs, slugs, and post counts.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Taxonomy', 'access' => 'read',  'default' => true  ),
        'wsp/create-category' => array( 'label' => __( 'Create Category', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Create a new post category.', 'wsp-mcp-ai-agents-connector' ),                                'group' => 'Taxonomy', 'access' => 'write', 'default' => false ),
        'wsp/get-tags'        => array( 'label' => __( 'Read Tags', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'List all post tags with IDs, slugs, and post counts.', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Taxonomy', 'access' => 'read',  'default' => true  ),
        'wsp/create-tag'      => array( 'label' => __( 'Create Tag', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Create a new post tag.', 'wsp-mcp-ai-agents-connector' ),                                     'group' => 'Taxonomy', 'access' => 'write', 'default' => false ),
        // COMMENTS
        'wsp/get-comments'    => array( 'label' => __( 'Read Comments', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'List comments with author, status, and content snippet.', 'wsp-mcp-ai-agents-connector' ),    'group' => 'Comments', 'access' => 'read',  'default' => false ),
        'wsp/approve-comment' => array( 'label' => __( 'Approve Comment', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Approve a pending comment by ID.', 'wsp-mcp-ai-agents-connector' ),                           'group' => 'Comments', 'access' => 'write', 'default' => false ),
        'wsp/delete-comment'  => array( 'label' => __( 'Delete Comment', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Move a comment to trash by ID.', 'wsp-mcp-ai-agents-connector' ),                             'group' => 'Comments', 'access' => 'write', 'default' => false ),
        // MEDIA
        'wsp/list-media'            => array( 'label' => __( 'List Media', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Browse and search the media library by type, keyword, or date.', 'wsp-mcp-ai-agents-connector' ),          'group' => 'Media', 'access' => 'read',  'default' => false ),
        'wsp/get-media'             => array( 'label' => __( 'Get Media', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Retrieve the full metadata of a specific media file by ID.', 'wsp-mcp-ai-agents-connector' ),               'group' => 'Media', 'access' => 'read',  'default' => false ),
        'wsp/count-media'           => array( 'label' => __( 'Count Media', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Get media library counts grouped by MIME type, plus a total.', 'wsp-mcp-ai-agents-connector' ),             'group' => 'Media', 'access' => 'read',  'default' => false ),
        'wsp/update-media'          => array( 'label' => __( 'Update Media', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Update the title, alt text, caption, or description of a media file by ID.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Media', 'access' => 'write', 'default' => false ),
        'wsp/delete-media'          => array( 'label' => __( 'Delete Media', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Permanently delete a media file from the media library by ID.', 'wsp-mcp-ai-agents-connector' ),            'group' => 'Media', 'access' => 'write', 'default' => false ),
        'wsp/upload-media'          => array( 'label' => __( 'Upload Media', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Upload an image into the media library from base64 file content (attach a file directly in chat) or a URL.', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Media', 'access' => 'write', 'default' => false ),
        'wsp/upload-media-from-url' => array( 'label' => __( 'Upload Media From URL', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Pull an image from any web link straight into your media library.', 'wsp-mcp-ai-agents-connector' ),         'group' => 'Media', 'access' => 'write', 'default' => false ),
        'wsp/set-featured-image'    => array( 'label' => __( 'Set Featured Image', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Set an image as the featured image (thumbnail) for a post or page.', 'wsp-mcp-ai-agents-connector' ),        'group' => 'Media', 'access' => 'write', 'default' => false ),
        // USERS
        'wsp/get-users'       => array( 'label' => __( 'Read Users', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'List users with display name, email, and role.', 'wsp-mcp-ai-agents-connector' ),             'group' => 'Users',    'access' => 'read',  'default' => false ),
        'wsp/create-user'     => array( 'label' => __( 'Create User', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Create a new WordPress user account.', 'wsp-mcp-ai-agents-connector' ),                       'group' => 'Users',    'access' => 'write', 'default' => false ),
        'wsp/update-user'     => array( 'label' => __( 'Update User', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Update a user\'s email, display name, role, or password.', 'wsp-mcp-ai-agents-connector' ),    'group' => 'Users',    'access' => 'write', 'default' => false ),
        // SEARCH
        'wsp/search'          => array( 'label' => __( 'Search Content', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Search published content by keyword, with pagination.', 'wsp-mcp-ai-agents-connector' ),                         'group' => 'Search',   'access' => 'read',  'default' => true  ),
        // SITE
        'wsp/get-site-info'   => array( 'label' => __( 'Read Site Info', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Return site name, URL, tagline, WP version, and language.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Site',     'access' => 'read',  'default' => true  ),
        'wsp/get-plugins'     => array( 'label' => __( 'Read Plugins', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'List all active plugins with name, version, and author.', 'wsp-mcp-ai-agents-connector' ),    'group' => 'Site',     'access' => 'read',  'default' => false ),
        'wsp/update-site-info'           => array( 'label' => __( 'Update Site Info', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Update the site title, tagline, and/or admin email.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Site', 'access' => 'write', 'default' => false ),
        'wsp/update-permalink-structure' => array( 'label' => __( 'Update Permalink Structure', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Change the site permalink structure.', 'wsp-mcp-ai-agents-connector' ),                'group' => 'Site', 'access' => 'write', 'default' => false ),
        'wsp/update-site-context'        => array( 'label' => __( 'Update Site Context', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Write the AGENTS.md / CHANGELOG.md shown on MCP > Context (replace, append or prepend; large files in chunks). Administrators only.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Site', 'access' => 'write', 'default' => false ),
        'wsp/activate-plugin'            => array( 'label' => __( 'Activate Plugin', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Activate an installed plugin by file path.', 'wsp-mcp-ai-agents-connector' ),          'group' => 'Site', 'access' => 'write', 'default' => false ),
        'wsp/deactivate-plugin'          => array( 'label' => __( 'Deactivate Plugin', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Deactivate an active plugin by file path.', 'wsp-mcp-ai-agents-connector' ),           'group' => 'Site', 'access' => 'write', 'default' => false ),
        'wsp/get-themes'   => array( 'label' => __( 'Read Themes', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List installed themes and which one is active.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Themes', 'access' => 'read',  'default' => false ),
        'wsp/switch-theme' => array( 'label' => __( 'Switch Theme', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Activate a different installed theme.', 'wsp-mcp-ai-agents-connector' ),          'group' => 'Themes', 'access' => 'write', 'default' => false ),
        'wsp/upload-theme'      => array( 'label' => __( 'Upload / Install Theme', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Install a theme the AI generated (or a theme .zip) and optionally activate it. Installs PHP code — administrators only.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Themes', 'access' => 'write', 'default' => false ),
        'wsp/get-theme-file'    => array( 'label' => __( 'Read Theme File', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'List a theme\'s files or read a single theme file.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Themes', 'access' => 'read',  'default' => false ),
        'wsp/update-theme-file' => array( 'label' => __( 'Update Theme File', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Create or overwrite one theme file (syntax-checked, previous version backed up). Writes PHP code — administrators only.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Themes', 'access' => 'write', 'default' => false ),
        'wsp/upload-theme-chunk'=> array( 'label' => __( 'Upload Theme (chunked)', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Send a large theme .zip in several base64 pieces, then install it. Installs PHP code — administrators only.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Themes', 'access' => 'write', 'default' => false ),
        'wsp/get-mcp-diagnostics'=> array( 'label' => __( 'MCP Diagnostics', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Active sessions and recent rejected requests (auth, session, rate limit).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Site', 'access' => 'read', 'default' => false ),
        // CUSTOM POST TYPES
        'wsp/get-post-types' => array( 'label' => __( 'Read Post Types', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List registered custom post types (excludes built-in Posts/Pages).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Custom Post Types', 'access' => 'read',  'default' => false ),
        'wsp/get-cpt-items'  => array( 'label' => __( 'Read CPT Items', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'List items of a given custom post type.', 'wsp-mcp-ai-agents-connector' ),                            'group' => 'Custom Post Types', 'access' => 'read',  'default' => false ),
        'wsp/create-cpt-item'=> array( 'label' => __( 'Create CPT Item', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Create a new item of a given custom post type.', 'wsp-mcp-ai-agents-connector' ),                     'group' => 'Custom Post Types', 'access' => 'write', 'default' => false ),
        'wsp/update-cpt-item'=> array( 'label' => __( 'Update CPT Item', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Update an existing custom post type item by ID.', 'wsp-mcp-ai-agents-connector' ),                    'group' => 'Custom Post Types', 'access' => 'write', 'default' => false ),
        'wsp/delete-cpt-item'=> array( 'label' => __( 'Delete CPT Item', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Move a custom post type item to trash by ID.', 'wsp-mcp-ai-agents-connector' ),                       'group' => 'Custom Post Types', 'access' => 'write', 'default' => false ),
        // MENUS
        'wsp/get-menus'            => array( 'label' => __( 'Read Menus', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'List all navigation menus with item counts and assigned locations.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Menus', 'access' => 'read',  'default' => false ),
        'wsp/get-menu-items'       => array( 'label' => __( 'Read Menu Items', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'List the items inside a specific navigation menu.', 'wsp-mcp-ai-agents-connector' ),                  'group' => 'Menus', 'access' => 'read',  'default' => false ),
        'wsp/create-menu'          => array( 'label' => __( 'Create Menu', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Create a new navigation menu.', 'wsp-mcp-ai-agents-connector' ),                                      'group' => 'Menus', 'access' => 'write', 'default' => false ),
        'wsp/delete-menu'          => array( 'label' => __( 'Delete Menu', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Delete a navigation menu.', 'wsp-mcp-ai-agents-connector' ),                                          'group' => 'Menus', 'access' => 'write', 'default' => false ),
        'wsp/add-menu-item'        => array( 'label' => __( 'Add Menu Item', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Add a custom link, post, page, or category to a navigation menu.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Menus', 'access' => 'write', 'default' => false ),
        'wsp/update-menu-item'     => array( 'label' => __( 'Update Menu Item', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Update a menu item\'s title, URL, parent, or order.', 'wsp-mcp-ai-agents-connector' ),                'group' => 'Menus', 'access' => 'write', 'default' => false ),
        'wsp/delete-menu-item'     => array( 'label' => __( 'Delete Menu Item', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Remove an item from a navigation menu.', 'wsp-mcp-ai-agents-connector' ),                             'group' => 'Menus', 'access' => 'write', 'default' => false ),
        'wsp/get-menu-locations'   => array( 'label' => __( 'Read Menu Locations', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List theme menu locations and which menu is assigned to each.', 'wsp-mcp-ai-agents-connector' ),     'group' => 'Menus', 'access' => 'read',  'default' => false ),
        'wsp/assign-menu-location' => array( 'label' => __( 'Assign Menu Location', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Assign (or unassign) a navigation menu to a theme location.', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Menus', 'access' => 'write', 'default' => false ),
        // SITE EDITOR (block themes)
        'wsp/get-global-styles'    => array( 'label' => __( 'Read Global Styles', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Read the site\'s Global Styles (theme.json settings and styles), optionally with the theme\'s style variations.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Site Editor', 'access' => 'read',  'default' => false ),
        'wsp/update-global-styles' => array( 'label' => __( 'Update Global Styles', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Change site-wide colors, typography, spacing, and block styles, or apply a theme style variation.', 'wsp-mcp-ai-agents-connector' ),      'group' => 'Site Editor', 'access' => 'write', 'default' => false ),
        'wsp/get-templates'        => array( 'label' => __( 'List Templates', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'List block templates or template parts (header, footer, …) of the active theme.', 'wsp-mcp-ai-agents-connector' ),                         'group' => 'Site Editor', 'access' => 'read',  'default' => false ),
        'wsp/get-template'         => array( 'label' => __( 'Read Template', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Read one block template or template part with its full block markup.', 'wsp-mcp-ai-agents-connector' ),                                   'group' => 'Site Editor', 'access' => 'read',  'default' => false ),
        'wsp/create-template'      => array( 'label' => __( 'Create Template', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Create a new block template or template part for the active theme.', 'wsp-mcp-ai-agents-connector' ),                                     'group' => 'Site Editor', 'access' => 'write', 'default' => false ),
        'wsp/update-template'      => array( 'label' => __( 'Update Template', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Edit the title, content, or description of a block template or template part.', 'wsp-mcp-ai-agents-connector' ),                          'group' => 'Site Editor', 'access' => 'write', 'default' => false ),
        // WIDGETS & SIDEBARS (classic themes)
        'wsp/get-sidebars'     => array( 'label' => __( 'Read Sidebars', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'List widget areas (sidebars, footers) and the widgets in each.', 'wsp-mcp-ai-agents-connector' ),                          'group' => 'Widgets', 'access' => 'read',  'default' => false ),
        'wsp/update-sidebar'   => array( 'label' => __( 'Update Sidebar', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Set which widgets a widget area contains and in what order, or empty it.', 'wsp-mcp-ai-agents-connector' ),               'group' => 'Widgets', 'access' => 'write', 'default' => false ),
        'wsp/get-widget-types' => array( 'label' => __( 'Read Widget Types', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'List the widget types available on the site.', 'wsp-mcp-ai-agents-connector' ),                                            'group' => 'Widgets', 'access' => 'read',  'default' => false ),
        'wsp/get-widgets'      => array( 'label' => __( 'Read Widgets', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'List placed widgets with their settings.', 'wsp-mcp-ai-agents-connector' ),                                                 'group' => 'Widgets', 'access' => 'read',  'default' => false ),
        'wsp/get-widget'       => array( 'label' => __( 'Read Widget', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'Read one widget with its settings and rendered HTML.', 'wsp-mcp-ai-agents-connector' ),                                     'group' => 'Widgets', 'access' => 'read',  'default' => false ),
        'wsp/create-widget'    => array( 'label' => __( 'Create Widget', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Add a new widget to a sidebar or footer area.', 'wsp-mcp-ai-agents-connector' ),                                            'group' => 'Widgets', 'access' => 'write', 'default' => false ),
        'wsp/update-widget'    => array( 'label' => __( 'Update Widget', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Change a widget\'s settings, move it to another area, or reorder it.', 'wsp-mcp-ai-agents-connector' ),                     'group' => 'Widgets', 'access' => 'write', 'default' => false ),
        'wsp/delete-widget'    => array( 'label' => __( 'Delete Widget', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Remove a widget (move to inactive, or delete permanently).', 'wsp-mcp-ai-agents-connector' ),                               'group' => 'Widgets', 'access' => 'write', 'default' => false ),
        // REVISIONS
        'wsp/get-revisions'    => array( 'label' => __( 'List Revisions', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'List saved revisions of a post, page, or custom post type item.', 'wsp-mcp-ai-agents-connector' ),                       'group' => 'Revisions', 'access' => 'read',  'default' => false ),
        'wsp/get-revision'     => array( 'label' => __( 'Read Revision', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Read the full title, content, and excerpt of one revision next to the current version.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Revisions', 'access' => 'read',  'default' => false ),
        'wsp/restore-revision' => array( 'label' => __( 'Restore Revision', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Roll a post back to a chosen revision. The current version is kept as a new revision.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Revisions', 'access' => 'write', 'default' => false ),
        // POST META
        'wsp/get-post-meta'    => array( 'label' => __( 'Read Post Meta', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Read one custom field (or all public custom fields) of a post, page, or custom post type item.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Post Meta', 'access' => 'read',  'default' => false ),
        'wsp/update-post-meta' => array( 'label' => __( 'Update Post Meta', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Create or change a custom field on a post. Protected (underscore) keys are refused.', 'wsp-mcp-ai-agents-connector' ),            'group' => 'Post Meta', 'access' => 'write', 'default' => false ),
        'wsp/delete-post-meta' => array( 'label' => __( 'Delete Post Meta', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Remove a custom field from a post. Protected (underscore) keys are refused.', 'wsp-mcp-ai-agents-connector' ),                      'group' => 'Post Meta', 'access' => 'write', 'default' => false ),
        // BLOCKS (GUTENBERG)
        'wsp/list-blocks'        => array( 'label' => __( 'List Reusable Blocks', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'List reusable blocks (synced / unsynced patterns saved in the editor).', 'wsp-mcp-ai-agents-connector' ),                          'group' => 'Blocks', 'access' => 'read',  'default' => false ),
        'wsp/get-block'          => array( 'label' => __( 'Read Reusable Block', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Read one reusable block with its markup and the posts that use it.', 'wsp-mcp-ai-agents-connector' ),                        'group' => 'Blocks', 'access' => 'read',  'default' => false ),
        'wsp/create-block'       => array( 'label' => __( 'Create Reusable Block', 'wsp-mcp-ai-agents-connector' ),'description' => __( 'Create a new reusable block from block markup.', 'wsp-mcp-ai-agents-connector' ),                                              'group' => 'Blocks', 'access' => 'write', 'default' => false ),
        'wsp/update-block'       => array( 'label' => __( 'Update Reusable Block', 'wsp-mcp-ai-agents-connector' ),'description' => __( 'Change the title, markup, status or sync mode of a reusable block (updates every post using it).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Blocks', 'access' => 'write', 'default' => false ),
        'wsp/delete-block'       => array( 'label' => __( 'Delete Reusable Block', 'wsp-mcp-ai-agents-connector' ),'description' => __( 'Trash (or permanently delete) a reusable block.', 'wsp-mcp-ai-agents-connector' ),                                              'group' => 'Blocks', 'access' => 'write', 'default' => false ),
        'wsp/list-patterns'      => array( 'label' => __( 'List Block Patterns', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List the block patterns registered by WordPress, the theme and plugins.', 'wsp-mcp-ai-agents-connector' ),                   'group' => 'Blocks', 'access' => 'read',  'default' => false ),
        'wsp/get-post-blocks'    => array( 'label' => __( 'Read Post Blocks', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Read the Gutenberg block tree of a post, page, or custom post type item.', 'wsp-mcp-ai-agents-connector' ),                  'group' => 'Blocks', 'access' => 'read',  'default' => false ),
        'wsp/update-post-blocks' => array( 'label' => __( 'Update Post Blocks', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Replace the block content of a post from a block tree or block markup.', 'wsp-mcp-ai-agents-connector' ),                    'group' => 'Blocks', 'access' => 'write', 'default' => false ),
        'wsp/list-block-types'   => array( 'label' => __( 'List Block Types', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'List the registered block types (core and plugin blocks) and their attributes.', 'wsp-mcp-ai-agents-connector' ),            'group' => 'Blocks', 'access' => 'read',  'default' => false ),
        // REDIRECTS & 404 MANAGER
        'wsp/list-redirects'  => array( 'label' => __( 'List Redirects', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List URL redirects (source, destination, 301/302, hit count).', 'wsp-mcp-ai-agents-connector' ),                                                          'group' => 'Redirects & 404', 'access' => 'read',  'default' => false ),
        'wsp/create-redirect' => array( 'label' => __( 'Create Redirect', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Create a 301 (permanent) or 302 (temporary) redirect from an old path to a new URL. Takes effect for all visitors.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Redirects & 404', 'access' => 'write', 'default' => false ),
        'wsp/delete-redirect' => array( 'label' => __( 'Delete Redirect', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Remove a redirect by ID.', 'wsp-mcp-ai-agents-connector' ),                                                                                      'group' => 'Redirects & 404', 'access' => 'write', 'default' => false ),
        'wsp/get-404-logs'    => array( 'label' => __( 'Read 404 Log', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Show recently hit missing URLs with hit counts and referrers. Turning this on also starts recording 404s (paths only, no IPs).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Redirects & 404', 'access' => 'read',  'default' => false ),
        'wsp/clear-404-logs'  => array( 'label' => __( 'Clear 404 Log', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Delete one or all recorded 404 entries.', 'wsp-mcp-ai-agents-connector' ),                                                                       'group' => 'Redirects & 404', 'access' => 'write', 'default' => false ),
        // SITE HEALTH, CRON & ERROR LOG
        'wsp/get-site-health'   => array( 'label' => __( 'Read Site Health', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Run Site Health checks: status, performance and security recommendations, plus server/WordPress info.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Site Health & Cron', 'access' => 'read',  'default' => false ),
        'wsp/get-cron-events'   => array( 'label' => __( 'List Cron Events', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List scheduled background tasks (WP-Cron) with next run time and overdue status.', 'wsp-mcp-ai-agents-connector' ),                   'group' => 'Site Health & Cron', 'access' => 'read',  'default' => false ),
        'wsp/get-cron-event'    => array( 'label' => __( 'Inspect Cron Event', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Show every instance of one scheduled task and the code attached to it.', 'wsp-mcp-ai-agents-connector' ),                           'group' => 'Site Health & Cron', 'access' => 'read',  'default' => false ),
        'wsp/run-cron-event'    => array( 'label' => __( 'Run Cron Event', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Run an existing scheduled task immediately.', 'wsp-mcp-ai-agents-connector' ),                                                       'group' => 'Site Health & Cron', 'access' => 'write', 'default' => false ),
        'wsp/delete-cron-event' => array( 'label' => __( 'Unschedule Cron Event', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Remove a scheduled task (e.g. orphaned tasks left by deleted plugins).', 'wsp-mcp-ai-agents-connector' ),                         'group' => 'Site Health & Cron', 'access' => 'write', 'default' => false ),
        'wsp/get-error-log'     => array( 'label' => __( 'Read Error Log', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Read recent PHP / WordPress debug log lines, with secrets redacted.', 'wsp-mcp-ai-agents-connector' ),                                'group' => 'Site Health & Cron', 'access' => 'read',  'default' => false ),
    );

    if ( wsp_yoast_is_active() ) {
        $abilities += array(
            // YOAST SEO
            'wsp/yoast-get-seo'          => array( 'label' => __( 'Get Yoast SEO Meta', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Get Yoast SEO title, meta description, and focus keyphrase for any post type including WooCommerce products.', 'wsp-mcp-ai-agents-connector' ),                              'group' => 'Yoast SEO', 'access' => 'read',  'default' => false ),
            'wsp/yoast-update-seo'       => array( 'label' => __( 'Update Yoast SEO Meta', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Update Yoast SEO title, meta description, and/or focus keyphrase for any post type including WooCommerce products.', 'wsp-mcp-ai-agents-connector' ),                        'group' => 'Yoast SEO', 'access' => 'write', 'default' => false ),
            'wsp/yoast-get-term-seo'     => array( 'label' => __( 'Get Yoast Term SEO Meta', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Get Yoast SEO title, meta description, and focus keyphrase for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Yoast SEO', 'access' => 'read',  'default' => false ),
            'wsp/yoast-update-term-seo'  => array( 'label' => __( 'Update Yoast Term SEO Meta', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Update Yoast SEO meta for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ),                                     'group' => 'Yoast SEO', 'access' => 'write', 'default' => false ),
        );
    }

    if ( wsp_rankmath_is_active() ) {
        $abilities += array(
            // RANK MATH SEO
            'wsp/rankmath-get-seo'          => array( 'label' => __( 'Get Rank Math SEO Meta', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Get Rank Math SEO title, meta description, focus keyword, and SEO score for any post type including WooCommerce products.', 'wsp-mcp-ai-agents-connector' ),                              'group' => 'Rank Math SEO', 'access' => 'read',  'default' => false ),
            'wsp/rankmath-bulk-get-seo'     => array( 'label' => __( 'Bulk Get Rank Math SEO Meta', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Get Rank Math SEO data for up to 100 posts or products in one call.', 'wsp-mcp-ai-agents-connector' ),                                                                                    'group' => 'Rank Math SEO', 'access' => 'read',  'default' => false ),
            'wsp/rankmath-seo-audit'        => array( 'label' => __( 'Rank Math SEO Audit', 'wsp-mcp-ai-agents-connector' ),             'description' => __( 'Find posts or products with no SEO title, meta description, or focus keyword set.', 'wsp-mcp-ai-agents-connector' ),                                                                      'group' => 'Rank Math SEO', 'access' => 'read',  'default' => false ),
            'wsp/rankmath-update-seo'       => array( 'label' => __( 'Update Rank Math SEO Meta', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'Update Rank Math SEO title, meta description, and/or focus keyword for any post type including WooCommerce products.', 'wsp-mcp-ai-agents-connector' ),                                   'group' => 'Rank Math SEO', 'access' => 'write', 'default' => false ),
            'wsp/rankmath-get-term-seo'     => array( 'label' => __( 'Get Rank Math Term SEO Meta', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Get Rank Math SEO title, meta description, focus keyword, and SEO score for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ),'group' => 'Rank Math SEO', 'access' => 'read',  'default' => false ),
'wsp/rankmath-get-schemas' => array( 'label' => 'Get Rank Math Schemas', 'description' => 'Read Rank Math schema records attached to a post, page, product, or schema template.', 'group' => 'Rank Math SEO', 'access' => 'read', 'default' => false ),
            'wsp/rankmath-create-schema' => array( 'label' => 'Create Rank Math Schema', 'description' => 'Create one Rank Math schema record.', 'group' => 'Rank Math SEO', 'access' => 'write', 'default' => false ),
            'wsp/rankmath-update-schema' => array( 'label' => 'Update Rank Math Schema', 'description' => 'Replace one Rank Math schema record.', 'group' => 'Rank Math SEO', 'access' => 'write', 'default' => false ),
            'wsp/rankmath-delete-schema' => array( 'label' => 'Delete Rank Math Schema', 'description' => 'Delete one Rank Math schema record.', 'group' => 'Rank Math SEO', 'access' => 'write', 'default' => false ),
            
            'wsp/rankmath-update-term-seo'  => array( 'label' => __( 'Update Rank Math Term SEO Meta', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Update Rank Math SEO meta for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ),                                              'group' => 'Rank Math SEO', 'access' => 'write', 'default' => false ),
        );
    }

    // v2.9.5: install / install-from-url / delete / update plugin (table: tools/admin-tool-defs.php)
    $abilities += wsp_mcp_defs_registry_rows( wsp_mcp_plugin_admin_tool_defs(), 'Site' );

    // v3.0.3: File Manager tools (table: tools/admin-tool-defs.php)
    $abilities += wsp_mcp_defs_registry_rows( wsp_mcp_file_manager_tool_defs(), 'File Manager' );

    if ( class_exists( 'WooCommerce' ) ) {
        $abilities += array(
            // WOOCOMMERCE
            'wsp/woo-get-products'        => array( 'label' => __( 'List WooCommerce Products', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'List store products with search, filters and pagination.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'WooCommerce', 'access' => 'read',  'default' => false ),
            'wsp/woo-get-product'         => array( 'label' => __( 'Get Single Product', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Get single product details by ID.', 'wsp-mcp-ai-agents-connector' ),                  'group' => 'WooCommerce', 'access' => 'read',  'default' => false ),
            'wsp/woo-create-product'      => array( 'label' => __( 'Create WooCommerce Product', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Create a new simple or variable product in the store with auto-attributes.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
            'wsp/woo-create-variation'    => array( 'label' => __( 'Create Product Variation', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Create a new product variation / variant.', 'wsp-mcp-ai-agents-connector' ),          'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
            'wsp/woo-update-product'      => array( 'label' => __( 'Update WooCommerce Product', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Update an existing product details (prices, stock, description, status, URL slug).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
            'wsp/woo-list-orders'         => array( 'label' => __( 'List WooCommerce Orders', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'List recent orders with status filtering.', 'wsp-mcp-ai-agents-connector' ),          'group' => 'WooCommerce', 'access' => 'read',  'default' => false ),
            'wsp/woo-update-order-status' => array( 'label' => __( 'Update WooCommerce Order', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Update the status of an order.', 'wsp-mcp-ai-agents-connector' ),                     'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
            'wsp/woo-refund-order'         => array( 'label' => __( 'Refund WooCommerce Order', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Create a full or partial refund for an order.', 'wsp-mcp-ai-agents-connector' ),      'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
            'wsp/woo-create-coupon'       => array( 'label' => __( 'Create WooCommerce Coupon', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Create a new coupon code (percentage or fixed discount).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
            'wsp/woo-list-coupons'        => array( 'label' => __( 'List WooCommerce Coupons', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'List all active store coupons with usage stats.', 'wsp-mcp-ai-agents-connector' ),    'group' => 'WooCommerce', 'access' => 'read',  'default' => false ),
            'wsp/woo-create-order-note'   => array( 'label' => __( 'Create Order Note', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Add a note to an existing order (internal or customer-facing).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
            'wsp/woo-list-customers'      => array( 'label' => __( 'List Customers', 'wsp-mcp-ai-agents-connector' ),              'description' => __( 'List registered customers with billing details.', 'wsp-mcp-ai-agents-connector' ),    'group' => 'WooCommerce', 'access' => 'read',  'default' => false ),
            'wsp/woo-report-sales'        => array( 'label' => __( 'Get Sales Report', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Get sales, orders, net revenue, and average order value reports.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'WooCommerce', 'access' => 'read',  'default' => false ),
            'wsp/woo-get-low-stock'       => array( 'label' => __( 'Get Low Stock Alerts', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Inspect and list products running low on stock.', 'wsp-mcp-ai-agents-connector' ),    'group' => 'WooCommerce', 'access' => 'read',  'default' => false ),
            'wsp/woo-moderate-review'     => array( 'label' => __( 'Moderate Product Reviews', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Approve, spam, trash, or reply to product reviews.', 'wsp-mcp-ai-agents-connector' ),  'group' => 'WooCommerce', 'access' => 'write', 'default' => false ),
        );
        // v2.9.5: delete / categories / tags / attributes / settings / tax / shipping / gateways (table: tools/admin-tool-defs.php)
        $abilities += wsp_mcp_defs_registry_rows( wsp_mcp_woo_admin_tool_defs(), 'WooCommerce' );
    }

    if ( wsp_elementor_is_active() ) {
        $abilities += array(
            // ELEMENTOR
            'wsp/elementor-list-pages'     => array( 'label' => __( 'List Elementor Pages', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List pages/posts built with Elementor (title, ID, URL, status).', 'wsp-mcp-ai-agents-connector' ),          'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-get-page'       => array( 'label' => __( 'Get Page Structure', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Get the element tree of an Elementor page by post ID.', 'wsp-mcp-ai-agents-connector' ),                    'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-get-element'    => array( 'label' => __( 'Get Element Settings', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Get all settings for a specific element by post ID and element ID.', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-find-element'   => array( 'label' => __( 'Find Element', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Find elements on a page by widget type or settings content search.', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-list-templates' => array( 'label' => __( 'List Templates', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'List Elementor saved templates from the library.', 'wsp-mcp-ai-agents-connector' ),                         'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-update-element' => array( 'label' => __( 'Update Element', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Update settings for a widget or container by element ID.', 'wsp-mcp-ai-agents-connector' ),                 'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-add-widget'     => array( 'label' => __( 'Add Widget', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Add a widget to a container or column on an Elementor page.', 'wsp-mcp-ai-agents-connector' ),              'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-add-container'  => array( 'label' => __( 'Add Container', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Add a layout container or section to an Elementor page.', 'wsp-mcp-ai-agents-connector' ),                  'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-remove-element' => array( 'label' => __( 'Remove Element', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Remove a widget or container from an Elementor page by element ID.', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-get-active-kit'     => array( 'label' => __( 'Get Active Kit', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'Retrieve global fonts, color palette, and layout from the active Elementor kit.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-update-active-kit'  => array( 'label' => __( 'Update Active Kit', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Update colors and layout settings in the active Elementor kit.', 'wsp-mcp-ai-agents-connector' ),            'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-regenerate-css'     => array( 'label' => __( 'Regenerate CSS', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'Clear and regenerate all Elementor CSS cache files.', 'wsp-mcp-ai-agents-connector' ),                      'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-get-widget-schema'  => array( 'label' => __( 'Get Widget Schema', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Get control schema for a widget type — margins, padding, background, typography, etc.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-duplicate-element'  => array( 'label' => __( 'Duplicate Element', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Clone a widget or container with new unique IDs recursively.', 'wsp-mcp-ai-agents-connector' ),              'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-move-element'       => array( 'label' => __( 'Move Element', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Reposition an element to a different parent or index position.', 'wsp-mcp-ai-agents-connector' ),           'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-convert-css'        => array( 'label' => __( 'Convert CSS to Elementor', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Parse CSS rules into Elementor-compatible settings structure.', 'wsp-mcp-ai-agents-connector' ),            'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-get-page-settings'  => array( 'label' => __( 'Get Page Settings', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Read global page config like template, background, and custom CSS.', 'wsp-mcp-ai-agents-connector' ),       'group' => 'Elementor', 'access' => 'read',  'default' => false ),
            'wsp/elementor-update-page-settings'=> array( 'label' => __( 'Update Page Settings', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Update page template (canvas/full-width) and page-level settings.', 'wsp-mcp-ai-agents-connector' ),        'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-copy-styles'        => array( 'label' => __( 'Copy Element Styles', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Copy style settings from a source element to a destination element.', 'wsp-mcp-ai-agents-connector' ),     'group' => 'Elementor', 'access' => 'write', 'default' => false ),
            'wsp/elementor-get-breakpoints'    => array( 'label' => __( 'Get Breakpoints', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Read responsive breakpoint values from Elementor configuration.', 'wsp-mcp-ai-agents-connector' ),          'group' => 'Elementor', 'access' => 'read',  'default' => false ),
        );
    }

    if ( wsp_acf_is_active() ) {
        $abilities += array(
            // ADVANCED CUSTOM FIELDS
            'wsp/acf-list-field-groups'    => array( 'label' => __( 'List Field Groups', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'List all registered field groups.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-get-field-group'     => array( 'label' => __( 'Get Field Group', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Get detailed setup of a specific field group.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-create-field-group'  => array( 'label' => __( 'Create Field Group', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Create a brand new custom field group configuration.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-update-field-group'  => array( 'label' => __( 'Update Field Group Settings', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Update existing custom field group rules/configurations.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-delete-field-group'  => array( 'label' => __( 'Delete Field Group', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Delete/trash a field group by its key.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-import-field-groups' => array( 'label' => __( 'Import Field Groups', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Programmatically import field groups via raw JSON parameters.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-list-fields'         => array( 'label' => __( 'List Fields inside Group', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'List all registered fields configs inside a specific field group.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-get-field'           => array( 'label' => __( 'Get Field Config Details', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Fetch direct key attributes and parameters for a custom field.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-create-field'        => array( 'label' => __( 'Create Field Configuration', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Register a new field inside an existing custom group.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-update-field-config' => array( 'label' => __( 'Update Field Configuration', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Update schema configuration for a custom field.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-delete-field'        => array( 'label' => __( 'Delete Field Config', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Deletes config parameters for a custom field.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-duplicate-field'     => array( 'label' => __( 'Duplicate Field Config', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Duplicate an existing field configuration key.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-sync-fields'         => array( 'label' => __( 'Force Sync Fields JSON', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Force reload and sync schema settings dynamically.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-get-value-deep'      => array( 'label' => __( 'Get Field Value Deep', 'wsp-mcp-ai-agents-connector' ),    'description' => __( 'Dot-notation deep access to variables (e.g. repeater.0.subfield).', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-update-value-deep'   => array( 'label' => __( 'Update Field Value Deep', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Update specific deep metadata locations with dot-notation.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-delete-value'        => array( 'label' => __( 'Delete Field Value', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Delete specific key field metadata value.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-get-all-values'      => array( 'label' => __( 'Get All Fields Values', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Get all raw field values mapped on any object.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-bulk-update-values'  => array( 'label' => __( 'Bulk Update Values', 'wsp-mcp-ai-agents-connector' ),      'description' => __( 'Bulk update array values instantly.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-get-field-object'    => array( 'label' => __( 'Get Value & Config Object', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Return both config object and mapped values.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-list-post-types'     => array( 'label' => __( 'List Registered Post Types', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'List post types with active register mappings.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-create-post-type'    => array( 'label' => __( 'Create Custom Post Type', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'Programmatically register brand new WordPress Post Type.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-list-taxonomies'     => array( 'label' => __( 'List Registered Taxonomies', 'wsp-mcp-ai-agents-connector' ), 'description' => __( 'List taxonomies structure.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-create-taxonomy'     => array( 'label' => __( 'Create Custom Taxonomy', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Programmatically register brand new WordPress taxonomy.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-list-options-pages'  => array( 'label' => __( 'List ACF Options Pages', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'List registered global options views.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-create-options-page' => array( 'label' => __( 'Create Options Page', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Programmatically register global ACF Options Page.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
            'wsp/acf-get-option-value'    => array( 'label' => __( 'Get Option Value', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Read global option value metadata.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'read',  'default' => false ),
            'wsp/acf-update-option-value' => array( 'label' => __( 'Update Option Value', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Write option values globally.', 'wsp-mcp-ai-agents-connector' ), 'group' => 'Advanced Custom Fields', 'access' => 'write', 'default' => false ),
        );
    }

    if ( wsp_uae_is_active() ) {
        $u_g = 'Ultimate Addons Elementor';
        $abilities += array(
            'wsp/uae-widgets-activate'         => array('label'=>__( 'Activate Widget', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Enables a specific UAE widget.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-builder-add-column'       => array('label'=>__( 'Add Column to Section', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Adds a new column to Elementor post.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-builder-add-section'      => array('label'=>__( 'Add Section/Container', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Adds a structural layout element.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-builder-build'            => array('label'=>__( 'Build Complete Layout', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Builds layout from JSON.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-widgets-bulk-toggle'      => array('label'=>__( 'Bulk Toggle All Widgets', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Activates/deactivates every widget.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-maintenance-clear-cache'  => array('label'=>__( 'Clear Elementor Cache', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Clears CSS cache globally.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-pages-create'             => array('label'=>__( 'Create Page', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Creates an Elementor page.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-templates-create'         => array('label'=>__( 'Create Template', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Creates UAE template.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-widgets-deactivate-unused'=> array('label'=>__( 'Deactivate Unused Widgets', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Scans and disables unused widgets.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-widgets-deactivate'       => array('label'=>__( 'Deactivate Widget', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Disables specific UAE widget.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-pages-delete'             => array('label'=>__( 'Delete Page', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Trashes an Elementor page.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-templates-delete'         => array('label'=>__( 'Delete Template', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Trashes a UAE template.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-templates-duplicate'      => array('label'=>__( 'Duplicate Template', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Duplicates a template.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-active-get'               => array('label'=>__( 'Get All Active Templates', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns active templates.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-display-rules-get-locations'=> array('label'=>__( 'Get Available Locations', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Lists display rule locations.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-design-system-get-tokens' => array('label'=>__( 'Get Design Tokens', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns global colors/fonts.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-builder-get-schema'       => array('label'=>__( 'Get Element Schema', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns widget setting schema.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-info-get'                 => array('label'=>__( 'Get Plugin Info', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns UAE info.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-settings-get'             => array('label'=>__( 'Get Plugin Settings', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Gets plugin level settings.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-builder-get-structure'    => array('label'=>__( 'Get Post Structure', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns Elementor tree.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-templates-get'            => array('label'=>__( 'Get Template Details', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns full details of template.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-theme-get-info'           => array('label'=>__( 'Get Theme Info', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns theme compatibility.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-widgets-get-usage'        => array('label'=>__( 'Get Widget Usage Map', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Returns site-wide usage counts.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-builder-insert-widget'    => array('label'=>__( 'Insert Widget', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Inserts new widget.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-builder-list-widget-types'=> array('label'=>__( 'List Available Widget Types', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Lists Elementor widgets.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-extensions-list'          => array('label'=>__( 'List Extensions', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Lists UAE extensions.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-pages-list'               => array('label'=>__( 'List Pages', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Lists Elementor pages.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-templates-list'           => array('label'=>__( 'List Templates', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Lists UAE templates.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-widgets-list'             => array('label'=>__( 'List Widgets', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Lists UAE widgets.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-builder-move-element'     => array('label'=>__( 'Move Element', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Repositions an element.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-builder-regenerate-css'   => array('label'=>__( 'Regenerate CSS', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Forces frontend CSS regen.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-builder-remove-element'   => array('label'=>__( 'Remove Element', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Removes a widget/container.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-shortcode-render'         => array('label'=>__( 'Render Template Shortcode', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Renders shortcode.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-pages-restore'            => array('label'=>__( 'Restore Page', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Restores page from trash.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-templates-restore'        => array('label'=>__( 'Restore Template from Trash', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Restores template from trash.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-theme-set-method'         => array('label'=>__( 'Set Theme Compatibility Method', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Configures fallback method.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-extensions-toggle'        => array('label'=>__( 'Toggle Extension', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Enables/disables extension.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-pro-features'             => array('label'=>__( 'UAE Pro Features Info', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Gets Pro upgrade info.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'read', 'default'=>false),
            'wsp/uae-builder-undo'             => array('label'=>__( 'Undo Last Builder Change', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Reverts recent change.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-display-rules-update'     => array('label'=>__( 'Update Display Rules', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Sets include/exclude locations.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-pages-update-meta'        => array('label'=>__( 'Update Page Meta', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Updates page meta.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-pages-update-status'      => array('label'=>__( 'Update Page Status', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Publishes/unpublishes page.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-settings-update'          => array('label'=>__( 'Update Plugin Setting', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Updates plugin setting.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-templates-update'         => array('label'=>__( 'Update Template', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Updates template type/status.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
            'wsp/uae-builder-update-widget'    => array('label'=>__( 'Update Widget Settings', 'wsp-mcp-ai-agents-connector' ), 'description'=>__( 'Updates widget keys.', 'wsp-mcp-ai-agents-connector' ), 'group'=>$u_g, 'access'=>'write', 'default'=>false),
        );
    }

    if ( wsp_gravity_is_active() ) {
        $g_g = 'Gravity Forms';
        $abilities += array(
            'wsp/gravity-list-forms'       => array( 'label' => __( 'List Forms', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Lists all Gravity Forms (ID, title, date, active status, entry count).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'read',  'default' => true  ),
            'wsp/gravity-get-form'         => array( 'label' => __( 'Get Form', 'wsp-mcp-ai-agents-connector' ),              'description' => __( 'Retrieves full JSON structure of a form (fields, labels, types, choices, rules).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'read',  'default' => true  ),
            'wsp/gravity-create-form'      => array( 'label' => __( 'Create Form', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Creates a new form structure with title and optional fields.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-update-form'      => array( 'label' => __( 'Update Form', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Updates form properties, fields, or active status.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-delete-form'      => array( 'label' => __( 'Delete Form', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Deletes or trashes a form.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-list-entries'     => array( 'label' => __( 'List Entries', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Lists submissions/leads for a specific form (paginated).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'read',  'default' => false ),
            'wsp/gravity-get-entry'        => array( 'label' => __( 'Get Entry', 'wsp-mcp-ai-agents-connector' ),             'description' => __( 'Retrieves complete submission details by entry ID.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'read',  'default' => false ),
            'wsp/gravity-update-entry'     => array( 'label' => __( 'Update Entry', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Updates field values or status (read/unread/starred) inside an entry.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-delete-entry'     => array( 'label' => __( 'Delete Entry', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Trashes or permanently deletes an entry.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-get-notifications'=> array( 'label' => __( 'Get Notifications', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Gets notification settings (emails, feeds) for a form.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'read',  'default' => false ),
            'wsp/gravity-get-confirmations'    => array( 'label' => __( 'Get Confirmations', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Gets confirmation settings (thank-you messages, redirects) for a form.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'read',  'default' => false ),
            'wsp/gravity-create-notification'  => array( 'label' => __( 'Create Notification', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Creates a new email notification (to, subject, message, from, etc.).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-update-notification'  => array( 'label' => __( 'Update Notification', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Updates an existing notification (to, subject, message, active status, etc.).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-delete-notification'  => array( 'label' => __( 'Delete Notification', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Deletes a notification from a form.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-create-confirmation'  => array( 'label' => __( 'Create Confirmation', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Creates a confirmation (thank-you message, redirect, or page).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-update-confirmation'  => array( 'label' => __( 'Update Confirmation', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Updates an existing confirmation (message, redirect URL, default status, etc.).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-delete-confirmation'  => array( 'label' => __( 'Delete Confirmation', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Deletes a confirmation from a form.', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
            'wsp/gravity-update-form-settings' => array( 'label' => __( 'Update Form Settings', 'wsp-mcp-ai-agents-connector' ),  'description' => __( 'Updates form-level settings (label placement, restrictions, scheduling, honeypot, etc.).', 'wsp-mcp-ai-agents-connector' ), 'group' => $g_g, 'access' => 'write', 'default' => false ),
        );
    }

    if ( wsp_cf7_is_active() ) {
        $cf7_g = 'Contact Form 7';
        $abilities += array(
            'wsp/cf7-list-forms'       => array( 'label' => __( 'List CF7 Forms', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Lists all Contact Form 7 forms with ID, title, and shortcode.', 'wsp-mcp-ai-agents-connector' ),                         'group' => $cf7_g, 'access' => 'read',  'default' => true  ),
            'wsp/cf7-get-form'         => array( 'label' => __( 'Get CF7 Form', 'wsp-mcp-ai-agents-connector' ),             'description' => __( 'Retrieves full CF7 form structure (markup, mail config, messages, tags).', 'wsp-mcp-ai-agents-connector' ),             'group' => $cf7_g, 'access' => 'read',  'default' => true  ),
            'wsp/cf7-create-form'      => array( 'label' => __( 'Create CF7 Form', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Creates a new Contact Form 7 form with title and optional markup/properties.', 'wsp-mcp-ai-agents-connector' ),          'group' => $cf7_g, 'access' => 'write', 'default' => false ),
            'wsp/cf7-update-form'      => array( 'label' => __( 'Update CF7 Form', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Updates an existing CF7 form markup, mail settings, or messages.', 'wsp-mcp-ai-agents-connector' ),                      'group' => $cf7_g, 'access' => 'write', 'default' => false ),
            'wsp/cf7-delete-form'      => array( 'label' => __( 'Delete CF7 Form', 'wsp-mcp-ai-agents-connector' ),          'description' => __( 'Trashes or permanently deletes a Contact Form 7 form.', 'wsp-mcp-ai-agents-connector' ),                                 'group' => $cf7_g, 'access' => 'write', 'default' => false ),
            'wsp/cf7-list-entries'     => array( 'label' => __( 'List CF7 Entries', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Lists Flamingo-stored form submissions (requires Flamingo plugin).', 'wsp-mcp-ai-agents-connector' ),                    'group' => $cf7_g, 'access' => 'read',  'default' => false ),
            'wsp/cf7-get-entry'        => array( 'label' => __( 'Get CF7 Entry', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Retrieves full details of a single Flamingo submission by ID.', 'wsp-mcp-ai-agents-connector' ),                         'group' => $cf7_g, 'access' => 'read',  'default' => false ),
            'wsp/cf7-validate-form'    => array( 'label' => __( 'Validate CF7 Form', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Runs the built-in configuration validator to check for email/syntax errors.', 'wsp-mcp-ai-agents-connector' ),          'group' => $cf7_g, 'access' => 'read',  'default' => false ),
            'wsp/cf7-get-integrations' => array( 'label' => __( 'Get CF7 Integrations', 'wsp-mcp-ai-agents-connector' ),     'description' => __( 'Lists active integration modules and reCAPTCHA configuration status.', 'wsp-mcp-ai-agents-connector' ),                  'group' => $cf7_g, 'access' => 'read',  'default' => false ),
            'wsp/cf7-moderate-entry'   => array( 'label' => __( 'Moderate CF7 Entry', 'wsp-mcp-ai-agents-connector' ),       'description' => __( 'Mark a Flamingo submission as spam, unspam, trash, or untrash.', 'wsp-mcp-ai-agents-connector' ),                        'group' => $cf7_g, 'access' => 'write', 'default' => false ),
        );
    }

    if ( wsp_wpforms_is_active() ) {
        $wpf_g = 'WPForms';
        $abilities += array(
            'wsp/wpforms-list-forms'         => array( 'label' => __( 'List WPForms', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Lists all WPForms with ID, title, date, status, and field count.', 'wsp-mcp-ai-agents-connector' ),              'group' => $wpf_g, 'access' => 'read',  'default' => true  ),
            'wsp/wpforms-get-form'           => array( 'label' => __( 'Get Form', 'wsp-mcp-ai-agents-connector' ),               'description' => __( 'Retrieves full WPForms structure (fields, settings, payments config).', 'wsp-mcp-ai-agents-connector' ),     'group' => $wpf_g, 'access' => 'read',  'default' => true  ),
            'wsp/wpforms-describe-schema'    => array( 'label' => __( 'Describe Schema', 'wsp-mcp-ai-agents-connector' ),        'description' => __( 'Returns supported field types and editable attributes to guide AI.', 'wsp-mcp-ai-agents-connector' ),            'group' => $wpf_g, 'access' => 'read',  'default' => true  ),
            'wsp/wpforms-get-form-stats'     => array( 'label' => __( 'Get Form Stats', 'wsp-mcp-ai-agents-connector' ),         'description' => __( 'Fetch entry counts and analytics for forms (Pro entry stats).', 'wsp-mcp-ai-agents-connector' ),                'group' => $wpf_g, 'access' => 'read',  'default' => true  ),
            'wsp/wpforms-create-form'        => array( 'label' => __( 'Create Form', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Creates a new WPForms form with fields, settings, and notifications.', 'wsp-mcp-ai-agents-connector' ),        'group' => $wpf_g, 'access' => 'write', 'default' => false ),
            'wsp/wpforms-update-form-settings'=> array( 'label' => __( 'Update Form Settings', 'wsp-mcp-ai-agents-connector' ),   'description' => __( 'Update form settings (title, description, submit text, AJAX, anti-spam).', 'wsp-mcp-ai-agents-connector' ),    'group' => $wpf_g, 'access' => 'write', 'default' => false ),
            'wsp/wpforms-add-field'          => array( 'label' => __( 'Add Field', 'wsp-mcp-ai-agents-connector' ),              'description' => __( 'Add a new field to an existing form with auto-assigned ID.', 'wsp-mcp-ai-agents-connector' ),                  'group' => $wpf_g, 'access' => 'write', 'default' => false ),
            'wsp/wpforms-update-field'       => array( 'label' => __( 'Update Field', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Update a field\'s label, description, required status, or choices.', 'wsp-mcp-ai-agents-connector' ),          'group' => $wpf_g, 'access' => 'write', 'default' => false ),
            'wsp/wpforms-delete-form'        => array( 'label' => __( 'Delete Form', 'wsp-mcp-ai-agents-connector' ),            'description' => __( 'Trashes or permanently deletes a WPForms form.', 'wsp-mcp-ai-agents-connector' ),                              'group' => $wpf_g, 'access' => 'write', 'default' => false ),
            'wsp/wpforms-list-entries'       => array( 'label' => __( 'List Entries', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Lists submission entries for a form (requires WPForms Pro).', 'wsp-mcp-ai-agents-connector' ),                 'group' => $wpf_g, 'access' => 'read',  'default' => false ),
            'wsp/wpforms-get-entry'          => array( 'label' => __( 'Get Entry', 'wsp-mcp-ai-agents-connector' ),              'description' => __( 'Retrieves full details and field values of a single entry.', 'wsp-mcp-ai-agents-connector' ),                  'group' => $wpf_g, 'access' => 'read',  'default' => false ),
            'wsp/wpforms-delete-entry'       => array( 'label' => __( 'Delete Entry', 'wsp-mcp-ai-agents-connector' ),           'description' => __( 'Trashes or permanently deletes a submission entry (Pro).', 'wsp-mcp-ai-agents-connector' ),                    'group' => $wpf_g, 'access' => 'write', 'default' => false ),
        );
    }
    return $abilities;
}


function wsp_mcp_get_settings() {
    $saved    = get_option( WSP_MCP_OPTION, array() );
    $registry = wsp_mcp_ability_registry();
    $settings = array();
    foreach ( $registry as $key => $cfg ) {
        $settings[ $key ] = isset( $saved[ $key ] ) ? (bool) $saved[ $key ] : $cfg['default'];
    }
    return $settings;
}

function wsp_mcp_is_enabled( $key ) {
    $s = wsp_mcp_get_settings();
    return ! empty( $s[ $key ] );
}

function wsp_mcp_sanitize_settings( $input ) {
    $clean = array();
    foreach ( wsp_mcp_ability_registry() as $key => $cfg ) {
        $clean[ $key ] = ! empty( $input[ $key ] );
    }
    return $clean;
}

function wsp_mcp_register_settings() {
    register_setting( 'wsp_mcp_settings_group', WSP_MCP_OPTION, array( 'sanitize_callback' => 'wsp_mcp_sanitize_settings' ) );
}
