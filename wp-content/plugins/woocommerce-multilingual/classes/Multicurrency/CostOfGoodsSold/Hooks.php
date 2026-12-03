<?php

namespace WCML\Multicurrency\CostOfGoodsSold;

class Hooks implements \IWPML_Action {

	private $multiCurrency;

	public function __construct( \WCML_Multi_Currency $multiCurrency ) {
		$this->multiCurrency = $multiCurrency;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_calculated_order_item_cogs_value', [ $this, 'convertItemValue' ], 10, 2 );
	}

	public function convertItemValue( $value, $item ) {
		if ( ! is_numeric( $value ) || ! is_object( $item ) || ! is_callable( [ $item, 'get_order' ] ) ) {
			return $value;
		}

		$order = $item->get_order();
		if ( ! $order instanceof \WC_Abstract_Order ) {
			return $value;
		}

		$currency = $order->get_currency();
		if ( ! $currency || wcml_get_woocommerce_currency_option() === $currency ) {
			return $value;
		}

		$rates = $this->multiCurrency->get_exchange_rates();
		if ( empty( $rates[ $currency ] ) ) {
			return $value;
		}

		return (float) $value * (float) $rates[ $currency ];
	}
}
