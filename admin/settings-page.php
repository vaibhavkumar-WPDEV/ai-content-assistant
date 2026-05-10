<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', 'aca_add_settings_page' );
function aca_add_settings_page() {
    add_options_page(
        'AI Content Assistant Settings',
        'AI Content Assistant',
        'manage_options',
        'ai-content-assistant',
        'aca_render_settings_page'
    );
}

add_action( 'admin_init', 'aca_register_settings' );
function aca_register_settings() {
    register_setting( 'aca_settings_group', 'aca_gemini_api_key',      array( 'sanitize_callback' => 'sanitize_text_field' ) );
    register_setting( 'aca_settings_group', 'aca_gemini_model',        array( 'sanitize_callback' => 'sanitize_text_field', 'default' => 'gemini-2.5-flash' ) );
    register_setting( 'aca_settings_group', 'aca_gemini_custom_model', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
}

// AJAX: Test API connection and list models
add_action( 'wp_ajax_aca_test_connection', 'aca_handle_test_connection' );
function aca_handle_test_connection() {
    check_ajax_referer( 'aca_test_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied.' ) );
    }

    $api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
    if ( empty( $api_key ) ) {
        wp_send_json_error( array( 'message' => 'Please enter and save your API key first.' ) );
    }

    $response = wp_remote_get(
        'https://generativelanguage.googleapis.com/v1beta/models?key=' . $api_key,
        array( 'timeout' => 30 )
    );

    if ( is_wp_error( $response ) ) {
        wp_send_json_error( array( 'message' => 'Connection failed: ' . $response->get_error_message() ) );
    }

    $status = wp_remote_retrieve_response_code( $response );
    $body   = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $status !== 200 ) {
        $error = isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unknown error';
        wp_send_json_error( array( 'message' => 'API Error (' . $status . '): ' . $error ) );
    }

    $models = array();
    if ( isset( $body['models'] ) ) {
        foreach ( $body['models'] as $model ) {
            if (
                isset( $model['supportedGenerationMethods'] ) &&
                in_array( 'generateContent', $model['supportedGenerationMethods'], true )
            ) {
                $id       = str_replace( 'models/', '', $model['name'] );
                $models[] = array(
                    'id'      => $id,
                    'display' => isset( $model['displayName'] ) ? $model['displayName'] : $id,
                );
            }
        }
    }

    wp_send_json_success( array( 'models' => $models ) );
}

