jQuery( function ( $ ) {
	$( '#woocommerce-order-items' ).on(
		'wc_pb_populate_form',
		function ( event, view ) {
			const $form = view.$el.find( 'form' );
			if ( ! $form.find( '.nyp' ).length || ! $.fn.wc_nyp_form ) {
				return;
			}
			$form.addClass( 'cart' ).wc_nyp_form();
			$form.find( '.cart[data-type="variable"]' ).each( function () {
				const $cart = $( this ),
					$input = $cart.find( '.nyp-input' ),
					initialPrice = $input.val();
				// Keep variation events inside this item, as on the product page.
				$cart.on(
					'found_variation reset_data',
					function ( variationEvent ) {
						variationEvent.stopPropagation();
					}
				);
				if ( initialPrice !== '' ) {
					$cart.one( 'found_variation', function () {
						$input.val( initialPrice ).trigger( 'change' );
					} );
				}
			} );
		}
	);
} );
