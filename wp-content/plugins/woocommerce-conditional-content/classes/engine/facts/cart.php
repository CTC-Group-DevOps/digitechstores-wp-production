<?php
/**
 * Facts about the cart and, for hooks that fire per line item, about the
 * line item the hook passed.
 */
add_action( 'wccc_register_facts', 'wccc_register_cart_facts', 0 );

/**
 * Register the cart-scoped collectors.
 *
 * Runs on wccc_register_facts, which WCCC_Facts fires once, lazily.
 */
function wccc_register_cart_facts() {
	$cart = function () {
		return ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart : null;
	};

	// The tax branch is baked in here: decide() cannot ask the store setting.
	WCCC_Facts::register( 'cart.total', WCCC_Facts::CART, function () use ( $cart ) {
		$c = $cart();
		if ( ! $c ) {
			return 0.0;
		}
		if ( ! wc_prices_include_tax() ) {
			return (float) $c->get_cart_contents_total();
		}

		return (float) ( $c->get_cart_contents_total() + $c->get_cart_contents_tax() );
	} );

	WCCC_Facts::register( 'cart.quantity', WCCC_Facts::CART, function () use ( $cart ) {
		$c   = $cart();
		$sum = 0;
		foreach ( ( $c ? $c->get_cart() : array() ) as $item ) {
			$sum += $item['quantity'] ?? 0;
		}

		return $sum;
	} );

	// One plain row per cart line. Category ids are resolved through the
	// parent for a variation, which is what cart_category always did inline.
	WCCC_Facts::register( 'cart.lines', WCCC_Facts::CART, function () use ( $cart ) {
		$c     = $cart();
		$lines = array();
		foreach ( ( $c ? $c->get_cart() : array() ) as $item ) {
			$product      = $item['data'] ?? null;
			$category_ids = array();
			if ( $product instanceof WC_Product ) {
				if ( $product->is_type( 'variation' ) ) {
					$parent  = wc_get_product( $product->get_parent_id() );
					$product = $parent instanceof WC_Product ? $parent : $product;
				}
				$terms        = $product->get_category_ids();
				$category_ids = is_array( $terms ) ? array_values( $terms ) : array();
			}
			$lines[] = array(
				'product_id'   => (int) ( $item['product_id'] ?? 0 ),
				'variation_id' => (int) ( $item['variation_id'] ?? 0 ),
				'quantity'     => $item['quantity'] ?? 0,
				'category_ids' => $category_ids,
			);
		}

		return $lines;
	} );

	// Both index into the hook arguments twice, and a hook may pass a bare
	// WC_Product, or one wrapped in an array, instead of a line item -
	// WCCC_Subject keeps whatever it was given. Indexing an object that is
	// not ArrayAccess is a fatal, at either level, so anything that is not a
	// line item array simply means there is no line item to read.
	WCCC_Facts::register( 'line_item.product_id', WCCC_Facts::CART, function ( WCCC_Subject $s ) {
		$a = $s->arguments;
		if ( ! is_array( $a ) || ! isset( $a[0] ) || ! is_array( $a[0] ) ) {
			return null;
		}
		if ( isset( $a[0]['data'] ) && $a[0]['data'] instanceof WC_Product ) {
			return $a[0]['data']->get_id();
		}

		return null;
	} );

	WCCC_Facts::register( 'line_item.quantity', WCCC_Facts::CART, function ( WCCC_Subject $s ) {
		$a = $s->arguments;
		if ( ! is_array( $a ) || ! isset( $a[0] ) || ! is_array( $a[0] ) ) {
			return null;
		}

		return isset( $a[0]['quantity'] ) ? $a[0]['quantity'] : null;
	} );
}
