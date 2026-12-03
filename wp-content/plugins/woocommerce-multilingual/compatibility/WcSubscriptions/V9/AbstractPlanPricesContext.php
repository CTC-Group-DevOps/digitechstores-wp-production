<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use woocommerce_wpml;

abstract class AbstractPlanPricesContext implements PlanPricesContext {

	protected $woocommerce_wpml;

	public function __construct( woocommerce_wpml $woocommerce_wpml ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
	}

	public function usesStorewide() {
		return false;
	}

	public function currencies() {
		$currencies = [];

		foreach ( $this->secondaryCurrencies() as $code ) {
			$currencies[ $code ] = [
				'name'   => get_woocommerce_currencies()[ $code ] ?? $code,
				'symbol' => html_entity_decode( get_woocommerce_currency_symbol( $code ) ),
			];
		}

		return $currencies;
	}

	protected function plansFromSchemes( $schemes ) {
		$plans = [];

		foreach ( $schemes as $scheme ) {
			$plans[] = [
				'id'       => $scheme->get_key(),
				'interval' => (int) $scheme->get_interval(),
				'period'   => $scheme->get_period(),
				'mode'     => $scheme->get_pricing_mode(),
			];
		}

		return $plans;
	}

	protected function secondaryCurrencies() {
		return array_keys( $this->woocommerce_wpml->multi_currency->get_currencies( false ) );
	}
}
