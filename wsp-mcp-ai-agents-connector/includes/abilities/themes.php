<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function wsp_execute_get_themes( $input ) {
    $themes = wp_get_themes();
    $active = get_stylesheet();
    $result = array();
    foreach ( $themes as $slug => $theme ) {
        $result[] = array(
            'slug'    => $slug,
            'name'    => $theme->get( 'Name' ),
            'version' => $theme->get( 'Version' ),
            'active'  => $slug === $active,
        );
    }
    return array( 'themes' => $result );
}

function wsp_execute_switch_theme( $input ) {
    if ( empty( $input['theme'] ) ) return array( 'success' => false, 'error' => __( 'theme is required.', 'wsp-mcp-ai-agents-connector' ) );
    $slug   = sanitize_text_field( wp_unslash( $input['theme'] ) );
    $themes = wp_get_themes();
    if ( ! isset( $themes[ $slug ] ) ) return array( 'success' => false, 'error' => sprintf( /* translators: 1: value. */ __( 'Theme not found: %s', 'wsp-mcp-ai-agents-connector' ), $slug ) );
    switch_theme( $slug );
    return array( 'success' => true, 'theme' => $slug );
}
