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
	$id    = array( 'i', __( 'Item ID.', 'wsp-mcp-ai-agents-connector' ) );
	$force = array( 'b', __( 'Must be true: this item cannot be trashed and is deleted permanently.', 'wsp-mcp-ai-agents-connector' ) );
	$term  = array(
		'name'        => array( 's', __( 'Name.', 'wsp-mcp-ai-agents-connector' ) ),
		'slug'        => array( 's', __( 'Slug (optional).', 'wsp-mcp-ai-agents-connector' ) ),
		'description' => array( 's', __( 'Description (optional).', 'wsp-mcp-ai-agents-connector' ) ),
	);
	$rate  = array(
		'country'  => array( 's', __( '2-letter ISO country code, e.g. US. Empty = all.', 'wsp-mcp-ai-agents-connector' ) ),
		'state'    => array( 's', __( 'State code, e.g. CA.', 'wsp-mcp-ai-agents-connector' ) ),
		'postcode' => array( 's', __( 'Postcode(s), ";"-separated, wildcards allowed.', 'wsp-mcp-ai-agents-connector' ) ),
		'city'     => array( 's', __( 'City name(s), ";"-separated.', 'wsp-mcp-ai-agents-connector' ) ),
		'rate'     => array( 's', __( 'Tax rate percentage 0-100, e.g. "7.5".', 'wsp-mcp-ai-agents-connector' ) ),
		'name'     => array( 's', __( 'Rate label shown to customers, e.g. VAT.', 'wsp-mcp-ai-agents-connector' ) ),
		'priority' => array( 'i', __( 'Priority (>=1).', 'wsp-mcp-ai-agents-connector' ) ),
		'compound' => array( 'b', __( 'Compound on top of other taxes.', 'wsp-mcp-ai-agents-connector' ) ),
		'shipping' => array( 'b', __( 'Apply to shipping.', 'wsp-mcp-ai-agents-connector' ) ),
		'class'    => array( 's', __( 'Tax class slug ("" = standard).', 'wsp-mcp-ai-agents-connector' ) ),
	);
	$method_settings = array( 'o', __( 'Method settings key/value, e.g. {"title":"Flat rate","cost":"10"}.', 'wsp-mcp-ai-agents-connector' ) );
	$cap_woo = 'manage_woocommerce';
	$cap_admin = 'manage_options';

	return array(
		// ---- Delete ----
		'wsp_woo_delete_product'   => array( __( 'Delete WooCommerce Product', 'wsp-mcp-ai-agents-connector' ), __( 'Move a product (simple, variable or variation) to the trash, or permanently delete with force=true.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'force' => array( 'b', __( 'true = permanent delete. Default false = trash.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
		'wsp_woo_delete_variation' => array( __( 'Delete Product Variation', 'wsp-mcp-ai-agents-connector' ), __( 'Trash or permanently delete (force=true) one variation of a variable product.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'product_id' => array( 'i', __( 'Parent product ID.', 'wsp-mcp-ai-agents-connector' ) ), 'variation_id' => array( 'i', __( 'Variation ID.', 'wsp-mcp-ai-agents-connector' ) ), 'force' => array( 'b', __( 'true = permanent delete. Default false = trash.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'product_id', 'variation_id' ) ),
		'wsp_woo_delete_coupon'    => array( __( 'Delete WooCommerce Coupon', 'wsp-mcp-ai-agents-connector' ), __( 'Trash a coupon, or permanently delete with force=true.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'force' => array( 'b', __( 'true = permanent delete. Default false = trash.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
		'wsp_woo_delete_category'  => array( __( 'Delete Product Category', 'wsp-mcp-ai-agents-connector' ), __( 'Permanently delete a product category (force=true required; terms have no trash). Products are not deleted.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),
		'wsp_woo_delete_tag'       => array( __( 'Delete Product Tag', 'wsp-mcp-ai-agents-connector' ), __( 'Permanently delete a product tag (force=true required; terms have no trash).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),
		'wsp_woo_delete_product_brand'       => array( __( 'Delete Product Brand', 'wsp-mcp-ai-agents-connector' ), __( 'Delete a product brand. Brands have no trash, so force=true is required.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),

		// ---- Categories / tags ----
		'wsp_woo_get_product_categories'  => array( __( 'List Product Categories', 'wsp-mcp-ai-agents-connector' ), __( 'List product categories (id, name, slug, parent, count, image_id).', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array( 'search' => array( 's', __( 'Search term.', 'wsp-mcp-ai-agents-connector' ) ), 'per_page' => array( 'i', __( '1-100, default 100.', 'wsp-mcp-ai-agents-connector' ) ), 'page' => array( 'i', __( 'Page number.', 'wsp-mcp-ai-agents-connector' ) ) ), array() ),
		'wsp_woo_create_product_category' => array( __( 'Create Product Category', 'wsp-mcp-ai-agents-connector' ), __( 'Create a product category.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, $term + array( 'parent' => array( 'i', __( 'Parent category ID.', 'wsp-mcp-ai-agents-connector' ) ), 'image_id' => array( 'i', __( 'Media library attachment ID.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'name' ) ),
		'wsp_woo_update_product_category' => array( __( 'Update Product Category', 'wsp-mcp-ai-agents-connector' ), __( 'Update a product category (name, slug, parent, description, image).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id ) + $term + array( 'parent' => array( 'i', __( 'Parent category ID (0 = top level).', 'wsp-mcp-ai-agents-connector' ) ), 'image_id' => array( 'i', __( 'Attachment ID (0 removes the image).', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
		'wsp_woo_get_product_tags'        => array( __( 'List Product Tags', 'wsp-mcp-ai-agents-connector' ), __( 'List product tags.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array( 'search' => array( 's', __( 'Search term.', 'wsp-mcp-ai-agents-connector' ) ), 'per_page' => array( 'i', __( '1-100, default 100.', 'wsp-mcp-ai-agents-connector' ) ), 'page' => array( 'i', __( 'Page number.', 'wsp-mcp-ai-agents-connector' ) ) ), array() ),
		'wsp_woo_update_product_tag'      => array( __( 'Update Product Tag', 'wsp-mcp-ai-agents-connector' ), __( 'Update a product tag (name, slug, description). Returns the updated tag.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id ) + $term, array( 'id' ) ),
		'wsp_woo_assign_product_tags'     => array( __( 'Assign Product Tags (bulk)', 'wsp-mcp-ai-agents-connector' ), __( 'Add, replace or remove tags on many products at once. Tags can be given as IDs and/or names (unknown names are created). Max 200 products per call. Returns per-product results.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'product_ids' => array( 'ia', __( 'Product IDs (max 200).', 'wsp-mcp-ai-agents-connector' ) ), 'tag_ids' => array( 'ia', __( 'Existing product tag IDs.', 'wsp-mcp-ai-agents-connector' ) ), 'tag_names' => array( 'sa', __( 'Tag names; missing ones are created.', 'wsp-mcp-ai-agents-connector' ) ), 'mode' => array( 's', __( 'add (default) | replace | remove.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'product_ids' ) ),
		'wsp_woo_create_product_tag'      => array( __( 'Create Product Tag', 'wsp-mcp-ai-agents-connector' ), __( 'Create a product tag.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, $term, array( 'name' ) ),
		'wsp_woo_create_product_brand'    => array( __( 'Create Product Brand', 'wsp-mcp-ai-agents-connector' ), __( 'Create a product brand.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, $term + array( 'parent' => array( 'i', __( 'Parent brand ID.', 'wsp-mcp-ai-agents-connector' ) ), 'image_id' => array( 'i', __( 'Media library attachment ID.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'name' ) ),
		'wsp_woo_update_product_brand'    => array( __( 'Update Product Brand', 'wsp-mcp-ai-agents-connector' ), __( 'Update a product brand (name, slug, description, parent, image). Returns the updated brand.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id ) + $term + array( 'parent' => array( 'i', __( 'Parent brand ID.', 'wsp-mcp-ai-agents-connector' ) ), 'image_id' => array( 'i', __( 'Media library attachment ID.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
		'wsp_woo_get_product_brands'      => array( __( 'List Product Brands', 'wsp-mcp-ai-agents-connector' ), __( 'List product brands (product_brand taxonomy): id, name, slug, parent, description, count. Set a product\'s brand with the "brands" field of wsp_woo_create_product / wsp_woo_update_product.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array( 'search' => array( 's', __( 'Search term.', 'wsp-mcp-ai-agents-connector' ) ), 'per_page' => array( 'i', __( '1-100, default 100.', 'wsp-mcp-ai-agents-connector' ) ), 'page' => array( 'i', __( 'Page number.', 'wsp-mcp-ai-agents-connector' ) ) ), array() ),

		// ---- Attributes ----
		'wsp_woo_get_attributes'        => array( __( 'List Product Attributes', 'wsp-mcp-ai-agents-connector' ), __( 'List global product attributes (e.g. Color, Size) with their taxonomy names.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array(), array() ),
		'wsp_woo_create_attribute'      => array( __( 'Create Product Attribute', 'wsp-mcp-ai-agents-connector' ), __( 'Create a global product attribute.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'name' => array( 's', __( 'Attribute name.', 'wsp-mcp-ai-agents-connector' ) ), 'slug' => array( 's', __( 'Slug (optional).', 'wsp-mcp-ai-agents-connector' ) ), 'type' => array( 's', __( 'select | text. Default select.', 'wsp-mcp-ai-agents-connector' ) ), 'order_by' => array( 's', __( 'menu_order | name | name_num | id.', 'wsp-mcp-ai-agents-connector' ) ), 'has_archives' => array( 'b', __( 'Enable archives.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'name' ) ),
		'wsp_woo_update_attribute'      => array( __( 'Update Product Attribute', 'wsp-mcp-ai-agents-connector' ), __( 'Update a global product attribute.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'name' => array( 's', __( 'Name.', 'wsp-mcp-ai-agents-connector' ) ), 'slug' => array( 's', __( 'Slug.', 'wsp-mcp-ai-agents-connector' ) ), 'type' => array( 's', __( 'select | text.', 'wsp-mcp-ai-agents-connector' ) ), 'order_by' => array( 's', __( 'menu_order | name | name_num | id.', 'wsp-mcp-ai-agents-connector' ) ), 'has_archives' => array( 'b', __( 'Enable archives.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
		'wsp_woo_delete_attribute'      => array( __( 'Delete Product Attribute', 'wsp-mcp-ai-agents-connector' ), __( 'Permanently delete a global attribute and all its terms (force=true required).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),
		'wsp_woo_get_attribute_terms'   => array( __( 'List Attribute Terms', 'wsp-mcp-ai-agents-connector' ), __( 'List the terms (e.g. Red, Blue) of a global attribute.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array( 'attribute_id' => array( 'i', __( 'Attribute ID.', 'wsp-mcp-ai-agents-connector' ) ), 'search' => array( 's', __( 'Search term.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'attribute_id' ) ),
		'wsp_woo_create_attribute_term' => array( __( 'Create Attribute Term', 'wsp-mcp-ai-agents-connector' ), __( 'Add a term to a global attribute.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'attribute_id' => array( 'i', __( 'Attribute ID.', 'wsp-mcp-ai-agents-connector' ) ), 'name' => array( 's', __( 'Term name.', 'wsp-mcp-ai-agents-connector' ) ), 'slug' => array( 's', __( 'Slug (optional).', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'attribute_id', 'name' ) ),
		'wsp_woo_delete_attribute_term' => array( __( 'Delete Attribute Term', 'wsp-mcp-ai-agents-connector' ), __( 'Permanently delete an attribute term (force=true required).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'attribute_id' => array( 'i', __( 'Attribute ID.', 'wsp-mcp-ai-agents-connector' ) ), 'id' => array( 'i', __( 'Term ID.', 'wsp-mcp-ai-agents-connector' ) ), 'force' => $force ), array( 'attribute_id', 'id', 'force' ) ),

		// ---- Settings ----
		'wsp_woo_get_settings'    => array( __( 'Get WooCommerce Settings', 'wsp-mcp-ai-agents-connector' ), __( 'Read WooCommerce settings for a group: general (currency, position, separators, store address, selling/shipping countries, enable taxes), products, tax, shipping, checkout, account, email. Returns id, label, type, default and value only; dropdown choices (countries, currencies) are omitted unless include_options=true (each dropdown then shows options_count). Use setting_id / setting_ids to fetch just the settings you need, e.g. woocommerce_currency. Secret values are masked.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_admin, array( 'group' => array( 's', __( 'general | products | tax | shipping | checkout | account | email.', 'wsp-mcp-ai-agents-connector' ) ), 'setting_id' => array( 's', __( 'Return only this setting, e.g. woocommerce_currency or woocommerce_default_country.', 'wsp-mcp-ai-agents-connector' ) ), 'setting_ids' => array( 'sa', __( 'Return only these settings.', 'wsp-mcp-ai-agents-connector' ) ), 'include_options' => array( 'b', __( 'Include the full options list of select/multiselect settings. Default false. Best combined with setting_id; if the response would exceed ~50,000 characters, options are dropped and truncated_options:true is returned.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'group' ) ),
		'wsp_woo_update_settings' => array( __( 'Update WooCommerce Settings', 'wsp-mcp-ai-agents-connector' ), __( 'Update WooCommerce settings in a group. Use option ids exactly as returned by wsp_woo_get_settings, e.g. {"woocommerce_currency":"EUR","woocommerce_calc_taxes":"yes"}.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_admin, array( 'group' => array( 's', __( 'general | products | tax | shipping | checkout | account | email.', 'wsp-mcp-ai-agents-connector' ) ), 'settings' => array( 'o', __( 'Option id => value pairs.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'group', 'settings' ) ),

		// ---- Tax ----
		'wsp_woo_get_tax_classes' => array( __( 'Get Tax Classes', 'wsp-mcp-ai-agents-connector' ), __( 'List tax classes and whether taxes are enabled; optionally include configured tax rates.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array( 'include_rates' => array( 'b', __( 'Also return up to 100 tax rates.', 'wsp-mcp-ai-agents-connector' ) ) ), array() ),
		'wsp_woo_create_tax_rate' => array( __( 'Create Tax Rate', 'wsp-mcp-ai-agents-connector' ), __( 'Create a tax rate.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, $rate, array( 'rate' ) ),
		'wsp_woo_update_tax_rate' => array( __( 'Update Tax Rate', 'wsp-mcp-ai-agents-connector' ), __( 'Update a tax rate.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id ) + $rate, array( 'id' ) ),
		'wsp_woo_delete_tax_rate' => array( __( 'Delete Tax Rate', 'wsp-mcp-ai-agents-connector' ), __( 'Permanently delete a tax rate (force=true required).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => $id, 'force' => $force ), array( 'id', 'force' ) ),

		// ---- Shipping ----
		'wsp_woo_get_shipping_zones'     => array( __( 'Get Shipping Zones', 'wsp-mcp-ai-agents-connector' ), __( 'List shipping zones with their locations and methods.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array(), array() ),
		'wsp_woo_create_shipping_zone'   => array( __( 'Create Shipping Zone', 'wsp-mcp-ai-agents-connector' ), __( 'Create a shipping zone. locations: "US", "US:CA", "postcode:90210", "continent:EU".', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'name' => array( 's', __( 'Zone name.', 'wsp-mcp-ai-agents-connector' ) ), 'locations' => array( 'sa', __( 'Location codes.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'name' ) ),
		'wsp_woo_update_shipping_zone'   => array( __( 'Update Shipping Zone', 'wsp-mcp-ai-agents-connector' ), __( 'Update a shipping zone name, order and locations. When locations is provided it REPLACES the existing list ([] clears it). Each location is {code, type} with type country, state, postcode or continent (strings like "US:CA" also work). Zone 0 cannot be edited.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => array( 'i', __( 'Zone ID.', 'wsp-mcp-ai-agents-connector' ) ), 'name' => array( 's', __( 'Zone name.', 'wsp-mcp-ai-agents-connector' ) ), 'order' => array( 'i', __( 'Sort order.', 'wsp-mcp-ai-agents-connector' ) ), 'locations' => array( 'o_arr', __( 'Replacement locations.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
		'wsp_woo_delete_shipping_zone'   => array( __( 'Delete Shipping Zone', 'wsp-mcp-ai-agents-connector' ), __( 'Permanently delete a shipping zone AND all of its shipping methods. Returns the zone name and the number of removed methods. Zone 0 ("Locations not covered by your other zones") cannot be deleted.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'id' => array( 'i', __( 'Zone ID (not 0).', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
		'wsp_woo_get_shipping_methods'   => array( __( 'Get Shipping Methods', 'wsp-mcp-ai-agents-connector' ), __( 'List the shipping methods of a zone (zone_id 0 = locations not covered by other zones).', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_woo, array( 'zone_id' => array( 'i', __( 'Zone ID.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'zone_id' ) ),
		'wsp_woo_add_shipping_method'    => array( __( 'Add Shipping Method', 'wsp-mcp-ai-agents-connector' ), __( 'Add a shipping method to a zone: flat_rate, free_shipping, local_pickup (or another installed method id).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'zone_id' => array( 'i', __( 'Zone ID.', 'wsp-mcp-ai-agents-connector' ) ), 'method_id' => array( 's', __( 'flat_rate | free_shipping | local_pickup | ...', 'wsp-mcp-ai-agents-connector' ) ), 'enabled' => array( 'b', __( 'Enabled.', 'wsp-mcp-ai-agents-connector' ) ), 'settings' => $method_settings ), array( 'zone_id', 'method_id' ) ),
		'wsp_woo_update_shipping_method' => array( __( 'Update Shipping Method', 'wsp-mcp-ai-agents-connector' ), __( 'Update a zone shipping method (settings, enabled, order).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'zone_id' => array( 'i', __( 'Zone ID.', 'wsp-mcp-ai-agents-connector' ) ), 'instance_id' => array( 'i', __( 'Method instance ID.', 'wsp-mcp-ai-agents-connector' ) ), 'enabled' => array( 'b', __( 'Enabled.', 'wsp-mcp-ai-agents-connector' ) ), 'order' => array( 'i', __( 'Sort order.', 'wsp-mcp-ai-agents-connector' ) ), 'settings' => $method_settings ), array( 'zone_id', 'instance_id' ) ),
		'wsp_woo_delete_shipping_method' => array( __( 'Delete Shipping Method', 'wsp-mcp-ai-agents-connector' ), __( 'Permanently remove a shipping method from a zone (force=true required).', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_woo, array( 'zone_id' => array( 'i', __( 'Zone ID.', 'wsp-mcp-ai-agents-connector' ) ), 'instance_id' => array( 'i', __( 'Method instance ID.', 'wsp-mcp-ai-agents-connector' ) ), 'force' => $force ), array( 'zone_id', 'instance_id', 'force' ) ),

		// ---- Payment gateways ----
		'wsp_woo_get_payment_gateways'   => array( __( 'Get Payment Gateways', 'wsp-mcp-ai-agents-connector' ), __( 'List payment gateways with enabled state, title and settings. Secret keys/tokens are masked.', 'wsp-mcp-ai-agents-connector' ), 'read', $cap_admin, array(), array() ),
		'wsp_woo_update_payment_gateway' => array( __( 'Update Payment Gateway', 'wsp-mcp-ai-agents-connector' ), __( 'Enable/disable a gateway or change its title, description and settings. Masked secret values are never written back.', 'wsp-mcp-ai-agents-connector' ), 'write', $cap_admin, array( 'id' => array( 's', __( 'Gateway id, e.g. bacs, cheque, cod, stripe.', 'wsp-mcp-ai-agents-connector' ) ), 'enabled' => array( 'b', __( 'Enabled.', 'wsp-mcp-ai-agents-connector' ) ), 'title' => array( 's', __( 'Checkout title.', 'wsp-mcp-ai-agents-connector' ) ), 'description' => array( 's', __( 'Checkout description.', 'wsp-mcp-ai-agents-connector' ) ), 'settings' => array( 'o', __( 'Gateway settings key/value.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'id' ) ),
	);
}

function wsp_mcp_plugin_admin_tool_defs() {
	$file = array( 's', __( 'Plugin file path, e.g. akismet/akismet.php.', 'wsp-mcp-ai-agents-connector' ) );
	return array(
		'wsp_install_plugin'          => array( __( 'Install Plugin (wordpress.org)', 'wsp-mcp-ai-agents-connector' ), __( 'Install a plugin from wordpress.org by slug, optionally activating it.', 'wsp-mcp-ai-agents-connector' ), 'write', 'install_plugins', array( 'slug' => array( 's', __( 'wordpress.org plugin slug, e.g. woocommerce.', 'wsp-mcp-ai-agents-connector' ) ), 'activate' => array( 'b', __( 'Activate after install. Default false.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'slug' ) ),
		'wsp_install_plugin_from_url' => array( __( 'Install Plugin From URL', 'wsp-mcp-ai-agents-connector' ), __( 'Install a plugin from a public https .zip URL. Only use sources you trust: the zip runs as PHP code.', 'wsp-mcp-ai-agents-connector' ), 'write', 'install_plugins', array( 'zip_url' => array( 's', __( 'https:// URL of the plugin zip.', 'wsp-mcp-ai-agents-connector' ) ), 'activate' => array( 'b', __( 'Activate after install. Default false.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'zip_url' ) ),
		'wsp_delete_plugin'           => array( __( 'Delete Plugin', 'wsp-mcp-ai-agents-connector' ), __( 'Delete an installed plugin (must be deactivated first; this plugin cannot delete itself).', 'wsp-mcp-ai-agents-connector' ), 'write', 'delete_plugins', array( 'file' => $file ), array( 'file' ) ),
		'wsp_update_plugin'           => array( __( 'Update Plugin', 'wsp-mcp-ai-agents-connector' ), __( 'Update an installed plugin to its latest available version.', 'wsp-mcp-ai-agents-connector' ), 'write', 'update_plugins', array( 'file' => $file ), array( 'file' ) ),
	);
}

/**
 * File Manager tools (abilities/file-manager.php). All OFF by default; reads need
 * manage_options, writes need edit_plugins (core denies it under DISALLOW_FILE_EDIT/MODS).
 * Every path is relative to the WordPress root and goes through wsp_fm_resolve().
 */
function wsp_mcp_file_manager_tool_defs() {
	$path = array( 's', __( 'Path relative to the WordPress root, e.g. wp-content/themes/my-theme/style.css.', 'wsp-mcp-ai-agents-connector' ) );
	$ow   = array( 'b', __( 'Replace an existing file (the old version is backed up). Default false.', 'wsp-mcp-ai-agents-connector' ) );
	return array(
		'wsp_fm_list'            => array( __( 'List Files', 'wsp-mcp-ai-agents-connector' ), __( 'List the files and folders in a folder of the WordPress install (path "" = root). Hidden files, wp-admin, wp-includes and wp-config.php are never shown.', 'wsp-mcp-ai-agents-connector' ), 'read', 'manage_options', array( 'path' => array( 's', __( 'Folder path relative to the WordPress root. Default "" (root).', 'wsp-mcp-ai-agents-connector' ) ), 'recursive' => array( 'b', __( 'Include sub-folders. Default false.', 'wsp-mcp-ai-agents-connector' ) ), 'limit' => array( 'i', __( 'Max entries, 1-2000. Default 500.', 'wsp-mcp-ai-agents-connector' ) ) ), array() ),
		'wsp_fm_read_file'       => array( __( 'Read File', 'wsp-mcp-ai-agents-connector' ), __( 'Read a file. Text comes back as text, binary as base64. Large files are read in 1 MB chunks: pass next_offset as offset to continue.', 'wsp-mcp-ai-agents-connector' ), 'read', 'manage_options', array( 'path' => $path, 'offset' => array( 'i', __( 'Byte offset to start at. Default 0.', 'wsp-mcp-ai-agents-connector' ) ), 'length' => array( 'i', __( 'Bytes to read, max 1048576. Default 1048576.', 'wsp-mcp-ai-agents-connector' ) ), 'encoding' => array( 's', __( 'auto (default) | text | base64.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'path' ) ),
		'wsp_fm_get_info'        => array( __( 'Get File Info', 'wsp-mcp-ai-agents-connector' ), __( 'Size, modified time, permissions, writability, MIME type and SHA-256 of a file; file count and total size of a folder.', 'wsp-mcp-ai-agents-connector' ), 'read', 'manage_options', array( 'path' => $path ), array( 'path' ) ),
		'wsp_fm_search'          => array( __( 'Search Files', 'wsp-mcp-ai-agents-connector' ), __( 'Find files under a folder by name (glob such as *.php) and/or by text they contain. Returns the first matching line for content searches.', 'wsp-mcp-ai-agents-connector' ), 'read', 'manage_options', array( 'path' => array( 's', __( 'Folder to search in. Default "" (whole install).', 'wsp-mcp-ai-agents-connector' ) ), 'name' => array( 's', __( 'File-name glob, e.g. *.css or header*.php (case-insensitive).', 'wsp-mcp-ai-agents-connector' ) ), 'contains' => array( 's', __( 'Text to find inside files (case-insensitive; files over 1 MB are skipped).', 'wsp-mcp-ai-agents-connector' ) ), 'limit' => array( 'i', __( 'Max results, 1-200. Default 50.', 'wsp-mcp-ai-agents-connector' ) ) ), array() ),
		'wsp_fm_create_folder'   => array( __( 'Create Folder', 'wsp-mcp-ai-agents-connector' ), __( 'Create a folder (and any missing parent folders).', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'path' => $path ), array( 'path' ) ),
		'wsp_fm_write_file'      => array( __( 'Write File', 'wsp-mcp-ai-agents-connector' ), __( 'Create, overwrite or append to a file. Text via "content", binary via base64 "data". PHP files are syntax-checked first and the previous version is backed up. Executable files cannot be written under uploads/.', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'path' => $path, 'content' => array( 's', __( 'Text content.', 'wsp-mcp-ai-agents-connector' ) ), 'data' => array( 's', __( 'Base64 content for binary files (instead of content).', 'wsp-mcp-ai-agents-connector' ) ), 'mode' => array( 's', __( 'replace (default) | append.', 'wsp-mcp-ai-agents-connector' ) ), 'overwrite' => $ow ), array( 'path' ) ),
		'wsp_fm_upload_from_url' => array( __( 'Upload File From URL', 'wsp-mcp-ai-agents-connector' ), __( 'Download a file from a public http(s) URL into the install (max 100 MB).', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'url' => array( 's', __( 'Public http(s) URL to download.', 'wsp-mcp-ai-agents-connector' ) ), 'path' => array( 's', __( 'Destination file path, e.g. wp-content/uploads/2026/12/file.pdf.', 'wsp-mcp-ai-agents-connector' ) ), 'overwrite' => $ow ), array( 'url', 'path' ) ),
		'wsp_fm_rename'          => array( __( 'Rename File or Folder', 'wsp-mcp-ai-agents-connector' ), __( 'Rename a file or folder in place.', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'path' => $path, 'new_name' => array( 's', __( 'New name only, no slashes.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'path', 'new_name' ) ),
		'wsp_fm_copy'            => array( __( 'Copy File or Folder', 'wsp-mcp-ai-agents-connector' ), __( 'Copy a file or folder to a new path (full destination path including the name).', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'source' => array( 's', __( 'Path to copy.', 'wsp-mcp-ai-agents-connector' ) ), 'destination' => array( 's', __( 'Full destination path including the new name.', 'wsp-mcp-ai-agents-connector' ) ), 'overwrite' => $ow ), array( 'source', 'destination' ) ),
		'wsp_fm_move'            => array( __( 'Move File or Folder', 'wsp-mcp-ai-agents-connector' ), __( 'Move a file or folder to a new path (full destination path including the name). WordPress structural folders and the active theme cannot be moved.', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'source' => array( 's', __( 'Path to move.', 'wsp-mcp-ai-agents-connector' ) ), 'destination' => array( 's', __( 'Full destination path including the name.', 'wsp-mcp-ai-agents-connector' ) ), 'overwrite' => $ow ), array( 'source', 'destination' ) ),
		'wsp_fm_delete'          => array( __( 'Delete File or Folder', 'wsp-mcp-ai-agents-connector' ), __( 'Delete a file or folder. By default it goes to the File Manager trash and can be restored with wsp_fm_restore; permanent=true deletes for good.', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'path' => $path, 'permanent' => array( 'b', __( 'Delete permanently instead of moving to the trash. Default false.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'path' ) ),
		'wsp_fm_restore'         => array( __( 'Restore From Trash', 'wsp-mcp-ai-agents-connector' ), __( 'Restore a deleted file or folder to its original location. Call without trash_id to list the trash.', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'trash_id' => array( 's', __( 'Trash item id returned by wsp_fm_delete. Omit to list the trash.', 'wsp-mcp-ai-agents-connector' ) ) ), array() ),
		'wsp_fm_zip'             => array( __( 'Create Zip', 'wsp-mcp-ai-agents-connector' ), __( 'Zip one or more files/folders into a .zip file (max 2000 files / 100 MB).', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'paths' => array( 'sa', __( 'Files or folders to include.', 'wsp-mcp-ai-agents-connector' ) ), 'destination' => array( 's', __( 'Path of the .zip to create.', 'wsp-mcp-ai-agents-connector' ) ), 'overwrite' => $ow ), array( 'paths', 'destination' ) ),
		'wsp_fm_unzip'           => array( __( 'Extract Zip', 'wsp-mcp-ai-agents-connector' ), __( 'Extract a .zip into a folder. Every entry is checked first (no path traversal, links, blocked or executable-in-uploads files); nothing is written if any check fails.', 'wsp-mcp-ai-agents-connector' ), 'write', 'edit_plugins', array( 'path' => array( 's', __( 'Path of the .zip file.', 'wsp-mcp-ai-agents-connector' ) ), 'destination' => array( 's', __( 'Folder to extract into (created if missing).', 'wsp-mcp-ai-agents-connector' ) ), 'overwrite' => array( 'b', __( 'Replace existing files (backups are kept). Default false.', 'wsp-mcp-ai-agents-connector' ) ) ), array( 'path', 'destination' ) ),
	);
}

/** Convert a defs row's prop table into a JSON-Schema inputSchema. */
function wsp_mcp_defs_schema( $props, $required ) {
	$types = array( 'i' => 'integer', 's' => 'string', 'b' => 'boolean', 'o' => 'object' );
	$out   = array();
	foreach ( $props as $name => $p ) {
		if ( 'o_arr' === $p[0] ) {
			$out[ $name ] = array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'code' => array( 'type' => 'string' ), 'type' => array( 'type' => 'string', 'description' => __( 'country | state | postcode | continent', 'wsp-mcp-ai-agents-connector' ) ) ) ), 'description' => $p[1] );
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
