<?php
/**
 * Table-driven definitions for the v2.9.5 WooCommerce store-management and plugin-management tools.
 *
 * One table feeds BOTH wsp_mcp_ability_registry() (admin toggles) and wsp_mcp_register_native_tools()
 * (MCP registration), so the two can never drift apart. Row shape:
 *   tool => [ label, description, access (read|write), capability, props, required ]
 * props: name => [ type, description ] — type is i|s|b|o|ia|sa (integer, string, boolean, object,
 * integer[], string[]).
 * Ability key is derived: wsp_woo_get_tax_classes -> wsp/woo-get-tax-classes.
 * Callback is derived:    wsp_woo_get_tax_classes -> wsp_execute_woo_get_tax_classes.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function wsp_mcp_woo_admin_tool_defs() {
	$id    = array( 'i', 'Item ID.' );
	$force = array( 'b', 'Must be true: this item cannot be trashed and is deleted permanently.' );
	$term  = array(
		'name'        => array( 's', 'Name.' ),
		'slug'        => array( 's', 'Slug (optional).' ),
		'description' => array( 's', 'Description (optional).' ),
	);
	$rate  = array(
		'country'  => array( 's', '2-letter ISO country code, e.g. US. Empty = all.' ),
		'state'    => array( 's', 'State code, e.g. CA.' ),
		'postcode' => array( 's', 'Postcode(s), ";"-separated, wildcards allowed.' ),
		'city'     => array( 's', 'City name(s), ";"-separated.' ),
		'rate'     => array( 's', 'Tax rate percentage 0-100, e.g. "7.5".' ),
		'name'     => array( 's', 'Rate label shown to customers, e.g. VAT.' ),
		'priority' => array( 'i', 'Priority (>=1).' ),
		'compound' => array( 'b', 'Compound on top of other taxes.' ),
		'shipping' => array( 'b', 'Apply to shipping.' ),
		'class'    => array( 's', 'Tax class slug ("" = standard).' ),
	);
	$method_settings = array( 'o', 'Method settings key/value, e.g. {"title":"Flat rate","cost":"10"}.' );
	$cap_woo = 'manage_woocommerce';
	$cap_admin = 'manage_options';

	return array(
		// ---- Delete ----
		'wsp_woo_delete_product'   => array( 'Delete WooCommerce Product', 'Move a product (simple, variable or variation) to the trash, or permanently delete with force=true.', 'write', $cap_woo, array( 'id' => $id, 'force' => array( 'b', 'true = permanent delete. Default false = trash.' ) ), array( 'id' ) ),
		'wsp_woo_delete_variation' => array( 'Delete Product Variation', 'Trash or permanently delete (force=true) one variation of a variable product.', 'write', $cap_woo, array( 'product_id' => array( 'i', 'Parent product ID.' ), 'variation_id' => array( 'i', 'Variation ID.' ), 'force' => array( 'b', 'true = permanent delete. Default false = trash.' ) ), array( 'product_id', 'variation_id' ) ),
		'wsp_woo_delete_coupon'    => array( 'Delete WooCommerce Coupon', 'Trash a coupon, or permanently delete with force=true.', 'write', $cap_woo, array( 'id' => $id, 'force' => array( 'b', 'true = permanent delete. Default false = trash.' ) ), array( 'id' ) ),
		'wsp_woo_delete_category'  => array( 'Delete Product Category', 'Permanently delete a product category (force=true required; terms have no trash). Products are not deleted.', 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),
		'wsp_woo_delete_tag'       => array( 'Delete Product Tag', 'Permanently delete a product tag (force=true required; terms have no trash).', 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),

		// ---- Categories / tags ----
		'wsp_woo_get_product_categories'  => array( 'List Product Categories', 'List product categories (id, name, slug, parent, count, image_id).', 'read', $cap_woo, array( 'search' => array( 's', 'Search term.' ), 'per_page' => array( 'i', '1-100, default 100.' ), 'page' => array( 'i', 'Page number.' ) ), array() ),
		'wsp_woo_create_product_category' => array( 'Create Product Category', 'Create a product category.', 'write', $cap_woo, $term + array( 'parent' => array( 'i', 'Parent category ID.' ), 'image_id' => array( 'i', 'Media library attachment ID.' ) ), array( 'name' ) ),
		'wsp_woo_update_product_category' => array( 'Update Product Category', 'Update a product category (name, slug, parent, description, image).', 'write', $cap_woo, array( 'id' => $id ) + $term + array( 'parent' => array( 'i', 'Parent category ID (0 = top level).' ), 'image_id' => array( 'i', 'Attachment ID (0 removes the image).' ) ), array( 'id' ) ),
		'wsp_woo_get_product_tags'        => array( 'List Product Tags', 'List product tags.', 'read', $cap_woo, array( 'search' => array( 's', 'Search term.' ), 'per_page' => array( 'i', '1-100, default 100.' ), 'page' => array( 'i', 'Page number.' ) ), array() ),
		'wsp_woo_update_product_tag'      => array( 'Update Product Tag', 'Update a product tag (name, slug, description). Returns the updated tag.', 'write', $cap_woo, array( 'id' => $id ) + $term, array( 'id' ) ),
		'wsp_woo_assign_product_tags'     => array( 'Assign Product Tags (bulk)', 'Add, replace or remove tags on many products at once. Tags can be given as IDs and/or names (unknown names are created). Max 200 products per call. Returns per-product results.', 'write', $cap_woo, array( 'product_ids' => array( 'ia', 'Product IDs (max 200).' ), 'tag_ids' => array( 'ia', 'Existing product tag IDs.' ), 'tag_names' => array( 'sa', 'Tag names; missing ones are created.' ), 'mode' => array( 's', 'add (default) | replace | remove.' ) ), array( 'product_ids' ) ),
		'wsp_woo_create_product_tag'      => array( 'Create Product Tag', 'Create a product tag.', 'write', $cap_woo, $term, array( 'name' ) ),
		'wsp_woo_get_product_brands'      => array( 'List Product Brands', 'List product brands (product_brand taxonomy): id, name, slug, parent, description, count. Set a product\'s brand with the "brands" field of wsp_woo_create_product / wsp_woo_update_product.', 'read', $cap_woo, array( 'search' => array( 's', 'Search term.' ), 'per_page' => array( 'i', '1-100, default 100.' ), 'page' => array( 'i', 'Page number.' ) ), array() ),

		// ---- Attributes ----
		'wsp_woo_get_attributes'        => array( 'List Product Attributes', 'List global product attributes (e.g. Color, Size) with their taxonomy names.', 'read', $cap_woo, array(), array() ),
		'wsp_woo_create_attribute'      => array( 'Create Product Attribute', 'Create a global product attribute.', 'write', $cap_woo, array( 'name' => array( 's', 'Attribute name.' ), 'slug' => array( 's', 'Slug (optional).' ), 'type' => array( 's', 'select | text. Default select.' ), 'order_by' => array( 's', 'menu_order | name | name_num | id.' ), 'has_archives' => array( 'b', 'Enable archives.' ) ), array( 'name' ) ),
		'wsp_woo_update_attribute'      => array( 'Update Product Attribute', 'Update a global product attribute.', 'write', $cap_woo, array( 'id' => $id, 'name' => array( 's', 'Name.' ), 'slug' => array( 's', 'Slug.' ), 'type' => array( 's', 'select | text.' ), 'order_by' => array( 's', 'menu_order | name | name_num | id.' ), 'has_archives' => array( 'b', 'Enable archives.' ) ), array( 'id' ) ),
		'wsp_woo_delete_attribute'      => array( 'Delete Product Attribute', 'Permanently delete a global attribute and all its terms (force=true required).', 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),
		'wsp_woo_get_attribute_terms'   => array( 'List Attribute Terms', 'List the terms (e.g. Red, Blue) of a global attribute.', 'read', $cap_woo, array( 'attribute_id' => array( 'i', 'Attribute ID.' ), 'search' => array( 's', 'Search term.' ) ), array( 'attribute_id' ) ),
		'wsp_woo_create_attribute_term' => array( 'Create Attribute Term', 'Add a term to a global attribute.', 'write', $cap_woo, array( 'attribute_id' => array( 'i', 'Attribute ID.' ), 'name' => array( 's', 'Term name.' ), 'slug' => array( 's', 'Slug (optional).' ) ), array( 'attribute_id', 'name' ) ),
		'wsp_woo_delete_attribute_term' => array( 'Delete Attribute Term', 'Permanently delete an attribute term (force=true required).', 'write', $cap_woo, array( 'attribute_id' => array( 'i', 'Attribute ID.' ), 'id' => array( 'i', 'Term ID.' ), 'force' => $force ), array( 'attribute_id', 'id', 'force' ) ),

		// ---- Settings ----
		'wsp_woo_get_settings'    => array( 'Get WooCommerce Settings', 'Read WooCommerce settings for a group: general (currency, position, separators, store address, selling/shipping countries, enable taxes), products, tax, shipping, checkout, account, email. Returns id, label, type, default and value only; dropdown choices (countries, currencies) are omitted unless include_options=true (each dropdown then shows options_count). Use setting_id / setting_ids to fetch just the settings you need, e.g. woocommerce_currency. Secret values are masked.', 'read', $cap_admin, array( 'group' => array( 's', 'general | products | tax | shipping | checkout | account | email.' ), 'setting_id' => array( 's', 'Return only this setting, e.g. woocommerce_currency or woocommerce_default_country.' ), 'setting_ids' => array( 'sa', 'Return only these settings.' ), 'include_options' => array( 'b', 'Include the full options list of select/multiselect settings. Default false. Best combined with setting_id; if the response would exceed ~50,000 characters, options are dropped and truncated_options:true is returned.' ) ), array( 'group' ) ),
		'wsp_woo_update_settings' => array( 'Update WooCommerce Settings', 'Update WooCommerce settings in a group. Use option ids exactly as returned by wsp_woo_get_settings, e.g. {"woocommerce_currency":"EUR","woocommerce_calc_taxes":"yes"}.', 'write', $cap_admin, array( 'group' => array( 's', 'general | products | tax | shipping | checkout | account | email.' ), 'settings' => array( 'o', 'Option id => value pairs.' ) ), array( 'group', 'settings' ) ),

		// ---- Tax ----
		'wsp_woo_get_tax_classes' => array( 'Get Tax Classes', 'List tax classes and whether taxes are enabled; optionally include configured tax rates.', 'read', $cap_woo, array( 'include_rates' => array( 'b', 'Also return up to 100 tax rates.' ) ), array() ),
		'wsp_woo_create_tax_rate' => array( 'Create Tax Rate', 'Create a tax rate.', 'write', $cap_woo, $rate, array( 'rate' ) ),
		'wsp_woo_update_tax_rate' => array( 'Update Tax Rate', 'Update a tax rate.', 'write', $cap_woo, array( 'id' => $id ) + $rate, array( 'id' ) ),
		'wsp_woo_delete_tax_rate' => array( 'Delete Tax Rate', 'Permanently delete a tax rate (force=true required).', 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),

		// ---- Shipping ----
		'wsp_woo_get_shipping_zones'     => array( 'Get Shipping Zones', 'List shipping zones with their locations and methods.', 'read', $cap_woo, array(), array() ),
		'wsp_woo_create_shipping_zone'   => array( 'Create Shipping Zone', 'Create a shipping zone. locations: "US", "US:CA", "postcode:90210", "continent:EU".', 'write', $cap_woo, array( 'name' => array( 's', 'Zone name.' ), 'locations' => array( 'sa', 'Location codes.' ) ), array( 'name' ) ),
		'wsp_woo_update_shipping_zone'   => array( 'Update Shipping Zone', 'Update a shipping zone name, order and locations. When locations is provided it REPLACES the existing list ([] clears it). Each location is {code, type} with type country, state, postcode or continent (strings like "US:CA" also work). Zone 0 cannot be edited.', 'write', $cap_woo, array( 'id' => array( 'i', 'Zone ID.' ), 'name' => array( 's', 'Zone name.' ), 'order' => array( 'i', 'Sort order.' ), 'locations' => array( 'o_arr', 'Replacement locations.' ) ), array( 'id' ) ),
		'wsp_woo_delete_shipping_zone'   => array( 'Delete Shipping Zone', 'Permanently delete a shipping zone AND all of its shipping methods. Returns the zone name and the number of removed methods. Zone 0 ("Locations not covered by your other zones") cannot be deleted.', 'write', $cap_woo, array( 'id' => array( 'i', 'Zone ID (not 0).' ) ), array( 'id' ) ),
		'wsp_woo_get_shipping_methods'   => array( 'Get Shipping Methods', 'List the shipping methods of a zone (zone_id 0 = locations not covered by other zones).', 'read', $cap_woo, array( 'zone_id' => array( 'i', 'Zone ID.' ) ), array( 'zone_id' ) ),
		'wsp_woo_add_shipping_method'    => array( 'Add Shipping Method', 'Add a shipping method to a zone: flat_rate, free_shipping, local_pickup (or another installed method id).', 'write', $cap_woo, array( 'zone_id' => array( 'i', 'Zone ID.' ), 'method_id' => array( 's', 'flat_rate | free_shipping | local_pickup | ...' ), 'enabled' => array( 'b', 'Enabled.' ), 'settings' => $method_settings ), array( 'zone_id', 'method_id' ) ),
		'wsp_woo_update_shipping_method' => array( 'Update Shipping Method', 'Update a zone shipping method (settings, enabled, order).', 'write', $cap_woo, array( 'zone_id' => array( 'i', 'Zone ID.' ), 'instance_id' => array( 'i', 'Method instance ID.' ), 'enabled' => array( 'b', 'Enabled.' ), 'order' => array( 'i', 'Sort order.' ), 'settings' => $method_settings ), array( 'zone_id', 'instance_id' ) ),
		'wsp_woo_delete_shipping_method' => array( 'Delete Shipping Method', 'Permanently remove a shipping method from a zone (force=true required).', 'write', $cap_woo, array( 'zone_id' => array( 'i', 'Zone ID.' ), 'instance_id' => array( 'i', 'Method instance ID.' ), 'force' => $force ), array( 'zone_id', 'instance_id', 'force' ) ),

		// ---- Payment gateways ----
		'wsp_woo_get_payment_gateways'   => array( 'Get Payment Gateways', 'List payment gateways with enabled state, title and settings. Secret keys/tokens are masked.', 'read', $cap_admin, array(), array() ),
		'wsp_woo_update_payment_gateway' => array( 'Update Payment Gateway', 'Enable/disable a gateway or change its title, description and settings. Masked secret values are never written back.', 'write', $cap_admin, array( 'id' => array( 's', 'Gateway id, e.g. bacs, cheque, cod, stripe.' ), 'enabled' => array( 'b', 'Enabled.' ), 'title' => array( 's', 'Checkout title.' ), 'description' => array( 's', 'Checkout description.' ), 'settings' => array( 'o', 'Gateway settings key/value.' ) ), array( 'id' ) ),
	);
}

function wsp_mcp_plugin_admin_tool_defs() {
	$file = array( 's', 'Plugin file path, e.g. akismet/akismet.php.' );
	return array(
		'wsp_install_plugin'          => array( 'Install Plugin (wordpress.org)', 'Install a plugin from wordpress.org by slug, optionally activating it.', 'write', 'install_plugins', array( 'slug' => array( 's', 'wordpress.org plugin slug, e.g. woocommerce.' ), 'activate' => array( 'b', 'Activate after install. Default false.' ) ), array( 'slug' ) ),
		'wsp_install_plugin_from_url' => array( 'Install Plugin From URL', 'Install a plugin from a public https .zip URL. Only use sources you trust: the zip runs as PHP code.', 'write', 'install_plugins', array( 'zip_url' => array( 's', 'https:// URL of the plugin zip.' ), 'activate' => array( 'b', 'Activate after install. Default false.' ) ), array( 'zip_url' ) ),
		'wsp_delete_plugin'           => array( 'Delete Plugin', 'Delete an installed plugin (must be deactivated first; this plugin cannot delete itself).', 'write', 'delete_plugins', array( 'file' => $file ), array( 'file' ) ),
		'wsp_update_plugin'           => array( 'Update Plugin', 'Update an installed plugin to its latest available version.', 'write', 'update_plugins', array( 'file' => $file ), array( 'file' ) ),
	);
}

/**
 * File Manager tools (abilities/file-manager.php). All OFF by default; reads need
 * manage_options, writes need edit_plugins (core denies it under DISALLOW_FILE_EDIT/MODS).
 * Every path is relative to the WordPress root and goes through wsp_fm_resolve().
 */
