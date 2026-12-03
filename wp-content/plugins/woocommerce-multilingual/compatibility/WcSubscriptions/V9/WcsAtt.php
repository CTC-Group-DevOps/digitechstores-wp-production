<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use WC_Product;
use WCS_ATT_Product;
use WCS_ATT_Product_Schemes;
use WCS_ATT_Scheme;

class WcsAtt {

	public function isAvailable() {
		return class_exists( 'WCS_ATT' )
			&& defined( 'WCS_ATT_Scheme::MODE_OVERRIDE' )
			&& defined( 'WCS_ATT_Scheme::MODE_INHERIT' )
			&& method_exists( 'WCS_ATT_Product', 'get_subscription_scheme_mode' );
	}

	public function displaySignUpFeeIsFilterable() {
		try {
			$method = new \ReflectionMethod( 'WCS_ATT_Display_Product', 'get_display_signup_fee' );
		} catch ( \ReflectionException $e ) {
			return false;
		}

		return $method->getNumberOfParameters() >= 3;
	}

	public function productHasSchemes( $product ) {
		return WCS_ATT_Product_Schemes::has_subscription_schemes( $product );
	}

	public function getSchemes( $product ) {
		return WCS_ATT_Product_Schemes::get_subscription_schemes( $product );
	}

	public function getSetSchemeKey( $product ) {
		return WCS_ATT_Product_Schemes::get_subscription_scheme( $product );
	}

	public function usesStorewidePlans( $product ) {
		return WCS_ATT_Scheme::MODE_INHERIT === WCS_ATT_Product::get_subscription_scheme_mode( $product );
	}

	public function hasOwnPlans( $product ) {
		return WCS_ATT_Scheme::MODE_OVERRIDE === WCS_ATT_Product::get_subscription_scheme_mode( $product )
			&& ! empty( $this->getSchemes( $product ) );
	}

	public function omitsInlineSignUpFee() {
		return \WC_Subscriptions_Product::should_omit_inline_trial_and_fee();
	}

	public function getDisplayScheme( $product, $schemeKey ) {
		if ( false === $schemeKey ) {
			return null;
		}

		if ( WCS_ATT_Product::is_subscription( $product ) ) {
			$scheme = WCS_ATT_Product_Schemes::get_subscription_scheme( $product, 'object' );

			return $scheme ? $scheme : null;
		}

		if ( null !== $schemeKey && '' !== $schemeKey ) {
			$scheme = WCS_ATT_Product_Schemes::get_subscription_scheme( $product, 'object', $schemeKey );

			return $scheme ? $scheme : null;
		}

		$scheme = WCS_ATT_Product_Schemes::get_base_subscription_scheme( $product );

		return $scheme ? $scheme : null;
	}

	public function getForcedSingleScheme( $product ) {
		if ( $product->is_type( 'variable' ) || ! WCS_ATT_Product_Schemes::has_subscription_schemes( $product ) ) {
			return null;
		}

		$schemes = WCS_ATT_Product_Schemes::get_subscription_schemes( $product );

		if ( count( $schemes ) !== 1 || ! WCS_ATT_Product_Schemes::has_forced_subscription_scheme( $product ) ) {
			return null;
		}

		return reset( $schemes );
	}

	public function getStorewideSchemes() {
		$schemes = [];

		foreach ( (array) get_option( 'wcsatt_subscribe_to_cart_schemes', [] ) as $data ) {
			if ( ! is_array( $data ) ) {
				continue;
			}

			$scheme                        = new WCS_ATT_Scheme( [
				'data'    => $data,
				'context' => 'cart',
			] );
			$schemes[ $scheme->get_key() ] = $scheme;
		}

		return $schemes;
	}
}
