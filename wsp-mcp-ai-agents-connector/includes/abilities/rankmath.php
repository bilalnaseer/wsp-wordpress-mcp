<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function wsp_rankmath_is_active() {
    return class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' );
}

function wsp_rankmath_meta_key( $key ) {
    $map = array(
        'title'         => 'rank_math_title',
        'description'   => 'rank_math_description',
        'focus_keyword' => 'rank_math_focus_keyword',
        'canonical_url' => 'rank_math_canonical_url',
        'robots'        => 'rank_math_robots',
    );

    return isset( $map[ $key ] ) ? $map[ $key ] : '';
}

function wsp_rankmath_get_meta( $post_id, $key ) {
    $meta_key = wsp_rankmath_meta_key( $key );
    if ( '' === $meta_key ) {
        return '';
    }

    $value = get_post_meta( $post_id, $meta_key, true );
    return is_string( $value ) ? $value : '';
}

function wsp_rankmath_set_meta( $post_id, $key, $value ) {
    $meta_key = wsp_rankmath_meta_key( $key );
    if ( '' === $meta_key ) {
        return;
    }

    // Rank Math treats missing meta as "use the global template",
    // so clearing a field should remove the row rather than store ''.
    if ( '' === $value || array() === $value ) {
        delete_post_meta( $post_id, $meta_key );
        return;
    }

    update_post_meta( $post_id, $meta_key, $value );
}