function wsp_mcp_file_manager_tool_defs() {
	$path = array( 's', 'Path relative to the WordPress root, e.g. wp-content/themes/my-theme/style.css.' );
	$ow   = array( 'b', 'Replace an existing file (the old version is backed up). Default false.' );
	return array(
		'wsp_fm_list'            => array( 'List Files', 'List the files and folders in a folder of the WordPress install (path "" = root). Hidden files, wp-admin, wp-includes and wp-config.php are never shown.', 'read', 'manage_options', array( 'path' => array( 's', 'Folder path relative to the WordPress root. Default "" (root).' ), 'recursive' => array( 'b', 'Include sub-folders. Default false.' ), 'limit' => array( 'i', 'Max entries, 1-2000. Default 500.' ) ), array() ),
		'wsp_fm_read_file'       => array( 'Read File', 'Read a file. Text comes back as text, binary as base64. Large files are read in 1 MB chunks: pass next_offset as offset to continue.', 'read', 'manage_options', array( 'path' => $path, 'offset' => array( 'i', 'Byte offset to start at. Default 0.' ), 'length' => array( 'i', 'Bytes to read, max 1048576. Default 1048576.' ), 'encoding' => array( 's', 'auto (default) | text | base64.' ) ), array( 'path' ) ),
		'wsp_fm_get_info'        => array( 'Get File Info', 'Size, modified time, permissions, writability, MIME type and SHA-256 of a file; file count and total size of a folder.', 'read', 'manage_options', array( 'path' => $path ), array( 'path' ) ),
		'wsp_fm_search'          => array( 'Search Files', 'Find files under a folder by name (glob such as *.php) and/or by text they contain. Returns the first matching line for content searches.', 'read', 'manage_options', array( 'path' => array( 's', 'Folder to search in. Default "" (whole install).' ), 'name' => array( 's', 'File-name glob, e.g. *.css or header*.php (case-insensitive).' ), 'contains' => array( 's', 'Text to find inside files (case-insensitive; files over 1 MB are skipped).' ), 'limit' => array( 'i', 'Max results, 1-200. Default 50.' ) ), array() ),
		'wsp_fm_create_folder'   => array( 'Create Folder', 'Create a folder (and any missing parent folders).', 'write', 'edit_plugins', array( 'path' => $path ), array( 'path' ) ),
		'wsp_fm_write_file'      => array( 'Write File', 'Create, overwrite or append to a file. Text via "content", binary via base64 "data". PHP files are syntax-checked first and the previous version is backed up. Executable files cannot be written under uploads/.', 'write', 'edit_plugins', array( 'path' => $path, 'content' => array( 's', 'Text content.' ), 'data' => array( 's', 'Base64 content for binary files (instead of content).' ), 'mode' => array( 's', 'replace (default) | append.' ), 'overwrite' => $ow ), array( 'path' ) ),
		'wsp_fm_upload_from_url' => array( 'Upload File From URL', 'Download a file from a public http(s) URL into the install (max 100 MB).', 'write', 'edit_plugins', array( 'url' => array( 's', 'Public http(s) URL to download.' ), 'path' => array( 's', 'Destination file path, e.g. wp-content/uploads/2026/12/file.pdf.' ), 'overwrite' => $ow ), array( 'url', 'path' ) ),
		'wsp_fm_rename'          => array( 'Rename File or Folder', 'Rename a file or folder in place.', 'write', 'edit_plugins', array( 'path' => $path, 'new_name' => array( 's', 'New name only, no slashes.' ) ), array( 'path', 'new_name' ) ),
		'wsp_fm_copy'            => array( 'Copy File or Folder', 'Copy a file or folder to a new path (full destination path including the name).', 'write', 'edit_plugins', array( 'source' => array( 's', 'Path to copy.' ), 'destination' => array( 's', 'Full destination path including the new name.' ), 'overwrite' => $ow ), array( 'source', 'destination' ) ),
		'wsp_fm_move'            => array( 'Move File or Folder', 'Move a file or folder to a new path (full destination path including the name). WordPress structural folders and the active theme cannot be moved.', 'write', 'edit_plugins', array( 'source' => array( 's', 'Path to move.' ), 'destination' => array( 's', 'Full destination path including the name.' ), 'overwrite' => $ow ), array( 'source', 'destination' ) ),
		'wsp_fm_delete'          => array( 'Delete File or Folder', 'Delete a file or folder. By default it goes to the File Manager trash and can be restored with wsp_fm_restore; permanent=true deletes for good.', 'write', 'edit_plugins', array( 'path' => $path, 'permanent' => array( 'b', 'Delete permanently instead of moving to the trash. Default false.' ) ), array( 'path' ) ),
		'wsp_fm_restore'         => array( 'Restore From Trash', 'Restore a deleted file or folder to its original location. Call without trash_id to list the trash.', 'write', 'edit_plugins', array( 'trash_id' => array( 's', 'Trash item id returned by wsp_fm_delete. Omit to list the trash.' ) ), array() ),
		'wsp_fm_zip'             => array( 'Create Zip', 'Zip one or more files/folders into a .zip file (max 2000 files / 100 MB).', 'write', 'edit_plugins', array( 'paths' => array( 'sa', 'Files or folders to include.' ), 'destination' => array( 's', 'Path of the .zip to create.' ), 'overwrite' => $ow ), array( 'paths', 'destination' ) ),
		'wsp_fm_unzip'           => array( 'Extract Zip', 'Extract a .zip into a folder. Every entry is checked first (no path traversal, links, blocked or executable-in-uploads files); nothing is written if any check fails.', 'write', 'edit_plugins', array( 'path' => array( 's', 'Path of the .zip file.' ), 'destination' => array( 's', 'Folder to extract into (created if missing).' ), 'overwrite' => array( 'b', 'Replace existing files (backups are kept). Default false.' ) ), array( 'path', 'destination' ) ),
	);
}

