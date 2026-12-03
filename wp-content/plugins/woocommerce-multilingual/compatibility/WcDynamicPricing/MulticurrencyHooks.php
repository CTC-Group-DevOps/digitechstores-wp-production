<?php

namespace WCML\Compatibility\WcDynamicPricing;

use WCML\MultiCurrency\ConfiguredAmount;

class MulticurrencyHooks implements \IWPML_Action {

	const FIXED_AMOUNT_RULE_TYPES = [ 'price_discount', 'fixed_price', 'fixed_adjustment', 'fixed_product' ];

	const PRIORITY_BEFORE_DYNAMIC_PRICING = 97;

	const PRIORITY_AFTER_DECIMALS_NORMALIZED = 100;

	private $orderTotalsModule;

	public function __construct( $orderTotalsModule = null ) {
		$this->orderTotalsModule = $orderTotalsModule;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_dynamic_pricing_get_rule_amount', [ $this, 'woocommerce_dynamic_pricing_get_rule_amount' ], self::PRIORITY_AFTER_DECIMALS_NORMALIZED, 2 );
		add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'convertOrderTotalsThresholds' ], self::PRIORITY_BEFORE_DYNAMIC_PRICING );
		add_action( 'woocommerce_before_calculate_totals', [ $this, 'convertOrderTotalsThresholds' ], self::PRIORITY_BEFORE_DYNAMIC_PRICING );
	}

	public function convertOrderTotalsThresholds() {
		if ( ! $this->orderTotalsModule ) {
			return;
		}

		$storedSets = get_option( '_a_totals_pricing_rules' );

		foreach ( $this->orderTotalsModule->adjustment_sets as $setId => $set ) {
			if ( ! isset( $storedSets[ $setId ]['rules'] ) || ! is_array( $storedSets[ $setId ]['rules'] ) ) {
				continue;
			}

			$set->pricing_rules = array_map( [ $this, 'convertOrderTotalRange' ], $storedSets[ $setId ]['rules'] );
		}
	}

	private function convertOrderTotalRange( $rule ) {
		foreach ( [ 'from', 'to' ] as $key ) {
			if ( isset( $rule[ $key ] ) ) {
				$rule[ $key ] = ConfiguredAmount::convert( $rule[ $key ], 'wc-dynamic-pricing/order-total-threshold' );
			}
		}

		return $rule;
	}

	public function woocommerce_dynamic_pricing_get_rule_amount( $amount, $rule ) {

		if ( in_array( $rule['type'], self::FIXED_AMOUNT_RULE_TYPES, true ) ) {
			$amount = ConfiguredAmount::convert( $amount, 'wc-dynamic-pricing/rule-amount' );
		}

		return $amount;
	}

}
