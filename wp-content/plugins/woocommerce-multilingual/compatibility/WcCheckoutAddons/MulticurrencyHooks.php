<?php

namespace WCML\Compatibility\WcCheckoutAddons;

use WCML\MultiCurrency\ConfiguredAmount;

class MulticurrencyHooks implements \IWPML_Action {

	const ADMIN_AJAX_ACTION_PREFIX = 'wc_checkout_add_ons_';

	public function add_hooks() {
		add_filter( 'option_wc_checkout_add_ons', [ $this, 'optionWcCheckoutAddOnsFilter' ] );
	}

	public function optionWcCheckoutAddOnsFilter( $optionValue ) {
		if ( $this->isAddOnAdminRequest() ) {
			return $optionValue;
		}

		$convertPrice = function( $index, $conf, $checkoutAddOnName, $checkoutAddOnId ) {
			if (
				isset( $conf['adjustment'], $conf['adjustment_type'] )
				&& 'fixed' === $conf['adjustment_type']
			) {
				$conf['adjustment'] = ConfiguredAmount::convert( $conf['adjustment'], 'wc-checkout-add-ons/fee' );
			}

			return $this->convertCartSubtotalThresholds( $conf );
		};

		return OptionIterator::apply( $convertPrice, $optionValue );
	}

	private function isAddOnAdminRequest() {
		if ( ! is_admin() ) {
			return false;
		}

		if ( ! wp_doing_ajax() ) {
			return true;
		}

		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		return 0 === strpos( $action, self::ADMIN_AJAX_ACTION_PREFIX );
	}

	private function convertCartSubtotalThresholds( $conf ) {
		if ( isset( $conf['rules']['cart_subtotal']['values'] ) && is_array( $conf['rules']['cart_subtotal']['values'] ) ) {
			$conf['rules']['cart_subtotal']['values'] = array_map(
				fn( $threshold ) => ConfiguredAmount::convert( $threshold, 'wc-checkout-add-ons/cart-subtotal-threshold' ),
				$conf['rules']['cart_subtotal']['values']
			);
		}

		return $conf;
	}
}
