<?php
/**
 * Facts about the current visitor. Every read of the user, their
 * capabilities and their order history lives here.
 */
add_action( 'wccc_register_facts', 'wccc_register_customer_facts', 0 );

// The order history facts are remembered for the request; an order that changes in it starts them again.
foreach ( array( 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_trash_order', 'woocommerce_delete_order' ) as $wccc_order_change ) {
	add_action( $wccc_order_change, array( 'WCCC_Facts', 'forget' ), 10, 0 );
}
unset( $wccc_order_change );

/**
 * Register the visitor-scoped collectors.
 *
 * Runs on wccc_register_facts, which WCCC_Facts fires once, lazily.
 */
function wccc_register_customer_facts() {
	WCCC_Facts::register( 'customer.id', WCCC_Facts::VISITOR, function () {
		return get_current_user_id();
	} );

	WCCC_Facts::register( 'customer.is_logged_in', WCCC_Facts::VISITOR, function () {
		return is_user_logged_in();
	} );

	// current_user_can() per requested name, not a roles array: that is what
	// users_role has always asked, and it is what keeps a multisite super
	// admin matching every role (spec §4.1, deliberate change #3 - kept
	// faithful rather than tidied). Numeric names are dropped because
	// current_user_can() reads them as legacy user levels and deprecates.
	WCCC_Facts::register( 'customer.can', WCCC_Facts::VISITOR, function ( WCCC_Subject $s, array $params ) {
		$out = array();
		foreach ( (array) ( $params['capabilities'] ?? array() ) as $capability ) {
			if ( ! is_string( $capability ) || is_numeric( $capability ) ) {
				continue;
			}
			$out[ $capability ] = current_user_can( $capability );
		}

		return $out;
	} );

	// A visitor with no user id has no order history. wc_get_orders() only
	// applies its customer filter when given an id, so passing 0 counted
	// every order in the STORE - hence the explicit 0.
	WCCC_Facts::register( 'customer.order_counts', WCCC_Facts::VISITOR, function ( WCCC_Subject $s, array $params ) {
		$customer_id = get_current_user_id();
		if ( empty( $customer_id ) ) {
			try {
				$customer    = new WC_Customer( get_current_user_id(), true );
				$customer_id = $customer->get_id();
			} catch ( Exception $e ) {
				$customer_id = 0;
			}
		}

		$out = array();
		foreach ( (array) ( $params['statuses'] ?? array() ) as $status ) {
			$status = (string) $status;
			if ( ! $customer_id ) {
				$out[ $status ] = 0;
				continue;
			}
			$order_ids = wc_get_orders( array(
				'status'   => $status,
				'return'   => 'ids',
				'limit'    => - 1,
				'customer' => $customer_id,
			) );
			$out[ $status ] = is_array( $order_ids ) ? count( array_unique( $order_ids ) ) : 0;
		}

		return $out;
	} );

	WCCC_Facts::register( 'customer.has_purchased', WCCC_Facts::VISITOR, function ( WCCC_Subject $s, array $params ) {
		$user_id = get_current_user_id();
		$email   = null;

		// A guest may have purchased under their billing email.
		if ( 0 === $user_id ) {
			try {
				$customer = new WC_Customer( $user_id, true );
				$email    = $customer->get_billing_email();
			} catch ( Exception $e ) {
				$email = null;
			}
		}

		$out = array();
		foreach ( (array) ( $params['product_ids'] ?? array() ) as $product_id ) {
			$product = wc_get_product( $product_id );

			// A rule outlives the product it names. Deleting a product that a
			// rule still references used to fatal here, taking down the whole
			// page the block sits on.
			if ( ! $product instanceof WC_Product ) {
				$out[ (int) $product_id ] = false;
				continue;
			}

			$bought = false;

			// Check the variation parent too, since those can be selected in the UI.
			if ( $product->is_type( 'variation' ) && wc_customer_bought_product( $email, $user_id, $product->get_parent_id() ) ) {
				$bought = true;
			}
			if ( wc_customer_bought_product( $email, $user_id, $product_id ) ) {
				$bought = true;
			}
			$out[ (int) $product_id ] = $bought;
		}

		return $out;
	} );

	// Paid orders only, as WooCommerce counts them. A visitor with no user id
	// has spent nothing. Read once a request for each customer.
	WCCC_Facts::register( 'customer.total_spent', WCCC_Facts::VISITOR, function () {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return 0.0;
		}

		return WCCC_Facts::remember(
			'customer.total_spent:' . get_current_blog_id() . ':' . $user_id,
			function () use ( $user_id ) {
				return (float) wc_get_customer_total_spent( $user_id );
			}
		);
	} );

	// Calendar days in the store's timezone between the visitor's most recent
	// paid order and today. Null for a visitor with no user id or no paid
	// order. The order is looked up once a request for each customer.
	WCCC_Facts::register( 'customer.days_since_last_order', WCCC_Facts::VISITOR, function () {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return null;
		}

		return WCCC_Facts::remember(
			'customer.days_since_last_order:' . get_current_blog_id() . ':' . $user_id,
			function () use ( $user_id ) {
				$orders = wc_get_orders(
					array(
						'customer' => $user_id,
						'status'   => wc_get_is_paid_statuses(),
						'type'     => 'shop_order',
						'limit'    => 1,
						'orderby'  => 'date',
						'order'    => 'DESC',
					)
				);

				$order   = is_array( $orders ) ? reset( $orders ) : null;
				$created = $order instanceof WC_Order ? $order->get_date_created() : null;
				if ( ! $created ) {
					return null;
				}

				$today   = current_datetime()->setTime( 0, 0 );
				$ordered = $today->setTimestamp( $created->getTimestamp() )->setTime( 0, 0 );

				return $ordered > $today ? 0 : (int) $ordered->diff( $today )->days;
			}
		);
	} );
}
