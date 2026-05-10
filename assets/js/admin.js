jQuery( document ).ready( function ( $ ) {

    var $btn           = $( '#aca-generate-btn' );
    var $prompt        = $( '#aca-prompt' );
    var $tone          = $( '#aca-tone' );
    var $loading       = $( '#aca-loading' );
    var $error         = $( '#aca-error' );
    var $outputWrapper = $( '#aca-output-wrapper' );
    var $titleOutput   = $( '#aca-title-output' );
    var $contentOutput = $( '#aca-content-output' );

    // ─── Generate ────────────────────────────────────────────────
    $btn.on( 'click', function () {
        var prompt = $prompt.val().trim();

        if ( ! prompt ) {
            showError( 'Please enter a prompt before generating.' );
            return;
        }

        $btn.prop( 'disabled', true );
        $loading.show();
        $error.hide().text( '' );
        $outputWrapper.hide();

        $.ajax( {
            url:    aca_vars.ajax_url,
            method: 'POST',
            data: {
                action: 'aca_generate_content',
                nonce:  aca_vars.nonce,
                prompt: prompt,
                tone:   $tone.val(),
            },
            success: function ( response ) {
                if ( response.success ) {
                    var title   = response.data.title   || '';
                    var content = response.data.content || '';

                    $titleOutput.val( title );
                    $contentOutput.val( content );
                    $outputWrapper.show();

                    // If no title was parsed, hide title section
                    if ( ! title ) {
                        $( '.aca-output-section' ).first().hide();
                    } else {
                        $( '.aca-output-section' ).first().show();
                    }

                } else {
                    showError( response.data.message );
                }
            },
            error: function () {
                showError( 'Connection error. Please check your internet and try again.' );
            },
            complete: function () {
                $btn.prop( 'disabled', false );
                $loading.hide();
            }
        } );
    } );

    // ─── Insert Title only ───────────────────────────────────────
    $( '#aca-insert-title-btn' ).on( 'click', function () {
        var title = $titleOutput.val().trim();
        if ( ! title ) return;
        insertTitle( title );
        flashButton( $( this ), '✅ Title Inserted!' );
    } );

    // ─── Insert Content only ─────────────────────────────────────
    $( '#aca-insert-content-btn' ).on( 'click', function () {
        var content = $contentOutput.val();
        if ( ! content ) return;
        replaceContent( content );
        flashButton( $( this ), '✅ Content Inserted!' );
    } );

    // ─── Append Content ──────────────────────────────────────────
    $( '#aca-append-content-btn' ).on( 'click', function () {
        var content = $contentOutput.val();
        if ( ! content ) return;
        appendContent( content );
        flashButton( $( this ), '✅ Appended!' );
    } );

    // ─── Insert Both ─────────────────────────────────────────────
    $( '#aca-insert-both-btn' ).on( 'click', function () {
        var title   = $titleOutput.val().trim();
        var content = $contentOutput.val();

        if ( title )   insertTitle( title );
        if ( content ) replaceContent( content );

        flashButton( $( this ), '✅ Title + Content Inserted!' );
    } );

    // ─── Copy Title ──────────────────────────────────────────────
    $( '#aca-copy-title-btn' ).on( 'click', function () {
        copyToClipboard( $titleOutput.val(), $( this ) );
    } );

    // ─── Copy Content ────────────────────────────────────────────
    $( '#aca-copy-content-btn' ).on( 'click', function () {
        copyToClipboard( $contentOutput.val(), $( this ) );
    } );

    // ─── Helpers ─────────────────────────────────────────────────

    function insertTitle( title ) {
        if ( typeof wp !== 'undefined' && wp.data ) {
            // Gutenberg
            wp.data.dispatch( 'core/editor' ).editPost( { title: title } );
        } else {
            // Classic Editor
            $( '#title' ).val( title );
        }
    }

    function replaceContent( content ) {
        if ( typeof wp !== 'undefined' && wp.data ) {
            wp.data.dispatch( 'core/editor' ).editPost( { content: content } );
        } else if ( typeof tinyMCE !== 'undefined' && tinyMCE.activeEditor ) {
            tinyMCE.activeEditor.setContent( content );
        } else {
            $( '#content' ).val( content );
        }
    }

    function appendContent( content ) {
        if ( typeof wp !== 'undefined' && wp.data ) {
            var existing = wp.data.select( 'core/editor' ).getEditedPostContent();
            wp.data.dispatch( 'core/editor' ).editPost( {
                content: existing + '\n\n' + content
            } );
        } else if ( typeof tinyMCE !== 'undefined' && tinyMCE.activeEditor ) {
            tinyMCE.activeEditor.setContent(
                tinyMCE.activeEditor.getContent() + '\n\n' + content
            );
        } else {
            var existing = $( '#content' ).val();
            $( '#content' ).val( existing + '\n\n' + content );
        }
    }

    function copyToClipboard( text, $button ) {
        if ( ! text ) return;
        navigator.clipboard.writeText( text ).then( function () {
            flashButton( $button, '✅ Copied!' );
        } );
    }

    function flashButton( $button, text ) {
        var original = $button.text();
        $button.text( text );
        setTimeout( function () {
            $button.text( original );
        }, 2000 );
    }

    function showError( message ) {
        $error.text( '⚠️ ' + message ).show();
    }

} );
