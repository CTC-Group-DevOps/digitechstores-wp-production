<?php

namespace WCML\MultiCurrency;

use function WCML\functions\getClientCurrency;
use function WPML\Container\make;

class ConfiguredAmount {

	public static function convert( $amount, $context, $fromCurrency = null ) {
		if ( ! is_numeric( $amount ) ) {
			return $amount;
		}

		if ( $fromCurrency && getClientCurrency() === $fromCurrency ) {
			$converted = $amount;
		} else {
			$converted = apply_filters( 'wcml_raw_price_amount', self::toStoreCurrency( $amount, $fromCurrency ) );
		}

		return apply_filters( 'wcml_configured_amount', $converted, $amount, $context, $fromCurrency );
	}

	private static function toStoreCurrency( $amount, $fromCurrency ) {
		if ( ! $fromCurrency || wcml_get_woocommerce_currency_option() === $fromCurrency ) {
			return $amount;
		}

		$multiCurrency = make( \WCML_Multi_Currency::class );

		if ( ! isset( $multiCurrency->get_exchange_rates()[ $fromCurrency ] ) ) {
			return $amount;
		}

		return $multiCurrency->prices->unconvert_price_amount( $amount, $fromCurrency );
	}
}
