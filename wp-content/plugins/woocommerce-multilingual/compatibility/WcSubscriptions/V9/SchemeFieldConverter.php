<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use WC_Product;
use WCML\Compatibility\WcSubscriptions\Shared\PriceResolver;
use woocommerce_wpml;

class SchemeFieldConverter {

	public const SIGN_UP_FEE_FIELD = 'sign_up_fee';

	private $woocommerce_wpml;

	private $priceResolver;

	public function __construct( woocommerce_wpml $woocommerce_wpml, PriceResolver $priceResolver ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->priceResolver    = $priceResolver;
	}

	public function isSecondaryCurrency() {
		return wcml_get_woocommerce_currency_option() !== $this->clientCurrency();
	}

	public function clientCurrency() {
		return $this->woocommerce_wpml->multi_currency->get_client_currency();
	}

	public function originalProductId( $productId ) {
		return $productId
			? $this->woocommerce_wpml->products->get_original_product_id( $productId )
			: null;
	}

	public function manualMetaKey( $planId, $field, $currency ) {
		return sprintf( '_wcsatt_%s_%s_%s', $planId, $field, $currency );
	}

	public function resolveSchemeField( $value, $scheme, $planId, $field, $currency, $originalId ) {
		$followsProductPrice = self::SIGN_UP_FEE_FIELD !== $field && $this->inheritsProductPrice( $scheme );

		if ( '' !== $planId && $this->isStorewide( $scheme ) ) {
			if ( $followsProductPrice && $this->hasManualProductPrice( $originalId, $currency ) ) {
				return $value;
			}

			return $this->priceResolver->resolveStorewide( $value, $planId, $field, $currency, $followsProductPrice );
		}

		$manualRegular = $followsProductPrice ? $this->manualFixedDiscountPlanPrice( $scheme, $planId, $currency, $originalId ) : '';

		if ( '' !== $manualRegular ) {
			return 'regular_price' === $field
				? $manualRegular
				: $this->priceResolver->manualPlanValue( $originalId, $this->manualMetaKey( $planId, $field, $currency ), $planId );
		}

		if ( $followsProductPrice ) {
			return $value;
		}

		$readsManualPlanValue = self::SIGN_UP_FEE_FIELD === $field || $this->overridesProductPrice( $scheme );

		if ( '' !== $planId && $readsManualPlanValue ) {
			return $this->priceResolver->resolve( $value, $originalId, $this->manualMetaKey( $planId, $field, $currency ), $planId );
		}

		return $this->priceResolver->resolve( $value );
	}


	public function manualFixedDiscountPlanPrice( $scheme, $planId, $currency, $originalId ) {
		if ( '' === $planId || ! $originalId || $this->isStorewide( $scheme ) || ! $this->isFixedDiscount( $scheme ) ) {
			return '';
		}

		return $this->priceResolver->manualPlanValue( $originalId, $this->manualMetaKey( $planId, 'regular_price', $currency ), $planId );
	}

	private function isStorewide( $scheme ) {
		return is_object( $scheme ) && method_exists( $scheme, 'get_context' ) && 'global' === $scheme->get_context();
	}

	private function inheritsProductPrice( $scheme ) {
		return is_object( $scheme ) && method_exists( $scheme, 'get_pricing_mode' ) && 'override' !== $scheme->get_pricing_mode();
	}

	private function isFixedDiscount( $scheme ) {
		return is_object( $scheme ) && method_exists( $scheme, 'get_pricing_mode' ) && 'fixed_discount' === $scheme->get_pricing_mode();
	}

	private function hasManualProductPrice( $originalId, $currency ) {
		return $originalId && false !== $this->woocommerce_wpml->multi_currency->custom_prices->get_product_custom_prices( $originalId, $currency );
	}

	private function overridesProductPrice( $scheme ) {
		return is_object( $scheme ) && method_exists( $scheme, 'get_pricing_mode' ) && 'override' === $scheme->get_pricing_mode();
	}

	public function resolveSignUpFee( $scheme, WC_Product $product ) {
		$fee = is_object( $scheme ) && method_exists( $scheme, 'get_signup_fee' ) ? (float) $scheme->get_signup_fee() : 0.0;

		if ( $fee <= 0 ) {
			return null;
		}

		$planId     = method_exists( $scheme, 'get_key' ) ? $scheme->get_key() : '';
		$originalId = $this->originalProductId( $product->get_id() );

		return (float) $this->resolveSchemeField( $fee, $scheme, $planId, self::SIGN_UP_FEE_FIELD, $this->clientCurrency(), $originalId );
	}

	public function resolveDisplaySignUpFee( $scheme, WC_Product $product ) {
		$converted = $this->resolveSignUpFee( $scheme, $product );

		return null === $converted ? null : $this->displaySignUpFee( $converted, $product );
	}

	private function displaySignUpFee( $signUpFee, WC_Product $product ) {
		$args = [
			'qty'   => 1,
			'price' => $signUpFee,
		];

		return 'incl' === get_option( 'woocommerce_tax_display_shop' )
			? wc_get_price_including_tax( $product, $args )
			: wc_get_price_excluding_tax( $product, $args );
	}
}
