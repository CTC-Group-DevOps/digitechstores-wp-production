<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use WCML\Compatibility\WcSubscriptions\Shared\PriceResolver;
use woocommerce_wpml;

class StorewidePlanPricesContext extends AbstractPlanPricesContext {

	private $wcsAtt;

	public function __construct( woocommerce_wpml $woocommerce_wpml, WcsAtt $wcsAtt ) {
		parent::__construct( $woocommerce_wpml );

		$this->wcsAtt = $wcsAtt;
	}

	public function id() {
		return 'storewide';
	}

	public function capability() {
		return 'manage_woocommerce';
	}

	public function plans() {
		return $this->plansFromSchemes( $this->wcsAtt->getStorewideSchemes() );
	}

	public function isManual( $planId ) {
		$plan = $this->store()[ $planId ] ?? null;

		if ( null === $plan ) {
			return false;
		}

		if ( array_key_exists( 'custom_prices_status', $plan ) ) {
			return (bool) $plan['custom_prices_status'];
		}

		return true;
	}

	public function value( $planId, $field, $currency ) {
		return (string) ( $this->store()[ $planId ][ $field ][ $currency ] ?? '' );
	}

	public function save( array $plans ) {
		$store = $this->store();

		foreach ( $plans as $planId => $plan ) {
			$entry                         = $store[ $planId ] ?? [];
			$entry['custom_prices_status'] = $plan['status'] ? 1 : 0;

			foreach ( self::FIELDS as $field ) {
				foreach ( $this->secondaryCurrencies() as $currency ) {
					$value = $plan['values'][ $field ][ $currency ] ?? '';

					if ( '' === $value ) {
						unset( $entry[ $field ][ $currency ] );
					} else {
						$entry[ $field ][ $currency ] = $value;
					}
				}

				if ( isset( $entry[ $field ] ) && empty( $entry[ $field ] ) ) {
					unset( $entry[ $field ] );
				}
			}

			$store[ $planId ] = $entry;
		}

		update_option( PriceResolver::STOREWIDE_OPTION, $store );
	}

	private function store() {
		$store = get_option( PriceResolver::STOREWIDE_OPTION, [] );

		return is_array( $store ) ? $store : [];
	}
}
