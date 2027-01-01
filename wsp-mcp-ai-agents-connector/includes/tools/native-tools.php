<?php
/**
 * Native MCP tool registry (Milestone M2).
 *
 * Maps each existing `wsp_execute_*` ability callback to a native MCP tool.
 * The business logic is reused verbatim — only the registration/transport
 * changes. Per-tool exposure still honours the admin toggles via `enable_key`
 * (the same `wsp/...` keys the Abilities-API path uses), so the Settings page
 * controls both transports identically.
 *
 * @package WSP_MCP
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Optional product properties shared by the product create / update tools.
 *
 * @param bool $variation True for the variation tool, which has fewer fields.
 */
function wsp_mcp_woo_product_field_schema( $variation = false ) {
	$fields = array(
		'weight' => array( 'type' => array( 'number', 'string' ), 'description' => __( 'Weight in the store weight unit. "" clears it.', 'wsp-mcp-ai-agents-connector' ) ),
		'length' => array( 'type' => array( 'number', 'string' ), 'description' => __( 'Length in the store dimension unit. "" clears it.', 'wsp-mcp-ai-agents-connector' ) ),
		'width' => array( 'type' => array( 'number', 'string' ), 'description' => __( 'Width. "" clears it.', 'wsp-mcp-ai-agents-connector' ) ),
		'height' => array( 'type' => array( 'number', 'string' ), 'description' => __( 'Height. "" clears it.', 'wsp-mcp-ai-agents-connector' ) ),
		'shipping_class' => array( 'type' => array( 'integer', 'string' ), 'description' => __( 'Existing shipping class slug, name or ID. "" removes it.', 'wsp-mcp-ai-agents-connector' ) ),
		'manage_stock' => array( 'type' => 'boolean', 'description' => __( 'Track stock quantity.', 'wsp-mcp-ai-agents-connector' ) ),
		'backorders' => array( 'type' => 'string', 'description' => __( 'no | notify | yes.', 'wsp-mcp-ai-agents-connector' ) ),
		'stock_status' => array( 'type' => 'string', 'description' => __( 'instock | outofstock | onbackorder.', 'wsp-mcp-ai-agents-connector' ) ),
		'low_stock_amount' => array( 'type' => array( 'integer', 'string' ), 'description' => __( 'Low stock threshold. "" uses the store default.', 'wsp-mcp-ai-agents-connector' ) ),
		'date_on_sale_from' => array( 'type' => 'string', 'description' => __( 'Sale start, YYYY-MM-DD or YYYY-MM-DDTHH:MM (site time). "" clears it.', 'wsp-mcp-ai-agents-connector' ) ),
		'date_on_sale_to' => array( 'type' => 'string', 'description' => __( 'Sale end (a date alone means the end of that day). "" clears it.', 'wsp-mcp-ai-agents-connector' ) ),
		'tax_class' => array( 'type' => 'string', 'description' => __( 'Tax class slug; "standard" for the default.', 'wsp-mcp-ai-agents-connector' ) ),
		'virtual' => array( 'type' => 'boolean', 'description' => __( 'No shipping needed.', 'wsp-mcp-ai-agents-connector' ) ),
		'downloadable' => array( 'type' => 'boolean', 'description' => __( 'Mark as downloadable. Download files are not set by this tool.', 'wsp-mcp-ai-agents-connector' ) ),
		'menu_order' => array( 'type' => 'integer', 'description' => __( 'Sort position.', 'wsp-mcp-ai-agents-connector' ) ),
	);
	if ( ! $variation ) {
		$fields += array(
			'sold_individually' => array( 'type' => 'boolean', 'description' => __( 'Limit to one per order.', 'wsp-mcp-ai-agents-connector' ) ),
			'tax_status' => array( 'type' => 'string', 'description' => __( 'taxable | shipping | none.', 'wsp-mcp-ai-agents-connector' ) ),
			'purchase_note' => array( 'type' => 'string', 'description' => __( 'Note sent to the buyer after purchase.', 'wsp-mcp-ai-agents-connector' ) ),
			'reviews_allowed' => array( 'type' => 'boolean', 'description' => __( 'Allow reviews.', 'wsp-mcp-ai-agents-connector' ) ),
			'upsell_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Upsell product IDs. Replaces existing; [] clears.', 'wsp-mcp-ai-agents-connector' ) ),
			'cross_sell_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Cross-sell product IDs. Replaces existing; [] clears.', 'wsp-mcp-ai-agents-connector' ) ),
		);
	}
	return $fields;
}

/**
 * Register all native tools with WSP_MCP_Server.
 */