function aca_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $current_model  = get_option( 'aca_gemini_model', 'gemini-2.5-flash' );
    $custom_model   = get_option( 'aca_gemini_custom_model', '' );
    $active_model   = ! empty( $custom_model ) ? $custom_model : $current_model;
    $today_usage    = aca_get_today_usage();
    $known_limits   = aca_get_known_limits();
    $today          = gmdate( 'Y-m-d' );
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

        <?php if ( isset( $_GET['settings-updated'] ) ) : ?>
            <div class="notice notice-success is-dismissible">
                <p><strong>Settings saved successfully.</strong></p>
            </div>
        <?php endif; ?>

        <!-- ── Settings Form ─────────────────────────────────────── -->
        <form method="post" action="options.php">
            <?php settings_fields( 'aca_settings_group' ); ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="aca_gemini_api_key">Gemini API Key</label></th>
                    <td>
                        <input
                            type="password"
                            id="aca_gemini_api_key"
                            name="aca_gemini_api_key"
                            value="<?php echo esc_attr( get_option( 'aca_gemini_api_key' ) ); ?>"
                            class="regular-text"
                            placeholder="AIzaSy..."
                        />
                        <p class="description">
                            Get your free key at <a href="https://aistudio.google.com/app/apikey" target="_blank">aistudio.google.com</a>. No credit card required.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="aca_gemini_model">Gemini Model</label></th>
                    <td>
                        <select id="aca_gemini_model" name="aca_gemini_model">
                            <option value="gemini-2.5-flash"     <?php selected( $current_model, 'gemini-2.5-flash' ); ?>>Gemini 2.5 Flash</option>
                            <option value="gemini-2.5-pro"       <?php selected( $current_model, 'gemini-2.5-pro' ); ?>>Gemini 2.5 Pro</option>
                            <option value="gemini-2.5-flash-lite"<?php selected( $current_model, 'gemini-2.5-flash-lite' ); ?>>Gemini 2.5 Flash Lite (500/day)</option>
                            <option value="gemini-2.0-flash"     <?php selected( $current_model, 'gemini-2.0-flash' ); ?>>Gemini 2.0 Flash (1500/day)</option>
                            <option value="gemini-2.0-flash-lite"<?php selected( $current_model, 'gemini-2.0-flash-lite' ); ?>>Gemini 2.0 Flash Lite (1500/day)</option>
                            <option value="gemini-flash-latest"  <?php selected( $current_model, 'gemini-flash-latest' ); ?>>Gemini Flash Latest</option>
                            <option value="gemini-3-flash-preview"<?php selected( $current_model, 'gemini-3-flash-preview' ); ?>>Gemini 3 Flash Preview</option>
                            <option value="gemini-3.1-flash-lite"<?php selected( $current_model, 'gemini-3.1-flash-lite' ); ?>>Gemini 3.1 Flash Lite (500/day)</option>
                        </select>
                        <p class="description">
                            Currently active: <strong><?php echo esc_html( $active_model ); ?></strong>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="aca_gemini_custom_model">Custom Model ID</label></th>
                    <td>
                        <input
                            type="text"
                            id="aca_gemini_custom_model"
                            name="aca_gemini_custom_model"
                            value="<?php echo esc_attr( $custom_model ); ?>"
                            class="regular-text"
                            placeholder="e.g. gemini-3.1-flash-lite"
                        />
                        <p class="description">
                            Paste any Model ID from the Test Connection list below. <strong>This overrides the dropdown above.</strong>
                            Leave blank to use the dropdown selection.
                        </p>
                    </td>
                </tr>
            </table>

            <?php submit_button( 'Save Settings' ); ?>
        </form>

        <hr>

        <!-- ── Today's Usage Dashboard ───────────────────────────── -->
        <h2>📊 Today's Usage — <?php echo esc_html( $today ); ?></h2>

        <?php if ( empty( $today_usage ) ) : ?>
            <p style="color:#646970;">No API calls made today yet. Generate some content to see usage here.</p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped" style="max-width:700px;">
                <thead>
                    <tr>
                        <th>Model</th>
                        <th>Used Today</th>
                        <th>Daily Limit</th>
                        <th>Remaining</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $today_usage as $model_id => $count ) :
                        $limit     = isset( $known_limits[ $model_id ] ) ? $known_limits[ $model_id ]['rpd'] : null;
                        $remaining = $limit ? max( 0, $limit - $count ) : null;
                        $pct       = $limit ? min( 100, round( ( $count / $limit ) * 100 ) ) : 0;
                        $color     = $pct >= 90 ? '#d63638' : ( $pct >= 60 ? '#dba617' : '#00a32a' );
                        ?>
                        <tr>
                            <td><code><?php echo esc_html( $model_id ); ?></code>
                                <?php if ( $model_id === $active_model ) echo ' <span style="background:#2271b1;color:#fff;padding:1px 6px;border-radius:3px;font-size:10px;">ACTIVE</span>'; ?>
                            </td>
                            <td><strong><?php echo esc_html( $count ); ?></strong></td>
                            <td><?php echo $limit ? esc_html( $limit ) : '<em>Unknown</em>'; ?></td>
                            <td>
                                <?php if ( $limit ) : ?>
                                    <strong style="color:<?php echo esc_attr( $color ); ?>">
                                        <?php echo esc_html( $remaining ); ?>
                                    </strong>
                                <?php else : ?>
                                    <em style="color:#646970;">Check aistudio.google.com</em>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( $limit ) :
                                    $bar_color = $pct >= 90 ? '#d63638' : ( $pct >= 60 ? '#dba617' : '#00a32a' );
                                    ?>
                                    <div style="background:#e2e4e7;border-radius:3px;height:10px;width:120px;overflow:hidden;">
                                        <div style="background:<?php echo esc_attr( $bar_color ); ?>;width:<?php echo esc_attr( $pct ); ?>%;height:100%;border-radius:3px;transition:width 0.3s;"></div>
                                    </div>
                                    <small style="color:<?php echo esc_attr( $color ); ?>"><?php echo esc_html( $pct ); ?>% used</small>
                                <?php else : ?>
                                    <span style="color:#646970;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <p style="margin-top:10px;">
                <button type="button" id="aca-reset-usage-btn" class="button button-secondary">
                    🔄 Reset Today's Usage Counter
                </button>
                <span id="aca-reset-msg" style="margin-left:10px;color:#00a32a;display:none;">✅ Usage counter reset.</span>
                <br><small style="color:#646970;margin-top:4px;display:block;">Note: This resets the counter in this plugin only. It does not affect your actual Google API quota.</small>
            </p>
        <?php endif; ?>

        <hr>

        <!-- ── Known Limits Reference ────────────────────────────── -->
        <h2>⚡ Free Tier Rate Limits Reference</h2>
        <table class="wp-list-table widefat fixed striped" style="max-width:600px;">
            <thead>
                <tr>
                    <th>Model</th>
                    <th>Per Minute (RPM)</th>
                    <th>Per Day (RPD)</th>
                    <th>Best For</th>
                </tr>
            </thead>
            <tbody>
                <tr><td><code>gemini-2.5-flash</code></td><td>5</td><td>20</td><td>Best quality, low quota</td></tr>
                <tr><td><code>gemini-2.5-pro</code></td><td>5</td><td>25</td><td>Highest quality</td></tr>
                <tr><td><code>gemini-2.5-flash-lite</code></td><td>10</td><td>500</td><td>Good balance</td></tr>
                <tr><td><code>gemini-2.0-flash</code></td><td>15</td><td>1500</td><td>High volume demos ✅</td></tr>
                <tr><td><code>gemini-2.0-flash-lite</code></td><td>30</td><td>1500</td><td>Best for demos ✅✅</td></tr>
                <tr><td><code>gemini-3.1-flash-lite</code></td><td>15</td><td>500</td><td>Latest model, good quota</td></tr>
            </tbody>
        </table>
        <p class="description" style="margin-top:8px;">
            💡 <strong>Recommendation for your Upwork demo:</strong> Use <code>gemini-2.0-flash-lite</code> — it gives 1,500 requests/day which means you can demo it to multiple clients without running out.
        </p>

        <hr>

        <!-- ── Test Connection ───────────────────────────────────── -->
        <h2>🔌 Test API Connection</h2>
        <p>Click below to verify your API key and see every model available on your account. Click <strong>Use</strong> next to any model to select it instantly.</p>

        <button type="button" id="aca-test-btn" class="button button-secondary button-large">
            Test Connection &amp; List Available Models
        </button>

        <div id="aca-test-loading" style="display:none;margin-top:10px;">
            <span class="spinner is-active" style="float:none;margin:0 5px 0 0;"></span> Connecting to Gemini API...
        </div>

        <div id="aca-test-result" style="margin-top:15px;display:none;"></div>

        <hr>

        <!-- ── How to Use ────────────────────────────────────────── -->
        <h2>How to Use</h2>
        <ol>
            <li>Paste your Gemini API key above and click <strong>Save Settings</strong>.</li>
            <li>Click <strong>Test Connection</strong> → click <strong>Use</strong> next to any model → Save Settings.</li>
            <li>Watch the <strong>Today's Usage</strong> dashboard to track remaining quota.</li>
            <li>Open any post or page → find the <strong>🤖 AI Content Assistant</strong> box → generate.</li>
        </ol>

        <hr>
        <p>Built by <strong>Vaibhav Kumar</strong> — WordPress &amp; AI Integration Developer.
        <a href="https://www.upwork.com/freelancers/vaibhavkumar" target="_blank">Upwork Profile</a></p>
    </div>

    <script>
    jQuery(document).ready(function ($) {

        // ── Test Connection ─────────────────────────────────────
        $('#aca-test-btn').on('click', function () {
            var apiKey = $('#aca_gemini_api_key').val().trim();
            if (!apiKey) {
                alert('Please enter your API key first.');
                return;
            }
            $(this).prop('disabled', true);
            $('#aca-test-loading').show();
            $('#aca-test-result').hide().html('');

            $.ajax({
                url:    '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
                method: 'POST',
                data: {
                    action:  'aca_test_connection',
                    nonce:   '<?php echo esc_js( wp_create_nonce( 'aca_test_nonce' ) ); ?>',
                    api_key: apiKey,
                },
                success: function (response) {
                    if (response.success) {
                        var models  = response.data.models;
                        var current = '<?php echo esc_js( $active_model ); ?>';
                        var html    = '<div style="background:#d1fae5;border-left:4px solid #10b981;padding:10px 14px;border-radius:0 4px 4px 0;margin-bottom:12px;">';
                        html += '<strong>✅ Connection successful — ' + models.length + ' models available on your account</strong></div>';
                        html += '<table class="wp-list-table widefat fixed striped" style="max-width:700px;">';
                        html += '<thead><tr><th>Model ID</th><th>Display Name</th><th>Action</th></tr></thead><tbody>';
                        $.each(models, function (i, model) {
                            var isActive = (model.id === current) ? ' <span style="background:#2271b1;color:#fff;padding:1px 5px;border-radius:3px;font-size:10px;">ACTIVE</span>' : '';
                            html += '<tr>';
                            html += '<td><code>' + model.id + '</code>' + isActive + '</td>';
                            html += '<td>' + model.display + '</td>';
                            html += '<td><button type="button" class="button button-small aca-use-model" data-model="' + model.id + '">✓ Use</button></td>';
                            html += '</tr>';
                        });
                        html += '</tbody></table>';
                        html += '<p style="margin-top:8px;color:#374151;">Click <strong>✓ Use</strong> next to a model, then click <strong>Save Settings</strong> at the top.</p>';
                        $('#aca-test-result').html(html).show();
                    } else {
                        $('#aca-test-result').html(
                            '<div style="background:#fee2e2;border-left:4px solid #ef4444;padding:10px 14px;">❌ ' + response.data.message + '</div>'
                        ).show();
                    }
                },
                error: function () {
                    $('#aca-test-result').html(
                        '<div style="background:#fee2e2;border-left:4px solid #ef4444;padding:10px 14px;">❌ Connection error. Check your internet.</div>'
                    ).show();
                },
                complete: function () {
                    $('#aca-test-btn').prop('disabled', false);
                    $('#aca-test-loading').hide();
                }
            });
        });

        // ── Use Model (click in test results) ───────────────────
        $(document).on('click', '.aca-use-model', function () {
            var modelId = $(this).data('model');
            // Put in custom model field (overrides dropdown)
            $('#aca_gemini_custom_model').val(modelId);
            // Clear dropdown selection visually
            $('#aca_gemini_model').val('');
            // Show confirmation
            var $btn = $(this);
            $btn.text('✅ Selected').prop('disabled', true);
            $('html, body').animate({ scrollTop: 0 }, 400);
            // Show save reminder
            if ($('#aca-save-reminder').length === 0) {
                $('<div id="aca-save-reminder" class="notice notice-warning" style="margin:10px 0;"><p>⚠️ Model <strong>' + modelId + '</strong> selected. Click <strong>Save Settings</strong> to apply it.</p></div>')
                    .insertBefore('form');
            } else {
                $('#aca-save-reminder p').html('⚠️ Model <strong>' + modelId + '</strong> selected. Click <strong>Save Settings</strong> to apply it.');
            }
        });

        // ── Reset usage ─────────────────────────────────────────
        $('#aca-reset-usage-btn').on('click', function () {
            if (!confirm('Reset today\'s usage counter?')) return;
            $(this).prop('disabled', true);
            $.ajax({
                url:    '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
                method: 'POST',
                data: {
                    action: 'aca_reset_usage',
                    nonce:  '<?php echo esc_js( wp_create_nonce( 'aca_reset_nonce' ) ); ?>',
                },
                success: function () {
                    $('#aca-reset-msg').show();
                    setTimeout(function () { location.reload(); }, 1500 );
                },
                complete: function () {
                    $('#aca-reset-usage-btn').prop('disabled', false);
                }
            });
        });

    });
    </script>
    <?php
}
