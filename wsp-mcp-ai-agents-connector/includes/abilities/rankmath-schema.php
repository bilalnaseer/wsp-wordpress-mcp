<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function wsp_rankmath_schema_check_access( $input ) {
    if ( ! wsp_rankmath_is_active() || ! class_exists( '\RankMath\Schema\DB' ) || ! method_exists( '\RankMath\Schema\DB', 'get_schemas' ) || ! class_exists( '\RankMath\Helper' ) ) {
        return new WP_Error( 'rankmath_schema_unavailable', 'Rank Math schema support is unavailable.' );
    }

    $post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
    if ( ! $post_id ) {
        return new WP_Error( 'missing_post_id', 'A valid post_id is required.' );
    }

    $post = wsp_rankmath_validate_post( $post_id );
    if ( is_wp_error( $post ) ) {
        return $post;
    }

    if ( ! \RankMath\Helper::has_cap( 'onpage_snippet' ) ) {
        return new WP_Error( 'forbidden', 'You do not have permission to manage Rank Math schemas.' );
    }

    return $post;
}

function wsp_rankmath_schema_records( $post_id ) {
    $schemas = \RankMath\Schema\DB::get_schemas( $post_id, 'postmeta', true );
    $records = array();

    foreach ( (array) $schemas as $key => $schema ) {
        if ( ! preg_match( '/^schema-([1-9][0-9]*)$/', (string) $key, $matches ) || ! is_array( $schema ) ) {
            continue;
        }

        $schema_id = absint( $matches[1] );
        $meta      = get_metadata_by_mid( 'post', $schema_id );
        if ( ! $meta || (int) $meta->post_id !== (int) $post_id ) {
            continue;
        }

        if ( 'rank_math_schema' !== $meta->meta_key && 0 !== strpos( $meta->meta_key, 'rank_math_schema_' ) ) {
            continue;
        }

        $records[] = array(
            'schema_id' => $schema_id,
            'meta_key'  => $meta->meta_key,
            'schema'    => $schema,
        );
    }

    return $records;
}

function wsp_rankmath_schema_shortcode( $schema ) {
    if ( ! isset( $schema['metadata'] ) || ! is_array( $schema['metadata'] ) || ! isset( $schema['metadata']['shortcode'] ) || '' === $schema['metadata']['shortcode'] ) {
        return '';
    }

    if ( ! is_string( $schema['metadata']['shortcode'] ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $schema['metadata']['shortcode'] ) ) {
        return new WP_Error( 'invalid_schema_shortcode', 'metadata.shortcode must contain only letters, numbers, underscores, or hyphens.' );
    }

    return $schema['metadata']['shortcode'];
}

function wsp_rankmath_schema_normalize_type( $schema ) {
    if ( ! isset( $schema['@type'] ) ) {
        return new WP_Error( 'missing_schema_type', 'The schema object must include @type.' );
    }

    $types = is_array( $schema['@type'] ) ? array_values( $schema['@type'] ) : array( $schema['@type'] );
    if ( empty( $types ) || ! is_string( $types[0] ) || '' === trim( $types[0] ) ) {
        return new WP_Error( 'invalid_schema_type', 'The schema @type must be a non-empty string or an array of strings.' );
    }

    foreach ( $types as $type ) {
        if ( ! is_string( $type ) || '' === trim( $type ) ) {
            return new WP_Error( 'invalid_schema_type', 'Every schema @type value must be a non-empty string.' );
        }
    }

    foreach ( $types as $index => $type ) {
        $types[ $index ] = preg_replace( '/[^a-zA-Z0-9]/', '', $type );
        if ( ! is_string( $types[ $index ] ) || '' === $types[ $index ] ) {
            return new WP_Error( 'invalid_schema_type', 'Every schema @type value must contain letters or numbers.' );
        }
    }

    $schema['@type'] = is_array( $schema['@type'] ) ? $types : $types[0];
    return array( $schema, $types[0] );
}