function wsp_mcp_register_native_tools() {
	$obj = array( 'type' => 'object', 'properties' => new stdClass() );
	// Shared by post / page / CPT create + update (see wsp_mcp_apply_post_date()).
	$date_prop = array(
		'type'        => 'string',
		'description' => __( 'Publish date, ISO 8601 (e.g. 2026-12-01T09:00:00). Site timezone unless an offset or Z is given. A future date with status "publish" or "future" schedules the item; status "future" requires a future date.', 'wsp-mcp-ai-agents-connector' ),
	);

	// ---- Site Context (MCP > Context) — advertised only while the admin's switch is on and a document has content ----
	WSP_MCP_Server::register_tool( 'wsp_get_site_context', array(
		'description' => __( 'READ THIS FIRST. Returns the site administrator\'s AGENTS.md (how this site is built and the rules to follow) and CHANGELOG.md (what changed and why). Call once at the start of a session instead of exploring the site with other tools.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'file' => array( 'type' => 'string', 'description' => __( 'all (default) | agents | changelog.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'        => 'wsp_execute_get_site_context',
		'capability'      => '',
		'enable_key'      => '',
		'active_callback' => 'wsp_mcp_context_is_active',
	) );
	// Write side: a normal registry toggle (OFF by default), independent of the Context switch so it can fill an empty page.
	WSP_MCP_Server::register_tool( 'wsp_update_site_context', array(
		'description' => __( 'Write the site\'s AGENTS.md or CHANGELOG.md (the Site Context every connected agent reads first). For a large file, send the first chunk with mode=replace and the rest in order with mode=append (keep each chunk under ~40,000 characters); check total_chars / sha256 in the response. Never include passwords or API keys — every connected agent can read these documents.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'file', 'content' ), 'properties' => array(
			'file'    => array( 'type' => 'string', 'enum' => array( 'agents', 'changelog' ), 'description' => __( 'agents = AGENTS.md, changelog = CHANGELOG.md.', 'wsp-mcp-ai-agents-connector' ) ),
			'content' => array( 'type' => 'string', 'description' => __( 'Markdown text. Empty string with mode=replace clears the document.', 'wsp-mcp-ai-agents-connector' ) ),
			'mode'    => array( 'type' => 'string', 'enum' => array( 'replace', 'append', 'prepend' ), 'description' => __( 'replace (default) | append | prepend (e.g. add a new changelog entry at the top).', 'wsp-mcp-ai-agents-connector' ) ),
			'enable'  => array( 'type' => 'boolean', 'description' => __( 'Optional. Also turn the Site Context switch on (true) or off (false).', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_site_context',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/update-site-context',
	) );

	// ---- Posts ----
	WSP_MCP_Server::register_tool( 'wsp_get_posts', array(
		'description' => __( 'Returns blog posts with full metadata.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'per_page' => array( 'type' => 'integer', 'description' => __( 'Number of posts. Default 10.', 'wsp-mcp-ai-agents-connector' ) ),
			'status'   => array( 'type' => 'string', 'description' => __( 'publish | draft | all. Default publish.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_posts',
		'capability'  => '',
		'enable_key'  => 'wsp/get-posts',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_post', array(
		'description' => __( 'Gets a single post by ID with full content, any status (draft/publish/etc).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_get_post',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-post',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_post', array(
		'description' => __( 'Creates a new blog post. To schedule it, pass status "future" (or "publish") with a future date.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'title', 'content' ), 'properties' => array(
			'title'      => array( 'type' => 'string' ),
			'content'    => array( 'type' => 'string' ),
			'status'     => array( 'type' => 'string' ),
			'date'       => $date_prop,
			'categories' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
			'tags'       => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
			'excerpt'    => array( 'type' => 'string' ),
			'slug'       => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_create_post',
		'capability'  => 'publish_posts',
		'enable_key'  => 'wsp/create-post',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_post', array(
		'description' => __( 'Updates an existing post by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id'         => array( 'type' => 'integer' ),
			'title'      => array( 'type' => 'string' ),
			'content'    => array( 'type' => 'string' ),
			'status'     => array( 'type' => 'string' ),
			'date'       => $date_prop,
			'categories' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
			'tags'       => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
		) ),
		'callback'    => 'wsp_execute_update_post',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/update-post',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_post', array(
		'description' => __( 'Moves a post to trash by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_delete_post',
		'capability'  => 'delete_posts',
		'enable_key'  => 'wsp/delete-post',
	) );

	// ---- Pages ----
	WSP_MCP_Server::register_tool( 'wsp_get_pages', array(
		'description' => __( 'Returns published pages.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_pages',
		'capability'  => '',
		'enable_key'  => 'wsp/get-pages',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_page', array(
		'description' => __( 'Creates a new page (optionally Elementor-initialized). To schedule it, pass status "future" (or "publish") with a future date.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'title', 'content' ), 'properties' => array(
			'title'     => array( 'type' => 'string' ),
			'content'   => array( 'type' => 'string' ),
			'status'    => array( 'type' => 'string' ),
			'date'      => $date_prop,
			'parent'    => array( 'type' => 'integer' ),
			'slug'      => array( 'type' => 'string' ),
			'elementor' => array( 'type' => 'boolean' ),
		) ),
		'callback'    => 'wsp_execute_create_page',
		'capability'  => 'publish_pages',
		'enable_key'  => 'wsp/create-page',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_page', array(
		'description' => __( 'Updates an existing page by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id'      => array( 'type' => 'integer' ),
			'title'   => array( 'type' => 'string' ),
			'content' => array( 'type' => 'string' ),
			'status'  => array( 'type' => 'string' ),
			'date'    => $date_prop,
		) ),
		'callback'    => 'wsp_execute_update_page',
		'capability'  => 'edit_pages',
		'enable_key'  => 'wsp/update-page',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_page', array(
		'description' => __( 'Moves a page to trash by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_delete_page',
		'capability'  => 'delete_pages',
		'enable_key'  => 'wsp/delete-page',
	) );

	// ---- Taxonomy ----
	WSP_MCP_Server::register_tool( 'wsp_get_categories', array(
		'description' => __( 'Returns all categories.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_categories',
		'capability'  => '',
		'enable_key'  => 'wsp/get-categories',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_category', array(
		'description' => __( 'Creates a new category (taxonomy "category", or "product_cat" for WooCommerce product categories).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'name' ), 'properties' => array(
			'taxonomy'    => array( 'type' => 'string', 'description' => __( 'category (default) | product_cat.', 'wsp-mcp-ai-agents-connector' ) ),
			'name'        => array( 'type' => 'string' ),
			'description' => array( 'type' => 'string' ),
			'parent'      => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_create_category',
		'capability'  => 'manage_categories',
		'enable_key'  => 'wsp/create-category',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_tags', array(
		'description' => __( 'Returns all tags.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_tags',
		'capability'  => '',
		'enable_key'  => 'wsp/get-tags',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_tag', array(
		'description' => __( 'Creates a new tag.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'name' ), 'properties' => array(
			'name'        => array( 'type' => 'string' ),
			'description' => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_create_tag',
		'capability'  => 'manage_categories',
		'enable_key'  => 'wsp/create-tag',
	) );

	// ---- Comments ----
	WSP_MCP_Server::register_tool( 'wsp_get_comments', array(
		'description' => __( 'Returns comments.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'status'   => array( 'type' => 'string', 'description' => __( 'hold | approve | all.', 'wsp-mcp-ai-agents-connector' ) ),
			'per_page' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_get_comments',
		'capability'  => 'moderate_comments',
		'enable_key'  => 'wsp/get-comments',
	) );
	WSP_MCP_Server::register_tool( 'wsp_approve_comment', array(
		'description' => __( 'Approves a pending comment by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_approve_comment',
		'capability'  => 'moderate_comments',
		'enable_key'  => 'wsp/approve-comment',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_comment', array(
		'description' => __( 'Trashes a comment by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_delete_comment',
		'capability'  => 'moderate_comments',
		'enable_key'  => 'wsp/delete-comment',
	) );

	// ---- Media ----
	WSP_MCP_Server::register_tool( 'wsp_list_media', array(
		'description' => __( 'Browse and search the WordPress media library by type, keyword, or date.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'per_page' => array( 'type' => 'integer', 'description' => __( 'Items per page. Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
			'page'     => array( 'type' => 'integer', 'description' => __( 'Page number. Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
			'type'     => array( 'type' => 'string', 'description' => __( 'MIME type filter, e.g. image or image/png.', 'wsp-mcp-ai-agents-connector' ) ),
			'search'   => array( 'type' => 'string', 'description' => __( 'Keyword to search titles/filenames.', 'wsp-mcp-ai-agents-connector' ) ),
			'year'     => array( 'type' => 'integer', 'description' => __( 'Filter by upload year.', 'wsp-mcp-ai-agents-connector' ) ),
			'month'    => array( 'type' => 'integer', 'description' => __( 'Filter by upload month (1-12).', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_list_media',
		'capability'  => 'upload_files',
		'enable_key'  => 'wsp/list-media',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_media', array(
		'description' => __( 'Retrieve the full metadata of a specific media file by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer', 'description' => __( 'Attachment ID.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_media',
		'capability'  => 'upload_files',
		'enable_key'  => 'wsp/get-media',
	) );
	WSP_MCP_Server::register_tool( 'wsp_count_media', array(
		'description' => __( 'Get media library counts grouped by MIME type, plus a total.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_count_media',
		'capability'  => 'upload_files',
		'enable_key'  => 'wsp/count-media',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_media', array(
		'description' => __( 'Update the title, alt text, caption, or description of a media file by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id'          => array( 'type' => 'integer', 'description' => __( 'Attachment ID.', 'wsp-mcp-ai-agents-connector' ) ),
			'title'       => array( 'type' => 'string' ),
			'alt'         => array( 'type' => 'string', 'description' => __( 'Alternative text.', 'wsp-mcp-ai-agents-connector' ) ),
			'caption'     => array( 'type' => 'string' ),
			'description' => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_update_media',
		'capability'  => 'upload_files',
		'enable_key'  => 'wsp/update-media',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_media', array(
		'description' => __( 'Permanently delete a media file from the WordPress media library by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer', 'description' => __( 'Attachment ID.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_delete_media',
		'capability'  => 'delete_posts',
		'enable_key'  => 'wsp/delete-media',
	) );
	WSP_MCP_Server::register_tool( 'wsp_upload_media', array(
		'description' => __( 'Upload an image into the WordPress media library. Provide EITHER "data" (base64-encoded file content — use this to upload a file attached to the chat directly, no public URL required) OR "url" (a public link to fetch). Supported types: jpg, png, gif, webp.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'data'      => array( 'type' => 'string', 'description' => __( 'Base64-encoded file content. A "data:<mime>;base64," prefix is accepted. Use this to upload a file straight from the chat without a URL.', 'wsp-mcp-ai-agents-connector' ) ),
			'mime_type' => array( 'type' => 'string', 'description' => __( 'MIME type of the base64 data (e.g. image/png), used when "data" has no data-URI prefix and "filename" has no extension.', 'wsp-mcp-ai-agents-connector' ) ),
			'url'       => array( 'type' => 'string', 'description' => __( 'Source URL of the file to upload (used only when "data" is not provided).', 'wsp-mcp-ai-agents-connector' ) ),
			'filename'  => array( 'type' => 'string', 'description' => __( 'Optional destination filename.', 'wsp-mcp-ai-agents-connector' ) ),
			'title'     => array( 'type' => 'string' ),
			'alt'       => array( 'type' => 'string' ),
			'caption'   => array( 'type' => 'string' ),
			'post_id'   => array( 'type' => 'integer', 'description' => __( 'Optional post ID to attach the media to.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_upload_media',
		'capability'  => 'upload_files',
		'enable_key'  => 'wsp/upload-media',
	) );
	WSP_MCP_Server::register_tool( 'wsp_upload_media_from_url', array(
		'description' => __( 'Pull an image from any web link straight into your media library.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'url' ), 'properties' => array(
			'url'      => array( 'type' => 'string', 'description' => __( 'Source URL of the image to import.', 'wsp-mcp-ai-agents-connector' ) ),
			'filename' => array( 'type' => 'string', 'description' => __( 'Optional destination filename.', 'wsp-mcp-ai-agents-connector' ) ),
			'title'    => array( 'type' => 'string' ),
			'alt'      => array( 'type' => 'string' ),
			'caption'  => array( 'type' => 'string' ),
			'post_id'  => array( 'type' => 'integer', 'description' => __( 'Optional post ID to attach the media to.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_upload_media_from_url',
		'capability'  => 'upload_files',
		'enable_key'  => 'wsp/upload-media-from-url',
	) );
	WSP_MCP_Server::register_tool( 'wsp_set_featured_image', array(
		'description' => __( 'Set an image as the featured image (thumbnail) for a post or page.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'attachment_id' ), 'properties' => array(
			'post_id'       => array( 'type' => 'integer', 'description' => __( 'The post or page ID.', 'wsp-mcp-ai-agents-connector' ) ),
			'attachment_id' => array( 'type' => 'integer', 'description' => __( 'The media attachment ID to set as featured.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_set_featured_image',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/set-featured-image',
	) );

	// ---- Users / Search / Site ----
	WSP_MCP_Server::register_tool( 'wsp_get_users', array(
		'description' => __( 'Lists registered users.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_users',
		'capability'  => 'list_users',
		'enable_key'  => 'wsp/get-users',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_user', array(
		'description' => __( 'Create a new WordPress user account.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'username', 'email' ), 'properties' => array(
			'username'     => array( 'type' => 'string' ),
			'email'        => array( 'type' => 'string' ),
			'password'     => array( 'type' => 'string', 'description' => __( 'Optional; auto-generated if omitted.', 'wsp-mcp-ai-agents-connector' ) ),
			'role'         => array( 'type' => 'string', 'description' => __( 'Defaults to subscriber.', 'wsp-mcp-ai-agents-connector' ) ),
			'display_name' => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_create_user',
		'capability'  => 'create_users',
		'enable_key'  => 'wsp/create-user',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_user', array(
		'description' => __( 'Update a user\'s email, display name, role, or password.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id'           => array( 'type' => 'integer' ),
			'email'        => array( 'type' => 'string' ),
			'display_name' => array( 'type' => 'string' ),
			'role'         => array( 'type' => 'string' ),
			'password'     => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_update_user',
		'capability'  => 'edit_users',
		'enable_key'  => 'wsp/update-user',
	) );
	WSP_MCP_Server::register_tool( 'wsp_search', array(
		'description' => __( 'Search published content (posts, pages, products and other searchable post types) by keyword. "total" is the full count of matches; when "has_more" is true, call again with "next_page" to get the rest.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'query' ), 'properties' => array(
			'query'     => array( 'type' => 'string' ),
			'post_type' => array( 'type' => 'string', 'description' => __( 'Limit to one post type, e.g. post, page, product. Default: all searchable types.', 'wsp-mcp-ai-agents-connector' ) ),
			'per_page'  => array( 'type' => 'integer', 'description' => __( 'Results per page. Default 10, max 100.', 'wsp-mcp-ai-agents-connector' ) ),
			'page'      => array( 'type' => 'integer', 'description' => __( 'Page number. Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_search',
		'capability'  => '',
		'enable_key'  => 'wsp/search',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_site_info', array(
		'description' => __( 'Returns site name, URL, tagline, WP version, and language.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_site_info',
		'capability'  => '',
		'enable_key'  => 'wsp/get-site-info',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_plugins', array(
		'description' => __( 'Lists installed plugins with name, version, author, active status and update availability (active_plugins = active only; plugins = all).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_plugins',
		'capability'  => 'activate_plugins',
		'enable_key'  => 'wsp/get-plugins',
	) );

	WSP_MCP_Server::register_tool( 'wsp_update_site_info', array(
		'description' => __( 'Update the site title, tagline, and/or admin email.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'name'        => array( 'type' => 'string' ),
			'tagline'     => array( 'type' => 'string' ),
			'admin_email' => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_update_site_info',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/update-site-info',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_permalink_structure', array(
		'description' => __( 'Change the site permalink structure.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'structure' ), 'properties' => array(
			'structure' => array( 'type' => 'string', 'description' => __( 'e.g. /%postname%/, or empty string for plain.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_permalink_structure',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/update-permalink-structure',
	) );
	WSP_MCP_Server::register_tool( 'wsp_activate_plugin', array(
		'description' => __( 'Activate an installed plugin by file path.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'file' ), 'properties' => array(
			'file' => array( 'type' => 'string', 'description' => __( 'Plugin file path, e.g. akismet/akismet.php.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_activate_plugin',
		'capability'  => 'activate_plugins',
		'enable_key'  => 'wsp/activate-plugin',
	) );
	WSP_MCP_Server::register_tool( 'wsp_deactivate_plugin', array(
		'description' => __( 'Deactivate an active plugin by file path.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'file' ), 'properties' => array(
			'file' => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_deactivate_plugin',
		'capability'  => 'activate_plugins',
		'enable_key'  => 'wsp/deactivate-plugin',
	) );

	wsp_mcp_register_defs( wsp_mcp_plugin_admin_tool_defs() ); // v2.9.5: install / install-from-url / delete / update
	wsp_mcp_register_defs( wsp_mcp_file_manager_tool_defs() ); // v3.0.3: File Manager (abilities/file-manager.php)

	// ---- Themes ----
	WSP_MCP_Server::register_tool( 'wsp_get_themes', array(
		'description' => __( 'List installed themes and which one is active.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_themes',
		'capability'  => 'switch_themes',
		'enable_key'  => 'wsp/get-themes',
	) );
	WSP_MCP_Server::register_tool( 'wsp_switch_theme', array(
		'description' => __( 'Activate a different installed theme.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'theme' ), 'properties' => array(
			'theme' => array( 'type' => 'string', 'description' => __( 'Theme stylesheet slug.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_switch_theme',
		'capability'  => 'switch_themes',
		'enable_key'  => 'wsp/switch-theme',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_theme_file', array(
		'description' => __( 'Lists the files of an installed theme (omit "path"), or reads one text file from it (returns content, bytes, sha256; content is capped at 512 KB with truncated:true).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'theme' ), 'properties' => array(
			'theme' => array( 'type' => 'string', 'description' => __( 'Theme folder slug (see wsp_get_themes).', 'wsp-mcp-ai-agents-connector' ) ),
			'path'  => array( 'type' => 'string', 'description' => __( 'Relative file path, e.g. "functions.php" or "templates/index.html". Omit to list all files.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_theme_file',
		'capability'  => 'install_themes',
		'enable_key'  => 'wsp/get-theme-file',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_theme_file', array(
		'description' => __( 'Creates or overwrites ONE file in an installed theme without re-uploading the whole theme. PHP files are syntax-checked and literal require/include targets must exist, otherwise nothing is written. The previous version is copied to uploads/wsp-mcp-theme-backups/ (returned as "backup"). Same path/extension rules as wsp_upload_theme.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'theme', 'path', 'content' ), 'properties' => array(
			'theme'   => array( 'type' => 'string', 'description' => __( 'Theme folder slug.', 'wsp-mcp-ai-agents-connector' ) ),
			'path'    => array( 'type' => 'string', 'description' => __( 'Relative file path inside the theme.', 'wsp-mcp-ai-agents-connector' ) ),
			'content' => array( 'type' => 'string', 'description' => __( 'Full new file content.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_theme_file',
		'capability'  => 'install_themes',
		'enable_key'  => 'wsp/update-theme-file',
	) );
	WSP_MCP_Server::register_tool( 'wsp_upload_theme_chunk', array(
		'description' => __( 'Uploads a large theme .zip in pieces. Send base64 slices of the zip as part=0,1,2,… with the same upload_id (part 0 restarts); on the last piece set complete=true (plus overwrite/activate) and the assembled zip is installed exactly like wsp_upload_theme "data". Returns next_part until complete.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'upload_id', 'part', 'data' ), 'properties' => array(
			'upload_id' => array( 'type' => 'string', 'description' => __( 'Any short unique id, identical for all pieces of one upload.', 'wsp-mcp-ai-agents-connector' ) ),
			'part'      => array( 'type' => 'integer', 'description' => __( '0-based piece number, sent in order.', 'wsp-mcp-ai-agents-connector' ) ),
			'data'      => array( 'type' => 'string', 'description' => __( 'Base64 slice of the .zip (slice the base64 string, not the binary).', 'wsp-mcp-ai-agents-connector' ) ),
			'complete'  => array( 'type' => 'boolean', 'description' => __( 'true on the final piece: assemble and install.', 'wsp-mcp-ai-agents-connector' ) ),
			'overwrite' => array( 'type' => 'boolean', 'description' => __( 'Final piece only: replace an installed theme of the same name.', 'wsp-mcp-ai-agents-connector' ) ),
			'activate'  => array( 'type' => 'boolean', 'description' => __( 'Final piece only: activate after install.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_upload_theme_chunk',
		'capability'  => 'install_themes',
		'enable_key'  => 'wsp/upload-theme-chunk',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_mcp_diagnostics', array(
		'description' => __( 'MCP transport diagnostics: number of live sessions, session TTL, and counts/recent entries of rejected requests (auth_failed, origin_blocked, session_expired, session_mismatch, rate_limited) so you can see why a client is being blocked.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'hours' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 720, 'description' => __( 'Look-back window for rejection counts. Default 24.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_mcp_diagnostics',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/get-mcp-diagnostics',
	) );
	WSP_MCP_Server::register_tool( 'wsp_upload_theme', array(
		'description' => __( 'Installs a WordPress theme into wp-content/themes — use this to install a theme you generated. Provide EXACTLY ONE source: "files" (recommended for generated themes: an object mapping relative paths to text content, e.g. {"style.css": "/*\\nTheme Name: Acme\\n...*/", "functions.php": "<?php ...", "templates/index.html": "<!-- wp:... -->"}, plus "slug" for the folder name and optional "binary_files" for base64 images/fonts such as screenshot.png), "data" (a base64 .zip whose root contains the theme folder), or "url" (public http(s) link to a theme .zip). style.css with a "Theme Name:" header is required; a classic theme also needs index.php, a block theme needs templates/index.html; a child theme sets "Template: <parent-slug>" and a missing parent is fetched from WordPress.org. Installs through WordPress core\'s Theme_Upgrader (same as Appearance > Themes > Upload). Existing themes are only replaced with overwrite=true. activate=true switches the site to the theme after install. Returns { slug, name, version, is_block_theme, parent, parent_installed, replaced, activated, active_theme, preview_url } (+ activation_error if install succeeded but activation did not).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'slug'         => array( 'type' => 'string', 'description' => __( 'Theme folder name (required with "files"): lowercase letters, digits, "-" or "_". Ignored for zips (the zip\'s root folder is used).', 'wsp-mcp-ai-agents-connector' ) ),
			'files'        => array( 'type' => 'object', 'additionalProperties' => array( 'type' => 'string' ), 'description' => __( 'Theme files as { "relative/path.ext": "text content" }. Allowed: .php .css .scss .js .mjs .map .json .html .htm .txt .md .svg .xml .pot .po. No "..", absolute or hidden (dot) paths.', 'wsp-mcp-ai-agents-connector' ) ),
			'binary_files' => array( 'type' => 'object', 'additionalProperties' => array( 'type' => 'string' ), 'description' => __( 'Binary theme files as { "relative/path.ext": "base64" } — only with "files". Allowed: .png .jpg .jpeg .gif .webp .avif .ico .svg .woff .woff2 .ttf .otf .eot .mo.', 'wsp-mcp-ai-agents-connector' ) ),
			'data'         => array( 'type' => 'string', 'description' => __( 'A theme .zip as base64 (data: URI prefix allowed).', 'wsp-mcp-ai-agents-connector' ) ),
			'url'          => array( 'type' => 'string', 'description' => __( 'Public http(s) URL of a theme .zip.', 'wsp-mcp-ai-agents-connector' ) ),
			'overwrite'    => array( 'type' => 'boolean', 'description' => __( 'Update an already-installed theme with the same folder name. With "files", a partial map is MERGED into the installed theme (files you do not send are kept, so you can patch single files) and the old folder is first backed up to {slug}-backup-{timestamp}. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			'replace_all'  => array( 'type' => 'boolean', 'description' => __( 'Only with "files" + overwrite: delete every installed file not in "files" (clean replace). Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			'activate'     => array( 'type' => 'boolean', 'description' => __( 'Activate the theme after installing it (needs switch_themes). Default false.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_upload_theme',
		'capability'  => 'install_themes',
		'enable_key'  => 'wsp/upload-theme',
	) );

	// ---- Custom Post Types ----
	WSP_MCP_Server::register_tool( 'wsp_get_post_types', array(
		'description' => __( 'List registered custom post types (excludes built-in Posts/Pages).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_post_types',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-post-types',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_cpt_items', array(
		'description' => __( 'List items of a given custom post type.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_type' ), 'properties' => array(
			'post_type' => array( 'type' => 'string' ),
			'per_page'  => array( 'type' => 'integer' ),
			'status'    => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_get_cpt_items',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-cpt-items',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_cpt_item', array(
		'description' => __( 'Create a new item of a given custom post type. To schedule it, pass status "future" (or "publish") with a future date.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_type', 'title' ), 'properties' => array(
			'post_type' => array( 'type' => 'string' ),
			'title'     => array( 'type' => 'string' ),
			'content'   => array( 'type' => 'string' ),
			'status'    => array( 'type' => 'string' ),
			'date'      => $date_prop,
			'slug'      => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_create_cpt_item',
		'capability'  => 'publish_posts',
		'enable_key'  => 'wsp/create-cpt-item',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_cpt_item', array(
		'description' => __( 'Update an existing custom post type item by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_type', 'id' ), 'properties' => array(
			'post_type' => array( 'type' => 'string' ),
			'id'        => array( 'type' => 'integer' ),
			'title'     => array( 'type' => 'string' ),
			'content'   => array( 'type' => 'string' ),
			'status'    => array( 'type' => 'string' ),
			'date'      => $date_prop,
		) ),
		'callback'    => 'wsp_execute_update_cpt_item',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/update-cpt-item',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_cpt_item', array(
		'description' => __( 'Move a custom post type item to trash by ID.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_type', 'id' ), 'properties' => array(
			'post_type' => array( 'type' => 'string' ),
			'id'        => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_delete_cpt_item',
		'capability'  => 'delete_posts',
		'enable_key'  => 'wsp/delete-cpt-item',
	) );

	// ---- Menus ----
	WSP_MCP_Server::register_tool( 'wsp_get_menus', array(
		'description' => __( 'Lists all navigation menus with item counts and assigned theme locations.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_menus',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-menus',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_menu_items', array(
		'description' => __( 'Lists the items inside a specific navigation menu.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'menu' ), 'properties' => array(
			'menu' => array( 'type' => array( 'integer', 'string' ), 'description' => __( 'Menu ID, slug, or name.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_menu_items',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-menu-items',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_menu', array(
		'description' => __( 'Creates a new navigation menu.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'name' ), 'properties' => array(
			'name' => array( 'type' => 'string' ),
		) ),
		'callback'    => 'wsp_execute_create_menu',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/create-menu',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_menu', array(
		'description' => __( 'Deletes a navigation menu.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'menu' ), 'properties' => array(
			'menu' => array( 'type' => array( 'integer', 'string' ), 'description' => __( 'Menu ID, slug, or name.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_delete_menu',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/delete-menu',
	) );
	WSP_MCP_Server::register_tool( 'wsp_add_menu_item', array(
		'description' => __( 'Adds an item (custom link, post, page, or category) to a navigation menu.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'menu', 'type' ), 'properties' => array(
			'menu'      => array( 'type' => array( 'integer', 'string' ), 'description' => __( 'Menu ID, slug, or name.', 'wsp-mcp-ai-agents-connector' ) ),
			'type'      => array( 'type' => 'string', 'description' => __( 'custom | post | page | category.', 'wsp-mcp-ai-agents-connector' ) ),
			'title'     => array( 'type' => 'string', 'description' => __( 'Required for custom; optional label override otherwise.', 'wsp-mcp-ai-agents-connector' ) ),
			'url'       => array( 'type' => 'string', 'description' => __( 'Required when type is custom.', 'wsp-mcp-ai-agents-connector' ) ),
			'object_id' => array( 'type' => 'integer', 'description' => __( 'Post/page/category ID. Required when type is post, page, or category.', 'wsp-mcp-ai-agents-connector' ) ),
			'parent'    => array( 'type' => 'integer', 'description' => __( 'Parent menu item ID, for a sub-item.', 'wsp-mcp-ai-agents-connector' ) ),
			'order'     => array( 'type' => 'integer', 'description' => __( 'Menu order position.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_add_menu_item',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/add-menu-item',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_menu_item', array(
		'description' => __( 'Updates a menu item\'s title, URL, parent, or order.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'item_id' ), 'properties' => array(
			'item_id' => array( 'type' => 'integer' ),
			'title'   => array( 'type' => 'string' ),
			'url'     => array( 'type' => 'string' ),
			'parent'  => array( 'type' => 'integer' ),
			'order'   => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_update_menu_item',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/update-menu-item',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_menu_item', array(
		'description' => __( 'Removes an item from a navigation menu.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'item_id' ), 'properties' => array(
			'item_id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_delete_menu_item',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/delete-menu-item',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_menu_locations', array(
		'description' => __( 'Lists theme menu locations and which menu is assigned to each.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_menu_locations',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-menu-locations',
	) );
	WSP_MCP_Server::register_tool( 'wsp_assign_menu_location', array(
		'description' => __( 'Assigns (or unassigns, when menu is omitted) a navigation menu to a theme location.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'location' ), 'properties' => array(
			'location' => array( 'type' => 'string', 'description' => __( 'Theme location slug, from wsp_get_menu_locations.', 'wsp-mcp-ai-agents-connector' ) ),
			'menu'     => array( 'type' => 'integer', 'description' => __( 'Menu ID to assign. Omit or 0 to unassign.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_assign_menu_location',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/assign-menu-location',
	) );

	// ---- Site Editor: Global Styles + Templates (block themes) ----
	$tpl_type = array( 'type' => 'string', 'enum' => array( 'template', 'template_part' ), 'description' => __( '`template` (default — index, single, archive, …) or `template_part` (header, footer, and other reusable areas).', 'wsp-mcp-ai-agents-connector' ) );
	WSP_MCP_Server::register_tool( 'wsp_get_global_styles', array(
		'description' => __( 'Gets the Global Styles (theme.json) settings and styles of the active block theme. origin=user (default) returns only the site\'s Site Editor customizations; origin=merged returns the effective values (core + theme + user). include_variations=true also lists the theme\'s style variations as available_variations: [{ slug, title, scope }] where scope is full | color | typography; pass a slug to wsp_update_global_styles variation_slug to apply it.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'origin'             => array( 'type' => 'string', 'enum' => array( 'user', 'merged' ), 'description' => __( 'user (default) or merged.', 'wsp-mcp-ai-agents-connector' ) ),
			'include_variations' => array( 'type' => 'boolean', 'description' => __( 'Also list the theme\'s style variations. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_global_styles',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-global-styles',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_global_styles', array(
		'description' => __( 'Updates the site\'s Global Styles (theme.json user layer) for the active block theme. settings/styles use theme.json structure (e.g. styles.color.background, styles.elements.link.color.text, styles.blocks["core/button"].border.radius, settings.color.palette). By default values deep-merge into existing customizations — objects merge key-by-key, arrays (like a palette) replace wholesale, and null removes a key so it falls back to the theme. merge=false replaces settings/styles entirely. variation_slug applies a theme style variation first (full variations replace, color/typography partials merge). Custom CSS (`css` keys) cannot be set through this tool.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'settings'       => array( 'type' => 'object', 'description' => __( 'theme.json "settings" fragment.', 'wsp-mcp-ai-agents-connector' ) ),
			'styles'         => array( 'type' => 'object', 'description' => __( 'theme.json "styles" fragment.', 'wsp-mcp-ai-agents-connector' ) ),
			'variation_slug' => array( 'type' => 'string', 'description' => __( 'Style variation slug from wsp_get_global_styles include_variations=true.', 'wsp-mcp-ai-agents-connector' ) ),
			'merge'          => array( 'type' => 'boolean', 'description' => __( 'Deep-merge into existing customizations (default true). false replaces.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_global_styles',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/update-global-styles',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_templates', array(
		'description' => __( 'Lists block templates or template parts of the active theme. Returns { templates: [{ id, slug, title, description, type, area, status, source, has_theme_file, is_customized }], total, total_pages, page, per_page }. IDs are `theme-slug//slug` and are accepted by wsp_get_template / wsp_update_template with the same type.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'type'     => $tpl_type,
			'area'     => array( 'type' => 'string', 'description' => __( 'Template parts only: header | footer | uncategorized.', 'wsp-mcp-ai-agents-connector' ) ),
			'search'   => array( 'type' => 'string', 'description' => __( 'Case-insensitive match on title, slug, or description.', 'wsp-mcp-ai-agents-connector' ) ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => __( 'Default 10.', 'wsp-mcp-ai-agents-connector' ) ),
			'page'     => array( 'type' => 'integer', 'description' => __( 'Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_templates',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-templates',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_template', array(
		'description' => __( 'Gets one block template or template part by ID (theme-slug//slug) including its full block markup content.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'template_id' ), 'properties' => array(
			'template_id' => array( 'type' => 'string', 'description' => 'e.g. twentytwentyfive//single' ),
			'type'        => $tpl_type,
		) ),
		'callback'    => 'wsp_execute_get_template',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-template',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_template', array(
		'description' => __( 'Creates a new block template or template part for the active theme. Fails if the slug already exists (use wsp_update_template for that, including to customize a theme-provided template).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'slug' ), 'properties' => array(
			'slug'        => array( 'type' => 'string', 'description' => __( 'e.g. single-product, page-landing, or a template-part name like header-minimal.', 'wsp-mcp-ai-agents-connector' ) ),
			'title'       => array( 'type' => 'string' ),
			'content'     => array( 'type' => 'string', 'description' => __( 'Block markup, e.g. <!-- wp:template-part {"slug":"header"} /-->.', 'wsp-mcp-ai-agents-connector' ) ),
			'description' => array( 'type' => 'string' ),
			'type'        => $tpl_type,
			'area'        => array( 'type' => 'string', 'description' => __( 'Template parts only: header | footer | uncategorized (default).', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_create_template',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/create-template',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_template', array(
		'description' => __( 'Updates a block template or template part (title, content, description, and area for template parts). Updating a theme-file template that has not been customized yet creates the same database override the Site Editor creates on first save.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'template_id' ), 'properties' => array(
			'template_id' => array( 'type' => 'string', 'description' => 'theme-slug//slug' ),
			'type'        => $tpl_type,
			'title'       => array( 'type' => 'string' ),
			'content'     => array( 'type' => 'string', 'description' => __( 'Full replacement block markup.', 'wsp-mcp-ai-agents-connector' ) ),
			'description' => array( 'type' => 'string' ),
			'area'        => array( 'type' => 'string', 'description' => __( 'Template parts only: header | footer | uncategorized.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_template',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/update-template',
	) );

	// ---- Widgets & Sidebars (classic themes) ----
	$widget_id_prop = array( 'type' => 'string', 'description' => __( 'Widget id, e.g. "block-3", "text-2" (id_base-number), from wsp_get_widgets or wsp_get_sidebars.', 'wsp-mcp-ai-agents-connector' ) );
	$instance_prop  = array( 'type' => 'object', 'description' => __( 'Widget settings keyed by setting name (each type defines its own). block: {"content": "<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->"}; custom_html: {title, content}; text: {title, text, filter}; recent-posts: {title, number, show_date}; search: {title}; categories / archives: {title, count, dropdown}; nav_menu: {title, nav_menu: menu id}. All strings are filtered with wp_kses_post.', 'wsp-mcp-ai-agents-connector' ) );
	WSP_MCP_Server::register_tool( 'wsp_get_sidebars', array(
		'description' => __( 'Lists the widget areas (sidebars, footers, …) of a classic theme with the ordered widget ids in each, plus wp_inactive_widgets (widgets removed from every area but kept). Returns { sidebars: [{ id, name, description, status, widgets }], total }. A block theme has no widget areas: returns an empty list and a hint to use wsp_get_templates (template parts) instead.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_sidebars',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-sidebars',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_sidebar', array(
		'description' => __( 'Sets the full contents and order of a widget area. `widgets` is the ordered list of widget ids it should contain; listed widgets are moved in from wherever they are, and widgets previously in the area but not listed move to wp_inactive_widgets (settings kept). Pass [] to empty the area. Sidebars themselves are registered by the theme and cannot be created or deleted.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'sidebar', 'widgets' ), 'properties' => array(
			'sidebar' => array( 'type' => 'string', 'description' => __( 'Sidebar id from wsp_get_sidebars.', 'wsp-mcp-ai-agents-connector' ) ),
			'widgets' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'Ordered widget ids.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_sidebar',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/update-sidebar',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_widget_types', array(
		'description' => __( 'Lists registered widget types — the valid id_base values for wsp_create_widget. Returns { widget_types: [{ id, name, description, is_multi, settings_editable }], total }. Only types with settings_editable: true can be created or have their settings changed over MCP.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => $obj,
		'callback'    => 'wsp_execute_get_widget_types',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-widget-types',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_widgets', array(
		'description' => __( 'Lists widgets placed in widget areas with their settings, grouped by sidebar in display order. Returns { widgets: [{ id, id_base, sidebar, position, settings_editable, settings }], total }; position is the 0-based index in its sidebar. settings is null for widget types that do not expose them.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'sidebar' => array( 'type' => 'string', 'description' => __( 'Only this sidebar (id from wsp_get_sidebars, or wp_inactive_widgets). Omit for all.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_widgets',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-widgets',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_widget', array(
		'description' => __( 'Gets one widget with its settings and rendered front-end HTML. Returns { id, id_base, sidebar, settings_editable, settings, rendered }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'widget_id' ), 'properties' => array(
			'widget_id' => $widget_id_prop,
		) ),
		'callback'    => 'wsp_execute_get_widget',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/get-widget',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_widget', array(
		'description' => __( 'Creates a widget in a widget area. id_base must be a settings_editable type from wsp_get_widget_types ("block" is recommended for free-form content). position is 0-based; omit (or past the end) to add last.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'sidebar', 'id_base' ), 'properties' => array(
			'sidebar'  => array( 'type' => 'string', 'description' => __( 'Sidebar id from wsp_get_sidebars.', 'wsp-mcp-ai-agents-connector' ) ),
			'id_base'  => array( 'type' => 'string', 'description' => __( 'Widget type, e.g. block, custom_html, recent-posts.', 'wsp-mcp-ai-agents-connector' ) ),
			'instance' => $instance_prop,
			'position' => array( 'type' => 'integer', 'minimum' => 0 ),
		) ),
		'callback'    => 'wsp_execute_create_widget',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/create-widget',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_widget', array(
		'description' => __( 'Updates a widget\'s settings, moves it to another widget area, and/or reorders it. instance is merged over current settings (omitted keys keep their values) — read it first with wsp_get_widget. sidebar moves it (added last unless position is given); position is 0-based within its sidebar. Widgets whose type does not expose settings can be moved but not edited.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'widget_id' ), 'properties' => array(
			'widget_id' => $widget_id_prop,
			'instance'  => $instance_prop,
			'sidebar'   => array( 'type' => 'string', 'description' => __( 'Move to this sidebar. wp_inactive_widgets takes it off the site but keeps settings.', 'wsp-mcp-ai-agents-connector' ) ),
			'position'  => array( 'type' => 'integer', 'minimum' => 0 ),
		) ),
		'callback'    => 'wsp_execute_update_widget',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/update-widget',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_widget', array(
		'description' => __( 'Removes a widget from the site. force=false (default) moves it to wp_inactive_widgets, keeping its settings (wsp_update_widget with a sidebar restores it). force=true deletes the widget and its settings permanently — cannot be undone.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'widget_id' ), 'properties' => array(
			'widget_id' => $widget_id_prop,
			'force'     => array( 'type' => 'boolean', 'description' => __( 'Permanently delete. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_delete_widget',
		'capability'  => 'edit_theme_options',
		'enable_key'  => 'wsp/delete-widget',
	) );

	// ---- Site Health, Cron & Error Log ----
	$cron_target = array(
		'hook' => array( 'type' => 'string', 'description' => __( 'Exact hook name, from wsp_get_cron_events.', 'wsp-mcp-ai-agents-connector' ) ),
		'key'  => array( 'type' => 'string', 'description' => __( 'Instance key, from wsp_get_cron_events / wsp_get_cron_event. Required only when the hook has several scheduled instances.', 'wsp-mcp-ai-agents-connector' ) ),
	);
	WSP_MCP_Server::register_tool( 'wsp_get_site_health', array(
		'description' => __( 'Runs WordPress core\'s Site Health tests and returns the Site Health Info data. Returns { counts: { good, recommended, critical }, tests: [{ test, label, status (good | recommended | critical | error), badge, description, actions }] (critical first), skipped: [{ test, label, reason }], info: { <section>: { label, fields: { <name>: { label, value } } } }, info_truncated, info_omitted }. Text is plain. Info leaves out every field core marks private (database credentials, table prefix, paths) and redacts secret-shaped values. include_async=true also runs the slower tests (WordPress.org reachability, loopback, background updates, HTTPS, page cache) — can take several seconds.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'include_async' => array( 'type' => 'boolean', 'description' => __( 'Also run the slow network tests. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			'include_info'  => array( 'type' => 'boolean', 'description' => __( 'Include Site Health Info (versions, server, database, constants, plugins, themes). Default true.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_site_health',
		'capability'  => 'view_site_health_checks',
		'enable_key'  => 'wsp/get-site-health',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_cron_events', array(
		'description' => __( 'Lists scheduled WP-Cron events, soonest first. Returns { events: [{ hook, key, next_run (ISO 8601 UTC), seconds_until_run (negative when past due), overdue (>1h past due), schedule: { name, interval_seconds, display, registered } or null for one-off, has_callback (false = orphaned, nothing runs), args (secrets redacted) }], total, returned, overdue_count, cron_disabled (DISABLE_WP_CRON), now, schedules: [{ name, interval_seconds, display }] }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'hook'  => array( 'type' => 'string', 'description' => __( 'Case-insensitive substring filter on the hook name.', 'wsp-mcp-ai-agents-connector' ) ),
			'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => __( 'Default 50.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_cron_events',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/get-cron-events',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_cron_event', array(
		'description' => __( 'Inspects one cron hook: every scheduled instance (or just the one matching key) plus the callbacks attached to the hook (function / Class->method and priority). protected=true marks WSP MCP\'s own maintenance tasks, which cannot be unscheduled.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'hook' ), 'properties' => $cron_target ),
		'callback'    => 'wsp_execute_get_cron_event',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/get-cron-event',
	) );
	WSP_MCP_Server::register_tool( 'wsp_run_cron_event', array(
		'description' => __( 'Runs an existing scheduled cron event immediately, in this request, exactly as wp-cron.php would. A recurring event keeps its next scheduled run; a one-off event is consumed (unscheduled). Returns { success, hook, key, duration_ms, recurring, output, error? }. Refused if no callback is attached to the hook. Only events already scheduled can be run — there is no tool to schedule new ones.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'hook' ), 'properties' => $cron_target ),
		'callback'    => 'wsp_execute_run_cron_event',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/run-cron-event',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_cron_event', array(
		'description' => __( 'Unschedules a cron event: one instance (by hook, plus key when the hook has several) or, with all=true, every instance of the hook. Use it to clear orphaned events (has_callback: false) left by removed plugins. Unscheduling a core or active-plugin task stops that task until its plugin re-schedules it. WSP MCP\'s own wsp_mcp_* tasks are refused.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'hook' ), 'properties' => $cron_target + array(
			'all' => array( 'type' => 'boolean', 'description' => __( 'Unschedule every instance of the hook. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_delete_cron_event',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/delete-cron-event',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_error_log', array(
		'description' => __( 'Returns the most recent lines of the PHP error log, newest last. Reads ONLY the PHP error_log path (where WP_DEBUG_LOG writes) or, failing that, wp-content/debug.log — never any other file. Secrets are redacted (tokens, passwords, salts, URL credentials, JWTs). Returns { path_source, path, size_bytes, modified, lines, returned, truncated, scanned_bytes }, or { path_source: null, reason } when no readable log exists (with how to enable one).', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'lines' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'description' => __( 'How many recent (matching) lines. Default 100.', 'wsp-mcp-ai-agents-connector' ) ),
			'grep'  => array( 'type' => 'string', 'description' => __( 'Only lines containing this text (case-insensitive, plain text).', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_error_log',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/get-error-log',
	) );

	// ---- Revisions (posts, pages, custom post types) ----
	WSP_MCP_Server::register_tool( 'wsp_get_revisions', array(
		'description' => __( 'Lists the saved revisions of a post, page, or custom post type item, newest first. Returns { post_id, post_type, post_title, total, returned, revisions: [{ id, parent_id, date_gmt, author, is_autosave, title, content_chars, changed_fields (which of title / content / excerpt differ from the live post) }] }. Use a revision id with wsp_get_revision or wsp_restore_revision.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
			'post_id' => array( 'type' => 'integer', 'description' => __( 'ID of the post, page, or custom post type item.', 'wsp-mcp-ai-agents-connector' ) ),
			'limit'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => __( 'Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_revisions',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-revisions',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_revision', array(
		'description' => __( 'Reads one revision in full: title, content, excerpt, date, author, plus a "current" block with the live post\'s title, content and excerpt so the two can be compared.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer', 'description' => __( 'Revision ID from wsp_get_revisions.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_revision',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-revision',
	) );
	WSP_MCP_Server::register_tool( 'wsp_restore_revision', array(
		'description' => __( 'Rolls a post back to a revision: restores its title, content and excerpt (not status, slug, taxonomies or custom fields). The version that was live is saved as a new revision first, so the restore can be undone. Read the revision with wsp_get_revision before restoring.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer', 'description' => __( 'Revision ID from wsp_get_revisions.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_restore_revision',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/restore-revision',
	) );

	// ---- Post Meta ----
	WSP_MCP_Server::register_tool( 'wsp_get_post_meta', array(
		'description' => __( 'Reads custom fields (post meta) of a post, page, attachment or custom post type item. With "key": returns { post_id, key, exists, value }. Without "key": returns { post_id, post_type, meta: { <key>: value }, returned, truncated } for all public keys (max 200). Protected keys (starting with an underscore, e.g. _elementor_data, _thumbnail_id) are never returned. For Yoast SEO use the wsp_yoast_* tools.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
			'post_id' => array( 'type' => 'integer', 'description' => __( 'Post / page / CPT item ID.', 'wsp-mcp-ai-agents-connector' ) ),
			'key'     => array( 'type' => 'string', 'description' => __( 'Meta key. Omit to list all public meta.', 'wsp-mcp-ai-agents-connector' ) ),
			'single'  => array( 'type' => 'boolean', 'description' => __( 'With key: true (default) returns one value; false returns an array of every value stored under the key.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_post_meta',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-post-meta',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_post_meta', array(
		'description' => __( 'Creates or updates a custom field on a post. value may be a string, number, boolean, array or object (stored serialized). Every string is passed through wp_kses_post, so script tags and event handlers are stripped. Protected keys (leading underscore) are refused. With prev_value, only the row holding that value is changed (for keys with several rows). Returns { success, changed, created, post_id, key, previous_value, value }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'key', 'value' ), 'properties' => array(
			'post_id'    => array( 'type' => 'integer' ),
			'key'        => array( 'type' => 'string', 'description' => __( 'Letters, digits, _ - : . only.', 'wsp-mcp-ai-agents-connector' ) ),
			'value'      => array( 'description' => __( 'New value (any JSON type).', 'wsp-mcp-ai-agents-connector' ) ),
			'prev_value' => array( 'description' => __( 'Optional: only update the row currently holding this value.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_post_meta',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/update-post-meta',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_post_meta', array(
		'description' => __( 'Deletes a custom field from a post: every row for the key, or with "value" only rows holding that value. Protected keys (leading underscore) are refused. Returns { success, post_id, key, previous_value }. Not undoable (post meta has no trash) — read the value first.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'key' ), 'properties' => array(
			'post_id' => array( 'type' => 'integer' ),
			'key'     => array( 'type' => 'string' ),
			'value'   => array( 'description' => __( 'Optional: only delete rows holding this value.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_delete_post_meta',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/delete-post-meta',
	) );

	// ---- Blocks (Gutenberg) ----
	$block_id_prop = array( 'id' => array( 'type' => 'integer', 'description' => __( 'Reusable block (wp_block) ID from wsp_list_blocks.', 'wsp-mcp-ai-agents-connector' ) ) );
	$block_status  = array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'pending', 'private' ) );
	$block_sync    = array( 'type' => 'string', 'enum' => array( 'synced', 'unsynced' ), 'description' => __( 'synced (default): edits change every post using the block. unsynced: inserted as an independent copy.', 'wsp-mcp-ai-agents-connector' ) );
	WSP_MCP_Server::register_tool( 'wsp_list_blocks', array(
		'description' => __( 'Lists reusable blocks (the "wp_block" post type: saved synced/unsynced patterns). Returns { blocks: [{ id, title, slug, status, sync_status, modified }], total, returned, pages }. Non-published statuses need permission to edit others\' blocks.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'search'   => array( 'type' => 'string' ),
			'status'   => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'pending', 'private', 'trash', 'any' ), 'description' => __( 'Default publish.', 'wsp-mcp-ai-agents-connector' ) ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => __( 'Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
			'page'     => array( 'type' => 'integer', 'minimum' => 1 ),
		) ),
		'callback'    => 'wsp_execute_list_blocks',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/list-blocks',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_block', array(
		'description' => __( 'Reads one reusable block: title, status, sync_status, full block markup in "content", and "used_in" (up to 50 editable posts that embed it). parse=true also returns the parsed block tree.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => $block_id_prop + array(
			'parse' => array( 'type' => 'boolean', 'description' => __( 'Also return "blocks", the parsed tree. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_block',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-block',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_block', array(
		'description' => __( 'Creates a reusable block. "content" is Gutenberg block markup, e.g. "<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->". Markup is sanitized with wp_kses_post (scripts and event handlers are stripped). Default status publish. Returns { success, block }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'title', 'content' ), 'properties' => array(
			'title'       => array( 'type' => 'string' ),
			'content'     => array( 'type' => 'string', 'description' => __( 'Block markup.', 'wsp-mcp-ai-agents-connector' ) ),
			'status'      => $block_status,
			'slug'        => array( 'type' => 'string' ),
			'sync_status' => $block_sync,
		) ),
		'callback'    => 'wsp_execute_create_block',
		'capability'  => 'publish_posts',
		'enable_key'  => 'wsp/create-block',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_block', array(
		'description' => __( 'Updates a reusable block (only the fields you pass). For a synced block this changes every post that embeds it — check "used_in" via wsp_get_block first. Markup is sanitized with wp_kses_post. Returns { success, block }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => $block_id_prop + array(
			'title'       => array( 'type' => 'string' ),
			'content'     => array( 'type' => 'string', 'description' => __( 'New block markup (replaces the old).', 'wsp-mcp-ai-agents-connector' ) ),
			'status'      => $block_status,
			'sync_status' => $block_sync,
		) ),
		'callback'    => 'wsp_execute_update_block',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/update-block',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_block', array(
		'description' => __( 'Moves a reusable block to the trash (restorable), or with force=true deletes it permanently. Returns { success, id, permanent, used_in, warning } — posts still embedding the block will render nothing for it.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => $block_id_prop + array(
			'force' => array( 'type' => 'boolean', 'description' => __( 'Delete permanently instead of trashing. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_delete_block',
		'capability'  => 'delete_posts',
		'enable_key'  => 'wsp/delete-block',
	) );
	WSP_MCP_Server::register_tool( 'wsp_list_patterns', array(
		'description' => __( 'Lists registered block patterns (from WordPress core, the active theme and plugins; not user-saved reusable blocks — use wsp_list_blocks for those). Returns { patterns: [{ name, title, description, categories, keywords, block_types, content? }], total, returned, categories: [{ name, label }] }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'search'          => array( 'type' => 'string' ),
			'category'        => array( 'type' => 'string', 'description' => __( 'Pattern category slug.', 'wsp-mcp-ai-agents-connector' ) ),
			'include_content' => array( 'type' => 'boolean', 'description' => __( 'Include each pattern\'s block markup (large). Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			'limit'           => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => __( 'Default 50.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_list_patterns',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/list-patterns',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_post_blocks', array(
		'description' => __( 'Reads the block tree of a post, page or custom post type item (via parse_blocks). Returns { post_id, post_type, title, has_blocks, block_count, blocks: [{ blockName, attrs, innerHTML, innerContent, innerBlocks }] }. Whitespace-only freeform chunks are dropped. Pass the same shape back to wsp_update_post_blocks.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
			'post_id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_get_post_blocks',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/get-post-blocks',
	) );
	WSP_MCP_Server::register_tool( 'wsp_update_post_blocks', array(
		'description' => __( 'Replaces a post\'s entire block content. Provide EXACTLY ONE of: "blocks" (array of { blockName, attrs, innerHTML, innerContent, innerBlocks } — the shape wsp_get_post_blocks returns; blockName must be a registered type, see wsp_list_block_types; for a container with inner blocks give innerContent as HTML strings with one null per inner block, e.g. ["<div class=\\"wp-block-group\\">", null, "</div>"]) or "content" (raw block markup string). Markup is sanitized with wp_kses_post. This replaces ALL content, so read the current blocks first; WordPress keeps the previous version as a revision. Returns { success, post_id, block_count, revisions, link }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
			'post_id' => array( 'type' => 'integer' ),
			'blocks'  => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
			'content' => array( 'type' => 'string', 'description' => __( 'Raw block markup (alternative to blocks).', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_update_post_blocks',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/update-post-blocks',
	) );
	WSP_MCP_Server::register_tool( 'wsp_list_block_types', array(
		'description' => __( 'Lists registered block types (core/*, plugin and theme blocks). Returns { block_types: [{ name, title, category, description, parent, is_dynamic, attributes? }], total, returned }. Use it to find valid blockName values and attribute names for wsp_update_post_blocks.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'search'             => array( 'type' => 'string' ),
			'namespace'          => array( 'type' => 'string', 'description' => 'e.g. "core".' ),
			'include_attributes' => array( 'type' => 'boolean', 'description' => __( 'Include attribute names, types and defaults. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			'limit'              => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => __( 'Default 200.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_list_block_types',
		'capability'  => 'edit_posts',
		'enable_key'  => 'wsp/list-block-types',
	) );

	// ---- Redirects & 404 Manager ----
	WSP_MCP_Server::register_tool( 'wsp_list_redirects', array(
		'description' => __( 'Lists URL redirects, newest first. Returns { redirects: [{ id, source, destination, status_code, external, hits, last_hit, note, created_by, created_at }], total, returned, pages, limit }. "source" is a site-relative path; "destination" is a /path or full URL.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'search'   => array( 'type' => 'string', 'description' => __( 'Matches source, destination or note.', 'wsp-mcp-ai-agents-connector' ) ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => __( 'Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
			'page'     => array( 'type' => 'integer', 'minimum' => 1 ),
		) ),
		'callback'    => 'wsp_execute_list_redirects',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/list-redirects',
	) );
	WSP_MCP_Server::register_tool( 'wsp_create_redirect', array(
		'description' => __( 'Creates a redirect that takes effect immediately for every visitor. "source": the old path on this site, e.g. "/old-page" (matched on the path only, case-insensitively, ignoring trailing slashes; no query strings; not "/", /wp-admin, /wp-login.php, /wp-json). "destination": a "/new-page" path or a full http(s) URL — a URL on a DIFFERENT domain is refused unless allow_external=true. status_code 301 (permanent, default; browsers and search engines cache it) or 302 (temporary). Refuses loops and duplicate sources. A redirect overrides any real page at the source path (a warning is returned if one exists). Returns { success, redirect, warning?, notice? }. Tip: use wsp_get_404_logs to find broken URLs worth redirecting.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'source', 'destination' ), 'properties' => array(
			'source'         => array( 'type' => 'string', 'description' => __( 'Old path, e.g. /old-page', 'wsp-mcp-ai-agents-connector' ) ),
			'destination'    => array( 'type' => 'string', 'description' => __( 'New /path or full URL.', 'wsp-mcp-ai-agents-connector' ) ),
			'status_code'    => array( 'type' => 'integer', 'enum' => array( 301, 302 ), 'description' => __( 'Default 301.', 'wsp-mcp-ai-agents-connector' ) ),
			'allow_external' => array( 'type' => 'boolean', 'description' => __( 'Permit a destination on another domain. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			'note'           => array( 'type' => 'string', 'description' => __( 'Optional reminder of why (max 255).', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_create_redirect',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/create-redirect',
	) );
	WSP_MCP_Server::register_tool( 'wsp_delete_redirect', array(
		'description' => __( 'Deletes a redirect by id (from wsp_list_redirects). Visitors who cached a 301 in their browser may keep being redirected for a while. Returns { success, deleted }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
			'id' => array( 'type' => 'integer' ),
		) ),
		'callback'    => 'wsp_execute_delete_redirect',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/delete-redirect',
	) );
	WSP_MCP_Server::register_tool( 'wsp_get_404_logs', array(
		'description' => __( 'Lists URLs that visitors requested but were not found (404), aggregated per path. Recording is active only while this tool is enabled, so an empty result right after enabling is normal. Returns { entries: [{ id, path, hits, first_seen, last_seen, referrer, user_agent, redirect_id (set when a redirect already covers the path) }], returned, total_paths, total_hits, tracking_since }. Paths only — query strings are stripped and no IP addresses are stored. Entries expire after 30 days.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'limit'           => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => __( 'Default 50.', 'wsp-mcp-ai-agents-connector' ) ),
			'orderby'         => array( 'type' => 'string', 'enum' => array( 'recent', 'hits' ), 'description' => __( 'recent (default) or hits.', 'wsp-mcp-ai-agents-connector' ) ),
			'search'          => array( 'type' => 'string', 'description' => __( 'Substring of the path.', 'wsp-mcp-ai-agents-connector' ) ),
			'min_hits'        => array( 'type' => 'integer', 'minimum' => 1 ),
			'days'            => array( 'type' => 'integer', 'minimum' => 1, 'description' => __( 'Only paths seen in the last N days.', 'wsp-mcp-ai-agents-connector' ) ),
			'unresolved_only' => array( 'type' => 'boolean', 'description' => __( 'Hide paths that already have a redirect.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_get_404_logs',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/get-404-logs',
	) );
	WSP_MCP_Server::register_tool( 'wsp_clear_404_logs', array(
		'description' => __( 'Deletes recorded 404 entries: one by id, or everything with all=true. Returns { success, deleted }.', 'wsp-mcp-ai-agents-connector' ),
		'inputSchema' => array( 'type' => 'object', 'properties' => array(
			'id'  => array( 'type' => 'integer', 'description' => __( 'Entry id from wsp_get_404_logs.', 'wsp-mcp-ai-agents-connector' ) ),
			'all' => array( 'type' => 'boolean', 'description' => __( 'Clear the whole log.', 'wsp-mcp-ai-agents-connector' ) ),
		) ),
		'callback'    => 'wsp_execute_clear_404_logs',
		'capability'  => 'manage_options',
		'enable_key'  => 'wsp/clear-404-logs',
	) );

	// ---- Yoast SEO (only when Yoast is active) ----
	if ( function_exists( 'wsp_yoast_is_active' ) && wsp_yoast_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_yoast_get_seo', array(
			'description' => __( 'Get Yoast SEO title, meta description, and focus keyphrase for any post type including WooCommerce products.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Post or product ID (returned as "post_id" by the read tools).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_yoast_get_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/yoast-get-seo',
		) );
		WSP_MCP_Server::register_tool( 'wsp_yoast_update_seo', array(
			'description' => __( 'Update Yoast SEO title, meta description, and/or focus keyphrase for any post type including WooCommerce products.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'               => array( 'type' => 'integer', 'description' => __( 'Post or product ID (returned as "post_id" by the read tools).', 'wsp-mcp-ai-agents-connector' ) ),
				'seo_title'        => array( 'type' => 'string' ),
				'meta_description' => array( 'type' => 'string' ),
				'focus_keyphrase'  => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_yoast_update_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/yoast-update-seo',
		) );
		WSP_MCP_Server::register_tool( 'wsp_yoast_get_term_seo', array(
			'description' => __( 'Get Yoast SEO title, meta description, and focus keyphrase for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'term_id', 'taxonomy' ), 'properties' => array(
				'term_id'  => array( 'type' => 'integer', 'description' => __( 'Term ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'taxonomy' => array( 'type' => 'string', 'description' => __( 'Taxonomy slug, e.g. product_cat, product_tag, product_brand.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_yoast_get_term_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/yoast-get-term-seo',
		) );
		WSP_MCP_Server::register_tool( 'wsp_yoast_update_term_seo', array(
			'description' => __( 'Update Yoast SEO title, meta description, and/or focus keyphrase for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'term_id', 'taxonomy' ), 'properties' => array(
				'term_id'          => array( 'type' => 'integer', 'description' => __( 'Term ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'taxonomy'         => array( 'type' => 'string', 'description' => __( 'Taxonomy slug, e.g. product_cat, product_tag, product_brand.', 'wsp-mcp-ai-agents-connector' ) ),
				'seo_title'        => array( 'type' => 'string' ),
				'meta_description' => array( 'type' => 'string' ),
				'focus_keyphrase'  => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_yoast_update_term_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/yoast-update-term-seo',
		) );
	}

	// ---- Rank Math SEO (only when Rank Math is active) ----
	if ( function_exists( 'wsp_rankmath_is_active' ) && wsp_rankmath_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_rankmath_get_seo', array(
			'description' => __( 'Get Rank Math SEO title, meta description, focus keyword, and SEO score for any post type including WooCommerce products.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Post or product ID (returned as "post_id" by the read tools).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_rankmath_get_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/rankmath-get-seo',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_bulk_get_seo', array(
			'description' => __( 'Get Rank Math SEO data for up to 100 posts or products in one call. IDs that are missing or not editable by you are listed in "errors".', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'ids' ), 'properties' => array(
				'ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'maxItems' => 100, 'description' => __( 'Post or product IDs, max 100.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_rankmath_bulk_get_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/rankmath-bulk-get-seo',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_seo_audit', array(
			'description' => __( 'Audit a whole post type (e.g. every product) for items with no Rank Math SEO title, meta description or focus keyword set. Returns catalog-wide "missing_counts" plus a paginated list of the affected items. "Missing" means no value is set on the item itself; Rank Math may still output its global template.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'post_type' => array( 'type' => 'string', 'description' => __( 'Default: product if it exists, otherwise post.', 'wsp-mcp-ai-agents-connector' ) ),
				'status'    => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'pending', 'future', 'private' ), 'description' => __( 'Default publish.', 'wsp-mcp-ai-agents-connector' ) ),
				'missing'   => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'seo_title', 'meta_description', 'focus_keyword' ) ), 'description' => __( 'List items missing any of these fields. Default: all three.', 'wsp-mcp-ai-agents-connector' ) ),
				'per_page'  => array( 'type' => 'integer', 'description' => __( 'Items per page. Default 50, max 200.', 'wsp-mcp-ai-agents-connector' ) ),
				'page'      => array( 'type' => 'integer', 'description' => __( 'Page number. Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_rankmath_seo_audit',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/rankmath-seo-audit',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_update_seo', array(
			'description' => __( 'Update Rank Math SEO title, meta description, focus keyword, canonical URL and robots for any post type including WooCommerce products. Focus keyword accepts multiple comma-separated keywords (first one is the primary). Pass an empty string to clear a field back to the global template. The SEO score is not recalculated: Rank Math only computes it in the editor.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'               => array( 'type' => 'integer', 'description' => __( 'Post or product ID (returned as "post_id" by the read tools).', 'wsp-mcp-ai-agents-connector' ) ),
				'seo_title'        => array( 'type' => 'string' ),
				'meta_description' => array( 'type' => 'string' ),
				'focus_keyword'    => array( 'type' => 'string' ),
				'canonical_url'    => array( 'type' => 'string', 'description' => __( 'Full canonical URL. "" clears it.', 'wsp-mcp-ai-agents-connector' ) ),
				'robots'           => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'index | noindex, nofollow, noarchive, noimageindex, nosnippet. [] restores the default.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_rankmath_update_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/rankmath-update-seo',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_get_term_seo', array(
			'description' => __( 'Get Rank Math SEO title, meta description, focus keyword, and SEO score for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'term_id', 'taxonomy' ), 'properties' => array(
				'term_id'  => array( 'type' => 'integer', 'description' => __( 'Term ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'taxonomy' => array( 'type' => 'string', 'description' => __( 'Taxonomy slug, e.g. product_cat, product_tag, product_brand.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_rankmath_get_term_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/rankmath-get-term-seo',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_update_term_seo', array(
			'description' => __( 'Update Rank Math SEO title, meta description, and/or focus keyword for a taxonomy term (e.g. WooCommerce product_cat, product_tag, product_brand). Pass an empty string to clear a field.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'term_id', 'taxonomy' ), 'properties' => array(
				'term_id'          => array( 'type' => 'integer', 'description' => __( 'Term ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'taxonomy'         => array( 'type' => 'string', 'description' => __( 'Taxonomy slug, e.g. product_cat, product_tag, product_brand.', 'wsp-mcp-ai-agents-connector' ) ),
				'seo_title'        => array( 'type' => 'string' ),
				'meta_description' => array( 'type' => 'string' ),
				'focus_keyword'    => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_rankmath_update_term_seo',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/rankmath-update-term-seo',
		) );
	}

		if ( function_exists( 'wsp_rankmath_is_active' ) && wsp_rankmath_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_rankmath_get_schemas', array(

			'description' => 'Read Rank Math schema records attached to one post, page, product, or schema template. Returns complete nested schema data and each record schema_id.',
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
				'post_id' => array( 'type' => 'integer', 'description' => 'Post, product, page, or Rank Math schema template ID.' ),
				'schema_id' => array( 'type' => 'integer', 'description' => 'Optional metadata ID returned by this tool to read one schema record.' ),
			) ),
			'callback' => 'wsp_execute_rankmath_get_schemas',
			'capability' => 'edit_posts',
			'enable_key' => 'wsp/rankmath-get-schemas',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_create_schema', array(
			'description' => 'Create a Rank Math schema record on one post, page, product, or schema template. Pass the complete schema JSON object, including @type; nested properties and entity identifiers are retained subject to Rank Math sanitization.',
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'schema' ), 'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
				'schema' => array( 'type' => 'object', 'description' => 'Complete JSON-LD schema object. @type is required.' ),
			) ),
			'callback' => 'wsp_execute_rankmath_create_schema',
			'capability' => 'edit_posts',
			'enable_key' => 'wsp/rankmath-create-schema',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_update_schema', array(
			'description' => 'Replace one Rank Math schema record. Supply its schema_id and the complete updated schema object (not a partial patch); read it first to preserve fields and entity identifiers.',
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'schema_id', 'schema' ), 'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
				'schema_id' => array( 'type' => 'integer', 'description' => 'Metadata ID returned by wsp_rankmath_get_schemas.' ),
				'schema' => array( 'type' => 'object', 'description' => 'Complete replacement JSON-LD schema object. @type is required.' ),
			) ),
			'callback' => 'wsp_execute_rankmath_update_schema',
			'capability' => 'edit_posts',
			'enable_key' => 'wsp/rankmath-update-schema',
		) );
		WSP_MCP_Server::register_tool( 'wsp_rankmath_delete_schema', array(
			'description' => 'Delete one Rank Math schema record by its schema_id. Does not turn off schema output for the entire post.',
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'schema_id' ), 'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
				'schema_id' => array( 'type' => 'integer', 'description' => 'Metadata ID returned by wsp_rankmath_get_schemas.' ),
			) ),
			'callback' => 'wsp_execute_rankmath_delete_schema',
			'capability' => 'edit_posts',
			'enable_key' => 'wsp/rankmath-delete-schema',
		) );
	}
// ---- WooCommerce (only when WooCommerce is active) ----	
	if ( class_exists( 'WooCommerce' ) ) {
		WSP_MCP_Server::register_tool( 'wsp_woo_get_products', array(
			'description' => __( 'List products with keyword search, status and missing-image filters and pagination, newest first. Each row shows whether a featured image is set. "total" is the full count of matching products; when "has_more" is true, call again with "next_page" (or "next_offset") to get the rest.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'limit'  => array( 'type' => 'integer', 'description' => __( 'Products per page. Default 10.', 'wsp-mcp-ai-agents-connector' ) ),
				'status' => array( 'type' => 'string', 'description' => __( 'publish | draft | pending | private | any. Default any.', 'wsp-mcp-ai-agents-connector' ) ),
				'search' => array( 'type' => 'string', 'description' => __( 'Keyword matched against product name, description and short description.', 'wsp-mcp-ai-agents-connector' ) ),
				'missing_image' => array( 'type' => 'boolean', 'description' => __( 'Only products with no featured image.', 'wsp-mcp-ai-agents-connector' ) ),
				'page'   => array( 'type' => 'integer', 'description' => __( 'Page number, starting at 1. Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
				'offset' => array( 'type' => 'integer', 'description' => __( 'Number of products to skip. Overrides page when set.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_get_products',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/woo-get-products',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_get_product', array(
			'description' => __( 'Get one product with everything the create and update tools can set: prices and sale dates, status, slug, stock, shipping weight, dimensions and class, tax, linked products, categories, tags, brands, attributes and images.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Product ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_get_product',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/woo-get-product',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_create_product', array(
			'description' => __( 'Create a new simple or variable product in the store.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'name', 'regular_price' ), 'properties' => wsp_mcp_woo_product_field_schema() + array(
				'name'              => array( 'type' => 'string', 'description' => __( 'Product name.', 'wsp-mcp-ai-agents-connector' ) ),
				'regular_price'     => array( 'type' => 'string', 'description' => __( 'Regular price.', 'wsp-mcp-ai-agents-connector' ) ),
				'sale_price'        => array( 'type' => 'string', 'description' => __( 'Sale/discount price (optional).', 'wsp-mcp-ai-agents-connector' ) ),
				'description'       => array( 'type' => 'string', 'description' => __( 'Full product description (long description).', 'wsp-mcp-ai-agents-connector' ) ),
				'short_description' => array( 'type' => 'string', 'description' => __( 'Product short description shown near the price.', 'wsp-mcp-ai-agents-connector' ) ),
				'sku'               => array( 'type' => 'string', 'description' => __( 'Unique SKU.', 'wsp-mcp-ai-agents-connector' ) ),
				'status'            => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'pending', 'private' ), 'description' => __( 'publish | draft | pending | private. Default draft.', 'wsp-mcp-ai-agents-connector' ) ),
				'slug'              => array( 'type' => 'string', 'description' => __( 'Product URL slug (optional). Default: made from the name.', 'wsp-mcp-ai-agents-connector' ) ),
				'type'          => array( 'type' => 'string', 'description' => __( 'simple | variable. Default simple.', 'wsp-mcp-ai-agents-connector' ) ),
				'image_url'     => array( 'type' => 'string', 'description' => __( 'Direct image URL to download and set as product featured image.', 'wsp-mcp-ai-agents-connector' ) ),
				'attributes'    => array(
					'type' => 'array',
					'description' => __( 'Product attributes (any product type; replaces existing). Custom: {"name":"Color","options":["Red","Blue"]}. Global: {"attribute_id":2,"options":["Red"]} or {"taxonomy":"pa_color",...} (missing terms are created). Optional visible (default true) and variation (default true for variable products, false otherwise).', 'wsp-mcp-ai-agents-connector' ),
					'items' => array(
						'type' => 'object',
						'properties' => array(
							'name'         => array( 'type' => 'string' ),
							'attribute_id' => array( 'type' => 'integer' ),
							'taxonomy'     => array( 'type' => 'string' ),
							'options'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
							'visible'      => array( 'type' => 'boolean' ),
							'variation'    => array( 'type' => 'boolean' ),
						)
					)
				),
				'stock_qty'     => array( 'type' => 'integer', 'description' => __( 'Manage stock quantity.', 'wsp-mcp-ai-agents-connector' ) ),
				'categories'    => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Product category term IDs (see wsp_woo_get_product_categories). Replaces existing.', 'wsp-mcp-ai-agents-connector' ) ),
				'tags'          => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Product tag term IDs (see wsp_woo_get_product_tags). Replaces existing.', 'wsp-mcp-ai-agents-connector' ) ),
				'brands'        => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ), 'description' => __( 'Product brands (product_brand taxonomy) as brand IDs, slugs or names, e.g. ["FNIRSI"] (see wsp_woo_get_product_brands). Brands must already exist.', 'wsp-mcp-ai-agents-connector' ) ),
				'gallery_image_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Product gallery images: media library image IDs in display order (upload with wsp_upload_media_from_url first). The featured image is set separately with image_url.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_create_product',
			'capability'  => 'publish_posts',
			'enable_key'  => 'wsp/woo-create-product',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_create_variation', array(
			'description' => __( 'Creates a variation for an existing variable product.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'parent_id', 'regular_price', 'attributes' ), 'properties' => wsp_mcp_woo_product_field_schema( true ) + array(
				'stock_qty' => array( 'type' => 'integer', 'description' => __( 'Manage stock quantity.', 'wsp-mcp-ai-agents-connector' ) ),
				'parent_id'     => array( 'type' => 'integer', 'description' => __( 'The ID of the parent variable product.', 'wsp-mcp-ai-agents-connector' ) ),
				'regular_price' => array( 'type' => 'string', 'description' => __( 'Variation regular price.', 'wsp-mcp-ai-agents-connector' ) ),
				'sale_price'    => array( 'type' => 'string', 'description' => __( 'Variation sale/discount price (optional).', 'wsp-mcp-ai-agents-connector' ) ),
				'sku'           => array( 'type' => 'string', 'description' => __( 'Variation unique SKU.', 'wsp-mcp-ai-agents-connector' ) ),
				'image_url'     => array( 'type' => 'string', 'description' => __( 'Direct image URL to download for this specific variation.', 'wsp-mcp-ai-agents-connector' ) ),
				'attributes'    => array( 'type' => 'object', 'description' => __( 'Key-value pairs of attributes, e.g. {"size": "large", "color": "blue"}', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_create_variation',
			'capability'  => 'publish_posts',
			'enable_key'  => 'wsp/woo-create-variation',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_update_product', array(
			'description' => __( 'Update an existing product details.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => wsp_mcp_woo_product_field_schema() + array(
				'id'                => array( 'type' => 'integer', 'description' => __( 'The ID of the product to update.', 'wsp-mcp-ai-agents-connector' ) ),
				'name'              => array( 'type' => 'string', 'description' => __( 'Product name.', 'wsp-mcp-ai-agents-connector' ) ),
				'status'            => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'pending', 'private' ), 'description' => __( 'publish | draft | pending | private.', 'wsp-mcp-ai-agents-connector' ) ),
				'slug'              => array( 'type' => 'string', 'description' => __( 'Product URL slug, e.g. "blue-cotton-shirt". Changing it changes the product link. If another product uses it, WordPress adds a number; the saved slug is returned.', 'wsp-mcp-ai-agents-connector' ) ),
				'regular_price'     => array( 'type' => 'string', 'description' => __( 'Regular price.', 'wsp-mcp-ai-agents-connector' ) ),
				'sale_price'        => array( 'type' => 'string', 'description' => __( 'Sale/discount price.', 'wsp-mcp-ai-agents-connector' ) ),
				'description'       => array( 'type' => 'string', 'description' => __( 'Full product description (long description).', 'wsp-mcp-ai-agents-connector' ) ),
				'short_description' => array( 'type' => 'string', 'description' => __( 'Product short description shown near the price.', 'wsp-mcp-ai-agents-connector' ) ),
				'sku'               => array( 'type' => 'string', 'description' => __( 'Unique SKU.', 'wsp-mcp-ai-agents-connector' ) ),
				'stock_qty'     => array( 'type' => 'integer', 'description' => __( 'Manage stock quantity.', 'wsp-mcp-ai-agents-connector' ) ),
				'categories'    => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Product category term IDs (see wsp_woo_get_product_categories). Replaces existing.', 'wsp-mcp-ai-agents-connector' ) ),
				'tags'          => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Product tag term IDs (see wsp_woo_get_product_tags). Replaces existing.', 'wsp-mcp-ai-agents-connector' ) ),
				'brands'        => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ), 'description' => __( 'Product brands (product_brand taxonomy) as brand IDs, slugs or names, e.g. ["FNIRSI"] (see wsp_woo_get_product_brands). Brands must already exist. Replaces existing; [] removes all brands.', 'wsp-mcp-ai-agents-connector' ) ),
				'gallery_image_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Product gallery images: media library image IDs in display order (upload with wsp_upload_media_from_url first). Replaces the whole gallery; [] removes all gallery images. The featured image is not changed.', 'wsp-mcp-ai-agents-connector' ) ),
				'attributes'    => array( 'type' => 'array', 'description' => __( 'Replace product attributes (same format as wsp_woo_create_product).', 'wsp-mcp-ai-agents-connector' ), 'items' => array( 'type' => 'object' ) ),
				'image_url'     => array( 'type' => 'string', 'description' => __( 'Direct image URL to download and replace featured image.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_update_product',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-update-product',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_list_orders', array(
			'description' => __( 'List recent orders with status filtering.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'limit'  => array( 'type' => 'integer', 'description' => __( 'Number of orders. Default 10.', 'wsp-mcp-ai-agents-connector' ) ),
				'status' => array( 'type' => 'string', 'description' => __( 'any | processing | completed | pending.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_list_orders',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-list-orders',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_update_order_status', array(
			'description' => __( 'Update the status of an order.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id', 'status' ), 'properties' => array(
				'id'     => array( 'type' => 'integer', 'description' => __( 'Order ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'status' => array( 'type' => 'string', 'description' => __( 'pending | processing | on-hold | completed | cancelled | refunded.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_update_order_status',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-update-order-status',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_refund_order', array(
			'description' => __( 'Create a full or partial refund for an order.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'order_id', 'amount' ), 'properties' => array(
				'order_id' => array( 'type' => 'integer', 'description' => __( 'The ID of the order to refund.', 'wsp-mcp-ai-agents-connector' ) ),
				'amount'   => array( 'type' => 'string', 'description' => __( 'Refund amount, e.g. 10.50.', 'wsp-mcp-ai-agents-connector' ) ),
				'reason'   => array( 'type' => 'string', 'description' => __( 'Reason for refund.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_refund_order',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-refund-order',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_create_coupon', array(
			'description' => __( 'Create a new coupon code (percentage or fixed discount).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'code', 'amount' ), 'properties' => array(
				'code'          => array( 'type' => 'string', 'description' => __( 'Coupon code name, e.g. SUMMER20.', 'wsp-mcp-ai-agents-connector' ) ),
				'amount'        => array( 'type' => 'string', 'description' => __( 'Discount amount, e.g. 20 or 15.50.', 'wsp-mcp-ai-agents-connector' ) ),
				'discount_type' => array( 'type' => 'string', 'description' => __( 'percent | fixed_cart | fixed_product. Default percent.', 'wsp-mcp-ai-agents-connector' ) ),
				'expiry_date'   => array( 'type' => 'string', 'description' => __( 'Expiry date format YYYY-MM-DD (optional).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_create_coupon',
			'capability' => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-create-coupon',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_list_coupons', array(
			'description' => __( 'List all active store coupons with usage stats.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'limit' => array( 'type' => 'integer', 'description' => __( 'Number of coupons to fetch. Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_list_coupons',
			'capability' => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-list-coupons',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_create_order_note', array(
			'description' => __( 'Add a note to an existing order (internal or customer-facing).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id', 'note' ), 'properties' => array(
				'id'        => array( 'type' => 'integer', 'description' => __( 'Order ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'note'      => array( 'type' => 'string', 'description' => __( 'The note text.', 'wsp-mcp-ai-agents-connector' ) ),
				'is_public' => array( 'type' => 'boolean', 'description' => __( 'True to make the note visible to the customer (email/account), false for internal only.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_create_order_note',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-create-order-note',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_list_customers', array(
			'description' => __( 'List registered customers with billing details.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'limit' => array( 'type' => 'integer', 'description' => __( 'Number of customers to list. Default 10.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_list_customers',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-list-customers',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_report_sales', array(
			'description' => __( 'Get sales, orders, net revenue, and average order value reports.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'days' => array( 'type' => 'integer', 'description' => __( 'Number of past days to report. Default 30.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_report_sales',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-report-sales',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_get_low_stock', array(
			'description' => __( 'Inspect and list products running low on stock.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'threshold' => array( 'type' => 'integer', 'description' => __( 'Stock alert threshold. Default 10.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_get_low_stock',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/woo-get-low-stock',
		) );
		WSP_MCP_Server::register_tool( 'wsp_woo_moderate_review', array(
			'description' => __( 'Approve, spam, trash, or reply to product reviews.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id', 'action' ), 'properties' => array(
				'id'         => array( 'type' => 'integer', 'description' => __( 'The review/comment ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'action'     => array( 'type' => 'string', 'description' => __( 'approve | spam | trash | reply', 'wsp-mcp-ai-agents-connector' ) ),
				'reply_text' => array( 'type' => 'string', 'description' => __( 'The reply text content (required only for reply action).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_woo_moderate_review',
			'capability'  => 'manage_woocommerce',
			'enable_key'  => 'wsp/woo-moderate-review',
		) );
		wsp_mcp_register_defs( wsp_mcp_woo_admin_tool_defs() ); // v2.9.5: delete / taxonomy / attributes / settings / tax / shipping / gateways
	}

	// ---- Elementor (only when Elementor is active) ----
	if ( function_exists( 'wsp_elementor_is_active' ) && wsp_elementor_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_elementor_list_pages', array(
			'description' => __( 'Lists pages/posts built with Elementor.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'post_type' => array( 'type' => 'string' ),
				'status'    => array( 'type' => 'string' ),
				'per_page'  => array( 'type' => 'integer' ),
			) ),
			'callback'    => 'wsp_execute_elementor_list_pages',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-list-pages',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_get_page', array(
			'description' => __( 'Get the element tree of an Elementor page by post ID.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
			) ),
			'callback'    => 'wsp_execute_elementor_get_page',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-get-page',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_get_element', array(
			'description' => __( 'Get all settings for a specific element by post ID and element ID.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'element_id' ), 'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_elementor_get_element',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-get-element',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_find_element', array(
			'description' => __( 'Find elements on a page by widget type or settings content.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
				'post_id'     => array( 'type' => 'integer' ),
				'widget_type' => array( 'type' => 'string' ),
				'search'      => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_elementor_find_element',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-find-element',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_list_templates', array(
			'description' => __( 'List Elementor saved templates from the library.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'type'     => array( 'type' => 'string' ),
				'per_page' => array( 'type' => 'integer' ),
			) ),
			'callback'    => 'wsp_execute_elementor_list_templates',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-list-templates',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_update_element', array(
			'description' => __( 'Update settings for a widget or container by element ID.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'element_id', 'settings' ), 'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
				'settings'   => array( 'type' => 'object' ),
			) ),
			'callback'    => 'wsp_execute_elementor_update_element',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-update-element',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_add_widget', array(
			'description' => __( 'Add a widget to a container or column on an Elementor page.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'widget_type' ), 'properties' => array(
				'post_id'      => array( 'type' => 'integer' ),
				'widget_type'  => array( 'type' => 'string' ),
				'container_id' => array( 'type' => 'string' ),
				'settings'     => array( 'type' => 'object' ),
				'position'     => array( 'type' => 'integer' ),
			) ),
			'callback'    => 'wsp_execute_elementor_add_widget',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-add-widget',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_add_container', array(
			'description' => __( 'Add a layout container or section to an Elementor page.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
				'post_id'   => array( 'type' => 'integer' ),
				'type'      => array( 'type' => 'string' ),
				'parent_id' => array( 'type' => 'string' ),
				'settings'  => array( 'type' => 'object' ),
				'position'  => array( 'type' => 'integer' ),
			) ),
			'callback'    => 'wsp_execute_elementor_add_container',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-add-container',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_remove_element', array(
			'description' => __( 'Remove a widget or container from an Elementor page by element ID.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'element_id' ), 'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_elementor_remove_element',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-remove-element',
		) );

		// -- Advanced Design Tools (v2.6.5) --
		WSP_MCP_Server::register_tool( 'wsp_elementor_get_active_kit', array(
			'description' => __( 'Retrieve global fonts, color palette, and layout from the active Elementor kit.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_elementor_get_active_kit',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-get-active-kit',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_update_active_kit', array(
			'description' => __( 'Update colors and layout settings in the active Elementor kit.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'system_colors'           => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'description' => __( 'Array of {title, color, _id} color objects.', 'wsp-mcp-ai-agents-connector' ) ),
				'container_width'         => array( 'type' => 'object', 'description' => __( 'Container width setting object.', 'wsp-mcp-ai-agents-connector' ) ),
				'space_between_widgets'   => array( 'type' => 'string', 'description' => __( 'Space between widgets value.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_elementor_update_active_kit',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/elementor-update-active-kit',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_regenerate_css', array(
			'description' => __( 'Clear and regenerate all Elementor CSS cache files.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_elementor_regenerate_css',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/elementor-regenerate-css',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_get_widget_schema', array(
			'description' => __( 'Get control schema for a widget type — margins, padding, background, typography, etc.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'widget_type' ), 'properties' => array(
				'widget_type' => array( 'type' => 'string', 'description' => __( 'Elementor widget slug (e.g. heading, button, image, text-editor).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_elementor_get_widget_schema',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-get-widget-schema',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_duplicate_element', array(
			'description' => __( 'Clone a widget or container with new unique IDs recursively.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'element_id' ), 'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
				'parent_id'  => array( 'type' => 'string', 'description' => __( 'Optional parent to place the clone into.', 'wsp-mcp-ai-agents-connector' ) ),
				'position'   => array( 'type' => 'integer', 'description' => __( 'Optional insertion position.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_elementor_duplicate_element',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-duplicate-element',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_move_element', array(
			'description' => __( 'Reposition an element to a different parent or index position.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'element_id' ), 'properties' => array(
				'post_id'       => array( 'type' => 'integer' ),
				'element_id'    => array( 'type' => 'string' ),
				'new_parent_id' => array( 'type' => 'string', 'description' => __( 'Target parent element ID (null = root).', 'wsp-mcp-ai-agents-connector' ) ),
				'position'      => array( 'type' => 'integer', 'description' => __( 'Target index position.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_elementor_move_element',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-move-element',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_convert_css', array(
			'description' => __( 'Parse CSS rules into Elementor-compatible settings structure.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'css' ), 'properties' => array(
				'css' => array( 'type' => 'object', 'description' => __( 'CSS key-value map (e.g. {"padding": "20px 10px", "background-color": "#ff0000"}).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_elementor_convert_css',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-convert-css',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_get_page_settings', array(
			'description' => __( 'Read global page config like template, background, and custom CSS.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
			) ),
			'callback'    => 'wsp_execute_elementor_get_page_settings',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-get-page-settings',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_update_page_settings', array(
			'description' => __( 'Update page template (canvas/full-width) and page-level settings.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array(
				'post_id'          => array( 'type' => 'integer' ),
				'page_template'    => array( 'type' => 'string', 'description' => __( 'elementor_canvas | elementor_header_footer | default.', 'wsp-mcp-ai-agents-connector' ) ),
				'hide_title'       => array( 'type' => 'boolean', 'description' => __( 'Hide page title.', 'wsp-mcp-ai-agents-connector' ) ),
				'content_width'    => array( 'type' => 'object', 'description' => __( 'Content width {unit, size}.', 'wsp-mcp-ai-agents-connector' ) ),
				'background_color' => array( 'type' => 'string', 'description' => __( 'Page background color.', 'wsp-mcp-ai-agents-connector' ) ),
				'settings'         => array( 'type' => 'object', 'description' => __( 'Additional page settings to merge.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_elementor_update_page_settings',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-update-page-settings',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_copy_styles', array(
			'description' => __( 'Copy style settings from a source element to a destination element.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_id', 'source_id', 'destination_id' ), 'properties' => array(
				'post_id'        => array( 'type' => 'integer' ),
				'source_id'      => array( 'type' => 'string', 'description' => __( 'Element ID to copy styles from.', 'wsp-mcp-ai-agents-connector' ) ),
				'destination_id' => array( 'type' => 'string', 'description' => __( 'Element ID to apply styles to.', 'wsp-mcp-ai-agents-connector' ) ),
				'merge'          => array( 'type' => 'boolean', 'description' => __( 'Merge with existing settings (true) or overwrite (false). Default: false.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_elementor_copy_styles',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-copy-styles',
		) );
		WSP_MCP_Server::register_tool( 'wsp_elementor_get_breakpoints', array(
			'description' => __( 'Read responsive breakpoint values from Elementor configuration.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_elementor_get_breakpoints',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/elementor-get-breakpoints',
		) );
	}

	// ---- Advanced Custom Fields (only when ACF is active) ----
	if ( function_exists( 'wsp_acf_is_active' ) && wsp_acf_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_acf_list_field_groups', array(
			'description' => __( 'List all registered custom field groups.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_acf_list_field_groups',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-list-field-groups',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_get_field_group', array(
			'description' => __( 'Retrieve configuration parameters of a specific field group by key.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'key' ), 'properties' => array(
				'key' => array( 'type' => 'string', 'description' => __( 'Field group key (e.g. group_60a5b2).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_acf_get_field_group',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-get-field-group',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_create_field_group', array(
			'description' => __( 'Create a brand new custom field group configuration.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'title' ), 'properties' => array(
				'title'    => array( 'type' => 'string' ),
				'key'      => array( 'type' => 'string', 'description' => __( 'Optional group key structure.', 'wsp-mcp-ai-agents-connector' ) ),
				'fields'   => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
				'location' => array( 'type' => 'array', 'items' => array( 'type' => 'array' ) ),
				'active'   => array( 'type' => 'boolean' ),
			) ),
			'callback'    => 'wsp_execute_acf_create_field_group',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-create-field-group',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_update_field_group', array(
			'description' => __( 'Update location rules or active parameters of a field group.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'key' ), 'properties' => array(
				'key'      => array( 'type' => 'string' ),
				'title'    => array( 'type' => 'string' ),
				'location' => array( 'type' => 'array', 'items' => array( 'type' => 'array' ) ),
				'active'   => array( 'type' => 'boolean' ),
			) ),
			'callback'    => 'wsp_execute_acf_update_field_group',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-update-field-group',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_delete_field_group', array(
			'description' => __( 'Permanently delete or trash a field group by its key.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'key' ), 'properties' => array(
				'key' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_delete_field_group',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-delete-field-group',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_import_field_groups', array(
			'description' => __( 'Import field groups config structure programmatically from JSON parameters.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'json_data' ), 'properties' => array(
				'json_data' => array( 'type' => 'string', 'description' => __( 'JSON payload of group configurations.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_acf_import_field_groups',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-import-field-groups',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_list_fields', array(
			'description' => __( 'List all custom fields declared inside a specific field group.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'group_key' ), 'properties' => array(
				'group_key' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_list_fields',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-list-fields',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_get_field', array(
			'description' => __( 'Get full configurations and rules of a single field key.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'field_key' ), 'properties' => array(
				'field_key' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_get_field',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-get-field',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_create_field', array(
			'description' => __( 'Inject a new custom field config inside an existing group configuration.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'field_config' ), 'properties' => array(
				'field_config' => array( 'type' => 'object', 'description' => __( 'Field parameter details (name, type, parent, instructions etc.)', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_acf_create_field',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-create-field',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_update_field_config', array(
			'description' => __( 'Modify attribute settings for a single field configuration parameters.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'field_key', 'config' ), 'properties' => array(
				'field_key' => array( 'type' => 'string' ),
				'config'    => array( 'type' => 'object' ),
			) ),
			'callback'    => 'wsp_execute_acf_update_field_config',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-update-field-config',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_delete_field', array(
			'description' => __( 'Delete config mapping of a field configuration.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'field_key' ), 'properties' => array(
				'field_key' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_delete_field',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-delete-field',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_duplicate_field', array(
			'description' => __( 'Duplicate an existing field config mapping.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'field_key' ), 'properties' => array(
				'field_key' => array( 'type' => 'string' ),
				'parent_id' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_duplicate_field',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-duplicate-field',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_sync_fields', array(
			'description' => __( 'Sync database structures with local filesystem JSON config records.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_acf_sync_fields',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-sync-fields',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_get_value_deep', array(
			'description' => __( 'Deep read custom field values with dot-notation pathing support (e.g. key.0.subkey).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'target_id', 'field_name' ), 'properties' => array(
				'target_id'   => array( 'type' => 'string', 'description' => __( 'Target selector or ID (e.g. 101, "options", "user_1", "term_5")', 'wsp-mcp-ai-agents-connector' ) ),
				'target_type' => array( 'type' => 'string', 'description' => __( 'post | page | user | term | option', 'wsp-mcp-ai-agents-connector' ) ),
				'field_name'  => array( 'type' => 'string' ),
				'path'        => array( 'type' => 'string', 'description' => __( 'Dot-notation nested index selector (e.g. "repeater.0.text_field")', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_acf_get_value_deep',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-get-value-deep',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_update_value_deep', array(
			'description' => __( 'Deep write custom field values supporting array indices with dot-notation (e.g. repeater.0.key).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'target_id', 'field_name', 'value' ), 'properties' => array(
				'target_id'   => array( 'type' => 'string' ),
				'target_type' => array( 'type' => 'string' ),
				'field_name'  => array( 'type' => 'string' ),
				'path'        => array( 'type' => 'string' ),
				'value'       => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_update_value_deep',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-update-value-deep',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_delete_value', array(
			'description' => __( 'Delete specific key field metadata value.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'target_id', 'field_name' ), 'properties' => array(
				'target_id'   => array( 'type' => 'string' ),
				'target_type' => array( 'type' => 'string' ),
				'field_name'  => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_delete_value',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-delete-value',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_get_all_values', array(
			'description' => __( 'Get all raw field values mapped on any object.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'target_id' ), 'properties' => array(
				'target_id'   => array( 'type' => 'string' ),
				'target_type' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_get_all_values',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-get-all-values',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_bulk_update_values', array(
			'description' => __( 'Bulk update array values instantly.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'target_id', 'fields' ), 'properties' => array(
				'target_id'   => array( 'type' => 'string' ),
				'target_type' => array( 'type' => 'string' ),
				'fields'      => array( 'type' => 'object', 'description' => __( 'Key-value maps of fields structure.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_acf_bulk_update_values',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-bulk-update-values',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_get_field_object', array(
			'description' => __( 'Return both config parameter object and loaded values.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'target_id', 'field_selector' ), 'properties' => array(
				'target_id'      => array( 'type' => 'string' ),
				'target_type'    => array( 'type' => 'string' ),
				'field_selector' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_get_field_object',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-get-field-object',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_list_post_types', array(
			'description' => __( 'List registered post types.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_acf_list_post_types',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-list-post-types',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_create_post_type', array(
			'description' => __( 'Programmatically register brand new WordPress Post Type.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'post_type_slug', 'singular_name', 'plural_name' ), 'properties' => array(
				'post_type_slug' => array( 'type' => 'string' ),
				'singular_name'  => array( 'type' => 'string' ),
				'plural_name'    => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_create_post_type',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-create-post-type',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_list_taxonomies', array(
			'description' => __( 'List taxonomies structure.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_acf_list_taxonomies',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-list-taxonomies',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_create_taxonomy', array(
			'description' => __( 'Programmatically register brand new WordPress taxonomy.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'taxonomy_slug', 'singular_name', 'plural_name', 'post_types' ), 'properties' => array(
				'taxonomy_slug' => array( 'type' => 'string' ),
				'singular_name' => array( 'type' => 'string' ),
				'plural_name'   => array( 'type' => 'string' ),
				'post_types'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			) ),
			'callback'    => 'wsp_execute_acf_create_taxonomy',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-create-taxonomy',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_list_options_pages', array(
			'description' => __( 'List registered global options views.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_acf_list_options_pages',
			'capability'  => 'edit_posts',
			'enable_key'  => 'wsp/acf-list-options-pages',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_create_options_page', array(
			'description' => __( 'Programmatically register global ACF Options Page.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'page_title' ), 'properties' => array(
				'page_title' => array( 'type' => 'string' ),
				'menu_title' => array( 'type' => 'string' ),
				'menu_slug'  => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_create_options_page',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-create-options-page',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_get_option_value', array(
			'description' => __( 'Read global option value metadata.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'field_name' ), 'properties' => array(
				'field_name' => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_get_option_value',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-get-option-value',
		) );
		WSP_MCP_Server::register_tool( 'wsp_acf_update_option_value', array(
			'description' => __( 'Write option values globally.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'field_name', 'value' ), 'properties' => array(
				'field_name' => array( 'type' => 'string' ),
				'value'      => array( 'type' => 'string' ),
			) ),
			'callback'    => 'wsp_execute_acf_update_option_value',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/acf-update-option-value',
		) );
	}


	// ---- Ultimate Addons for Elementor ----
	if ( function_exists( 'wsp_uae_is_active' ) && wsp_uae_is_active() ) {
		$uae_tools = array(
			'widgets_activate' => array('cap'=>'manage_options', 'schema'=>array('required'=>array('widget_slug'),'properties'=>array('widget_slug'=>array('type'=>'string','description'=>__( 'Widget slug to activate', 'wsp-mcp-ai-agents-connector' ))))),
			'widgets_deactivate' => array('cap'=>'manage_options', 'schema'=>array('required'=>array('widget_slug'),'properties'=>array('widget_slug'=>array('type'=>'string','description'=>__( 'Widget slug to deactivate', 'wsp-mcp-ai-agents-connector' ))))),
			'widgets_list' => array('cap'=>'edit_posts', 'schema'=>array()),
			'widgets_bulk_toggle' => array('cap'=>'manage_options', 'schema'=>array('properties'=>array('disable_all'=>array('type'=>'boolean','description'=>__( 'True to disable all, false to enable all', 'wsp-mcp-ai-agents-connector' ))))),
			'widgets_deactivate_unused' => array('cap'=>'manage_options', 'schema'=>array()),
			'widgets_get_usage' => array('cap'=>'edit_posts', 'schema'=>array()),
			'templates_list' => array('cap'=>'edit_posts', 'schema'=>array('properties'=>array('type'=>array('type'=>'string'),'per_page'=>array('type'=>'integer')))),
			'templates_create' => array('cap'=>'publish_posts', 'schema'=>array('required'=>array('title'),'properties'=>array('title'=>array('type'=>'string'),'type'=>array('type'=>'string')))),
			'templates_delete' => array('cap'=>'delete_posts', 'schema'=>array('required'=>array('id'),'properties'=>array('id'=>array('type'=>'integer')))),
			'templates_duplicate' => array('cap'=>'publish_posts', 'schema'=>array('required'=>array('id'),'properties'=>array('id'=>array('type'=>'integer')))),
			'active_get' => array('cap'=>'edit_posts', 'schema'=>array('properties'=>array('type'=>array('type'=>'string'),'per_page'=>array('type'=>'integer')))),
			'templates_get' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('id'),'properties'=>array('id'=>array('type'=>'integer')))),
			'templates_update' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('id'),'properties'=>array('id'=>array('type'=>'integer'),'title'=>array('type'=>'string')))),
			'templates_restore' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('id'),'properties'=>array('id'=>array('type'=>'integer')))),
			'shortcode_render' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('shortcode'),'properties'=>array('shortcode'=>array('type'=>'string')))),
			'pages_list' => array('cap'=>'edit_posts', 'schema'=>array()),
			'pages_create' => array('cap'=>'publish_posts', 'schema'=>array('required'=>array('title'),'properties'=>array('title'=>array('type'=>'string'),'content'=>array('type'=>'string')))),
			'pages_delete' => array('cap'=>'delete_posts', 'schema'=>array('required'=>array('id'),'properties'=>array('id'=>array('type'=>'integer')))),
			'pages_restore' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('id'),'properties'=>array('id'=>array('type'=>'integer')))),
			'pages_update_meta' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('id','meta_key','meta_value'),'properties'=>array('id'=>array('type'=>'integer'),'meta_key'=>array('type'=>'string'),'meta_value'=>array('type'=>'string')))),
			'pages_update_status' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('id','status'),'properties'=>array('id'=>array('type'=>'integer'),'status'=>array('type'=>'string')))),
			'builder_get_structure' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id'),'properties'=>array('post_id'=>array('type'=>'integer')))),
			'builder_add_section' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id'),'properties'=>array('post_id'=>array('type'=>'integer')))),
			'builder_insert_widget' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id','widget_type'),'properties'=>array('post_id'=>array('type'=>'integer'),'widget_type'=>array('type'=>'string')))),
			'builder_update_widget' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id','element_id','settings'),'properties'=>array('post_id'=>array('type'=>'integer'),'element_id'=>array('type'=>'string'),'settings'=>array('type'=>'object')))),
			'builder_remove_element' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id','element_id'),'properties'=>array('post_id'=>array('type'=>'integer'),'element_id'=>array('type'=>'string')))),
			'builder_move_element' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id','element_id','position'),'properties'=>array('post_id'=>array('type'=>'integer'),'element_id'=>array('type'=>'string'),'position'=>array('type'=>'integer')))),
			'builder_add_column' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id'),'properties'=>array('post_id'=>array('type'=>'integer'),'parent_id'=>array('type'=>'string')))),
			'builder_build' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('post_id','json_tree'),'properties'=>array('post_id'=>array('type'=>'integer'),'json_tree'=>array('type'=>'string')))),
			'builder_regenerate_css' => array('cap'=>'manage_options', 'schema'=>array()),
			'maintenance_clear_cache' => array('cap'=>'manage_options', 'schema'=>array()),
			'builder_undo' => array('cap'=>'edit_posts', 'schema'=>array('properties'=>array('post_id'=>array('type'=>'integer','description'=>__( 'Post ID to revert changes for.', 'wsp-mcp-ai-agents-connector' ))))),
			'builder_get_schema' => array('cap'=>'edit_posts', 'schema'=>array('properties'=>array('widget_type'=>array('type'=>'string','description'=>__( 'Elementor widget slug (e.g. heading, hfe-page-title).', 'wsp-mcp-ai-agents-connector' ))))),
			'builder_list_widget_types' => array('cap'=>'edit_posts', 'schema'=>array()),
			'settings_get' => array('cap'=>'manage_options', 'schema'=>array()),
			'settings_update' => array('cap'=>'manage_options', 'schema'=>array('required'=>array('settings'),'properties'=>array('settings'=>array('type'=>'string')))),
			'info_get' => array('cap'=>'edit_posts', 'schema'=>array()),
			'pro_features' => array('cap'=>'edit_posts', 'schema'=>array()),
			'extensions_list' => array('cap'=>'edit_posts', 'schema'=>array()),
			'extensions_toggle' => array('cap'=>'manage_options', 'schema'=>array('required'=>array('extension','status'),'properties'=>array('extension'=>array('type'=>'string'),'status'=>array('type'=>'boolean')))),
			'theme_get_info' => array('cap'=>'edit_posts', 'schema'=>array()),
			'theme_set_method' => array('cap'=>'manage_options', 'schema'=>array('required'=>array('method'),'properties'=>array('method'=>array('type'=>'string')))),
			'design_system_get_tokens' => array('cap'=>'edit_posts', 'schema'=>array()),
			'display_rules_get_locations' => array('cap'=>'edit_posts', 'schema'=>array()),
			'display_rules_update' => array('cap'=>'edit_posts', 'schema'=>array('required'=>array('template_id','rule'),'properties'=>array('template_id'=>array('type'=>'integer'),'rule'=>array('type'=>'string')))),
		);

		foreach ($uae_tools as $slug => $config) {
			if (empty($config['schema'])) {
				$schema = $obj;
			} else {
				$schema = array('type'=>'object');
				if (isset($config['schema']['required'])) {
					$schema['required'] = $config['schema']['required'];
				}
				$schema['properties'] = isset($config['schema']['properties']) ? $config['schema']['properties'] : new stdClass();
			}
			$key = 'uae-' . str_replace('_', '-', $slug);
			WSP_MCP_Server::register_tool( 'wsp_uae_' . $slug, array(
				'description' => sprintf( /* translators: 1: str replace slug. */ __( 'UAE Tool: %s', 'wsp-mcp-ai-agents-connector' ), str_replace('_', ' ', $slug) ),
				'inputSchema' => $schema,
				'callback'    => 'wsp_execute_uae_' . $slug,
				'capability'  => $config['cap'],
				'enable_key'  => 'wsp/' . $key,
			) );
		}
	}

	// ---- Gravity Forms (only when Gravity Forms is active) ----
	if ( function_exists( 'wsp_gravity_is_active' ) && wsp_gravity_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_gravity_list_forms', array(
			'description' => __( 'Lists all Gravity Forms (ID, title, date, active status, entry count).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_gravity_list_forms',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-list-forms',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_get_form', array(
			'description' => __( 'Retrieves full JSON structure of a form (fields, labels, types, choices, rules).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_get_form',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-get-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_create_form', array(
			'description' => __( 'Creates a new Gravity Form structure with title and optional fields.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'title' ), 'properties' => array(
				'title'       => array( 'type' => 'string', 'description' => __( 'Form title.', 'wsp-mcp-ai-agents-connector' ) ),
				'description' => array( 'type' => 'string', 'description' => __( 'Form description.', 'wsp-mcp-ai-agents-connector' ) ),
				'fields'      => array( 'type' => 'array', 'description' => __( 'Array of field objects per Gravity Forms schema.', 'wsp-mcp-ai-agents-connector' ) ),
				'button_text' => array( 'type' => 'string', 'description' => __( 'Submit button text. Default: Submit.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_create_form',
			'capability'  => 'gravityforms_create_form',
			'enable_key'  => 'wsp/gravity-create-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_update_form', array(
			'description' => __( 'Updates form properties, fields, or active status.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'          => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'title'       => array( 'type' => 'string', 'description' => __( 'New form title.', 'wsp-mcp-ai-agents-connector' ) ),
				'description' => array( 'type' => 'string', 'description' => __( 'New form description.', 'wsp-mcp-ai-agents-connector' ) ),
				'is_active'   => array( 'type' => 'boolean', 'description' => __( 'Whether the form is active.', 'wsp-mcp-ai-agents-connector' ) ),
				'fields'      => array( 'type' => 'array', 'description' => __( 'Updated fields array per Gravity Forms schema.', 'wsp-mcp-ai-agents-connector' ) ),
				'button_text' => array( 'type' => 'string', 'description' => __( 'Submit button text.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_update_form',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-update-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_delete_form', array(
			'description' => __( 'Deletes or trashes a Gravity Form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_delete_form',
			'capability'  => 'gravityforms_delete_forms',
			'enable_key'  => 'wsp/gravity-delete-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_list_entries', array(
			'description' => __( 'Lists submissions/leads for a specific form (paginated).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id' ), 'properties' => array(
				'form_id'  => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'per_page' => array( 'type' => 'integer', 'description' => __( 'Number of entries. Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
				'page'     => array( 'type' => 'integer', 'description' => __( 'Page number. Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
				'status'   => array( 'type' => 'string', 'description' => __( 'active | spam | trash | all.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_list_entries',
			'capability'  => 'gravityforms_view_entries',
			'enable_key'  => 'wsp/gravity-list-entries',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_get_entry', array(
			'description' => __( 'Retrieves complete submission details by entry ID.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Entry ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_get_entry',
			'capability'  => 'gravityforms_view_entries',
			'enable_key'  => 'wsp/gravity-get-entry',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_update_entry', array(
			'description' => __( 'Updates field values or status (read/unread/starred) inside an entry.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'          => array( 'type' => 'integer', 'description' => __( 'Entry ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'is_read'     => array( 'type' => 'boolean', 'description' => __( 'Mark entry as read (true) or unread (false).', 'wsp-mcp-ai-agents-connector' ) ),
				'is_starred'  => array( 'type' => 'boolean', 'description' => __( 'Star (true) or unstar (false) the entry.', 'wsp-mcp-ai-agents-connector' ) ),
				'status'      => array( 'type' => 'string', 'description' => __( 'active | spam | trash.', 'wsp-mcp-ai-agents-connector' ) ),
				'fields'      => array( 'type' => 'object', 'description' => __( 'Key-value map of field IDs to new values.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_update_entry',
			'capability'  => 'gravityforms_edit_entries',
			'enable_key'  => 'wsp/gravity-update-entry',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_delete_entry', array(
			'description' => __( 'Trashes or permanently deletes an entry.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'        => array( 'type' => 'integer', 'description' => __( 'Entry ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'permanent' => array( 'type' => 'boolean', 'description' => __( 'True for permanent deletion, false to move to trash. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_delete_entry',
			'capability'  => 'gravityforms_delete_entries',
			'enable_key'  => 'wsp/gravity-delete-entry',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_get_notifications', array(
			'description' => __( 'Gets notification settings (emails, feeds) for a form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id' ), 'properties' => array(
				'form_id' => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_get_notifications',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-get-notifications',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_get_confirmations', array(
			'description' => __( 'Gets confirmation settings (thank-you messages, redirects) for a form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id' ), 'properties' => array(
				'form_id' => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_get_confirmations',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-get-confirmations',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_create_notification', array(
			'description' => __( 'Creates a new email notification for a form (to, subject, message, from, etc.).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id' ), 'properties' => array(
				'form_id'   => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'name'      => array( 'type' => 'string', 'description' => __( 'Notification name.', 'wsp-mcp-ai-agents-connector' ) ),
				'to'        => array( 'type' => 'string', 'description' => __( 'Send to email. Default: {admin_email}.', 'wsp-mcp-ai-agents-connector' ) ),
				'to_type'   => array( 'type' => 'string', 'description' => __( 'email | field | hidden. Default: email.', 'wsp-mcp-ai-agents-connector' ) ),
				'subject'   => array( 'type' => 'string', 'description' => __( 'Email subject. Supports merge tags.', 'wsp-mcp-ai-agents-connector' ) ),
				'message'   => array( 'type' => 'string', 'description' => __( 'Email body. Default: {all_fields}.', 'wsp-mcp-ai-agents-connector' ) ),
				'from'      => array( 'type' => 'string', 'description' => __( 'From email.', 'wsp-mcp-ai-agents-connector' ) ),
				'from_name' => array( 'type' => 'string', 'description' => __( 'From name.', 'wsp-mcp-ai-agents-connector' ) ),
				'reply_to'  => array( 'type' => 'string', 'description' => __( 'Reply-to email.', 'wsp-mcp-ai-agents-connector' ) ),
				'bcc'       => array( 'type' => 'string', 'description' => __( 'BCC recipients.', 'wsp-mcp-ai-agents-connector' ) ),
				'event'     => array( 'type' => 'string', 'description' => __( 'Trigger event. Default: form_submission.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_create_notification',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-create-notification',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_update_notification', array(
			'description' => __( 'Updates an existing notification (to, subject, message, active status, etc.).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id', 'notification_id' ), 'properties' => array(
				'form_id'         => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'notification_id' => array( 'type' => 'string', 'description' => __( 'Notification ID to update.', 'wsp-mcp-ai-agents-connector' ) ),
				'name'            => array( 'type' => 'string', 'description' => __( 'New name.', 'wsp-mcp-ai-agents-connector' ) ),
				'to'              => array( 'type' => 'string', 'description' => __( 'Recipient email.', 'wsp-mcp-ai-agents-connector' ) ),
				'to_type'         => array( 'type' => 'string', 'description' => __( 'email | field | hidden.', 'wsp-mcp-ai-agents-connector' ) ),
				'subject'         => array( 'type' => 'string', 'description' => __( 'Email subject.', 'wsp-mcp-ai-agents-connector' ) ),
				'message'         => array( 'type' => 'string', 'description' => __( 'Email body.', 'wsp-mcp-ai-agents-connector' ) ),
				'from'            => array( 'type' => 'string', 'description' => __( 'From email.', 'wsp-mcp-ai-agents-connector' ) ),
				'from_name'       => array( 'type' => 'string', 'description' => __( 'From name.', 'wsp-mcp-ai-agents-connector' ) ),
				'reply_to'        => array( 'type' => 'string', 'description' => __( 'Reply-to email.', 'wsp-mcp-ai-agents-connector' ) ),
				'bcc'             => array( 'type' => 'string', 'description' => __( 'BCC recipients.', 'wsp-mcp-ai-agents-connector' ) ),
				'event'           => array( 'type' => 'string', 'description' => __( 'Trigger event.', 'wsp-mcp-ai-agents-connector' ) ),
				'is_active'       => array( 'type' => 'boolean', 'description' => __( 'Enable/disable notification.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_update_notification',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-update-notification',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_delete_notification', array(
			'description' => __( 'Deletes a notification from a form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id', 'notification_id' ), 'properties' => array(
				'form_id'         => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'notification_id' => array( 'type' => 'string', 'description' => __( 'Notification ID to delete.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_delete_notification',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-delete-notification',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_create_confirmation', array(
			'description' => __( 'Creates a confirmation (thank-you message, redirect, or page) for a form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id' ), 'properties' => array(
				'form_id'      => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'name'         => array( 'type' => 'string', 'description' => __( 'Confirmation name.', 'wsp-mcp-ai-agents-connector' ) ),
				'type'         => array( 'type' => 'string', 'description' => __( 'message | page | redirect. Default: message.', 'wsp-mcp-ai-agents-connector' ) ),
				'message'      => array( 'type' => 'string', 'description' => __( 'Thank-you message (for type=message).', 'wsp-mcp-ai-agents-connector' ) ),
				'url'          => array( 'type' => 'string', 'description' => __( 'Redirect URL (for type=redirect).', 'wsp-mcp-ai-agents-connector' ) ),
				'page_id'      => array( 'type' => 'integer', 'description' => __( 'WordPress page ID (for type=page).', 'wsp-mcp-ai-agents-connector' ) ),
				'query_string' => array( 'type' => 'string', 'description' => __( 'URL query string for redirect.', 'wsp-mcp-ai-agents-connector' ) ),
				'is_default'   => array( 'type' => 'boolean', 'description' => __( 'Set as default confirmation.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_create_confirmation',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-create-confirmation',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_update_confirmation', array(
			'description' => __( 'Updates an existing confirmation (message, redirect URL, default status, etc.).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id', 'confirmation_id' ), 'properties' => array(
				'form_id'         => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'confirmation_id' => array( 'type' => 'string', 'description' => __( 'Confirmation ID to update.', 'wsp-mcp-ai-agents-connector' ) ),
				'name'            => array( 'type' => 'string', 'description' => __( 'New name.', 'wsp-mcp-ai-agents-connector' ) ),
				'type'            => array( 'type' => 'string', 'description' => __( 'message | page | redirect.', 'wsp-mcp-ai-agents-connector' ) ),
				'message'         => array( 'type' => 'string', 'description' => __( 'Thank-you message.', 'wsp-mcp-ai-agents-connector' ) ),
				'url'             => array( 'type' => 'string', 'description' => __( 'Redirect URL.', 'wsp-mcp-ai-agents-connector' ) ),
				'page_id'         => array( 'type' => 'integer', 'description' => __( 'WP page ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'query_string'    => array( 'type' => 'string', 'description' => __( 'Query string.', 'wsp-mcp-ai-agents-connector' ) ),
				'is_default'      => array( 'type' => 'boolean', 'description' => __( 'Set as default.', 'wsp-mcp-ai-agents-connector' ) ),
				'is_active'       => array( 'type' => 'boolean', 'description' => __( 'Enable/disable confirmation.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_update_confirmation',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-update-confirmation',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_delete_confirmation', array(
			'description' => __( 'Deletes a confirmation from a form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'form_id', 'confirmation_id' ), 'properties' => array(
				'form_id'         => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'confirmation_id' => array( 'type' => 'string', 'description' => __( 'Confirmation ID to delete.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_delete_confirmation',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-delete-confirmation',
		) );
		WSP_MCP_Server::register_tool( 'wsp_gravity_update_form_settings', array(
			'description' => __( 'Updates form-level settings (label placement, restrictions, scheduling, honeypot, etc.).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'                       => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'label_placement'          => array( 'type' => 'string', 'description' => __( 'top_label | left_label | right_label.', 'wsp-mcp-ai-agents-connector' ) ),
				'description_placement'    => array( 'type' => 'string', 'description' => __( 'above | below.', 'wsp-mcp-ai-agents-connector' ) ),
				'sub_label_placement'      => array( 'type' => 'string', 'description' => __( 'above | below | inline.', 'wsp-mcp-ai-agents-connector' ) ),
				'css_class'                => array( 'type' => 'string', 'description' => __( 'CSS class name for the form wrapper.', 'wsp-mcp-ai-agents-connector' ) ),
				'enable_honeypot'          => array( 'type' => 'boolean', 'description' => __( 'Enable anti-spam honeypot.', 'wsp-mcp-ai-agents-connector' ) ),
				'enable_animation'         => array( 'type' => 'boolean', 'description' => __( 'Enable form animation.', 'wsp-mcp-ai-agents-connector' ) ),
				'limit_entries'            => array( 'type' => 'boolean', 'description' => __( 'Enable entry limit.', 'wsp-mcp-ai-agents-connector' ) ),
				'limit_entries_count'      => array( 'type' => 'integer', 'description' => __( 'Max number of entries.', 'wsp-mcp-ai-agents-connector' ) ),
				'limit_entries_period'     => array( 'type' => 'string', 'description' => __( 'day | week | month | year | total.', 'wsp-mcp-ai-agents-connector' ) ),
				'limit_entries_message'    => array( 'type' => 'string', 'description' => __( 'Message when limit reached.', 'wsp-mcp-ai-agents-connector' ) ),
				'schedule_form'            => array( 'type' => 'boolean', 'description' => __( 'Enable form scheduling.', 'wsp-mcp-ai-agents-connector' ) ),
				'schedule_start'           => array( 'type' => 'string', 'description' => __( 'Start date/time (e.g. 2026-01-01 00:00).', 'wsp-mcp-ai-agents-connector' ) ),
				'schedule_end'             => array( 'type' => 'string', 'description' => __( 'End date/time.', 'wsp-mcp-ai-agents-connector' ) ),
				'schedule_pending_message' => array( 'type' => 'string', 'description' => __( 'Message before schedule starts.', 'wsp-mcp-ai-agents-connector' ) ),
				'schedule_message'         => array( 'type' => 'string', 'description' => __( 'Message after schedule ends.', 'wsp-mcp-ai-agents-connector' ) ),
				'require_login'            => array( 'type' => 'boolean', 'description' => __( 'Require user to be logged in.', 'wsp-mcp-ai-agents-connector' ) ),
				'require_login_message'    => array( 'type' => 'string', 'description' => __( 'Message if not logged in.', 'wsp-mcp-ai-agents-connector' ) ),
				'save_enabled'             => array( 'type' => 'boolean', 'description' => __( 'Enable Save & Continue.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_gravity_update_form_settings',
			'capability'  => 'gravityforms_edit_forms',
			'enable_key'  => 'wsp/gravity-update-form-settings',
		) );
	}

	// ---- Contact Form 7 (only when CF7 is active) ----
	if ( function_exists( 'wsp_cf7_is_active' ) && wsp_cf7_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_cf7_list_forms', array(
			'description' => __( 'Lists all Contact Form 7 forms with ID, title, and shortcode.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_cf7_list_forms',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-list-forms',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_get_form', array(
			'description' => __( 'Retrieves full CF7 form structure (markup, mail config, messages, tags).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_get_form',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-get-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_create_form', array(
			'description' => __( 'Creates a new Contact Form 7 form with title and optional markup/properties.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'title' ), 'properties' => array(
				'title'       => array( 'type' => 'string', 'description' => __( 'Form title.', 'wsp-mcp-ai-agents-connector' ) ),
				'locale'      => array( 'type' => 'string', 'description' => __( 'Locale code (e.g. en_US).', 'wsp-mcp-ai-agents-connector' ) ),
				'form_markup' => array( 'type' => 'string', 'description' => __( 'Custom form markup HTML.', 'wsp-mcp-ai-agents-connector' ) ),
				'mail'        => array( 'type' => 'object', 'description' => __( 'Mail settings key-value pairs.', 'wsp-mcp-ai-agents-connector' ) ),
				'messages'    => array( 'type' => 'object', 'description' => __( 'Custom messages key-value pairs.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_create_form',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-create-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_update_form', array(
			'description' => __( 'Updates an existing CF7 form markup, mail settings, or messages.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'                   => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'title'                => array( 'type' => 'string', 'description' => __( 'New form title.', 'wsp-mcp-ai-agents-connector' ) ),
				'locale'               => array( 'type' => 'string', 'description' => __( 'Locale code.', 'wsp-mcp-ai-agents-connector' ) ),
				'form_markup'          => array( 'type' => 'string', 'description' => __( 'Updated form markup.', 'wsp-mcp-ai-agents-connector' ) ),
				'mail'                 => array( 'type' => 'object', 'description' => __( 'Updated mail settings.', 'wsp-mcp-ai-agents-connector' ) ),
				'mail_2'               => array( 'type' => 'object', 'description' => __( 'Updated mail (2) settings.', 'wsp-mcp-ai-agents-connector' ) ),
				'messages'             => array( 'type' => 'object', 'description' => __( 'Updated messages.', 'wsp-mcp-ai-agents-connector' ) ),
				'additional_settings'  => array( 'type' => 'string', 'description' => __( 'Additional settings text.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_update_form',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-update-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_delete_form', array(
			'description' => __( 'Trashes or permanently deletes a Contact Form 7 form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'        => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'permanent' => array( 'type' => 'boolean', 'description' => __( 'True for permanent delete, false to move to trash. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_delete_form',
			'capability'  => 'wpcf7_delete_contact_forms',
			'enable_key'  => 'wsp/cf7-delete-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_list_entries', array(
			'description' => __( 'Lists Flamingo-stored form submissions (requires Flamingo plugin).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'form_id'  => array( 'type' => 'integer', 'description' => __( 'Form ID to filter by.', 'wsp-mcp-ai-agents-connector' ) ),
				'per_page' => array( 'type' => 'integer', 'description' => __( 'Number of entries. Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
				'page'     => array( 'type' => 'integer', 'description' => __( 'Page number. Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
				'status'   => array( 'type' => 'string', 'description' => __( 'publish | spam | trash | all.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_list_entries',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-list-entries',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_get_entry', array(
			'description' => __( 'Retrieves full details of a single Flamingo submission by ID.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Entry ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_get_entry',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-get-entry',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_validate_form', array(
			'description' => __( 'Runs the built-in configuration validator to check for email/syntax errors.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_validate_form',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-validate-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_get_integrations', array(
			'description' => __( 'Lists active integration modules and reCAPTCHA configuration status.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_cf7_get_integrations',
			'capability'  => 'manage_options',
			'enable_key'  => 'wsp/cf7-get-integrations',
		) );
		WSP_MCP_Server::register_tool( 'wsp_cf7_moderate_entry', array(
			'description' => __( 'Mark a Flamingo submission as spam, unspam, trash, or untrash.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id', 'action' ), 'properties' => array(
				'id'     => array( 'type' => 'integer', 'description' => __( 'Entry ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'action' => array( 'type' => 'string', 'description' => __( 'spam | unspam | trash | untrash.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_cf7_moderate_entry',
			'capability'  => 'wpcf7_edit_contact_forms',
			'enable_key'  => 'wsp/cf7-moderate-entry',
		) );
	}

	// ---- WPForms (only when WPForms is active) ----
	if ( function_exists( 'wsp_wpforms_is_active' ) && wsp_wpforms_is_active() ) {
		WSP_MCP_Server::register_tool( 'wsp_wpforms_list_forms', array(
			'description' => __( 'Lists all WPForms with ID, title, date, status, and field count.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_wpforms_list_forms',
			'capability'  => 'wpforms_view_forms',
			'enable_key'  => 'wsp/wpforms-list-forms',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_get_form', array(
			'description' => __( 'Retrieves full WPForms structure (fields, settings, payments).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_get_form',
			'capability'  => 'wpforms_view_forms',
			'enable_key'  => 'wsp/wpforms-get-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_describe_schema', array(
			'description' => __( 'Returns supported field types and editable attributes to guide AI on create/update field actions.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => $obj,
			'callback'    => 'wsp_execute_wpforms_describe_schema',
			'capability'  => 'wpforms_view_forms',
			'enable_key'  => 'wsp/wpforms-describe-schema',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_get_form_stats', array(
			'description' => __( 'Fetch entry counts and analytics (Pro entry stats).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Form ID (optional; omit for global stats).', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_get_form_stats',
			'capability'  => 'wpforms_view_forms',
			'enable_key'  => 'wsp/wpforms-get-form-stats',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_create_form', array(
			'description' => __( 'Creates a new WPForms form with fields, settings, and notification email.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'title' ), 'properties' => array(
				'title'       => array( 'type' => 'string', 'description' => __( 'Form title.', 'wsp-mcp-ai-agents-connector' ) ),
				'description' => array( 'type' => 'string', 'description' => __( 'Form description.', 'wsp-mcp-ai-agents-connector' ) ),
				'fields'      => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'description' => __( 'Array of field objects.', 'wsp-mcp-ai-agents-connector' ) ),
				'submit_text' => array( 'type' => 'string', 'description' => __( 'Submit button text. Default: Submit.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_create_form',
			'capability'  => 'wpforms_edit_forms',
			'enable_key'  => 'wsp/wpforms-create-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_update_form_settings', array(
			'description' => __( 'Update form settings (title, description, submit text, AJAX, anti-spam).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'                     => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'title'                  => array( 'type' => 'string', 'description' => __( 'Form title.', 'wsp-mcp-ai-agents-connector' ) ),
				'description'            => array( 'type' => 'string', 'description' => __( 'Form description.', 'wsp-mcp-ai-agents-connector' ) ),
				'submit_text'            => array( 'type' => 'string', 'description' => __( 'Submit button text.', 'wsp-mcp-ai-agents-connector' ) ),
				'submit_text_processing' => array( 'type' => 'string', 'description' => __( 'Text shown while submitting.', 'wsp-mcp-ai-agents-connector' ) ),
				'antispam'               => array( 'type' => 'boolean', 'description' => __( 'Enable anti-spam honeypot.', 'wsp-mcp-ai-agents-connector' ) ),
				'ajax_submit'            => array( 'type' => 'boolean', 'description' => __( 'Enable AJAX submission.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_update_form_settings',
			'capability'  => 'wpforms_edit_forms',
			'enable_key'  => 'wsp/wpforms-update-form-settings',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_add_field', array(
			'description' => __( 'Add a new field to an existing form with auto-assigned ID.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id', 'type', 'label' ), 'properties' => array(
				'id'          => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'type'        => array( 'type' => 'string', 'description' => __( 'Field type (use wpforms-describe-schema to see options).', 'wsp-mcp-ai-agents-connector' ) ),
				'label'       => array( 'type' => 'string', 'description' => __( 'Field label.', 'wsp-mcp-ai-agents-connector' ) ),
				'required'    => array( 'type' => 'boolean', 'description' => __( 'Make field required.', 'wsp-mcp-ai-agents-connector' ) ),
				'description' => array( 'type' => 'string', 'description' => __( 'Field description text.', 'wsp-mcp-ai-agents-connector' ) ),
				'placeholder' => array( 'type' => 'string', 'description' => __( 'Placeholder text.', 'wsp-mcp-ai-agents-connector' ) ),
				'css'         => array( 'type' => 'string', 'description' => __( 'CSS class.', 'wsp-mcp-ai-agents-connector' ) ),
				'choices'     => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'description' => __( 'Array of {label, value} for choice fields.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_add_field',
			'capability'  => 'wpforms_edit_forms',
			'enable_key'  => 'wsp/wpforms-add-field',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_update_field', array(
			'description' => __( 'Update a field label, description, required status, or choices.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id', 'field_id' ), 'properties' => array(
				'id'          => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'field_id'    => array( 'type' => 'string', 'description' => __( 'Field ID (e.g. "0", "1").', 'wsp-mcp-ai-agents-connector' ) ),
				'label'       => array( 'type' => 'string', 'description' => __( 'Field label.', 'wsp-mcp-ai-agents-connector' ) ),
				'required'    => array( 'type' => 'boolean', 'description' => __( 'Make field required.', 'wsp-mcp-ai-agents-connector' ) ),
				'description' => array( 'type' => 'string', 'description' => __( 'Field description.', 'wsp-mcp-ai-agents-connector' ) ),
				'placeholder' => array( 'type' => 'string', 'description' => __( 'Placeholder text.', 'wsp-mcp-ai-agents-connector' ) ),
				'css'         => array( 'type' => 'string', 'description' => __( 'CSS class.', 'wsp-mcp-ai-agents-connector' ) ),
				'choices'     => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'description' => __( 'Array of {label, value} for choice fields.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_update_field',
			'capability'  => 'wpforms_edit_forms',
			'enable_key'  => 'wsp/wpforms-update-field',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_delete_form', array(
			'description' => __( 'Trashes or permanently deletes a WPForms form.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'        => array( 'type' => 'integer', 'description' => __( 'Form ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'permanent' => array( 'type' => 'boolean', 'description' => __( 'True for permanent deletion. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_delete_form',
			'capability'  => 'wpforms_edit_forms',
			'enable_key'  => 'wsp/wpforms-delete-form',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_list_entries', array(
			'description' => __( 'Lists submission entries for a form (requires WPForms Pro).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'properties' => array(
				'id'       => array( 'type' => 'integer', 'description' => __( 'Form ID to filter by.', 'wsp-mcp-ai-agents-connector' ) ),
				'per_page' => array( 'type' => 'integer', 'description' => __( 'Number of entries. Default 20.', 'wsp-mcp-ai-agents-connector' ) ),
				'page'     => array( 'type' => 'integer', 'description' => __( 'Page number. Default 1.', 'wsp-mcp-ai-agents-connector' ) ),
				'status'   => array( 'type' => 'string', 'description' => __( 'publish | trash | all.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_list_entries',
			'capability'  => 'wpforms_view_entries',
			'enable_key'  => 'wsp/wpforms-list-entries',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_get_entry', array(
			'description' => __( 'Retrieves full details and field values of a single entry.', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'description' => __( 'Entry ID.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_get_entry',
			'capability'  => 'wpforms_view_entries',
			'enable_key'  => 'wsp/wpforms-get-entry',
		) );
		WSP_MCP_Server::register_tool( 'wsp_wpforms_delete_entry', array(
			'description' => __( 'Trashes or permanently deletes a submission entry (Pro).', 'wsp-mcp-ai-agents-connector' ),
			'inputSchema' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id'        => array( 'type' => 'integer', 'description' => __( 'Entry ID.', 'wsp-mcp-ai-agents-connector' ) ),
				'permanent' => array( 'type' => 'boolean', 'description' => __( 'True for permanent deletion. Default false.', 'wsp-mcp-ai-agents-connector' ) ),
			) ),
			'callback'    => 'wsp_execute_wpforms_delete_entry',
			'capability'  => 'wpforms_edit_entries',
			'enable_key'  => 'wsp/wpforms-delete-entry',
		) );
	}

	/**
	 * Allow add-ons to register additional native MCP tools.
	 *
	 * @param string $server_class The WSP_MCP_Server class name.
	 */
	do_action( 'wsp_mcp_register_tools', 'WSP_MCP_Server' );
}
