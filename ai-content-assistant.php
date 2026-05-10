<?php
/**
 * Plugin Name: AI Content Assistant
 * Plugin URI:  https://github.com/yourusername/ai-content-assistant
 * Description: Generate post titles and content using Google Gemini AI directly inside the WordPress editor.
 * Version:     1.2.0
 * Author:      Vaibhav Kumar
 * Author URI:  https://www.upwork.com/freelancers/vaibhavkumar
 * License:     GPL v2 or later
 * Text Domain: ai-content-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ACA_VERSION',    '1.2.0' );
define( 'ACA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once ACA_PLUGIN_DIR . 'includes/gemini-api.php';
require_once ACA_PLUGIN_DIR . 'includes/usage-tracker.php';
require_once ACA_PLUGIN_DIR . 'admin/settings-page.php';
require_once ACA_PLUGIN_DIR . 'admin/meta-box.php';

// Enqueue assets on post editor pages
add_action( 'admin_enqueue_scripts', 'aca_enqueue_admin_assets' );
function aca_enqueue_admin_assets( $hook ) {
    if ( $hook === 'post.php' || $hook === 'post-new.php' ) {
        wp_enqueue_style(
            'aca-admin-css',
            ACA_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            ACA_VERSION
        );
        wp_enqueue_script(
            'aca-admin-js',
            ACA_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            ACA_VERSION,
            true
        );
        wp_localize_script( 'aca-admin-js', 'aca_vars', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'aca_generate_nonce' ),
        ) );
    }
}

// AJAX: Generate content
add_action( 'wp_ajax_aca_generate_content', 'aca_handle_generate_content' );
function aca_handle_generate_content() {
    check_ajax_referer( 'aca_generate_nonce', 'nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
    }

    $prompt = isset( $_POST['prompt'] )
        ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) )
        : '';
    $tone = isset( $_POST['tone'] )
        ? sanitize_text_field( wp_unslash( $_POST['tone'] ) )
        : 'professional';

    if ( empty( $prompt ) ) {
        wp_send_json_error( array( 'message' => 'Please enter a prompt.' ) );
    }

    $result = aca_call_gemini_api( $prompt, $tone );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    wp_send_json_success( array(
        'title'   => isset( $result['title'] )   ? $result['title']   : '',
        'content' => isset( $result['content'] ) ? $result['content'] : '',
    ) );
}

// AJAX: Reset today's usage
add_action( 'wp_ajax_aca_reset_usage', 'aca_handle_reset_usage' );
function aca_handle_reset_usage() {
    check_ajax_referer( 'aca_reset_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
    }

    $log   = get_option( 'aca_usage_log', array() );
    $today = gmdate( 'Y-m-d' );

    if ( isset( $log[ $today ] ) ) {
        unset( $log[ $today ] );
        update_option( 'aca_usage_log', $log );
    }

    wp_send_json_success( array( 'message' => 'Usage reset for today.' ) );
}