function wsp_rankmath_schema_sanitize( $schema ) {
    if ( ! is_array( $schema ) ) {
        return new WP_Error( 'invalid_schema', 'schema must be a JSON object.' );
    }

    $normalized = wsp_rankmath_schema_normalize_type( $schema );
    if ( is_wp_error( $normalized ) ) {
        return $normalized;
    }
    list( $schema, $type_key ) = $normalized;

    $shortcode = wsp_rankmath_schema_shortcode( $schema );
    if ( is_wp_error( $shortcode ) ) {
        return $shortcode;
    }

    if ( ! class_exists( '\RankMath\Rest\Sanitize' ) || ! method_exists( '\RankMath\Rest\Sanitize', 'get' ) ) {
        return new WP_Error( 'rankmath_schema_sanitizer_unavailable', 'Rank Math schema sanitization is unavailable.' );
    }

    $sanitizer = \RankMath\Rest\Sanitize::get();
    if ( ! is_object( $sanitizer ) || ! method_exists( $sanitizer, 'sanitize' ) ) {
        return new WP_Error( 'rankmath_schema_sanitizer_unavailable', 'Rank Math schema sanitization is unavailable.' );
    }

    $schema = $sanitizer->sanitize( 'rank_math_schema', $schema );
    if ( ! is_array( $schema ) ) {
        return new WP_Error( 'invalid_schema', 'Rank Math could not sanitize the supplied schema object.' );
    }

    $normalized = wsp_rankmath_schema_normalize_type( $schema );
    if ( is_wp_error( $normalized ) ) {
        return $normalized;
    }
    list( $schema, $type_key ) = $normalized;

    $schema = wp_kses_post_deep( $schema );
    return array( $schema, $type_key );
}

function wsp_rankmath_schema_shortcode_is_available( $shortcode, $current_shortcode = '' ) {
    if ( '' === $shortcode || $shortcode === $current_shortcode || ! method_exists( '\RankMath\Schema\DB', 'get_schema_by_shortcode_id' ) ) {
        return true;
    }

    $existing = \RankMath\Schema\DB::get_schema_by_shortcode_id( $shortcode, true );
    return ! is_array( $existing );
}

function wsp_rankmath_schema_add_shortcode_reference( $post_id, $shortcode, $schema_id ) {
    if ( '' === $shortcode ) {
        return true;
    }

    $meta_key = 'rank_math_shortcode_schema_' . $shortcode;
    $added    = add_metadata( 'post', $post_id, $meta_key, $schema_id, false );
    if ( $added ) {
        return true;
    }

    foreach ( (array) get_post_meta( $post_id, $meta_key, false ) as $existing_id ) {
        if ( (int) $existing_id === (int) $schema_id ) {
            return true;
        }
    }

    return new WP_Error( 'schema_shortcode_index_failed', 'The schema was saved, but its Rank Math shortcode reference could not be created.' );
}

function wsp_rankmath_schema_remove_shortcode_reference( $post_id, $shortcode, $schema_id ) {
    if ( '' === $shortcode ) {
        return true;
    }

    $meta_key = 'rank_math_shortcode_schema_' . $shortcode;
    delete_metadata( 'post', $post_id, $meta_key, $schema_id );

    foreach ( (array) get_post_meta( $post_id, $meta_key, false ) as $existing_id ) {
        if ( (int) $existing_id === (int) $schema_id ) {
            return new WP_Error( 'schema_shortcode_index_failed', 'The schema shortcode reference could not be removed.' );
        }
    }

    return true;
}

function wsp_rankmath_schema_restore_record( $schema_id, $schema, $meta_key ) {
    update_metadata_by_mid( 'post', $schema_id, wp_slash( $schema ), $meta_key );
    $restored = get_metadata_by_mid( 'post', $schema_id );

    return $restored && $meta_key === $restored->meta_key && $schema === $restored->meta_value;
}

function wsp_execute_rankmath_get_schemas( $input ) {
    $post = wsp_rankmath_schema_check_access( $input );
    if ( is_wp_error( $post ) ) {
        return $post;
    }

    $records   = wsp_rankmath_schema_records( $post->ID );
    $schema_id = isset( $input['schema_id'] ) ? absint( $input['schema_id'] ) : 0;
    if ( isset( $input['schema_id'] ) && ! $schema_id ) {
        return new WP_Error( 'invalid_schema_id', 'schema_id must be a positive metadata ID.' );
    }

    if ( $schema_id ) {
        foreach ( $records as $record ) {
            if ( $schema_id === $record['schema_id'] ) {
                return array(
                    'post_id'  => (int) $post->ID,
                    'schema'   => $record,
                );
            }
        }
        return new WP_Error( 'schema_not_found', 'No Rank Math schema with that schema_id exists on this post.' );
    }

    return array(
        'post_id' => (int) $post->ID,
        'schemas' => $records,
        'total'   => count( $records ),
    );
}

