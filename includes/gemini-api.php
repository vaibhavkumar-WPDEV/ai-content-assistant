<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function aca_call_gemini_api( $prompt, $tone = 'professional' ) {
    $api_key = get_option( 'aca_gemini_api_key' );
    $model   = get_option( 'aca_gemini_model', 'gemini-2.5-flash' );

    // Allow custom model override
    $custom = get_option( 'aca_gemini_custom_model', '' );
    if ( ! empty( $custom ) ) {
        $model = $custom;
    }

    if ( empty( $api_key ) ) {
        return new WP_Error( 'no_api_key', 'API key not set. Go to Settings → AI Content Assistant.' );
    }

    $tone_map = array(
        'professional' => 'professional, clear and authoritative',
        'casual'       => 'casual, friendly and conversational',
        'technical'    => 'detailed and technical with specific terminology',
        'seo'          => 'SEO-optimized with natural keyword inclusion',
    );

    $tone_label = isset( $tone_map[ $tone ] ) ? $tone_map[ $tone ] : $tone_map['professional'];

    $full_prompt = "You are a professional WordPress content writer.

Generate a blog post title AND content body based on the topic below.

Tone: {$tone_label}

IMPORTANT: You MUST respond in this exact format with these exact markers:
---TITLE---
Your title here
---CONTENT---
Your content here
---END---

Rules:
- Title: compelling, clear, under 70 characters
- Content: well-structured with paragraphs, around 200-300 words
- Do not include the title inside the content
- Do not add any text before ---TITLE--- or after ---END---

Topic: {$prompt}";

    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";

    $response = wp_remote_post( $endpoint, array(
        'headers' => array( 'Content-Type' => 'application/json' ),
        'body'    => wp_json_encode( array(
            'contents'         => array(
                array(
                    'parts' => array(
                        array( 'text' => $full_prompt ),
                    ),
                ),
            ),
            'generationConfig' => array(
                'temperature'     => 0.7,
                'maxOutputTokens' => 1500,
            ),
        ) ),
        'timeout' => 60,
    ) );

    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'connection_error', 'Could not connect to Gemini API: ' . $response->get_error_message() );
    }

    $status   = wp_remote_retrieve_response_code( $response );
    $raw_body = wp_remote_retrieve_body( $response );
    $body     = json_decode( $raw_body, true );

    $google_error = isset( $body['error']['message'] ) ? ' — ' . $body['error']['message'] : '';

    if ( $status === 400 ) {
        return new WP_Error( 'bad_request', 'Invalid request' . $google_error );
    }
    if ( $status === 403 ) {
        return new WP_Error( 'invalid_key', 'Invalid API key' . $google_error );
    }
    if ( $status === 404 ) {
        return new WP_Error( 'not_found', 'Model "' . $model . '" not found. Try another model in Settings' . $google_error );
    }
    if ( $status === 429 ) {
        return new WP_Error( 'rate_limit', 'Rate limit reached for "' . $model . '". Try a different model or wait' . $google_error );
    }
    if ( $status !== 200 ) {
        return new WP_Error( 'api_error', 'Gemini API error (Status ' . $status . ')' . $google_error );
    }

    if ( ! isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
        return new WP_Error( 'empty_response', 'Gemini returned empty response. Try again.' );
    }

    $raw_text = $body['candidates'][0]['content']['parts'][0]['text'];

    // Log usage after successful response
    aca_log_usage( $model );

    // Parse title and content
    $title   = '';
    $content = '';

    if ( preg_match( '/---TITLE---\s*(.*?)\s*---CONTENT---/s', $raw_text, $m ) ) {
        $title = trim( $m[1] );
    }
    if ( preg_match( '/---CONTENT---\s*(.*?)\s*---END---/s', $raw_text, $m ) ) {
        $content = trim( $m[1] );
    }

    // Fallback if parsing fails
    if ( empty( $title ) && empty( $content ) ) {
        return array( 'title' => '', 'content' => $raw_text, 'raw' => true );
    }

    return array( 'title' => $title, 'content' => $content, 'raw' => false );
}
