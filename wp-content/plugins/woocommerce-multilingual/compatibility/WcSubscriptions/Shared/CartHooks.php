<?php

namespace WCML\Compatibility\WcSubscriptions\Shared;

use WC_Cart;
use WCML\TranslationGroup\Equivalence;

class CartHooks implements \IWPML_Action {

	private $recurring_carts;

	public function add_hooks() {
		add_action( 'init', [ $this, 'init' ], 9 );
		add_filter( 'woocommerce_subscriptions_switch_is_identical_product', [ $this, 'is_identical_by_translation_group' ], 10, 7 );
	}

	public function is_identical_by_translation_group( $is_identical, $product_id, $quantity, $variation_id, $subscription, $item, $is_same_plan = false ) {
		if ( $is_identical || ! ( is_array( $item ) || $item instanceof \ArrayAccess ) ) {
			return (bool) $is_identical;
		}

		return Equivalence::samePost( $product_id, $item['product_id'] )
			&& ( empty( $variation_id ) || Equivalence::samePost( $variation_id, $item['variation_id'] ) )
			&& (float) $quantity === (float) $item['qty'];
	}

	public function init() {
		if ( ! is_admin() ) {
			add_action( 'woocommerce_before_calculate_totals', [ $this, 'maybe_backup_recurring_carts' ], 1 );
			add_action( 'woocommerce_after_calculate_totals', [ $this, 'maybe_restore_recurring_carts' ], 200 );
		}
	}

	public function maybe_backup_recurring_carts( $cart ) {
		if ( ! empty( $cart->recurring_carts ) ) {
			$this->recurring_carts = $cart->recurring_carts;
		}
	}

	public function maybe_restore_recurring_carts( $cart ) {
		if ( ! empty( $this->recurring_carts ) ) {
			$cart->recurring_carts = $this->recurring_carts;
			$this->recurring_carts = null;
		}
	}
}
