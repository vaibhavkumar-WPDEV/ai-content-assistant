<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'add_meta_boxes', 'aca_add_meta_box' );
function aca_add_meta_box() {
    add_meta_box(
        'aca_meta_box',
        '🤖 AI Content Assistant',
        'aca_render_meta_box',
        array( 'post', 'page' ),
        'side',
        'high'
    );
}

function aca_render_meta_box( $post ) {
    $api_key = get_option( 'aca_gemini_api_key' );

    if ( empty( $api_key ) ) {
        printf(
            '<p style="color:#d63638;">⚠️ API key missing. <a href="%s">Add it in Settings</a>.</p>',
            esc_url( admin_url( 'options-general.php?page=ai-content-assistant' ) )
        );
        return;
    }
    ?>
    <div class="aca-meta-box-content">

        <div class="aca-field">
            <label for="aca-prompt">What should I write about?</label>
            <textarea
                id="aca-prompt"
                rows="4"
                placeholder="e.g. Why WordPress websites need speed optimization..."
            ></textarea>
        </div>

        <div class="aca-field">
            <label for="aca-tone">Tone</label>
            <select id="aca-tone">
                <option value="professional">Professional</option>
                <option value="casual">Casual</option>
                <option value="technical">Technical</option>
                <option value="seo">SEO Optimized</option>
            </select>
        </div>

        <button type="button" id="aca-generate-btn" class="button button-primary button-large">
            ✨ Generate Title + Content
        </button>

        <div id="aca-loading" style="display:none;">
            <span class="spinner is-active"></span>
            Generating with Gemini AI...
        </div>

        <div id="aca-error" class="aca-error" style="display:none;"></div>

        <div id="aca-output-wrapper" style="display:none;">

            <!-- Title Output -->
            <div class="aca-output-section">
                <label>📌 Generated Title</label>
                <input type="text" id="aca-title-output" readonly />
                <div class="aca-section-actions">
                    <button type="button" id="aca-insert-title-btn" class="button button-primary">
                        ↩ Insert Title
                    </button>
                    <button type="button" id="aca-copy-title-btn" class="button">
                        📋 Copy
                    </button>
                </div>
            </div>

            <!-- Content Output -->
            <div class="aca-output-section">
                <label>📝 Generated Content</label>
                <textarea id="aca-content-output" rows="8" readonly></textarea>
                <div class="aca-section-actions">
                    <button type="button" id="aca-insert-content-btn" class="button button-primary">
                        ↩ Insert Content
                    </button>
                    <button type="button" id="aca-append-content-btn" class="button">
                        ↓ Append
                    </button>
                    <button type="button" id="aca-copy-content-btn" class="button">
                        📋 Copy
                    </button>
                </div>
            </div>

            <!-- Insert Both -->
            <button type="button" id="aca-insert-both-btn" class="button button-primary button-large aca-insert-both">
                ⚡ Insert Title + Content
            </button>

        </div>

    </div>
    <?php
}
