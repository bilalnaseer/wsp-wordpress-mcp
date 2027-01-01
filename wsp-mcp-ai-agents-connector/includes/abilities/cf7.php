<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'wsp_cf7_is_active' ) ) {
function wsp_cf7_is_active() {
    return class_exists( 'WPCF7_ContactForm' );
}
}

if ( ! function_exists( 'wsp_cf7_flamingo_is_active' ) ) {
function wsp_cf7_flamingo_is_active() {
    return class_exists( 'Flamingo_Inbound_Message' );
}
}

// ---------------------------------------------
// EXECUTE CALLBACKS
// ---------------------------------------------

function wsp_execute_cf7_list_forms( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $forms = WPCF7_ContactForm::find();
    $result = array();

    foreach ( $forms as $form ) {
        $cf7 = wpcf7_contact_form( $form->id() );
        $result[] = array(
            'id'        => $form->id(),
            'title'     => $form->title(),
            'shortcode' => $cf7 ? $cf7->shortcode() : '[contact-form-7 id="' . $form->id() . '" title="' . esc_attr( $form->title() ) . '"]',
            'slug'      => $form->name(),
            'locale'    => $form->locale(),
        );
    }

    return array( 'forms' => $result, 'total' => count( $result ) );
}

function wsp_execute_cf7_get_form( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form_id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
    if ( ! $form_id ) {
        return array( 'success' => false, 'error' => __( 'Form ID is required.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form = WPCF7_ContactForm::get_instance( $form_id );
    if ( ! $form ) {
        return array( 'success' => false, 'error' => __( 'Form not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $tags = array();
    $form_tags = $form->scan_form_tags();
    foreach ( $form_tags as $tag ) {
        $tags[] = array(
            'name'  => $tag->name,
            'type'  => $tag->type,
            'basetype'=> $tag->basetype,
            'raw_name'=> $tag->raw_name,
            'options' => $tag->options,
            'values'  => $tag->values,
            'labels'  => $tag->labels,
        );
    }

    return array(
        'success'     => true,
        'id'          => $form->id(),
        'title'       => $form->title(),
        'slug'        => $form->name(),
        'shortcode'   => $form->shortcode(),
        'locale'      => $form->locale(),
        'form_markup' => $form->prop( 'form' ),
        'mail'        => $form->prop( 'mail' ),
        'mail_2'      => $form->prop( 'mail_2' ),
        'messages'    => $form->prop( 'messages' ),
        'additional_settings' => $form->prop( 'additional_settings' ),
        'tags'        => $tags,
    );
}

function wsp_execute_cf7_create_form( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $title = isset( $input['title'] ) ? sanitize_text_field( wp_unslash( $input['title'] ) ) : '';
    if ( ! $title ) {
        return array( 'success' => false, 'error' => __( 'Form title is required.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $template = WPCF7_ContactForm::get_template();
    $template->set_title( $title );

    if ( isset( $input['locale'] ) ) {
        $template->set_locale( sanitize_text_field( wp_unslash( $input['locale'] ) ) );
    }

    if ( isset( $input['form_markup'] ) ) {
        $template->set_properties( array(
            'form' => wp_kses_post( wp_unslash( $input['form_markup'] ) ),
        ) );
    }

    if ( isset( $input['mail'] ) && is_array( $input['mail'] ) ) {
        $mail = array();
        foreach ( $input['mail'] as $k => $v ) {
            $mail[ sanitize_text_field( $k ) ] = sanitize_text_field( wp_unslash( $v ) );
        }
        $props = $template->get_properties();
        $props['mail'] = $mail;
        $template->set_properties( $props );
    }

    if ( isset( $input['messages'] ) && is_array( $input['messages'] ) ) {
        $messages = array();
        foreach ( $input['messages'] as $k => $v ) {
            $messages[ sanitize_text_field( $k ) ] = wp_kses_post( wp_unslash( $v ) );
        }
        $props = $template->get_properties();
        $props['messages'] = $messages;
        $template->set_properties( $props );
    }

    $form_id = $template->save();

    if ( ! $form_id ) {
        return array( 'success' => false, 'error' => __( 'Failed to create form.', 'wsp-mcp-ai-agents-connector' ) );
    }

    return array(
        'success'   => true,
        'id'        => $form_id,
        'title'     => $title,
        'shortcode' => sprintf( '[contact-form-7 id="%s" title="%s"]', $form_id, esc_attr( $title ) ),
    );
}

function wsp_execute_cf7_update_form( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form_id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
    if ( ! $form_id ) {
        return array( 'success' => false, 'error' => __( 'Form ID is required.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form = WPCF7_ContactForm::get_instance( $form_id );
    if ( ! $form ) {
        return array( 'success' => false, 'error' => __( 'Form not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $updated = array();

    if ( isset( $input['title'] ) ) {
        $form->set_title( sanitize_text_field( wp_unslash( $input['title'] ) ) );
        $updated[] = 'title';
    }

    if ( isset( $input['locale'] ) ) {
        $form->set_locale( sanitize_text_field( wp_unslash( $input['locale'] ) ) );
        $updated[] = 'locale';
    }

    $props = $form->get_properties();

    if ( isset( $input['form_markup'] ) ) {
        $props['form'] = wp_kses_post( wp_unslash( $input['form_markup'] ) );
        $updated[] = 'form_markup';
    }

    if ( isset( $input['mail'] ) && is_array( $input['mail'] ) ) {
        $mail = isset( $props['mail'] ) ? $props['mail'] : array();
        foreach ( $input['mail'] as $k => $v ) {
            $mail[ sanitize_text_field( $k ) ] = sanitize_text_field( wp_unslash( $v ) );
        }
        $props['mail'] = $mail;
        $updated[] = 'mail';
    }

    if ( isset( $input['mail_2'] ) && is_array( $input['mail_2'] ) ) {
        $mail_2 = isset( $props['mail_2'] ) ? $props['mail_2'] : array();
        foreach ( $input['mail_2'] as $k => $v ) {
            $mail_2[ sanitize_text_field( $k ) ] = sanitize_text_field( wp_unslash( $v ) );
        }
        $props['mail_2'] = $mail_2;
        $updated[] = 'mail_2';
    }

    if ( isset( $input['messages'] ) && is_array( $input['messages'] ) ) {
        $messages = isset( $props['messages'] ) ? $props['messages'] : array();
        foreach ( $input['messages'] as $k => $v ) {
            $messages[ sanitize_text_field( $k ) ] = wp_kses_post( wp_unslash( $v ) );
        }
        $props['messages'] = $messages;
        $updated[] = 'messages';
    }

    if ( isset( $input['additional_settings'] ) ) {
        $props['additional_settings'] = sanitize_textarea_field( wp_unslash( $input['additional_settings'] ) );
        $updated[] = 'additional_settings';
    }

    if ( empty( $updated ) ) {
        return array( 'success' => false, 'error' => __( 'No fields to update provided.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form->set_properties( $props );
    $result = $form->save();

    if ( ! $result ) {
        return array( 'success' => false, 'error' => __( 'Failed to update form.', 'wsp-mcp-ai-agents-connector' ) );
    }

    return array(
        'success' => true,
        'id'      => $form_id,
        'updated' => $updated,
    );
}

function wsp_execute_cf7_delete_form( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form_id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
    if ( ! $form_id ) {
        return array( 'success' => false, 'error' => __( 'Form ID is required.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form = WPCF7_ContactForm::get_instance( $form_id );
    if ( ! $form ) {
        return array( 'success' => false, 'error' => __( 'Form not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $permanent = isset( $input['permanent'] ) ? (bool) $input['permanent'] : false;

    if ( $permanent ) {
        $result = wp_delete_post( $form_id, true );
        if ( ! $result ) {
            return array( 'success' => false, 'error' => __( 'Failed to permanently delete form.', 'wsp-mcp-ai-agents-connector' ) );
        }
    } else {
        $result = wp_trash_post( $form_id );
        if ( ! $result ) {
            return array( 'success' => false, 'error' => __( 'Failed to move form to trash.', 'wsp-mcp-ai-agents-connector' ) );
        }
    }

    return array(
        'success'  => true,
        'message'  => $permanent ? __( 'Form permanently deleted.', 'wsp-mcp-ai-agents-connector' ) : __( 'Form moved to trash.', 'wsp-mcp-ai-agents-connector' ),
        'id'       => $form_id,
    );
}

function wsp_execute_cf7_list_entries( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    if ( ! class_exists( 'Flamingo_Inbound_Message' ) ) {
        return array( 'success' => false, 'error' => __( 'Flamingo plugin is required for entry storage. Please install and activate Flamingo.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form_id = isset( $input['form_id'] ) ? intval( $input['form_id'] ) : 0;
    $per_page = isset( $input['per_page'] ) ? intval( $input['per_page'] ) : 20;
    $page     = isset( $input['page'] ) ? intval( $input['page'] ) : 1;
    $status   = isset( $input['status'] ) ? sanitize_text_field( wp_unslash( $input['status'] ) ) : '';

    $args = array(
        'posts_per_page' => $per_page,
        'offset'         => ( $page - 1 ) * $per_page,
        'orderby'        => 'date',
        'order'          => 'DESC',
    );

    if ( $form_id ) {
        $args['channel'] = get_post_field( 'post_name', $form_id );
    }

    if ( $status && 'all' !== $status ) {
        if ( 'spam' === $status ) {
            $args['meta_key']   = '_spam_';
            $args['meta_value'] = '1';
        } elseif ( 'trash' === $status ) {
            $args['post_status'] = 'trash';
        } else {
            $args['post_status'] = 'publish';
        }
    }

    $total = Flamingo_Inbound_Message::count( $args );
    $entries = Flamingo_Inbound_Message::find( $args );

    $items = array();
    foreach ( $entries as $entry ) {
        $items[] = array(
            'id'        => $entry->id(),
            'subject'   => $entry->subject,
            'from'      => $entry->from,
            'from_email'=> $entry->from_email,
            'channel'   => $entry->channel,
            'date'      => $entry->date,
            'spam'      => ! empty( $entry->spam ),
            'status'    => get_post_status( $entry->id() ),
            'fields'    => $entry->fields,
        );
    }

    return array(
        'entries'  => $items,
        'total'    => (int) $total,
        'page'     => $page,
        'per_page' => $per_page,
    );
}

function wsp_execute_cf7_get_entry( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    if ( ! class_exists( 'Flamingo_Inbound_Message' ) ) {
        return array( 'success' => false, 'error' => __( 'Flamingo plugin is required for entry storage. Please install and activate Flamingo.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $entry_id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
    if ( ! $entry_id ) {
        return array( 'success' => false, 'error' => __( 'Entry ID is required.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $entry = new Flamingo_Inbound_Message( $entry_id );
    if ( ! $entry || ! $entry->id() ) {
        return array( 'success' => false, 'error' => __( 'Entry not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $channel_title = '';
    if ( $entry->channel ) {
        $channel_post = get_page_by_path( $entry->channel, OBJECT, 'wpcf7_contact_form' );
        if ( $channel_post ) {
            $channel_title = get_the_title( $channel_post );
        }
    }

    return array(
        'success'       => true,
        'id'            => $entry->id(),
        'subject'       => $entry->subject,
        'from'          => $entry->from,
        'from_email'    => $entry->from_email,
        'from_name'     => $entry->from_name,
        'channel'       => $entry->channel,
        'channel_title' => $channel_title,
        'date'          => $entry->date,
        'spam'          => ! empty( $entry->spam ),
        'status'        => get_post_status( $entry->id() ),
        'fields'        => $entry->fields,
        'meta'          => $entry->meta,
        'consent'       => $entry->consent,
        'remote_ip'     => $entry->remote_ip,
        'user_agent'    => $entry->user_agent,
    );
}

function wsp_execute_cf7_validate_form( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form_id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
    if ( ! $form_id ) {
        return array( 'success' => false, 'error' => __( 'Form ID is required.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $form = WPCF7_ContactForm::get_instance( $form_id );
    if ( ! $form ) {
        return array( 'success' => false, 'error' => __( 'Form not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $errors = array();

    $mail = $form->prop( 'mail' );

    if ( empty( $mail ) || ! is_array( $mail ) ) {
        $errors[] = array(
            'code'    => 'no_mail_settings',
            'message' => __( 'Mail settings are missing or empty.', 'wsp-mcp-ai-agents-connector' ),
        );
    } else {
        if ( empty( $mail['recipient'] ) ) {
            $errors[] = array(
                'code'    => 'mail_empty_recipient',
                'message' => __( 'Mail recipient email is empty.', 'wsp-mcp-ai-agents-connector' ),
            );
        }
        if ( empty( $mail['subject'] ) ) {
            $errors[] = array(
                'code'    => 'mail_empty_subject',
                'message' => __( 'Mail subject is empty.', 'wsp-mcp-ai-agents-connector' ),
            );
        }
        if ( empty( $mail['sender'] ) ) {
            $errors[] = array(
                'code'    => 'mail_empty_sender',
                'message' => __( 'Mail sender is empty.', 'wsp-mcp-ai-agents-connector' ),
            );
        }
    }

    $form_markup = $form->prop( 'form' );
    if ( empty( trim( $form_markup ) ) ) {
        $errors[] = array(
            'code'    => 'empty_form_template',
            'message' => __( 'Form template is empty — no form tags defined.', 'wsp-mcp-ai-agents-connector' ),
        );
    } else {
        $form_tags = $form->scan_form_tags();
        $required_tags = array();
        foreach ( $form_tags as $tag ) {
            if ( ! empty( $tag->required ) || ( $tag->type && strpos( $tag->type, '*' ) !== false ) ) {
                $required_tags[] = $tag->name;
            }
        }
        if ( empty( $required_tags ) ) {
            $errors[] = array(
                'code'    => 'no_required_fields',
                'message' => __( 'No required fields found in the form. Consider marking at least one field as required.', 'wsp-mcp-ai-agents-connector' ),
            );
        }
    }

    $mail_2 = $form->prop( 'mail_2' );
    if ( ! empty( $mail_2 ) && is_array( $mail_2 ) && ! empty( $mail_2['active'] ) ) {
        if ( empty( $mail_2['recipient'] ) ) {
            $errors[] = array(
                'code'    => 'mail2_empty_recipient',
                'message' => __( 'Mail (2) auto-reply recipient is empty.', 'wsp-mcp-ai-agents-connector' ),
            );
        }
    }

    if ( class_exists( 'WPCF7_ConfigValidator' ) ) {
        $validator = new WPCF7_ConfigValidator( $form );
        $validator->validate();

        $validator_errors = array();
        if ( isset( $validator->error ) && is_array( $validator->error ) && ! empty( $validator->error ) ) {
            foreach ( $validator->error as $code => $message ) {
                if ( is_string( $message ) && '' !== $message ) {
                    $validator_errors[] = array(
                        'code'    => sanitize_text_field( $code ),
                        'message' => sanitize_text_field( $message ),
                    );
                }
            }
        } elseif ( method_exists( $validator, 'collect_error_messages' ) ) {
            $collected = $validator->collect_error_messages();
            if ( is_array( $collected ) ) {
                foreach ( $collected as $section => $messages ) {
                    foreach ( (array) $messages as $entry ) {
                        $message = is_array( $entry ) && isset( $entry['message'] ) ? $entry['message'] : $entry;
                        if ( is_string( $message ) && '' !== $message ) {
                            $validator_errors[] = array(
                                'code'    => sanitize_text_field( $section ),
                                'message' => sanitize_text_field( $message ),
                            );
                        }
                    }
                }
            }
        }

        $errors = array_merge( $errors, $validator_errors );
    }

    return array(
        'success'       => true,
        'id'            => $form_id,
        'title'         => $form->title(),
        'is_valid'      => count( $errors ) === 0,
        'error_count'   => count( $errors ),
        'errors'        => $errors,
    );
}

function wsp_execute_cf7_get_integrations( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $integrations = array();

    if ( method_exists( 'WPCF7_Integration', 'list_modules' ) ) {
        $modules = WPCF7_Integration::list_modules();
        foreach ( $modules as $module_slug => $module ) {
            $integrations[] = array(
                'id'        => $module_slug,
                'name'      => sanitize_text_field( $module->name ),
                'is_active' => $module->is_active(),
            );
        }
    }

    $wpcf7_option = get_option( 'wpcf7', array() );
    $recaptcha    = isset( $wpcf7_option['recaptcha'] ) ? $wpcf7_option['recaptcha'] : array();

    $recaptcha_info = array();
    foreach ( $recaptcha as $site => $keys ) {
        if ( is_array( $keys ) ) {
            $recaptcha_info[] = array(
                'site'        => sanitize_text_field( $site ),
                'has_site_key'   => ! empty( $keys['sitekey'] ),
                'has_secret_key' => ! empty( $keys['secret'] ),
            );
        }
    }

    return array(
        'success'               => true,
        'active_integrations'   => $integrations,
        'total_integrations'    => count( $integrations ),
        'recaptcha_configured'  => $recaptcha_info,
        'has_recaptcha'         => ! empty( $recaptcha ),
    );
}

function wsp_execute_cf7_moderate_entry( $input ) {
    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
        return array( 'success' => false, 'error' => __( 'Contact Form 7 is not active.', 'wsp-mcp-ai-agents-connector' ) );
    }

    if ( ! class_exists( 'Flamingo_Inbound_Message' ) ) {
        return array( 'success' => false, 'error' => __( 'Flamingo plugin is required for entry storage. Please install and activate Flamingo.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $entry_id = isset( $input['id'] ) ? intval( $input['id'] ) : 0;
    if ( ! $entry_id ) {
        return array( 'success' => false, 'error' => __( 'Entry ID is required.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $action = isset( $input['action'] ) ? sanitize_text_field( wp_unslash( $input['action'] ) ) : '';
    $allowed_actions = array( 'spam', 'unspam', 'trash', 'untrash' );

    if ( ! in_array( $action, $allowed_actions, true ) ) {
        return array( 'success' => false, 'error' => __( 'Invalid action. Allowed: spam, unspam, trash, untrash.', 'wsp-mcp-ai-agents-connector' ) );
    }

    $entry = new Flamingo_Inbound_Message( $entry_id );
    if ( ! $entry || ! $entry->id() ) {
        return array( 'success' => false, 'error' => __( 'Entry not found.', 'wsp-mcp-ai-agents-connector' ) );
    }

    switch ( $action ) {
        case 'spam':
            $entry->spam();
            $message = __( 'Entry marked as spam.', 'wsp-mcp-ai-agents-connector' );
            break;
        case 'unspam':
            $entry->unspam();
            $message = __( 'Entry removed from spam.', 'wsp-mcp-ai-agents-connector' );
            break;
        case 'trash':
            wp_trash_post( $entry_id );
            $message = __( 'Entry moved to the trash.', 'wsp-mcp-ai-agents-connector' );
            break;
        case 'untrash':
            wp_untrash_post( $entry_id );
            $message = __( 'Entry restored from the trash.', 'wsp-mcp-ai-agents-connector' );
            break;
    }

    return array(
        'success' => true,
        'message' => $message,
        'id'      => $entry_id,
        'action'  => $action,
    );
}
