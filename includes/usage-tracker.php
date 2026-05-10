<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Log one API call for the given model.
 */
function aca_log_usage( $model ) {
    $today = gmdate( 'Y-m-d' );
    $log   = get_option( 'aca_usage_log', array() );

    // Clean entries older than 7 days
    foreach ( array_keys( $log ) as $date ) {
        if ( $date < gmdate( 'Y-m-d', strtotime( '-7 days' ) ) ) {
            unset( $log[ $date ] );
        }
    }

    if ( ! isset( $log[ $today ] ) ) {
        $log[ $today ] = array();
    }

    if ( ! isset( $log[ $today ][ $model ] ) ) {
        $log[ $today ][ $model ] = 0;
    }

    $log[ $today ][ $model ]++;
    update_option( 'aca_usage_log', $log );
}

/**
 * Get today's usage for all models.
 * Returns array: [ 'model-id' => count ]
 */
function aca_get_today_usage() {
    $today = gmdate( 'Y-m-d' );
    $log   = get_option( 'aca_usage_log', array() );
    return isset( $log[ $today ] ) ? $log[ $today ] : array();
}

/**
 * Known free-tier daily request limits per model.
 * Source: Google AI Studio free tier documentation.
 * RPM = requests per minute, RPD = requests per day
 */
function aca_get_known_limits() {
    return array(
        'gemini-2.5-flash'              => array( 'rpm' => 5,   'rpd' => 20   ),
        'gemini-2.5-pro'                => array( 'rpm' => 5,   'rpd' => 25   ),
        'gemini-2.5-flash-lite'         => array( 'rpm' => 10,  'rpd' => 500  ),
        'gemini-2.0-flash'              => array( 'rpm' => 15,  'rpd' => 1500 ),
        'gemini-2.0-flash-001'          => array( 'rpm' => 15,  'rpd' => 1500 ),
        'gemini-2.0-flash-lite'         => array( 'rpm' => 30,  'rpd' => 1500 ),
        'gemini-2.0-flash-lite-001'     => array( 'rpm' => 30,  'rpd' => 1500 ),
        'gemini-flash-latest'           => array( 'rpm' => 15,  'rpd' => 1500 ),
        'gemini-flash-lite-latest'      => array( 'rpm' => 30,  'rpd' => 1500 ),
        'gemini-pro-latest'             => array( 'rpm' => 5,   'rpd' => 25   ),
        'gemini-3-flash-preview'        => array( 'rpm' => 5,   'rpd' => 20   ),
        'gemini-3.1-flash-lite'         => array( 'rpm' => 15,  'rpd' => 500  ),
        'gemini-3.1-flash-lite-preview' => array( 'rpm' => 15,  'rpd' => 500  ),
        'gemini-3-pro-preview'          => array( 'rpm' => 5,   'rpd' => 20   ),
        'gemini-3.1-pro-preview'        => array( 'rpm' => 5,   'rpd' => 20   ),
    );
}