/** Convert a defs row's prop table into a JSON-Schema inputSchema. */
function wsp_mcp_defs_schema( $props, $required ) {
	$types = array( 'i' => 'integer', 's' => 'string', 'b' => 'boolean', 'o' => 'object' );
	$out   = array();
	foreach ( $props as $name => $p ) {
		if ( 'o_arr' === $p[0] ) {
			$out[ $name ] = array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'code' => array( 'type' => 'string' ), 'type' => array( 'type' => 'string', 'description' => 'country | state | postcode | continent' ) ) ), 'description' => $p[1] );
		} elseif ( 'ia' === $p[0] || 'sa' === $p[0] ) {
			$out[ $name ] = array( 'type' => 'array', 'items' => array( 'type' => 'ia' === $p[0] ? 'integer' : 'string' ), 'description' => $p[1] );
		} else {
			$out[ $name ] = array( 'type' => $types[ $p[0] ], 'description' => $p[1] );
		}
	}
	$schema = array( 'type' => 'object', 'properties' => $out ? $out : new stdClass() );
	if ( $required ) $schema['required'] = $required;
	return $schema;
}

/** Register a defs table with the native server. */
function wsp_mcp_register_defs( $defs ) {
	foreach ( $defs as $tool => $d ) {
		WSP_MCP_Server::register_tool( $tool, array(
			'description' => $d[1],
			'inputSchema' => wsp_mcp_defs_schema( $d[4], $d[5] ),
			'callback'    => 'wsp_execute_' . substr( $tool, 4 ),
			'capability'  => $d[3],
			'enable_key'  => 'wsp/' . str_replace( '_', '-', substr( $tool, 4 ) ),
		) );
	}
}

/** Convert a defs table to ability-registry rows for the given settings-page group. */
function wsp_mcp_defs_registry_rows( $defs, $group ) {
	$rows = array();
	foreach ( $defs as $tool => $d ) {
		$rows[ 'wsp/' . str_replace( '_', '-', substr( $tool, 4 ) ) ] = array(
			'label' => $d[0], 'description' => $d[1], 'group' => $group, 'access' => $d[2], 'default' => false,
		);
	}
	return $rows;
}
