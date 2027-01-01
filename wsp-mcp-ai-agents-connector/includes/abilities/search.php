<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function wsp_execute_search( $input ) {
    $keyword  = isset( $input['query'] ) ? sanitize_text_field( wp_unslash( $input['query'] ) ) : '';
    $per_page = isset( $input['per_page'] ) ? min( 100, max( 1, intval( $input['per_page'] ) ) ) : 10;
    $page     = isset( $input['page'] ) ? max( 1, intval( $input['page'] ) ) : 1;

    $args = array(
        's'                   => $keyword,
        'post_status'         => 'publish',
        'posts_per_page'      => $per_page,
        'paged'               => $page,
        'ignore_sticky_posts' => true,
    );

    if ( ! empty( $input['post_type'] ) ) {
        $post_type = sanitize_key( $input['post_type'] );
        $type      = get_post_type_object( $post_type );
        if ( ! $type || ! $type->public || $type->exclude_from_search || 'attachment' === $post_type ) {
            return new WP_Error( 'invalid_post_type', sprintf( /* translators: 1: value. */ __( 'Post type "%s" is not searchable.', 'wsp-mcp-ai-agents-connector' ), $post_type ) );
        }
        $args['post_type'] = $post_type;
    }

    // Break relevance/date ties by ID so items are not repeated or skipped between pages.
    $tiebreak = function ( $orderby ) {
        global $wpdb;
        return ( $orderby ? $orderby . ', ' : '' ) . "{$wpdb->posts}.ID DESC";
    };

    add_filter( 'posts_orderby', $tiebreak );
    $q = new WP_Query( $args );
    remove_filter( 'posts_orderby', $tiebreak );

    $total = intval( $q->found_posts );
    // WP_Query reports 0 found when the page is past the end; count again from page 1.
    if ( ! $q->posts && $page > 1 ) {
        $count = new WP_Query( array_merge( $args, array( 'paged' => 1, 'posts_per_page' => 1, 'fields' => 'ids' ) ) );
        $total = intval( $count->found_posts );
    }

    $results = array();
    foreach ( $q->posts as $p ) {
        $results[] = array( 'id' => $p->ID, 'title' => $p->post_title, 'url' => get_permalink( $p->ID ), 'type' => $p->post_type );
    }

    $total_pages = (int) ceil( $total / $per_page );
    $has_more    = $page < $total_pages;

    return array(
        'results'     => $results,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $per_page,
        'total_pages' => $total_pages,
        'has_more'    => $has_more,
        'next_page'   => $has_more ? $page + 1 : null,
    );
}