function wsp_execute_rankmath_create_schema( $input ) {
    $post = wsp_rankmath_schema_check_access( $input );
    if ( is_wp_error( $post ) ) {
        return $post;
    }
    if ( ! isset( $input['schema'] ) ) {
        return new WP_Error( 'missing_schema', 'A complete schema object is required.' );
    }

    $sanitized = wsp_rankmath_schema_sanitize( $input['schema'] );
    if ( is_wp_error( $sanitized ) ) {
        return $sanitized;
    }
    list( $schema, $type_key ) = $sanitized;

    $shortcode = wsp_rankmath_schema_shortcode( $schema );
    if ( is_wp_error( $shortcode ) ) {
        return $shortcode;
    }
    if ( ! wsp_rankmath_schema_shortcode_is_available( $shortcode ) ) {
        return new WP_Error( 'duplicate_schema_shortcode', 'That Rank Math schema shortcode is already in use.' );
    }

    if ( 'rank_math_schema' === $post->post_type && ! empty( wsp_rankmath_schema_records( $post->ID ) ) ) {
        return new WP_Error( 'schema_template_exists', 'A Rank Math schema template can contain only one schema record.' );
    }

    $meta_key  = 'rank_math_schema' === $post->post_type ? 'rank_math_schema' : 'rank_math_schema_' . $type_key;
    $schema_id = add_metadata( 'post', $post->ID, $meta_key, wp_slash( $schema ), false );
    if ( ! $schema_id ) {
        return new WP_Error( 'schema_create_failed', 'Rank Math could not save the schema.' );
    }

    $reference = wsp_rankmath_schema_add_shortcode_reference( $post->ID, $shortcode, $schema_id );
    if ( is_wp_error( $reference ) ) {
        if ( ! delete_metadata_by_mid( 'post', $schema_id ) ) {
            return new WP_Error( 'schema_create_partial', 'The schema was saved, but shortcode indexing failed and the schema could not be rolled back.' );
        }
        return $reference;
    }

    return array(
        'success'   => true,
        'post_id'   => (int) $post->ID,
        'schema_id' => (int) $schema_id,
        'schema'    => $schema,
    );
}

