<?php

namespace WCML\Compatibility\WcPip;

class MulticurrencyHooks implements \IWPML_Action {

	private $helper;

	public function __construct( Helper $helper ) {
		$this->helper = $helper;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_currency_symbol', [ $this, 'filter_pip_currency_symbol' ] );
		add_filter( 'wcml_filter_currency_position', [ $this, 'filter_pip_currency_position' ] );
	}

	public function filter_pip_currency_symbol( $currencySymbol ) {
		remove_filter( 'woocommerce_currency_symbol', [ $this, 'filter_pip_currency_symbol' ] );

		$currency = $this->getPipOrderCurrency();

		if ( $currency ) {
			$currencySymbol = get_woocommerce_currency_symbol( $currency );
		}

		add_filter( 'woocommerce_currency_symbol', [ $this, 'filter_pip_currency_symbol' ] );

		return $currencySymbol;
	}

	public function filter_pip_currency_position( $currency ) {
		remove_filter( 'wcml_filter_currency_position', [ $this, 'filter_pip_currency_position' ] );

		$currency = $this->getPipOrderCurrency( $currency );

		add_filter( 'wcml_filter_currency_position', [ $this, 'filter_pip_currency_position' ] );

		return $currency;
	}

	private function getPipOrderCurrency( $currency = false ) {
		$pip_order_id = $this->helper->getPipOrderId();

		if ( $pip_order_id && WC()->order_factory instanceof \WC_Order_Factory ) {

			$the_order = WC()->order_factory->get_order( $pip_order_id );

			if ( $the_order ) {
				$currency = $the_order->get_currency();

				if ( ! $currency && isset( $_COOKIE['_wcml_order_currency'] ) ) {
					$currency = $_COOKIE['_wcml_order_currency'];
				}
			}
		}

		return $currency;
	}
}
