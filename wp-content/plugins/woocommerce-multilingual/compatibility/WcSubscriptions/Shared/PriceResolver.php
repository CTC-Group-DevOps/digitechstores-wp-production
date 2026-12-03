<?php

namespace WCML\Compatibility\WcSubscriptions\Shared;

class PriceResolver {

	public const STOREWIDE_OPTION = '_wcml_wcsatt_storewide_prices';

	public function resolve( $value, $originalProductId = null, $manualMetaKey = null, $planId = null ) {
		if ( '' === $value || null === $value ) {
			return $value;
		}

		if ( $originalProductId && $manualMetaKey && $this->productPlanManualOn( $originalProductId, $planId ) ) {
			$manual = get_post_meta( $originalProductId, $manualMetaKey, true );

			if ( '' !== $manual && null !== $manual && false !== $manual ) {
				return $manual;
			}
		}

		return apply_filters( 'wcml_raw_price_amount', $value );
	}

	public function resolveInherited( $value, $originalProductId ) {
		if ( '' === $value || null === $value ) {
			return $value;
		}

		if ( $originalProductId && $this->productPlanManualOn( $originalProductId, null ) ) {
			return $value;
		}

		return apply_filters( 'wcml_raw_price_amount', $value );
	}

	public function resolveStorewide( $value, $planId, $field, $currency, $inClientCurrency = false ) {
		if ( '' === $value || null === $value ) {
			return $value;
		}

		$store = get_option( self::STOREWIDE_OPTION, [] );

		if ( $this->storewidePlanManualOn( $store, $planId ) ) {
			$manual = $store[ $planId ][ $field ][ $currency ] ?? '';

			if ( '' !== $manual ) {
				return $manual;
			}
		}

		return $inClientCurrency ? $value : apply_filters( 'wcml_raw_price_amount', $value );
	}

	public static function planStatusMetaKey( $planId ) {
		return sprintf( '_wcsatt_%s_custom_prices_status', $planId );
	}

	public static function planPriceMetaKey( $planId, $field, $currency ) {
		return sprintf( '_wcsatt_%s_%s_%s', $planId, $field, $currency );
	}

	public function manualPlanValue( $productId, $manualMetaKey, $planId ) {
		if ( ! $this->productPlanManualOn( $productId, $planId ) ) {
			return '';
		}

		$manual = get_post_meta( $productId, $manualMetaKey, true );

		return is_numeric( $manual ) ? (string) $manual : '';
	}

	private function productPlanManualOn( $productId, $planId ) {
		if ( null === $planId || '' === $planId ) {
			return (bool) get_post_meta( $productId, '_wcml_custom_prices_status', true );
		}

		$key = self::planStatusMetaKey( $planId );

		if ( metadata_exists( 'post', $productId, $key ) ) {
			return (bool) get_post_meta( $productId, $key, true );
		}

		return true;
	}

	private function storewidePlanManualOn( array $store, $planId ) {
		if ( ! isset( $store[ $planId ] ) ) {
			return false;
		}

		if ( array_key_exists( 'custom_prices_status', $store[ $planId ] ) ) {
			return (bool) $store[ $planId ]['custom_prices_status'];
		}

		return true;
	}
}
