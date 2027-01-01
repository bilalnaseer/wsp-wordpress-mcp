<?php
/**
 * WooCommerce catalog management (v2.9.5): delete tools, product categories / tags,
 * global attributes + attribute terms.
 *
 * All callbacks here return the envelope { success, data, error }. Failures are
 * returned in that envelope (not as WP_Error) so the caller always gets one shape.
 * Shared helpers (wsp_woo_ok / wsp_woo_fail / wsp_woo_guard / wsp_woo_rest) are also
 * used by woocommerce-store.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------
// SHARED HELPERS
// ---------------------------------------------

function wsp_woo_ok( $data = array() ) {
	return array( 'success' => true, 'data' => $data, 'error' => null );
}

function wsp_woo_fail( $message ) {
	return array( 'success' => false, 'data' => null, 'error' => (string) $message );
}

/** Returns an error envelope when WooCommerce is missing or the caller lacks $cap; null when OK. */
function wsp_woo_guard( $cap = 'manage_woocommerce' ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return wsp_woo_fail( __( 'WooCommerce is not active on this site.', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( ! current_user_can( $cap ) ) {
		return wsp_woo_fail( sprintf( /* translators: 1: cap. */ __( 'You do not have permission (%s) to perform this action.', 'wsp-mcp-ai-agents-connector' ), $cap ) );
	}
	return null;
}

/**
 * Call a WooCommerce REST controller internally (wc/v3). Goes through the controller's own
 * permission callback, validation and sanitization — no raw SQL. Returns data or WP_Error.
 */
function wsp_woo_rest( $method, $route, $params = array() ) {
	if ( ! function_exists( 'rest_do_request' ) ) {
		return new WP_Error( 'rest_unavailable', __( 'REST API is unavailable.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$request = new WP_REST_Request( strtoupper( $method ), '/wc/v3/' . ltrim( $route, '/' ) );
	$request->set_query_params( $params );
	if ( 'GET' !== strtoupper( $method ) ) {
		$request->set_body_params( $params );
	}
	$response = rest_do_request( $request );
	if ( $response->is_error() ) {
		$err = $response->as_error();
		return new WP_Error( $err->get_error_code(), wp_strip_all_tags( $err->get_error_message() ) );
	}
	return wsp_woo_strip_links( $response->get_data() );
}

/** Recursively drop REST `_links` / `_embedded` — useless noise for an AI client. */
function wsp_woo_strip_links( $data ) {
	if ( ! is_array( $data ) ) return $data;
	unset( $data['_links'], $data['_embedded'] );
	foreach ( $data as $k => $v ) {
		if ( is_array( $v ) ) $data[ $k ] = wsp_woo_strip_links( $v );
	}
	return $data;
}

/** Keep only $keys from an associative row. */
function wsp_woo_pick( $row, $keys ) {
	$out = array();
	foreach ( $keys as $k ) {
		if ( is_array( $row ) && array_key_exists( $k, $row ) ) {
			$out[ $k ] = $row[ $k ];
		}
	}
	return $out;
}

/** Strict bool for tool inputs (accepts true/"true"/1). */
function wsp_woo_flag( $input, $key, $default_value = false ) {
	if ( ! isset( $input[ $key ] ) ) return $default_value;
	return filter_var( $input[ $key ], FILTER_VALIDATE_BOOLEAN );
}

/** Resolve an array of ids to those that exist in $taxonomy; returns int[] or error string. */
function wsp_woo_validate_term_ids( $ids, $taxonomy ) {
	$clean = array();
	foreach ( (array) $ids as $id ) {
		$id = intval( $id );
		if ( $id <= 0 || ! term_exists( $id, $taxonomy ) ) {
			return sprintf( /* translators: 1: term ID, 2: taxonomy. */ __( 'Term ID %1$s does not exist in %2$s.', 'wsp-mcp-ai-agents-connector' ), $id, $taxonomy );
		}
		$clean[] = $id;
	}
	return array_values( array_unique( $clean ) );
}

// ---------------------------------------------
// DELETE TOOLS
// ---------------------------------------------

function wsp_woo_delete_object_result( $id, $name, $force, $deleted, $status_after ) {
	if ( ! $deleted ) {
		return wsp_woo_fail( __( 'WooCommerce could not delete this item.', 'wsp-mcp-ai-agents-connector' ) );
	}
	return wsp_woo_ok( array(
		'id'        => $id,
		'name'      => $name,
		'trashed'   => ! $force && 'trash' === $status_after,
		'permanent' => (bool) $force,
		'result'    => $force ? 'permanently_deleted' : 'trashed',
	) );
}

function wsp_execute_woo_delete_product( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$id    = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	$force = wsp_woo_flag( $input, 'force' );
	$p     = $id ? wc_get_product( $id ) : false;
	if ( ! $p ) return wsp_woo_fail( __( 'Product not found.', 'wsp-mcp-ai-agents-connector' ) );
	if ( ! current_user_can( 'delete_post', $id ) ) return wsp_woo_fail( __( 'You are not allowed to delete this product.', 'wsp-mcp-ai-agents-connector' ) );
	if ( ! $force && 'trash' === $p->get_status() ) {
		return wsp_woo_fail( __( 'Product is already in the trash. Pass force=true to delete it permanently.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$name = $p->get_name();
	$type = $p->get_type();
	$ok   = $p->delete( $force );
	$res  = wsp_woo_delete_object_result( $id, $name, $force, $ok, $force ? 'deleted' : get_post_status( $id ) );
	if ( $res['success'] ) {
		$res['data']['type'] = $type;
	}
	return $res;
}

function wsp_execute_woo_delete_variation( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$pid   = isset( $input['product_id'] ) ? intval( $input['product_id'] ) : 0;
	$vid   = isset( $input['variation_id'] ) ? intval( $input['variation_id'] ) : 0;
	$force = wsp_woo_flag( $input, 'force' );
	$v     = $vid ? wc_get_product( $vid ) : false;
	if ( ! $v || ! $v->is_type( 'variation' ) ) return wsp_woo_fail( __( 'Variation not found.', 'wsp-mcp-ai-agents-connector' ) );
	if ( $v->get_parent_id() !== $pid ) return wsp_woo_fail( sprintf( /* translators: 1: vid, 2: pid. */ __( 'Variation %1$s does not belong to product %2$s.', 'wsp-mcp-ai-agents-connector' ), $vid, $pid ) );
	if ( ! current_user_can( 'delete_post', $pid ) ) return wsp_woo_fail( __( 'You are not allowed to delete variations of this product.', 'wsp-mcp-ai-agents-connector' ) );
	$name = $v->get_name();
	$ok   = $v->delete( $force );
	$res  = wsp_woo_delete_object_result( $vid, $name, $force, $ok, $force ? 'deleted' : get_post_status( $vid ) );
	if ( $res['success'] ) {
		$res['data']['product_id'] = $pid;
	}
	return $res;
}

function wsp_execute_woo_delete_coupon( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$id    = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	$force = wsp_woo_flag( $input, 'force' );
	if ( ! $id || 'shop_coupon' !== get_post_type( $id ) ) return wsp_woo_fail( __( 'Coupon not found.', 'wsp-mcp-ai-agents-connector' ) );
	if ( ! current_user_can( 'delete_post', $id ) ) return wsp_woo_fail( __( 'You are not allowed to delete this coupon.', 'wsp-mcp-ai-agents-connector' ) );
	$coupon = new WC_Coupon( $id );
	$code   = $coupon->get_code();
	if ( ! $force && 'trash' === get_post_status( $id ) ) {
		return wsp_woo_fail( __( 'Coupon is already in the trash. Pass force=true to delete it permanently.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$ok  = $coupon->delete( $force );
	$res = wsp_woo_delete_object_result( $id, $code, $force, $ok, $force ? 'deleted' : get_post_status( $id ) );
	return $res;
}

/** Terms have no trash in WordPress, so permanent deletion needs an explicit force=true. */
function wsp_woo_delete_term_tool( $input, $taxonomy, $label ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	$term = $id ? get_term( $id, $taxonomy ) : null;
	if ( ! $term || is_wp_error( $term ) ) return wsp_woo_fail( sprintf( /* translators: 1: value. */ __( '%s not found.', 'wsp-mcp-ai-agents-connector' ), ucfirst( $label ) ) );
	$tax = get_taxonomy( $taxonomy );
	if ( ! current_user_can( 'delete_term', $id ) || ! current_user_can( $tax->cap->delete_terms ) ) {
		return wsp_woo_fail( sprintf( /* translators: 1: label. */ __( 'You are not allowed to delete this %s.', 'wsp-mcp-ai-agents-connector' ), $label ) );
	}
	if ( ! wsp_woo_flag( $input, 'force' ) ) {
		return wsp_woo_fail( sprintf( /* translators: 1: value. */ __( '%ss cannot be moved to the trash. Pass force=true to delete it permanently.', 'wsp-mcp-ai-agents-connector' ), ucfirst( $label ) ) );
	}
	if ( 'product_cat' === $taxonomy && (int) get_option( 'default_product_cat' ) === $id ) {
		return wsp_woo_fail( __( 'The default product category cannot be deleted.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$name = $term->name;
	$res  = wp_delete_term( $id, $taxonomy );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	if ( ! $res ) return wsp_woo_fail( sprintf( /* translators: 1: value. */ __( 'Could not delete the %s.', 'wsp-mcp-ai-agents-connector' ), $label ) );
	return wsp_woo_ok( array( 'id' => $id, 'name' => $name, 'trashed' => false, 'permanent' => true, 'result' => 'permanently_deleted' ) );
}

function wsp_execute_woo_delete_category( $input ) { return wsp_woo_delete_term_tool( $input, 'product_cat', 'product category' ); }
function wsp_execute_woo_delete_tag( $input )      { return wsp_woo_delete_term_tool( $input, 'product_tag', 'product tag' ); }

// ---------------------------------------------
// PRODUCT CATEGORIES & TAGS
// ---------------------------------------------

function wsp_woo_term_row( $t ) {
	return array(
		'id'          => (int) $t['id'],
		'name'        => $t['name'],
		'slug'        => $t['slug'],
		'parent'      => isset( $t['parent'] ) ? (int) $t['parent'] : 0,
		'description' => isset( $t['description'] ) ? wp_strip_all_tags( $t['description'] ) : '',
		'count'       => isset( $t['count'] ) ? (int) $t['count'] : 0,
		'image_id'    => ! empty( $t['image']['id'] ) ? (int) $t['image']['id'] : null,
	);
}

function wsp_woo_list_terms( $route, $input ) {
	$params = array(
		'per_page'   => isset( $input['per_page'] ) ? max( 1, min( 100, intval( $input['per_page'] ) ) ) : 100,
		'page'       => isset( $input['page'] ) ? max( 1, intval( $input['page'] ) ) : 1,
		'hide_empty' => false,
	);
	if ( ! empty( $input['search'] ) ) $params['search'] = sanitize_text_field( wp_unslash( $input['search'] ) );
	$rows = wsp_woo_rest( 'GET', $route, $params );
	if ( is_wp_error( $rows ) ) return wsp_woo_fail( $rows->get_error_message() );
	$out = array_map( 'wsp_woo_term_row', $rows );
	return wsp_woo_ok( array( 'items' => $out, 'total' => count( $out ) ) );
}

function wsp_execute_woo_get_product_categories( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	return wsp_woo_list_terms( 'products/categories', $input );
}

function wsp_execute_woo_get_product_tags( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	return wsp_woo_list_terms( 'products/tags', $input );
}

/**
 * List product brands (product_brand taxonomy). Read with get_terms() rather than the
 * wc/v3 REST route so it works on every WooCommerce version that registers the taxonomy.
 */
function wsp_execute_woo_get_product_brands( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	if ( ! taxonomy_exists( 'product_brand' ) ) {
		return wsp_woo_fail( __( 'Brands are not available on this site: the product_brand taxonomy is not registered (WooCommerce 9.6+ includes Brands).', 'wsp-mcp-ai-agents-connector' ) );
	}
	$per_page = isset( $input['per_page'] ) ? max( 1, min( 100, intval( $input['per_page'] ) ) ) : 100;
	$page     = isset( $input['page'] ) ? max( 1, intval( $input['page'] ) ) : 1;
	$args     = array( 'taxonomy' => 'product_brand', 'hide_empty' => false );
	if ( ! empty( $input['search'] ) ) $args['search'] = sanitize_text_field( wp_unslash( $input['search'] ) );

	$total = wp_count_terms( $args );
	if ( is_wp_error( $total ) ) return wsp_woo_fail( $total->get_error_message() );
	$terms = get_terms( $args + array( 'number' => $per_page, 'offset' => ( $page - 1 ) * $per_page, 'orderby' => 'name', 'order' => 'ASC' ) );
	if ( is_wp_error( $terms ) ) return wsp_woo_fail( $terms->get_error_message() );

	$items = array();
	foreach ( $terms as $t ) {
		$items[] = array(
			'id'          => (int) $t->term_id,
			'name'        => $t->name,
			'slug'        => $t->slug,
			'parent'      => (int) $t->parent,
			'description' => wp_strip_all_tags( $t->description ),
			'count'       => (int) $t->count,
		);
	}
	return wsp_woo_ok( array(
		'items'    => $items,
		'total'    => (int) $total,
		'page'     => $page,
		'per_page' => $per_page,
		'has_more' => ( ( $page - 1 ) * $per_page + count( $items ) ) < (int) $total,
	) );
}

/** Build REST params for a category create/update. */
function wsp_woo_category_params( $input, $creating ) {
	$p = array();
	if ( isset( $input['name'] ) )        $p['name']        = sanitize_text_field( wp_unslash( $input['name'] ) );
	if ( isset( $input['slug'] ) )        $p['slug']        = sanitize_title( wp_unslash( $input['slug'] ) );
	if ( isset( $input['description'] ) ) $p['description'] = wp_kses_post( wp_unslash( $input['description'] ) );
	if ( isset( $input['parent'] ) )      $p['parent']      = max( 0, intval( $input['parent'] ) );
	if ( isset( $input['image_id'] ) ) {
		$img = intval( $input['image_id'] );
		if ( $img && 'attachment' !== get_post_type( $img ) ) return __( 'image_id must be a media library attachment ID.', 'wsp-mcp-ai-agents-connector' );
		$p['image'] = $img ? array( 'id' => $img ) : null;
	}
	return $p;
}

function wsp_execute_woo_create_product_category( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	if ( empty( $input['name'] ) ) return wsp_woo_fail( __( 'name is required.', 'wsp-mcp-ai-agents-connector' ) );
	$p = wsp_woo_category_params( $input, true );
	if ( is_string( $p ) ) return wsp_woo_fail( $p );
	if ( ! empty( $p['parent'] ) && ! term_exists( $p['parent'], 'product_cat' ) ) return wsp_woo_fail( __( 'Parent category not found.', 'wsp-mcp-ai-agents-connector' ) );
	$res = wsp_woo_rest( 'POST', 'products/categories', $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( wsp_woo_term_row( $res ) );
}

function wsp_execute_woo_update_product_category( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	if ( ! $id || ! term_exists( $id, 'product_cat' ) ) return wsp_woo_fail( __( 'Product category not found.', 'wsp-mcp-ai-agents-connector' ) );
	$p = wsp_woo_category_params( $input, false );
	if ( is_string( $p ) ) return wsp_woo_fail( $p );
	if ( empty( $p ) ) return wsp_woo_fail( __( 'No fields to update provided.', 'wsp-mcp-ai-agents-connector' ) );
	if ( isset( $p['parent'] ) && ( $p['parent'] === $id || ( $p['parent'] && ! term_exists( $p['parent'], 'product_cat' ) ) ) ) {
		return wsp_woo_fail( __( 'Invalid parent category.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$res = wsp_woo_rest( 'PUT', 'products/categories/' . $id, $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( wsp_woo_term_row( $res ) );
}

function wsp_execute_woo_create_product_tag( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	if ( empty( $input['name'] ) ) return wsp_woo_fail( __( 'name is required.', 'wsp-mcp-ai-agents-connector' ) );
	$p = array( 'name' => sanitize_text_field( wp_unslash( $input['name'] ) ) );
	if ( isset( $input['slug'] ) )        $p['slug']        = sanitize_title( wp_unslash( $input['slug'] ) );
	if ( isset( $input['description'] ) ) $p['description'] = wp_kses_post( wp_unslash( $input['description'] ) );
	$res = wsp_woo_rest( 'POST', 'products/tags', $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( wsp_woo_term_row( $res ) );
}

function wsp_execute_woo_assign_product_tags( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$ids = isset( $input['product_ids'] ) && is_array( $input['product_ids'] ) ? array_values( array_unique( array_filter( array_map( 'intval', $input['product_ids'] ) ) ) ) : array();
	if ( empty( $ids ) ) return wsp_woo_fail( __( 'product_ids is required.', 'wsp-mcp-ai-agents-connector' ) );
	if ( count( $ids ) > 200 ) return wsp_woo_fail( __( 'At most 200 products per call.', 'wsp-mcp-ai-agents-connector' ) );
	$mode = isset( $input['mode'] ) ? sanitize_key( $input['mode'] ) : 'add';
	if ( ! in_array( $mode, array( 'add', 'replace', 'remove' ), true ) ) return wsp_woo_fail( __( 'mode must be add, replace or remove.', 'wsp-mcp-ai-agents-connector' ) );

	$tags = array();
	foreach ( (array) ( isset( $input['tag_ids'] ) ? $input['tag_ids'] : array() ) as $tid ) {
		$tid = intval( $tid );
		if ( ! $tid || ! term_exists( $tid, 'product_tag' ) ) return wsp_woo_fail( sprintf( /* translators: 1: tid. */ __( 'Product tag %s not found.', 'wsp-mcp-ai-agents-connector' ), $tid ) );
		$tags[] = $tid;
	}
	foreach ( (array) ( isset( $input['tag_names'] ) ? $input['tag_names'] : array() ) as $name ) {
		$name = sanitize_text_field( wp_unslash( (string) $name ) );
		if ( '' === $name ) continue;
		$t = term_exists( $name, 'product_tag' );
		if ( ! $t ) {
			if ( 'remove' === $mode ) continue;
			$t = wp_insert_term( $name, 'product_tag' );
			if ( is_wp_error( $t ) ) return wsp_woo_fail( $t->get_error_message() );
		}
		$tags[] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
	}
	$tags = array_values( array_unique( $tags ) );
	if ( empty( $tags ) && 'replace' !== $mode ) return wsp_woo_fail( __( 'Provide tag_ids and/or tag_names.', 'wsp-mcp-ai-agents-connector' ) );

	$results = array();
	foreach ( $ids as $pid ) {
		$post = get_post( $pid );
		if ( ! $post || 'product' !== $post->post_type ) { $results[] = array( 'id' => $pid, 'ok' => false, 'error' => __( 'Not a product.', 'wsp-mcp-ai-agents-connector' ) ); continue; }
		if ( ! current_user_can( 'edit_post', $pid ) ) { $results[] = array( 'id' => $pid, 'ok' => false, 'error' => __( 'Not allowed to edit this product.', 'wsp-mcp-ai-agents-connector' ) ); continue; }
		if ( 'remove' === $mode ) {
			$r = wp_remove_object_terms( $pid, $tags, 'product_tag' );
		} else {
			$r = wp_set_object_terms( $pid, $tags, 'product_tag', 'add' === $mode );
		}
		$results[] = is_wp_error( $r ) ? array( 'id' => $pid, 'ok' => false, 'error' => $r->get_error_message() ) : array( 'id' => $pid, 'ok' => true );
	}
	return wsp_woo_ok( array( 'mode' => $mode, 'tag_ids' => $tags, 'results' => $results ) );
}

function wsp_execute_woo_update_product_tag( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	if ( ! $id || ! term_exists( $id, 'product_tag' ) ) return wsp_woo_fail( __( 'Product tag not found.', 'wsp-mcp-ai-agents-connector' ) );
	$p = array();
	if ( isset( $input['name'] ) )        $p['name']        = sanitize_text_field( wp_unslash( $input['name'] ) );
	if ( isset( $input['slug'] ) )        $p['slug']        = sanitize_title( wp_unslash( $input['slug'] ) );
	if ( isset( $input['description'] ) ) $p['description'] = wp_kses_post( wp_unslash( $input['description'] ) );
	if ( empty( $p ) ) return wsp_woo_fail( __( 'No fields to update provided.', 'wsp-mcp-ai-agents-connector' ) );
	$res = wsp_woo_rest( 'PUT', 'products/tags/' . $id, $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( wsp_woo_term_row( $res ) );
}

// ---------------------------------------------
// EXTENDED PRODUCT FIELDS (shipping, inventory, tax, linked products)
// ---------------------------------------------

/**
 * Validate the optional product fields of the create / update tools. Nothing is written here, so
 * a bad value fails before the product changes. "" clears a number, date or shipping class.
 *
 * @param array      $input   Tool input.
 * @param WC_Product $product Product the values are for.
 * @return array|string Map of setter suffix => clean value (apply with set_{key}), or an error.
 */
function wsp_woo_prepare_product_fields( $input, $product ) {
	$out          = array();
	$is_variation = $product->is_type( 'variation' );

	if ( $is_variation ) {
		foreach ( array( 'sold_individually', 'tax_status', 'purchase_note', 'reviews_allowed', 'upsell_ids', 'cross_sell_ids' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				/* translators: 1: field name. */
				return sprintf( __( 'A variation has no "%s" of its own. Set it on the parent product.', 'wsp-mcp-ai-agents-connector' ), $key );
			}
		}
	}

	foreach ( array( 'weight', 'length', 'width', 'height' ) as $key ) {
		if ( ! isset( $input[ $key ] ) ) continue;
		$value = is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : null;
		if ( null === $value || ( '' !== $value && ( ! is_numeric( $value ) || (float) $value < 0 ) ) ) {
			/* translators: 1: field name. */
			return sprintf( __( '%s must be a number of 0 or more (use a dot for decimals), or "" to clear it.', 'wsp-mcp-ai-agents-connector' ), $key );
		}
		$out[ $key ] = $value;
	}

	if ( isset( $input['shipping_class'] ) ) {
		$value = is_scalar( $input['shipping_class'] ) ? trim( sanitize_text_field( (string) $input['shipping_class'] ) ) : '';
		$id    = 0;
		if ( '' !== $value && '0' !== $value ) {
			$term = get_term_by( 'slug', sanitize_title( $value ), 'product_shipping_class' );
			if ( ! $term ) $term = get_term_by( 'name', $value, 'product_shipping_class' );
			if ( ! $term && ctype_digit( $value ) ) $term = get_term( (int) $value, 'product_shipping_class' );
			if ( ! $term || is_wp_error( $term ) ) {
				/* translators: 1: shipping class. */
				return sprintf( __( 'Shipping class "%s" not found. Create it under WooCommerce > Settings > Shipping > Classes.', 'wsp-mcp-ai-agents-connector' ), $value );
			}
			$id = (int) $term->term_id;
		}
		$out['shipping_class_id'] = $id;
	}

	foreach ( array( 'manage_stock', 'sold_individually', 'virtual', 'downloadable', 'reviews_allowed' ) as $key ) {
		if ( ! isset( $input[ $key ] ) ) continue;
		$value = filter_var( $input[ $key ], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		if ( null === $value ) {
			/* translators: 1: field name. */
			return sprintf( __( '%s must be true or false.', 'wsp-mcp-ai-agents-connector' ), $key );
		}
		$out[ $key ] = $value;
	}
	if ( isset( $out['manage_stock'] ) && ! $out['manage_stock'] && isset( $input['stock_qty'] ) ) {
		return __( 'stock_qty needs stock management. Do not send manage_stock=false with it.', 'wsp-mcp-ai-agents-connector' );
	}

	$enums = array(
		'stock_status' => array( 'instock', 'outofstock', 'onbackorder' ),
		'backorders'   => array( 'no', 'notify', 'yes' ),
		'tax_status'   => array( 'taxable', 'shipping', 'none' ),
	);
	foreach ( $enums as $key => $allowed ) {
		if ( ! isset( $input[ $key ] ) ) continue;
		$value = is_string( $input[ $key ] ) ? strtolower( trim( $input[ $key ] ) ) : '';
		if ( ! in_array( $value, $allowed, true ) ) {
			/* translators: 1: field name, 2: allowed values. */
			return sprintf( __( 'Invalid %1$s. Allowed values: %2$s.', 'wsp-mcp-ai-agents-connector' ), $key, implode( ', ', $allowed ) );
		}
		$out[ $key ] = $value;
	}

	if ( isset( $input['tax_class'] ) ) {
		$value   = is_string( $input['tax_class'] ) ? sanitize_title( $input['tax_class'] ) : '';
		$value   = 'standard' === $value ? '' : $value;
		$allowed = WC_Tax::get_tax_class_slugs();
		if ( $is_variation ) $allowed[] = 'parent';
		if ( '' !== $value && ! in_array( $value, $allowed, true ) ) {
			/* translators: 1: allowed values. */
			return sprintf( __( 'Unknown tax_class. Allowed values: standard, %s.', 'wsp-mcp-ai-agents-connector' ), implode( ', ', $allowed ) );
		}
		$out['tax_class'] = $value;
	}

	if ( isset( $input['low_stock_amount'] ) ) {
		$value = is_scalar( $input['low_stock_amount'] ) ? trim( (string) $input['low_stock_amount'] ) : null;
		if ( null === $value || ( '' !== $value && ! ctype_digit( $value ) ) ) {
			return __( 'low_stock_amount must be a whole number of 0 or more, or "" to clear it.', 'wsp-mcp-ai-agents-connector' );
		}
		$out['low_stock_amount'] = '' === $value ? '' : (int) $value;
	}

	foreach ( array( 'date_on_sale_from' => '00:00:00', 'date_on_sale_to' => '23:59:59' ) as $key => $day_time ) {
		if ( ! isset( $input[ $key ] ) ) continue;
		$value = is_string( $input[ $key ] ) ? trim( $input[ $key ] ) : null;
		if ( '' !== $value ) {
			if ( null === $value || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})([T ]([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?)?$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				/* translators: 1: field name. */
				return sprintf( __( '%s must be a date (YYYY-MM-DD or YYYY-MM-DDTHH:MM, site time), or "" to clear it.', 'wsp-mcp-ai-agents-connector' ), $key );
			}
			if ( empty( $m[4] ) ) $value .= ' ' . $day_time;
		}
		$out[ $key ] = $value;
	}
	if ( isset( $out['date_on_sale_from'] ) || isset( $out['date_on_sale_to'] ) ) {
		$range = array();
		foreach ( array( 'date_on_sale_from', 'date_on_sale_to' ) as $key ) {
			$current       = $product->{"get_$key"}( 'edit' );
			$range[ $key ] = isset( $out[ $key ] ) ? str_replace( 'T', ' ', $out[ $key ] ) : ( $current ? $current->date( 'Y-m-d H:i:s' ) : '' );
		}
		if ( '' !== $range['date_on_sale_from'] && '' !== $range['date_on_sale_to'] && strtotime( $range['date_on_sale_from'] ) > strtotime( $range['date_on_sale_to'] ) ) {
			return __( 'date_on_sale_from must be before date_on_sale_to.', 'wsp-mcp-ai-agents-connector' );
		}
	}

	if ( isset( $input['purchase_note'] ) ) {
		$out['purchase_note'] = wp_kses_post( (string) $input['purchase_note'] );
	}
	if ( isset( $input['menu_order'] ) ) {
		$out['menu_order'] = intval( $input['menu_order'] );
	}

	foreach ( array( 'upsell_ids', 'cross_sell_ids' ) as $key ) {
		if ( ! isset( $input[ $key ] ) ) continue;
		if ( ! is_array( $input[ $key ] ) ) {
			/* translators: 1: field name. */
			return sprintf( __( '%s must be an array of product IDs.', 'wsp-mcp-ai-agents-connector' ), $key );
		}
		$ids = array();
		foreach ( $input[ $key ] as $id ) {
			$id = intval( $id );
			if ( $id === $product->get_id() || ! in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) || 'trash' === get_post_status( $id ) ) {
				/* translators: 1: field name, 2: product ID. */
				return sprintf( __( '%1$s: %2$s is not another product.', 'wsp-mcp-ai-agents-connector' ), $key, $id );
			}
			$ids[] = $id;
		}
		$out[ $key ] = array_values( array_unique( $ids ) );
	}

	return $out;
}

/** Set prepared fields on a product object (not saved here). */
function wsp_woo_set_product_fields( $product, $fields ) {
	foreach ( $fields as $key => $value ) {
		$product->{"set_$key"}( $value );
	}
}

/** Term rows [ { id, name, slug } ] for a list of term IDs. */
function wsp_woo_term_refs( $ids, $taxonomy ) {
	$out = array();
	foreach ( $ids as $id ) {
		$term = get_term( $id, $taxonomy );
		if ( $term && ! is_wp_error( $term ) ) {
			$out[] = array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
		}
	}
	return $out;
}

/** Stored values of the fields the create / update tools can set, for wsp_woo_get_product. */
function wsp_woo_product_details( $p ) {
	$date       = function ( $d ) { return $d ? $d->date( 'Y-m-d\TH:i:s' ) : null; };
	$attributes = array();
	foreach ( $p->get_attributes() as $key => $a ) {
		if ( ! $a instanceof WC_Product_Attribute ) {
			$attributes[] = array( 'name' => $key, 'value' => $a ); // variation: name => chosen value
			continue;
		}
		$attributes[] = array(
			'name'      => $a->get_name(),
			'options'   => $a->is_taxonomy() ? wp_list_pluck( (array) $a->get_terms(), 'name' ) : $a->get_options(),
			'visible'   => (bool) $a->get_visible(),
			'variation' => (bool) $a->get_variation(),
		);
	}
	$class_id = (int) $p->get_shipping_class_id();
	$details  = array(
		'type'              => $p->get_type(),
		'parent_id'         => (int) $p->get_parent_id(),
		'variation_ids'     => $p->is_type( 'variable' ) ? array_map( 'intval', $p->get_children() ) : array(),
		'slug'              => $p->get_slug(),
		'permalink'         => $p->get_permalink(),
		'sale_price'        => $p->get_sale_price(),
		'date_on_sale_from' => $date( $p->get_date_on_sale_from() ),
		'date_on_sale_to'   => $date( $p->get_date_on_sale_to() ),
		'weight'            => $p->get_weight(),
		'length'            => $p->get_length(),
		'width'             => $p->get_width(),
		'height'            => $p->get_height(),
		'weight_unit'       => get_option( 'woocommerce_weight_unit' ),
		'dimension_unit'    => get_option( 'woocommerce_dimension_unit' ),
		'shipping_class'    => $class_id ? wsp_woo_term_refs( array( $class_id ), 'product_shipping_class' ) : array(),
		'manage_stock'      => $p->get_manage_stock(),
		'stock_qty'         => $p->get_stock_quantity(),
		'stock_status'      => $p->get_stock_status(),
		'backorders'        => $p->get_backorders(),
		'sold_individually' => $p->get_sold_individually(),
		'tax_status'        => $p->get_tax_status(),
		'tax_class'         => $p->get_tax_class(),
		'virtual'           => $p->get_virtual(),
		'downloadable'      => $p->get_downloadable(),
		'menu_order'        => $p->get_menu_order(),
		'reviews_allowed'   => $p->get_reviews_allowed(),
		'upsell_ids'        => array_map( 'intval', $p->get_upsell_ids() ),
		'cross_sell_ids'    => array_map( 'intval', $p->get_cross_sell_ids() ),
		'categories'        => wsp_woo_term_refs( $p->get_category_ids(), 'product_cat' ),
		'tags'              => wsp_woo_term_refs( $p->get_tag_ids(), 'product_tag' ),
		'brands'            => wsp_woo_product_brands( $p->get_id() ),
		'attributes'        => $attributes,
	);
	// These are for people who manage the product, not every edit_posts user.
	if ( current_user_can( 'edit_post', $p->get_id() ) ) {
		$details['purchase_note']    = $p->get_purchase_note();
		$details['low_stock_amount'] = $p->get_low_stock_amount();
	}
	return $details;
}

// ---------------------------------------------
// PRODUCT BRANDS
// ---------------------------------------------

function wsp_woo_save_product_brand( $input, $id ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	if ( ! taxonomy_exists( 'product_brand' ) ) {
		return wsp_woo_fail( __( 'Brands are not available on this site: the product_brand taxonomy is not registered (WooCommerce 9.6+ includes Brands).', 'wsp-mcp-ai-agents-connector' ) );
	}
	if ( null !== $id && ( ! $id || ! term_exists( $id, 'product_brand' ) ) ) return wsp_woo_fail( __( 'Product brand not found.', 'wsp-mcp-ai-agents-connector' ) );
	if ( null === $id && empty( $input['name'] ) ) return wsp_woo_fail( __( 'name is required.', 'wsp-mcp-ai-agents-connector' ) );
	$p = wsp_woo_category_params( $input, null === $id ); // same fields as categories
	if ( is_string( $p ) ) return wsp_woo_fail( $p );
	if ( empty( $p ) ) return wsp_woo_fail( __( 'No fields to update provided.', 'wsp-mcp-ai-agents-connector' ) );
	if ( ! empty( $p['parent'] ) && ( $p['parent'] === $id || ! term_exists( $p['parent'], 'product_brand' ) ) ) {
		return wsp_woo_fail( __( 'Invalid parent brand.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$res = null === $id ? wsp_woo_rest( 'POST', 'products/brands', $p ) : wsp_woo_rest( 'PUT', 'products/brands/' . $id, $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( wsp_woo_term_row( $res ) );
}
function wsp_execute_woo_create_product_brand( $input ) { return wsp_woo_save_product_brand( $input, null ); }
function wsp_execute_woo_update_product_brand( $input ) { return wsp_woo_save_product_brand( $input, isset( $input['id'] ) ? intval( $input['id'] ) : 0 ); }
function wsp_execute_woo_delete_product_brand( $input ) { return wsp_woo_delete_term_tool( $input, 'product_brand', 'product brand' ); }

// ---------------------------------------------
// GLOBAL ATTRIBUTES & TERMS
// ---------------------------------------------

function wsp_woo_attribute_row( $a ) {
	return array(
		'id'           => (int) $a['id'],
		'name'         => $a['name'],
		'slug'         => $a['slug'],
		'taxonomy'     => 'pa_' . preg_replace( '/^pa_/', '', $a['slug'] ),
		'type'         => $a['type'],
		'order_by'     => $a['order_by'],
		'has_archives' => (bool) $a['has_archives'],
	);
}

function wsp_woo_attribute_params( $input ) {
	$p = array();
	if ( isset( $input['name'] ) ) $p['name'] = sanitize_text_field( wp_unslash( $input['name'] ) );
	if ( isset( $input['slug'] ) ) $p['slug'] = sanitize_title( wp_unslash( $input['slug'] ) );
	if ( isset( $input['type'] ) ) {
		$type = sanitize_key( $input['type'] );
		if ( ! in_array( $type, array( 'select', 'text' ), true ) ) return 'type must be "select" or "text".';
		$p['type'] = $type;
	}
	if ( isset( $input['order_by'] ) ) {
		$ob = sanitize_key( $input['order_by'] );
		if ( ! in_array( $ob, array( 'menu_order', 'name', 'name_num', 'id' ), true ) ) return 'order_by must be one of: menu_order, name, name_num, id.';
		$p['order_by'] = $ob;
	}
	if ( isset( $input['has_archives'] ) ) $p['has_archives'] = filter_var( $input['has_archives'], FILTER_VALIDATE_BOOLEAN );
	return $p;
}

function wsp_execute_woo_get_attributes( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$rows = wsp_woo_rest( 'GET', 'products/attributes' );
	if ( is_wp_error( $rows ) ) return wsp_woo_fail( $rows->get_error_message() );
	$out = array_map( 'wsp_woo_attribute_row', $rows );
	return wsp_woo_ok( array( 'items' => $out, 'total' => count( $out ) ) );
}

function wsp_execute_woo_create_attribute( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	if ( empty( $input['name'] ) ) return wsp_woo_fail( __( 'name is required.', 'wsp-mcp-ai-agents-connector' ) );
	$p = wsp_woo_attribute_params( $input );
	if ( is_string( $p ) ) return wsp_woo_fail( $p );
	$res = wsp_woo_rest( 'POST', 'products/attributes', $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( wsp_woo_attribute_row( $res ) );
}

function wsp_execute_woo_update_attribute( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	if ( ! $id ) return wsp_woo_fail( __( 'id is required.', 'wsp-mcp-ai-agents-connector' ) );
	$p = wsp_woo_attribute_params( $input );
	if ( is_string( $p ) ) return wsp_woo_fail( $p );
	if ( empty( $p ) ) return wsp_woo_fail( __( 'No fields to update provided.', 'wsp-mcp-ai-agents-connector' ) );
	$res = wsp_woo_rest( 'PUT', 'products/attributes/' . $id, $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( wsp_woo_attribute_row( $res ) );
}

function wsp_execute_woo_delete_attribute( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	if ( ! $id ) return wsp_woo_fail( __( 'id is required.', 'wsp-mcp-ai-agents-connector' ) );
	if ( ! wsp_woo_flag( $input, 'force' ) ) {
		return wsp_woo_fail( __( 'Attributes cannot be moved to the trash and deleting one deletes all its terms. Pass force=true to delete it permanently.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$res = wsp_woo_rest( 'DELETE', 'products/attributes/' . $id, array( 'force' => true ) );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( array( 'id' => $id, 'name' => $res['name'], 'trashed' => false, 'permanent' => true, 'result' => 'permanently_deleted' ) );
}

function wsp_execute_woo_get_attribute_terms( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$aid = isset( $input['attribute_id'] ) ? intval( $input['attribute_id'] ) : 0;
	if ( ! $aid ) return wsp_woo_fail( __( 'attribute_id is required.', 'wsp-mcp-ai-agents-connector' ) );
	$params = array( 'per_page' => 100, 'hide_empty' => false );
	if ( ! empty( $input['search'] ) ) $params['search'] = sanitize_text_field( wp_unslash( $input['search'] ) );
	$rows = wsp_woo_rest( 'GET', "products/attributes/{$aid}/terms", $params );
	if ( is_wp_error( $rows ) ) return wsp_woo_fail( $rows->get_error_message() );
	$out = array_map( 'wsp_woo_term_row', $rows );
	return wsp_woo_ok( array( 'attribute_id' => $aid, 'items' => $out, 'total' => count( $out ) ) );
}

function wsp_execute_woo_create_attribute_term( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$aid = isset( $input['attribute_id'] ) ? intval( $input['attribute_id'] ) : 0;
	if ( ! $aid || empty( $input['name'] ) ) return wsp_woo_fail( __( 'attribute_id and name are required.', 'wsp-mcp-ai-agents-connector' ) );
	$p = array( 'name' => sanitize_text_field( wp_unslash( $input['name'] ) ) );
	if ( isset( $input['slug'] ) ) $p['slug'] = sanitize_title( wp_unslash( $input['slug'] ) );
	$res = wsp_woo_rest( 'POST', "products/attributes/{$aid}/terms", $p );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	$row = wsp_woo_term_row( $res );
	$row['attribute_id'] = $aid;
	return wsp_woo_ok( $row );
}

function wsp_execute_woo_delete_attribute_term( $input ) {
	$e = wsp_woo_guard();
	if ( $e ) {
		return $e;
	}
	$aid = isset( $input['attribute_id'] ) ? intval( $input['attribute_id'] ) : 0;
	$id  = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
	if ( ! $aid || ! $id ) return wsp_woo_fail( __( 'attribute_id and id are required.', 'wsp-mcp-ai-agents-connector' ) );
	if ( ! wsp_woo_flag( $input, 'force' ) ) {
		return wsp_woo_fail( __( 'Attribute terms cannot be moved to the trash. Pass force=true to delete it permanently.', 'wsp-mcp-ai-agents-connector' ) );
	}
	$res = wsp_woo_rest( 'DELETE', "products/attributes/{$aid}/terms/{$id}", array( 'force' => true ) );
	if ( is_wp_error( $res ) ) return wsp_woo_fail( $res->get_error_message() );
	return wsp_woo_ok( array( 'id' => $id, 'name' => $res['name'], 'attribute_id' => $aid, 'trashed' => false, 'permanent' => true, 'result' => 'permanently_deleted' ) );
}

// ---------------------------------------------
// PRODUCT CATEGORY / TAG / ATTRIBUTE ASSIGNMENT
// (called from wsp_execute_woo_create_product / _update_product)
// ---------------------------------------------

/**
 * Apply `categories` / `tags` (arrays of term IDs) to a product object (not saved here).
 * Returns null on success or an error string.
 */
function wsp_woo_apply_product_terms( $product, $input ) {
	if ( isset( $input['categories'] ) ) {
		$ids = wsp_woo_validate_term_ids( $input['categories'], 'product_cat' );
		if ( is_string( $ids ) ) return $ids;
		$product->set_category_ids( $ids );
	}
	if ( isset( $input['tags'] ) ) {
		$ids = wsp_woo_validate_term_ids( $input['tags'], 'product_tag' );
		if ( is_string( $ids ) ) return $ids;
		$product->set_tag_ids( $ids );
	}
	return null;
}

/**
 * Resolve `brands` input (term IDs, slugs or names; a single value is also accepted) to
 * product_brand term IDs. Unknown brands are an error, not auto-created, so a typo can't
 * add a duplicate brand. Returns int[] or an error string.
 */
function wsp_woo_resolve_brand_ids( $items ) {
	if ( ! taxonomy_exists( 'product_brand' ) ) {
		return __( 'Brands are not available on this site: the product_brand taxonomy is not registered (WooCommerce 9.6+ includes Brands).', 'wsp-mcp-ai-agents-connector' );
	}
	$ids = array();
	foreach ( (array) $items as $item ) {
		if ( ! is_scalar( $item ) ) return __( 'Each brand must be a brand ID, slug or name.', 'wsp-mcp-ai-agents-connector' );
		$value = trim( sanitize_text_field( (string) $item ) );
		if ( '' === $value ) continue;
		$term = null;
		if ( ctype_digit( $value ) ) {
			$term = get_term( (int) $value, 'product_brand' );
		}
		if ( ! $term || is_wp_error( $term ) ) {
			$term = get_term_by( 'slug', sanitize_title( $value ), 'product_brand' );
		}
		if ( ! $term ) {
			$term = get_term_by( 'name', $value, 'product_brand' );
		}
		if ( ! $term || is_wp_error( $term ) ) {
			return sprintf( /* translators: 1: value. */ __( "Brand '%s' not found. Use wsp_woo_get_product_brands to list existing brands.", 'wsp-mcp-ai-agents-connector' ), $value );
		}
		$ids[] = (int) $term->term_id;
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Validate `gallery_image_ids` (array of media IDs, or a "1,2,3" string) for a product gallery.
 * Every ID must be an image in the media library. Keeps the given order and drops duplicates.
 * Returns int[] or an error string.
 */
function wsp_woo_validate_gallery_ids( $items ) {
	if ( is_string( $items ) ) {
		$items = '' === trim( $items ) ? array() : explode( ',', $items );
	}
	if ( ! is_array( $items ) ) return __( 'gallery_image_ids must be an array of media IDs.', 'wsp-mcp-ai-agents-connector' );
	$ids = array();
	foreach ( $items as $item ) {
		if ( ! is_scalar( $item ) || ! ctype_digit( trim( (string) $item ) ) ) {
			return __( 'gallery_image_ids must contain media IDs (integers) only.', 'wsp-mcp-ai-agents-connector' );
		}
		$id = (int) trim( (string) $item );
		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) ) {
			return sprintf( /* translators: 1: media ID. */ __( 'Media ID %s not found in the media library. Upload it first with wsp_upload_media_from_url.', 'wsp-mcp-ai-agents-connector' ), $id );
		}
		if ( ! wp_attachment_is_image( $id ) ) {
			return sprintf( /* translators: 1: media ID. */ __( 'Media ID %s is not an image.', 'wsp-mcp-ai-agents-connector' ), $id );
		}
		$ids[] = $id;
	}
	return array_values( array_unique( $ids ) );
}

/** Brands currently assigned to a product, as [ { id, name, slug } ]. */
function wsp_woo_product_brands( $product_id ) {
	if ( ! taxonomy_exists( 'product_brand' ) ) return array();
	$terms = wp_get_object_terms( $product_id, 'product_brand' );
	if ( is_wp_error( $terms ) ) return array();
	$out = array();
	foreach ( $terms as $t ) {
		$out[] = array( 'id' => (int) $t->term_id, 'name' => $t->name, 'slug' => $t->slug );
	}
	return $out;
}

/**
 * Build WC_Product_Attribute objects. Each item:
 *  - custom attribute: { name, options: [strings], visible?, variation? }
 *  - global attribute: { attribute_id | taxonomy ("pa_color"), options: [term names/slugs], visible?, variation? }
 * `variation` defaults to true for variable products, false otherwise.
 * Returns WC_Product_Attribute[] or error string.
 */
function wsp_woo_build_attributes( $items, $is_variable ) {
	if ( ! is_array( $items ) ) return __( 'attributes must be an array.', 'wsp-mcp-ai-agents-connector' );
	$built    = array();
	$position = 0;
	foreach ( $items as $a ) {
		if ( ! is_array( $a ) ) return __( 'Each attribute must be an object.', 'wsp-mcp-ai-agents-connector' );
		$options = isset( $a['options'] ) ? $a['options'] : array();
		if ( ! is_array( $options ) ) $options = array_map( 'trim', explode( '|', (string) $options ) );
		$options = array_values( array_filter( array_map( 'sanitize_text_field', $options ), 'strlen' ) );
		if ( empty( $options ) ) continue;

		$attr = new WC_Product_Attribute();
		$tax  = '';
		if ( ! empty( $a['attribute_id'] ) ) {
			$tax = wc_attribute_taxonomy_name_by_id( intval( $a['attribute_id'] ) );
			if ( ! $tax ) 			return sprintf( /* translators: 1: value. */ __( 'Global attribute ID %s not found.', 'wsp-mcp-ai-agents-connector' ), intval( $a['attribute_id'] ) );
		} elseif ( ! empty( $a['taxonomy'] ) ) {
			$tax = sanitize_key( $a['taxonomy'] );
			if ( 0 !== strpos( $tax, 'pa_' ) ) $tax = 'pa_' . $tax;
		}
		if ( $tax ) {
			if ( ! taxonomy_exists( $tax ) ) return sprintf( /* translators: 1: taxonomy. */ __( 'Global attribute taxonomy %s does not exist. Create it with wsp_woo_create_attribute first.', 'wsp-mcp-ai-agents-connector' ), $tax );
			$term_ids = array();
			foreach ( $options as $opt ) {
				$term = get_term_by( 'slug', sanitize_title( $opt ), $tax );
				if ( ! $term ) $term = get_term_by( 'name', $opt, $tax );
				if ( ! $term ) {
					$new = wp_insert_term( $opt, $tax );
					if ( is_wp_error( $new ) ) return sprintf( /* translators: 1: value, 2: value, 3: value. */ __( 'Could not create term \'%1$s\' in %2$s: %3$s', 'wsp-mcp-ai-agents-connector' ), $opt, $tax, $new->get_error_message() );
					$term_ids[] = (int) $new['term_id'];
				} else {
					$term_ids[] = (int) $term->term_id;
				}
			}
			$attr->set_id( wc_attribute_taxonomy_id_by_name( $tax ) );
			$attr->set_name( $tax );
			$attr->set_options( $term_ids );
		} else {
			if ( empty( $a['name'] ) ) return __( 'Each attribute needs a name (custom) or attribute_id/taxonomy (global).', 'wsp-mcp-ai-agents-connector' );
			$attr->set_name( sanitize_text_field( $a['name'] ) );
			$attr->set_options( $options );
		}
		$attr->set_position( $position++ );
		$attr->set_visible( isset( $a['visible'] ) ? filter_var( $a['visible'], FILTER_VALIDATE_BOOLEAN ) : true );
		$attr->set_variation( isset( $a['variation'] ) ? filter_var( $a['variation'], FILTER_VALIDATE_BOOLEAN ) : $is_variable );
		$built[] = $attr;
	}
	return $built;
}
