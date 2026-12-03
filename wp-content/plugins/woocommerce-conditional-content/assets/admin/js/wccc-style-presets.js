/* Live preview of the Style, Tone and Color of a content block. */
( function ( $ ) {
	'use strict';

	$( function () {
		var $style = $( '#wccc_settings_style' );
		var $tone = $( '#wccc_settings_tone' );
		var $color = $( '#wccc_settings_color' );
		var $preview = $( '#wccc-style-preview' );

		if ( ! $style.length || ! $preview.length ) {
			return;
		}

		var hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i;

		// '#111' when white text would have a WCAG contrast ratio below 4.5:1 on the colour, else ''.
		function darkText( value ) {
			var digits = value.slice( 1 );
			var luminance = 0;

			if ( 3 === digits.length ) {
				digits = digits.replace( /./g, '$&$&' );
			}

			[ 0.2126, 0.7152, 0.0722 ].forEach( function ( weight, i ) {
				var channel = parseInt( digits.substr( i * 2, 2 ), 16 ) / 255;
				luminance += weight * ( channel <= 0.04045 ? channel / 12.92 : Math.pow( ( channel + 0.055 ) / 1.055, 2.4 ) );
			} );

			return 1.05 / ( luminance + 0.05 ) < 4.5 ? '#111' : '';
		}

		function update( color ) {
			var style = $style.val();
			var tone = $tone.val();
			var value = 'string' === typeof color ? color : $color.val();
			var classes = [ 'wccc-content-block' ];

			$preview.removeAttr( 'style' );

			if ( style ) {
				classes.push( 'wccc-style', 'wccc-style-' + style );

				if ( 'custom' === tone && hex.test( value ) ) {
					$preview[ 0 ].style.setProperty( '--wccc-tone', value );
					if ( 'banner' === style && darkText( value ) ) {
						$preview[ 0 ].style.setProperty( '--wccc-on-tone', darkText( value ) );
					}
				} else if ( tone && 'custom' !== tone ) {
					classes.push( 'wccc-tone-' + tone );
				}
			}

			$preview.attr( 'class', classes.join( ' ' ) );
			$( '.wccc-settings-color' ).toggle( 'custom' === tone );
		}

		$color.wpColorPicker( {
			change: function ( event, ui ) {
				update( ui.color.toString() );
			},
			clear: function () {
				update( '' );
			},
		} );

		$style.on( 'change', function () {
			update();
		} );
		$tone.on( 'change', function () {
			update();
		} );
		$color.on( 'input change keyup', function () {
			update();
		} );

		update();
	} );
}( jQuery ) );