function wsp_rankmath_validate_post( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post ) {
        return new WP_Error( 'post_not_found', __( 'Post not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return new WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'wsp-mcp-ai-agents-connector' ) );
    }

    return $post;
}

function wsp_rankmath_validate_term( $term_id, $taxonomy ) {
    if ( ! taxonomy_exists( $taxonomy ) ) {
        return new WP_Error( 'invalid_taxonomy', sprintf( /* translators: 1: value. */ __( 'Taxonomy "%s" does not exist.', 'wsp-mcp-ai-agents-connector' ), $taxonomy ) );
    }

    $term = get_term( $term_id, $taxonomy );
    if ( ! $term || is_wp_error( $term ) ) {
        return new WP_Error( 'term_not_found', __( 'Term not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $tax_obj = get_taxonomy( $taxonomy );
    $cap     = $tax_obj ? $tax_obj->cap->edit_terms : 'manage_categories';
    if ( ! current_user_can( $cap ) ) {
        return new WP_Error( 'forbidden', __( 'You do not have permission to edit terms in this taxonomy.', 'wsp-mcp-ai-agents-connector' ) );
    }

    return $term;
}

function wsp_rankmath_get_term_meta( $term_id, $key ) {
    $map = array(
        'title'         => 'rank_math_title',
        'description'   => 'rank_math_description',
        'focus_keyword' => 'rank_math_focus_keyword',
    );

    if ( ! isset( $map[ $key ] ) ) {
        return '';
    }

    $value = get_term_meta( $term_id, $map[ $key ], true );
    return is_string( $value ) ? $value : '';
}

function wsp_rankmath_set_term_meta( $term_id, $key, $value ) {
    $map = array(
        'title'         => 'rank_math_title',
        'description'   => 'rank_math_description',
        'focus_keyword' => 'rank_math_focus_keyword',
    );

    if ( ! isset( $map[ $key ] ) ) {
        return;
    }

    if ( '' === $value ) {
        delete_term_meta( $term_id, $map[ $key ] );
        return;
    }

    update_term_meta( $term_id, $map[ $key ], $value );
}

function wsp_rankmath_format_term_seo_data( $term ) {
    $term_id = $term->term_id;
    $score   = get_term_meta( $term_id, 'rank_math_seo_score', true );

    return array(
        'term_id'          => $term_id,
        'taxonomy'         => $term->taxonomy,
        'name'             => $term->name,
        'seo_title'        => wsp_rankmath_get_term_meta( $term_id, 'title' ),
        'meta_description' => wsp_rankmath_get_term_meta( $term_id, 'description' ),
        'focus_keyword'    => wsp_rankmath_get_term_meta( $term_id, 'focus_keyword' ),
        'seo_score'        => '' === $score ? null : intval( $score ),
        'url'              => get_term_link( $term ),
    );
}

function wsp_rankmath_format_seo_data( $post ) {
    $post_id = $post->ID;
    $score   = get_post_meta( $post_id, 'rank_math_seo_score', true );

    return array(
        'post_id'          => $post_id,
        'post_type'        => $post->post_type,
        'title'            => get_the_title( $post_id ),
        'seo_title'        => wsp_rankmath_get_meta( $post_id, 'title' ),
        'meta_description' => wsp_rankmath_get_meta( $post_id, 'description' ),
        'focus_keyword'    => wsp_rankmath_get_meta( $post_id, 'focus_keyword' ),
        'seo_score'        => '' === $score ? null : intval( $score ),
        'url'              => get_permalink( $post_id ),
        'canonical_url'    => wsp_rankmath_get_meta( $post_id, 'canonical_url' ),
        'robots'           => array_values( array_filter( (array) get_post_meta( $post_id, 'rank_math_robots', true ) ) ),
    );
}

// ─────────────────────────────────────────────
// EXECUTE
// ─────────────────────────────────────────────

/**
 * Read the target post ID from tool input. The SEO read tools return it as
 * "post_id", so agents often send that back instead of "id" (issue #85).
 */
function wsp_rankmath_input_post_id( $input ) {
    $post_id = intval( isset( $input['id'] ) ? $input['id'] : ( isset( $input['post_id'] ) ? $input['post_id'] : 0 ) );
    if ( $post_id < 1 ) {
        return new WP_Error( 'missing_id', __( 'Provide "id": the post or product ID.', 'wsp-mcp-ai-agents-connector' ) );
    }
    return $post_id;
}

function wsp_execute_rankmath_get_seo( $input ) {
    $post_id = wsp_rankmath_input_post_id( $input );
    if ( is_wp_error( $post_id ) ) {
        return $post_id;
    }
    $post    = wsp_rankmath_validate_post( $post_id );
    if ( is_wp_error( $post ) ) {
        return $post;
    }

    return wsp_rankmath_format_seo_data( $post );
}

function wsp_execute_rankmath_bulk_get_seo( $input ) {
    $ids = isset( $input['ids'] ) && is_array( $input['ids'] ) ? $input['ids'] : array();
    $ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

    if ( ! $ids ) {
        return new WP_Error( 'missing_ids', __( 'Provide "ids": an array of post or product IDs.', 'wsp-mcp-ai-agents-connector' ) );
    }
    if ( count( $ids ) > 100 ) {
        return new WP_Error( 'too_many_ids', __( 'Send at most 100 IDs per call.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $results = array();
    $errors  = array();
    foreach ( $ids as $post_id ) {
        $post = wsp_rankmath_validate_post( $post_id );
        if ( is_wp_error( $post ) ) {
            $errors[] = array( 'id' => $post_id, 'error' => $post->get_error_message() );
            continue;
        }
        $results[] = wsp_rankmath_format_seo_data( $post );
    }

    return array( 'results' => $results, 'errors' => $errors, 'total' => count( $results ) );
}

/**
 * Run a WP_Query limited to posts that have no value for at least one of the
 * given Rank Math fields. Uses NOT EXISTS subqueries: a meta_query with several
 * OR'd "missing" clauses joins postmeta repeatedly and is too slow on large
 * catalogs.
 */
function wsp_rankmath_query_missing( $args, $fields ) {
    $filter = function ( $where ) use ( $fields ) {
        global $wpdb;
        $clauses = array();
        foreach ( $fields as $field ) {
            $clauses[] = $wpdb->prepare(
                "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} wsp_pm WHERE wsp_pm.post_id = {$wpdb->posts}.ID AND wsp_pm.meta_key = %s AND wsp_pm.meta_value <> '')",
                wsp_rankmath_meta_key( $field )
            );
        }
        return $where . ' AND (' . implode( ' OR ', $clauses ) . ')';
    };

    add_filter( 'posts_where', $filter );
    $query = new WP_Query( $args );
    remove_filter( 'posts_where', $filter );

    return $query;
}

function wsp_execute_rankmath_seo_audit( $input ) {
    $post_type = ! empty( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : ( post_type_exists( 'product' ) ? 'product' : 'post' );
    $type      = get_post_type_object( $post_type );
    if ( ! $type || ! $type->public || 'attachment' === $post_type ) {
        return new WP_Error( 'invalid_post_type', sprintf( /* translators: 1: value. */ __( 'Post type "%s" cannot be audited.', 'wsp-mcp-ai-agents-connector' ), $post_type ) );
    }

    $status = ! empty( $input['status'] ) ? sanitize_key( $input['status'] ) : 'publish';
    if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ) {
        return new WP_Error( 'invalid_status', __( 'Status must be publish, draft, pending, future or private.', 'wsp-mcp-ai-agents-connector' ) );
    }

    // A catalog-wide report covers other people's items, so require the matching type capabilities.
    if ( ! current_user_can( $type->cap->edit_others_posts ) || ! current_user_can( $type->cap->edit_published_posts )
        || ( 'private' === $status && ! current_user_can( $type->cap->edit_private_posts ) ) ) {
        return new WP_Error( 'forbidden', __( 'You do not have permission to audit all items of this post type.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $all_fields = array( 'seo_title' => 'title', 'meta_description' => 'description', 'focus_keyword' => 'focus_keyword' );
    $wanted     = isset( $input['missing'] ) && is_array( $input['missing'] ) ? array_map( 'sanitize_key', $input['missing'] ) : array();
    $wanted     = array_intersect_key( $all_fields, array_flip( $wanted ) );
    if ( ! $wanted ) {
        $wanted = $all_fields;
    }

    $per_page = isset( $input['per_page'] ) ? min( 200, max( 1, intval( $input['per_page'] ) ) ) : 50;
    $page     = isset( $input['page'] ) ? max( 1, intval( $input['page'] ) ) : 1;

    $base  = array( 'post_type' => $post_type, 'post_status' => $status, 'ignore_sticky_posts' => true );
    $count = array_merge( $base, array( 'posts_per_page' => 1, 'fields' => 'ids' ) );

    $all_items = new WP_Query( $count );
    $missing   = array();
    foreach ( $all_fields as $name => $field ) {
        $missing[ $name ] = intval( wsp_rankmath_query_missing( $count, array( $field ) )->found_posts );
    }
    $missing['any'] = intval( wsp_rankmath_query_missing( $count, array_values( $all_fields ) )->found_posts );

    $total = intval( wsp_rankmath_query_missing( $count, array_values( $wanted ) )->found_posts );
    $list  = wsp_rankmath_query_missing(
        array_merge( $base, array( 'posts_per_page' => $per_page, 'paged' => $page, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true ) ),
        array_values( $wanted )
    );

    $items = array();
    foreach ( $list->posts as $post ) {
        $data = wsp_rankmath_format_seo_data( $post );
        $gaps = array();
        foreach ( array_keys( $all_fields ) as $name ) {
            if ( '' === $data[ $name ] ) {
                $gaps[] = $name;
            }
        }
        $items[] = array(
            'post_id'       => $data['post_id'],
            'title'         => $data['title'],
            'url'           => $data['url'],
            'missing'       => $gaps,
            'focus_keyword' => $data['focus_keyword'],
            'seo_score'     => $data['seo_score'],
        );
    }

    $total_pages = (int) ceil( $total / $per_page );
    $has_more    = $page < $total_pages;

    return array(
        'post_type'      => $post_type,
        'status'         => $status,
        'total_items'    => intval( $all_items->found_posts ),
        'missing_counts' => $missing,
        'total'          => $total,
        'page'           => $page,
        'per_page'       => $per_page,
        'total_pages'    => $total_pages,
        'has_more'       => $has_more,
        'next_page'      => $has_more ? $page + 1 : null,
        'items'          => $items,
    );
}

function wsp_execute_rankmath_update_seo( $input ) {
    $post_id = wsp_rankmath_input_post_id( $input );
    if ( is_wp_error( $post_id ) ) {
        return $post_id;
    }
    $post    = wsp_rankmath_validate_post( $post_id );
    if ( is_wp_error( $post ) ) {
        return $post;
    }

    $updated = array();

    // canonical_url and robots can remove a page from search results, so they follow Rank Math's
    // own "advanced" capability and are validated before anything is written.
    $advanced = array();
    if ( isset( $input['canonical_url'] ) || isset( $input['robots'] ) ) {
        if ( ! current_user_can( 'rank_math_onpage_advanced' ) && ! current_user_can( 'manage_options' ) ) {
            return new WP_Error( 'forbidden', __( 'You do not have permission to change the canonical URL or robots settings.', 'wsp-mcp-ai-agents-connector' ) );
        }
    }
    if ( isset( $input['canonical_url'] ) ) {
        $raw = trim( (string) $input['canonical_url'] );
        $url = esc_url_raw( $raw, array( 'http', 'https' ) );
        if ( '' !== $raw && ( $url !== $raw || ! wp_parse_url( $url, PHP_URL_HOST ) ) ) {
            return new WP_Error( 'invalid_url', __( 'canonical_url must be a full http(s) URL, or "" to clear it.', 'wsp-mcp-ai-agents-connector' ) );
        }
        $advanced['canonical_url'] = $url;
    }
    if ( isset( $input['robots'] ) ) {
        $allowed = array( 'index', 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' );
        $robots  = is_array( $input['robots'] ) ? array_values( array_unique( array_map( 'sanitize_key', $input['robots'] ) ) ) : null;
        if ( null === $robots || array_diff( $robots, $allowed ) || ! array_diff( array( 'index', 'noindex' ), $robots ) ) {
            /* translators: 1: allowed values. */
            return new WP_Error( 'invalid_robots', sprintf( __( 'robots must be a list of: %s (not both index and noindex). [] restores the default.', 'wsp-mcp-ai-agents-connector' ), implode( ', ', $allowed ) ) );
        }
        if ( $robots && ! array_intersect( array( 'index', 'noindex' ), $robots ) ) {
            array_unshift( $robots, 'index' );
        }
        $advanced['robots'] = $robots;
    }
    foreach ( $advanced as $key => $value ) {
        wsp_rankmath_set_meta( $post_id, $key, $value );
        $updated[ $key ] = $value;
    }

    if ( isset( $input['seo_title'] ) ) {
        $value = sanitize_text_field( wp_unslash( $input['seo_title'] ) );
        wsp_rankmath_set_meta( $post_id, 'title', $value );
        $updated['seo_title'] = $value;
    }

    if ( isset( $input['meta_description'] ) ) {
        $value = sanitize_textarea_field( wp_unslash( $input['meta_description'] ) );
        wsp_rankmath_set_meta( $post_id, 'description', $value );
        $updated['meta_description'] = $value;
    }

    if ( isset( $input['focus_keyword'] ) ) {
        $value = sanitize_text_field( wp_unslash( $input['focus_keyword'] ) );
        wsp_rankmath_set_meta( $post_id, 'focus_keyword', $value );
        $updated['focus_keyword'] = $value;
    }

    if ( empty( $updated ) ) {
        return new WP_Error( 'no_fields', __( 'Provide at least one of: seo_title, meta_description, focus_keyword, canonical_url, robots.', 'wsp-mcp-ai-agents-connector' ) );
    }

    return array(
        'success' => true,
        'id'      => $post_id,
        'updated' => $updated,
        'seo'     => wsp_rankmath_format_seo_data( get_post( $post_id ) ),
    );
}

function wsp_execute_rankmath_get_term_seo( $input ) {
    $term_id  = intval( $input['term_id'] );
    $taxonomy = isset( $input['taxonomy'] ) ? sanitize_key( $input['taxonomy'] ) : '';

    if ( ! $taxonomy ) {
        return new WP_Error( 'missing_taxonomy', __( 'Provide a taxonomy (e.g. product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ) );
    }

    $term = wsp_rankmath_validate_term( $term_id, $taxonomy );
    if ( is_wp_error( $term ) ) {
        return $term;
    }

    return wsp_rankmath_format_term_seo_data( $term );
}

function wsp_execute_rankmath_update_term_seo( $input ) {
    $term_id  = intval( $input['term_id'] );
    $taxonomy = isset( $input['taxonomy'] ) ? sanitize_key( $input['taxonomy'] ) : '';

    if ( ! $taxonomy ) {
        return new WP_Error( 'missing_taxonomy', __( 'Provide a taxonomy (e.g. product_cat, product_tag, product_brand).', 'wsp-mcp-ai-agents-connector' ) );
    }

    $term = wsp_rankmath_validate_term( $term_id, $taxonomy );
    if ( is_wp_error( $term ) ) {
        return $term;
    }

    $updated = array();

    if ( isset( $input['seo_title'] ) ) {
        $value = sanitize_text_field( wp_unslash( $input['seo_title'] ) );
        wsp_rankmath_set_term_meta( $term->term_id, 'title', $value );
        $updated['seo_title'] = $value;
    }

    if ( isset( $input['meta_description'] ) ) {
        $value = sanitize_textarea_field( wp_unslash( $input['meta_description'] ) );
        wsp_rankmath_set_term_meta( $term->term_id, 'description', $value );
        $updated['meta_description'] = $value;
    }

    if ( isset( $input['focus_keyword'] ) ) {
        $value = sanitize_text_field( wp_unslash( $input['focus_keyword'] ) );
        wsp_rankmath_set_term_meta( $term->term_id, 'focus_keyword', $value );
        $updated['focus_keyword'] = $value;
    }

    if ( empty( $updated ) ) {
        return new WP_Error( 'no_fields', __( 'Provide at least one of: seo_title, meta_description, focus_keyword.', 'wsp-mcp-ai-agents-connector' ) );
    }

    return array(
        'success' => true,
        'term_id' => $term->term_id,
        'updated' => $updated,
        'seo'     => wsp_rankmath_format_term_seo_data( get_term( $term->term_id, $taxonomy ) ),
    );
}
