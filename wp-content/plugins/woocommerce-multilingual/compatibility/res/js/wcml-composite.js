jQuery( function( $ ){
    //lock fields
    if( typeof lock_settings != 'undefined'  && typeof lock_settings.lock_fields != 'undefined' && lock_settings.lock_fields == 1 ) {

        var lockImage = function( field ) {
            $( field ).after( $( '.wcml_lock_img' ).clone().removeClass( 'wcml_lock_img' ).show() );
        };

        var LOCKED_CONTAINERS = '#bto_product_data, #bto_scenario_data, #bto_state_data';

        // WCML copies the components, the scenarios and the states of the original to its
        // translations (sync_composite_data_across_translations). The title and the description
        // of each of them are translated, so they stay editable. Every other field would be
        // overwritten on save.
        var isSyncedField = function( name ) {
            var field = /^bto_(data|scenario_data|state_data)\[[^\]]*\]\[([a-z_]+)\]/.exec( name || '' );

            return !! field && [ 'title', 'description' ].indexOf( field[ 2 ] ) === -1;
        };

        $( LOCKED_CONTAINERS ).find( '.remove_row, .add_bto_group, .add_bto_scenario, .add_bto_state' ).each( function(){
            $( this ).prop( 'disabled', true );
            lockImage( this );
        });

        $( '#bto_product_data li,#bto_config_group_inner .subsubsub li a' ).on( 'click', function(){ return false; } );

        var lockFields = function( root ) {
            $( root ).find( 'input, select, textarea' ).addBack( 'input, select, textarea' ).each( function(){
                if ( ! isSyncedField( this.name ) || this.type === 'hidden' || $( this ).data( 'wcml-locked' ) ) {
                    return;
                }

                if ( this.tagName === 'SELECT' || this.type === 'checkbox' || this.type === 'radio' ) {
                    $( this ).prop( 'disabled', true ).addClass( 'wcml-composite-locked' );
                } else {
                    $( this ).prop( 'readonly', true );
                }

                $( this ).data( 'wcml-locked', true );
                lockImage( this );
            });
        };

        lockFields( LOCKED_CONTAINERS );

        // Composite Products renders the fields of a scenario or a state only when its row is
        // opened, after this script ran, and fires no event for it.
        if ( typeof MutationObserver !== 'undefined' ) {
            $( LOCKED_CONTAINERS ).each( function(){
                new MutationObserver( function( mutations ){
                    mutations.forEach( function( mutation ){
                        $.each( mutation.addedNodes, function( index, node ){
                            if ( node.nodeType === 1 ) {
                                lockFields( node );
                            }
                        });
                    });
                }).observe( this, { childList: true, subtree: true } );
            });
        }

        // A disabled field is not submitted. Without these values Composite Products
        // rejects the save ("Add at least one Component") and sets the translation to draft.
        // The browser reads the form when the submit event ends, so the fields are locked again
        // right after it: a preview or a cancelled submit keeps the page locked.
        $( '#post' ).on( 'submit', function(){
            var locked = $( '.wcml-composite-locked' ).prop( 'disabled', false );

            setTimeout( function(){
                locked.prop( 'disabled', true );
            }, 0 );
        });
    }

});