function wsp_execute_rankmath_update_schema( $input ) {
    $post = wsp_rankmath_schema_check_access( $input );
    if ( is_wp_error( $post ) ) {
        return $post;
    }

    $schema_id = isset( $input['schema_id'] ) ? absint( $input['schema_id'] ) : 0;
    if ( ! $schema_id || ! isset( $input['schema'] ) ) {
        return new WP_Error( 'missing_schema_data', 'A positive schema_id and a complete schema object are required.' );
    }

    $existing = null;
    foreach ( wsp_rankmath_schema_records( $post->ID ) as $record ) {
        if ( $schema_id === $record['schema_id'] ) {
            $existing = $record;
            break;
        }
    }
    if ( ! $existing ) {
        return new WP_Error( 'schema_not_found', 'No Rank Math schema with that schema_id exists on this post.' );
    }

    $sanitized = wsp_rankmath_schema_sanitize( $input['schema'] );
    if ( is_wp_error( $sanitized ) ) {
        return $sanitized;
    }
    list( $schema, $type_key ) = $sanitized;

    $old_shortcode = wsp_rankmath_schema_shortcode( $existing['schema'] );
    $new_shortcode = wsp_rankmath_schema_shortcode( $schema );
    if ( is_wp_error( $old_shortcode ) || is_wp_error( $new_shortcode ) ) {
        return new WP_Error( 'invalid_stored_schema', 'The existing or supplied schema has invalid shortcode metadata.' );
    }
    if ( ! wsp_rankmath_schema_shortcode_is_available( $new_shortcode, $old_shortcode ) ) {
        return new WP_Error( 'duplicate_schema_shortcode', 'That Rank Math schema shortcode is already in use.' );
    }

    $meta_key = 'rank_math_schema' === $existing['meta_key'] ? 'rank_math_schema' : 'rank_math_schema_' . $type_key;
    update_metadata_by_mid( 'post', $schema_id, wp_slash( $schema ), $meta_key );

    $updated_meta = get_metadata_by_mid( 'post', $schema_id );
    if ( ! $updated_meta || $meta_key !== $updated_meta->meta_key || $schema !== $updated_meta->meta_value ) {
        if ( ! wsp_rankmath_schema_restore_record( $schema_id, $existing['schema'], $existing['meta_key'] ) ) {
            return new WP_Error( 'schema_update_partial', 'The schema update failed and the previous schema could not be restored.' );
        }
        return new WP_Error( 'schema_update_failed', 'Rank Math could not save the updated schema.' );
    }

    if ( $new_shortcode !== $old_shortcode ) {
        $reference = wsp_rankmath_schema_add_shortcode_reference( $post->ID, $new_shortcode, $schema_id );
        if ( is_wp_error( $reference ) ) {
            if ( ! wsp_rankmath_schema_restore_record( $schema_id, $existing['schema'], $existing['meta_key'] ) ) {
                return new WP_Error( 'schema_update_partial', 'Shortcode indexing failed and the previous schema could not be restored.' );
            }
            return $reference;
        }

        $reference = wsp_rankmath_schema_remove_shortcode_reference( $post->ID, $old_shortcode, $schema_id );
        if ( is_wp_error( $reference ) ) {
            $new_reference_removed = wsp_rankmath_schema_remove_shortcode_reference( $post->ID, $new_shortcode, $schema_id );
            $record_restored       = wsp_rankmath_schema_restore_record( $schema_id, $existing['schema'], $existing['meta_key'] );
            if ( is_wp_error( $new_reference_removed ) || ! $record_restored ) {
                return new WP_Error( 'schema_update_partial', 'Shortcode indexing failed and the previous schema state could not be fully restored.' );
            }
            return $reference;
        }
    }

    return array(
        'success'   => true,
        'post_id'   => (int) $post->ID,
        'schema_id' => $schema_id,
        'schema'    => $schema,
    );
}

function wsp_execute_rankmath_delete_schema( $input ) {
    $post = wsp_rankmath_schema_check_access( $input );
    if ( is_wp_error( $post ) ) {
        return $post;
    }

    $schema_id = isset( $input['schema_id'] ) ? absint( $input['schema_id'] ) : 0;
    if ( ! $schema_id ) {
        return new WP_Error( 'invalid_schema_id', 'A positive schema_id is required.' );
    }

    $existing = null;
    foreach ( wsp_rankmath_schema_records( $post->ID ) as $record ) {
        if ( $schema_id === $record['schema_id'] ) {
            $existing = $record;
            break;
        }
    }
    if ( ! $existing ) {
        return new WP_Error( 'schema_not_found', 'No Rank Math schema with that schema_id exists on this post.' );
    }

    $shortcode = wsp_rankmath_schema_shortcode( $existing['schema'] );
    if ( is_wp_error( $shortcode ) ) {
        return new WP_Error( 'invalid_stored_schema', 'The existing schema has invalid shortcode metadata.' );
    }

    $reference = wsp_rankmath_schema_remove_shortcode_reference( $post->ID, $shortcode, $schema_id );
    if ( is_wp_error( $reference ) ) {
        return $reference;
    }

    if ( ! delete_metadata_by_mid( 'post', $schema_id ) ) {
        $restore = wsp_rankmath_schema_add_shortcode_reference( $post->ID, $shortcode, $schema_id );
        if ( is_wp_error( $restore ) ) {
            return new WP_Error( 'schema_delete_partial', 'Schema deletion failed and its shortcode reference could not be restored.' );
        }
        return new WP_Error( 'schema_delete_failed', 'Rank Math could not delete the schema.' );
    }

    return array(
        'success'   => true,
        'post_id'   => (int) $post->ID,
        'schema_id' => $schema_id,
        'deleted'   => true,
    );
}
