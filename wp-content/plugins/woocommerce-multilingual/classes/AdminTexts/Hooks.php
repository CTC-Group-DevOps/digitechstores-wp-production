<?php

namespace WCML\AdminTexts;

use WPML\FP\Lst;
use WPML\LIB\WP\Hooks as WPHooks;

use function WPML\FP\spreadArgs;

class Hooks implements \IWPML_Frontend_Action, \IWPML_Backend_Action {

	const ORDER_ITEMS_UNTRANSLATED_OPTIONS = [
		'woocommerce_price_decimal_sep',
		'woocommerce_price_thousand_sep',
	];

	const ORDER_ITEMS_AJAX_ACTIONS = [
		'woocommerce_add_order_item',
		'woocommerce_add_order_fee',
		'woocommerce_add_order_shipping',
		'woocommerce_add_order_tax',
		'woocommerce_add_coupon_discount',
		'woocommerce_remove_order_coupon',
		'woocommerce_remove_order_item',
		'woocommerce_remove_order_tax',
		'woocommerce_calc_line_taxes',
		'woocommerce_save_order_items',
		'woocommerce_load_order_items',
		'woocommerce_refund_line_items',
	];

	public function add_hooks() {
		WPHooks::onFilter( 'wpml_st_blacklisted_options' )
			->then( spreadArgs( Lst::concat( [
				'woocommerce_permalinks',
				'woocommerce_calc_taxes',
				'woocommerce_prices_include_tax',
				'woocommerce_tax_based_on',
				'woocommerce_calc_discounts_sequentially',
			] ) ) );

		WPHooks::onFilter( 'wpml_skip_admin_options_filters', 10, 2 )
			->then( spreadArgs( [ $this, 'skipPriceSeparatorsOnOrderItems' ] ) );
	}

	public function skipPriceSeparatorsOnOrderItems( $shouldSkip, $optionKey ) {
		if (
			in_array( $optionKey, self::ORDER_ITEMS_UNTRANSLATED_OPTIONS, true )
			&& in_array( filter_input( INPUT_POST, 'action' ), self::ORDER_ITEMS_AJAX_ACTIONS, true )
		) {
			return true;
		}

		return $shouldSkip;
	}

}
