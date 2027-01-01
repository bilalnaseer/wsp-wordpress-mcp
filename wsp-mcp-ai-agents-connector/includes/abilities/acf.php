<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Check if Advanced Custom Fields (ACF) is active.
 */
if ( ! function_exists( 'wsp_acf_is_active' ) ) {
    function wsp_acf_is_active() {
        return class_exists( 'ACF' ) || function_exists( 'get_field' );
    }
}

/**
 * Capability checker helper.
 */
function wsp_acf_check_cap( $cap = 'edit_posts' ) {
    if ( ! current_user_can( $cap ) ) {
        return new WP_Error( 'forbidden', sprintf( /* translators: 1: cap. */ __( 'You do not have the "%s" capability.', 'wsp-mcp-ai-agents-connector' ), $cap ) );
    }
    return true;
}

/**
 * Validate and resolve ACF target selectors contextually (Issues 3 & 4 Resolved).
 */
function wsp_acf_validate_target( $target_id, $target_type = 'post', $is_write = false ) {
    if ( ! wsp_acf_is_active() ) {
        return new WP_Error( 'acf_inactive', __( 'ACF is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    // Standardize options page target (Require manage_options for any read/write on Options)
    if ( 'option' === $target_id || 'options' === $target_id || 'option' === $target_type ) {
        $opt_cap_check = wsp_acf_check_cap( 'manage_options' );
        if ( is_wp_error( $opt_cap_check ) ) {
            return $opt_cap_check;
        }
        return 'options';
    }

    // Normalize string identifiers (e.g., 'user_5' -> ID: 5, Type: user)
    $clean_id = $target_id;
    if ( is_string( $target_id ) ) {
        if ( strpos( $target_id, 'user_' ) === 0 ) {
            $clean_id = intval( str_replace( 'user_', '', $target_id ) );
            $target_type = 'user';
        } elseif ( strpos( $target_id, 'term_' ) === 0 || strpos( $target_id, 'category_' ) === 0 ) {
            $clean_id = intval( str_replace( array( 'term_', 'category_' ), '', $target_id ) );
            $target_type = 'term';
        }
    }

    if ( is_numeric( $clean_id ) ) {
        $id = intval( $clean_id );
        if ( 'post' === $target_type || 'page' === $target_type ) {
            $post = get_post( $id );
            if ( ! $post ) {
                return new WP_Error( 'post_not_found', __( 'Target post/page not found.', 'wsp-mcp-ai-agents-connector' ) );
            }
            
            // Check specific edit_post permission for the target post (Issue 4)
            if ( ! current_user_can( 'edit_post', $id ) ) {
                return new WP_Error( 'forbidden', __( 'You do not have permission to view or edit this content.', 'wsp-mcp-ai-agents-connector' ) );
            }
            return $id;
        } elseif ( 'user' === $target_type ) {
            $user = get_userdata( $id );
            if ( ! $user ) {
                return new WP_Error( 'user_not_found', __( 'Target user not found.', 'wsp-mcp-ai-agents-connector' ) );
            }
            
            if ( $is_write ) {
                // Editing user meta requires edit_user capability for that specific user ID (Issue 4)
                if ( ! current_user_can( 'edit_user', $id ) ) {
                    return new WP_Error( 'forbidden', __( 'You do not have permission to edit this user metadata.', 'wsp-mcp-ai-agents-connector' ) );
                }
            } elseif ( ! current_user_can( 'list_users' ) && get_current_user_id() !== $id ) {
                // Reading user meta requires list_users capability (or if reading self) (Issue 3).
                return new WP_Error( 'forbidden', __( 'You do not have permission to view this user metadata.', 'wsp-mcp-ai-agents-connector' ) );
            }
            return 'user_' . $id;
        } elseif ( 'term' === $target_type ) {
            $term = get_term( $id );
            if ( is_wp_error( $term ) || ! $term ) {
                return new WP_Error( 'term_not_found', __( 'Target term not found.', 'wsp-mcp-ai-agents-connector' ) );
            }
            
            // Editing or reading custom taxonomy term meta is restricted to users who manage taxonomies (Issue 3 & 4)
            if ( ! current_user_can( 'manage_categories' ) ) {
                return new WP_Error( 'forbidden', __( 'You do not have permission to manage terms.', 'wsp-mcp-ai-agents-connector' ) );
            }
            return 'term_' . $id;
        }
    }

    return new WP_Error( 'invalid_target', __( 'Invalid target configuration.', 'wsp-mcp-ai-agents-connector' ) );
}

/**
 * Dot-notation deep getter helper.
 */
function wsp_acf_get_nested_value( $data, $path ) {
    $keys = explode( '.', $path );
    foreach ( $keys as $key ) {
        if ( is_array( $data ) && array_key_exists( $key, $data ) ) {
            $data = $data[ $key ];
        } elseif ( is_object( $data ) && isset( $data->$key ) ) {
            $data = $data->$key;
        } else {
            return null;
        }
    }
    return $data;
}

/**
 * Recursively sanitize a value destined for ACF storage.
 *
 * ACF field values may be scalars or nested arrays (repeaters, groups, flexible
 * content). To stop the MCP write tools from being used to store executable
 * payloads, every string is passed through wp_kses_post(), which removes
 * <script>/<style> tags and on* event-handler attributes while preserving the
 * post-safe HTML that legitimate WYSIWYG fields rely on. Non-string scalars
 * (int, float, bool, null) carry no executable payload and are returned as-is.
 */
function wsp_acf_sanitize_value( $value ) {
    if ( is_array( $value ) ) {
        $clean = array();
        foreach ( $value as $key => $item ) {
            $clean_key           = is_string( $key ) ? sanitize_text_field( $key ) : $key;
            $clean[ $clean_key ] = wsp_acf_sanitize_value( $item );
        }
        return $clean;
    }

    if ( is_string( $value ) ) {
        return wp_kses_post( $value );
    }

    return $value;
}

/**
 * Dot-notation deep setter helper.
 */
function wsp_acf_set_nested_value( &$data, $path, $value ) {
    $keys = explode( '.', $path );
    $temp = &$data;
    foreach ( $keys as $key ) {
        if ( ! is_array( $temp ) ) {
            $temp = array();
        }
        if ( ! isset( $temp[ $key ] ) ) {
            $temp[ $key ] = array();
        }
        $temp = &$temp[ $key ];
    }
    $temp = $value;
}

// ─────────────────────────────────────────────────────────────────────────────
// 1. FIELD GROUPS (CRUD)
// ─────────────────────────────────────────────────────────────────────────────

function wsp_execute_acf_list_field_groups( $input ) {
    $cap_check = wsp_acf_check_cap( 'edit_posts' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $groups = acf_get_field_groups();
    return array( 'success' => true, 'groups' => $groups ? $groups : array() );
}

function wsp_execute_acf_get_field_group( $input ) {
    $cap_check = wsp_acf_check_cap( 'edit_posts' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $key = sanitize_text_field( $input['key'] );
    $group = acf_get_field_group( $key );
    if ( ! $group ) {
        return new WP_Error( 'group_not_found', __( 'Field group not found.', 'wsp-mcp-ai-agents-connector' ) );
    }
    return array( 'success' => true, 'group' => $group );
}

function wsp_execute_acf_create_field_group( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $group = array(
        'title'    => sanitize_text_field( $input['title'] ),
        'key'      => isset( $input['key'] ) ? sanitize_text_field( $input['key'] ) : uniqid( 'group_' ),
        'fields'   => isset( $input['fields'] ) ? $input['fields'] : array(),
        'location' => isset( $input['location'] ) ? $input['location'] : array(),
        'active'   => isset( $input['active'] ) ? (bool) $input['active'] : true,
    );

    $saved = acf_update_field_group( $group );
    return array( 'success' => true, 'group' => $saved );
}

function wsp_execute_acf_update_field_group( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $key = sanitize_text_field( $input['key'] );
    $existing = acf_get_field_group( $key );
    if ( ! $existing ) {
        return new WP_Error( 'group_not_found', __( 'Field group not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    if ( isset( $input['title'] ) ) $existing['title'] = sanitize_text_field( $input['title'] );
    if ( isset( $input['location'] ) ) $existing['location'] = $input['location'];
    if ( isset( $input['active'] ) ) $existing['active'] = (bool) $input['active'];

    $saved = acf_update_field_group( $existing );
    return array( 'success' => true, 'group' => $saved );
}

function wsp_execute_acf_delete_field_group( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $key = sanitize_text_field( $input['key'] );
    if ( acf_delete_field_group( $key ) ) {
        return array( 'success' => true, 'message' => __( 'Field group deleted.', 'wsp-mcp-ai-agents-connector' ) );
    }
    return new WP_Error( 'delete_failed', __( 'Failed to delete field group.', 'wsp-mcp-ai-agents-connector' ) );
}

function wsp_execute_acf_import_field_groups( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $json = $input['json_data'];
    $data = json_decode( $json, true );
    if ( ! is_array( $data ) ) {
        return new WP_Error( 'invalid_json', __( 'Invalid JSON payload.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $imported = array();
    $groups = isset( $data['key'] ) ? array( $data ) : $data;

    foreach ( $groups as $group ) {
        if ( isset( $group['key'] ) ) {
            $imported[] = acf_import_field_group( $group );
        }
    }

    return array( 'success' => true, 'imported' => $imported );
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. FIELDS MANAGEMENT (CRUD)
// ─────────────────────────────────────────────────────────────────────────────

function wsp_execute_acf_list_fields( $input ) {
    $cap_check = wsp_acf_check_cap( 'edit_posts' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $group_key = sanitize_text_field( $input['group_key'] );
    $fields = acf_get_fields( $group_key );
    return array( 'success' => true, 'fields' => $fields ? $fields : array() );
}

function wsp_execute_acf_get_field( $input ) {
    $cap_check = wsp_acf_check_cap( 'edit_posts' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $field_key = sanitize_text_field( $input['field_key'] );
    $field = acf_get_field( $field_key );
    if ( ! $field ) {
        return new WP_Error( 'field_not_found', __( 'Field not found.', 'wsp-mcp-ai-agents-connector' ) );
    }
    return array( 'success' => true, 'field' => $field );
}

function wsp_execute_acf_create_field( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $field = $input['field_config'];
    if ( ! isset( $field['parent'] ) || ! isset( $field['name'] ) || ! isset( $field['type'] ) ) {
        return new WP_Error( 'missing_params', __( 'Field config must contain parent, name, and type.', 'wsp-mcp-ai-agents-connector' ) );
    }

    // A parent given as a group or field key must become its post ID: acf_update_field() stores
    // a key as parent 0, leaving the field outside its group.
    if ( ! is_numeric( $field['parent'] ) ) {
        $key    = sanitize_text_field( $field['parent'] );
        $parent = 0 === strpos( $key, 'group_' ) ? acf_get_field_group( $key ) : acf_get_field( $key );
        if ( empty( $parent['ID'] ) ) {
            return new WP_Error( 'parent_not_found', __( 'Parent field group or field not found.', 'wsp-mcp-ai-agents-connector' ) );
        }
        $field['parent'] = $parent['ID'];
    }

    $saved = acf_update_field( $field );
    return array( 'success' => true, 'field' => $saved );
}

/**
 * Update configuration for a single field.
 */
function wsp_execute_acf_update_field_config( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $field_key = sanitize_text_field( $input['field_key'] );
    $config = $input['config'];

    $field = acf_get_field( $field_key );
    if ( ! $field ) {
        return new WP_Error( 'field_not_found', __( 'Field configuration not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $merged = array_merge( $field, $config );
    $saved = acf_update_field( $merged );
    return array( 'success' => true, 'field' => $saved );
}

function wsp_execute_acf_delete_field( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $field_key = sanitize_text_field( $input['field_key'] );
    if ( acf_delete_field( $field_key ) ) {
        return array( 'success' => true, 'message' => __( 'Field deleted.', 'wsp-mcp-ai-agents-connector' ) );
    }
    return new WP_Error( 'delete_failed', __( 'Failed to delete field.', 'wsp-mcp-ai-agents-connector' ) );
}

function wsp_execute_acf_duplicate_field( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $field_key = sanitize_text_field( $input['field_key'] );
    $parent_id = isset( $input['parent_id'] ) ? sanitize_text_field( $input['parent_id'] ) : '';

    $field = acf_get_field( $field_key );
    if ( ! $field ) {
        return new WP_Error( 'field_not_found', __( 'Field not found to duplicate.', 'wsp-mcp-ai-agents-connector' ) );
    }

    // acf_duplicate_field() takes the field's ID and the parent's post ID, not the field array
    // or a parent key. 0 keeps the current parent.
    if ( '' !== $parent_id && ! is_numeric( $parent_id ) ) {
        $parent = 0 === strpos( $parent_id, 'group_' ) ? acf_get_field_group( $parent_id ) : acf_get_field( $parent_id );
        if ( empty( $parent['ID'] ) ) {
            return new WP_Error( 'parent_not_found', __( 'Parent field group or field not found.', 'wsp-mcp-ai-agents-connector' ) );
        }
        $parent_id = $parent['ID'];
    }
    if ( empty( $field['ID'] ) ) {
        return new WP_Error( 'unsupported', __( 'This field is registered in code or JSON and cannot be duplicated.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $duplicate = acf_duplicate_field( $field['ID'], (int) $parent_id );
    return array( 'success' => true, 'duplicated_field' => $duplicate );
}

function wsp_execute_acf_sync_fields( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    if ( ! function_exists( 'acf_get_instance' ) ) {
        return new WP_Error( 'unsupported', __( 'ACF framework functions are unavailable.', 'wsp-mcp-ai-agents-connector' ) );
    }

    do_action( 'acf/include_fields' );
    return array( 'success' => true, 'message' => __( 'ACF fields synchronization triggered.', 'wsp-mcp-ai-agents-connector' ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. VALUES & METADATA (WITH CONTEXTUAL CAPABILITY CHECKS)
// ─────────────────────────────────────────────────────────────────────────────

function wsp_execute_acf_get_value_deep( $input ) {
    $target_type = isset( $input['target_type'] ) ? sanitize_text_field( $input['target_type'] ) : 'post';
    $selector    = wsp_acf_validate_target( $input['target_id'], $target_type, false ); // Contextual Read Check
    if ( is_wp_error( $selector ) ) return $selector;

    $field_name = sanitize_text_field( $input['field_name'] );
    $path       = isset( $input['path'] ) ? sanitize_text_field( $input['path'] ) : '';

    $raw_val = get_field( $field_name, $selector );
    if ( empty( $path ) ) {
        return array( 'success' => true, 'value' => $raw_val );
    }

    $deep_val = wsp_acf_get_nested_value( $raw_val, $path );
    return array( 'success' => true, 'value' => $deep_val, 'path' => $path );
}

function wsp_execute_acf_update_value_deep( $input ) {
    $target_type = isset( $input['target_type'] ) ? sanitize_text_field( $input['target_type'] ) : 'post';
    $selector    = wsp_acf_validate_target( $input['target_id'], $target_type, true ); // Contextual Write Check
    if ( is_wp_error( $selector ) ) return $selector;

    $field_name = sanitize_text_field( $input['field_name'] );
    $path       = isset( $input['path'] ) ? sanitize_text_field( $input['path'] ) : '';
    $value      = wsp_acf_sanitize_value( wp_unslash( $input['value'] ) );

    if ( empty( $path ) ) {
        update_field( $field_name, $value, $selector );
        return array( 'success' => true, 'value' => get_field( $field_name, $selector ) );
    }

    $root_val = get_field( $field_name, $selector );
    wsp_acf_set_nested_value( $root_val, $path, $value );
    update_field( $field_name, $root_val, $selector );

    return array(
        'success' => true,
        'path'    => $path,
        'value'   => wsp_acf_get_nested_value( get_field( $field_name, $selector ), $path )
    );
}

function wsp_execute_acf_delete_value( $input ) {
    $target_type = isset( $input['target_type'] ) ? sanitize_text_field( $input['target_type'] ) : 'post';
    $selector    = wsp_acf_validate_target( $input['target_id'], $target_type, true ); // Contextual Write Check
    if ( is_wp_error( $selector ) ) return $selector;

    $field_name = sanitize_text_field( $input['field_name'] );
    delete_field( $field_name, $selector );

    return array( 'success' => true, 'message' => sprintf( /* translators: 1: field name. */ __( 'Field value "%s" deleted.', 'wsp-mcp-ai-agents-connector' ), $field_name ) );
}

function wsp_execute_acf_get_all_values( $input ) {
    $target_type = isset( $input['target_type'] ) ? sanitize_text_field( $input['target_type'] ) : 'post';
    $selector    = wsp_acf_validate_target( $input['target_id'], $target_type, false ); // Contextual Read Check
    if ( is_wp_error( $selector ) ) return $selector;

    $fields = get_fields( $selector );
    return array( 'success' => true, 'fields' => $fields ? $fields : array() );
}

function wsp_execute_acf_bulk_update_values( $input ) {
    $target_type = isset( $input['target_type'] ) ? sanitize_text_field( $input['target_type'] ) : 'post';
    $selector    = wsp_acf_validate_target( $input['target_id'], $target_type, true ); // Contextual Write Check
    if ( is_wp_error( $selector ) ) return $selector;

    $fields = $input['fields'];
    if ( ! is_array( $fields ) ) {
        return new WP_Error( 'invalid_fields', __( 'Fields payload must be a key-value list.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $updated = array();
    foreach ( $fields as $key => $val ) {
        $clean_val = wsp_acf_sanitize_value( wp_unslash( $val ) );
        update_field( $key, $clean_val, $selector );
        $updated[ $key ] = $clean_val;
    }

    return array( 'success' => true, 'updated' => $updated );
}

function wsp_execute_acf_get_field_object( $input ) {
    $target_type = isset( $input['target_type'] ) ? sanitize_text_field( $input['target_type'] ) : 'post';
    $selector    = wsp_acf_validate_target( $input['target_id'], $target_type, false ); // Contextual Read Check
    if ( is_wp_error( $selector ) ) return $selector;

    $field_selector = sanitize_text_field( $input['field_selector'] );
    $obj = get_field_object( $field_selector, $selector );

    if ( ! $obj ) {
        return new WP_Error( 'not_found', __( 'Field object configuration not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    return array( 'success' => true, 'field_object' => $obj );
}

// ─────────────────────────────────────────────────────────────────────────────
// 4. CUSTOM POST TYPES & TAXONOMIES
// ─────────────────────────────────────────────────────────────────────────────

function wsp_execute_acf_list_post_types( $input ) {
    $cap_check = wsp_acf_check_cap( 'edit_posts' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $post_types = get_post_types( array(), 'objects' );
    $data = array();
    foreach ( $post_types as $slug => $obj ) {
        $data[ $slug ] = array(
            'label'        => $obj->label,
            'public'       => $obj->public,
            'hierarchical' => $obj->hierarchical,
            'has_archive'  => $obj->has_archive,
        );
    }
    return array( 'success' => true, 'post_types' => $data );
}

function wsp_execute_acf_create_post_type( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $post_type_slug = sanitize_key( $input['post_type_slug'] );
    $singular       = sanitize_text_field( $input['singular_name'] );
    $plural         = sanitize_text_field( $input['plural_name'] );

    if ( function_exists( 'acf_update_post_type' ) ) {
        $config = array(
            'key'           => 'post_type_' . $post_type_slug,
            'post_type'     => $post_type_slug,
            'title'         => $plural,
            'singular_name' => $singular,
            'plural_name'   => $plural,
            'active'        => true,
            'public'        => true,
        );
        acf_update_post_type( $config );
        return array( 'success' => true, 'message' => sprintf( /* translators: 1: value. */ __( 'CPT "%s" created successfully.', 'wsp-mcp-ai-agents-connector' ), $post_type_slug ), 'config' => $config );
    }

    return new WP_Error( 'unsupported', __( 'Programmatic ACF post type creation requires ACF 6.1+.', 'wsp-mcp-ai-agents-connector' ) );
}

function wsp_execute_acf_list_taxonomies( $input ) {
    $cap_check = wsp_acf_check_cap( 'edit_posts' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $taxonomies = get_taxonomies( array(), 'objects' );
    $data = array();
    foreach ( $taxonomies as $slug => $obj ) {
        $data[ $slug ] = array(
            'label'        => $obj->label,
            'public'       => $obj->public,
            'hierarchical' => $obj->hierarchical,
            'post_types'   => $obj->object_type,
        );
    }
    return array( 'success' => true, 'taxonomies' => $data );
}

function wsp_execute_acf_create_taxonomy( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $taxonomy_slug = sanitize_key( $input['taxonomy_slug'] );
    $singular      = sanitize_text_field( $input['singular_name'] );
    $plural        = sanitize_text_field( $input['plural_name'] );
    $post_types    = array_map( 'sanitize_key', $input['post_types'] );

    if ( function_exists( 'acf_update_taxonomy' ) ) {
        $config = array(
            'key'           => 'taxonomy_' . $taxonomy_slug,
            'taxonomy'      => $taxonomy_slug,
            'title'         => $plural,
            'singular_name' => $singular,
            'plural_name'   => $plural,
            'object_type'   => $post_types,
            'active'        => true,
            'public'        => true,
        );
        acf_update_taxonomy( $config );
        return array( 'success' => true, 'message' => sprintf( /* translators: 1: value. */ __( 'Taxonomy "%s" registered.', 'wsp-mcp-ai-agents-connector' ), $taxonomy_slug ), 'config' => $config );
    }

    return new WP_Error( 'unsupported', __( 'Programmatic ACF taxonomy registration requires ACF 6.1+.', 'wsp-mcp-ai-agents-connector' ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// 5. OPTIONS PAGES
// ─────────────────────────────────────────────────────────────────────────────

function wsp_execute_acf_list_options_pages( $input ) {
    $cap_check = wsp_acf_check_cap( 'edit_posts' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    if ( ! function_exists( 'acf_get_options_pages' ) ) {
        return array( 'success' => true, 'options_pages' => array() );
    }

    $pages = acf_get_options_pages();
    return array( 'success' => true, 'options_pages' => $pages ? $pages : array() );
}

function wsp_execute_acf_create_options_page( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    if ( ! function_exists( 'acf_add_options_page' ) ) {
        return new WP_Error( 'unsupported', __( 'ACF Options Page requires ACF Pro.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $args = array(
        'page_title' => sanitize_text_field( $input['page_title'] ),
        'menu_title' => isset( $input['menu_title'] ) ? sanitize_text_field( $input['menu_title'] ) : sanitize_text_field( $input['page_title'] ),
        'menu_slug'  => isset( $input['menu_slug'] ) ? sanitize_key( $input['menu_slug'] ) : sanitize_title( $input['page_title'] ),
        'capability' => 'edit_posts',
        'redirect'   => false,
    );

    $page = acf_add_options_page( $args );
    return array( 'success' => true, 'options_page' => $page );
}

function wsp_execute_acf_get_option_value( $input ) {
    // Global option values are admin-level configuration — require manage_options.
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $field_name = sanitize_text_field( $input['field_name'] );
    $val = get_field( $field_name, 'options' );
    return array( 'success' => true, 'field_name' => $field_name, 'value' => $val );
}

function wsp_execute_acf_update_option_value( $input ) {
    $cap_check = wsp_acf_check_cap( 'manage_options' );
    if ( is_wp_error( $cap_check ) ) return $cap_check;

    $field_name = sanitize_text_field( $input['field_name'] );
    $value = wsp_acf_sanitize_value( $input['value'] );

    // Repeater / flexible content / gallery / clone are ACF Pro field types: on free ACF the
    // write would silently store nothing useful, so say so instead of reporting success.
    if ( ! defined( 'ACF_PRO' ) && function_exists( 'get_field_object' ) ) {
        $obj = get_field_object( $field_name, 'options', false );
        if ( is_array( $obj ) && isset( $obj['type'] ) && in_array( $obj['type'], array( 'repeater', 'flexible_content', 'gallery', 'clone' ), true ) ) {
            return new WP_Error( 'unsupported', sprintf( /* translators: 1: value, 2: value. */ __( 'Field "%1$s" is a %2$s field, which requires ACF Pro. Free ACF supports flat fields only.', 'wsp-mcp-ai-agents-connector' ), $field_name, $obj['type'] ) );
        }
    }

    update_field( $field_name, $value, 'options' );
    return array( 'success' => true, 'field_name' => $field_name, 'value' => get_field( $field_name, 'options' ) );
}

// Note: no options-page delete tool — ACF options pages are re-registered on every load,
// so a runtime delete cannot persist.

