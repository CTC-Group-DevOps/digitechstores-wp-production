<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use WC_Product;
use WCML\Compatibility\WcSubscriptions\Shared\PriceResolver;

class MulticurrencyHooks implements \IWPML_Action {

	private const OVERRIDE_FIELDS = [ 'regular_price', 'sale_price' ];

	private const PRICE_GETTERS = [
		'woocommerce_product_get_price',
		'woocommerce_product_get_regular_price',
		'woocommerce_product_get_sale_price',
		'woocommerce_product_variation_get_price',
		'woocommerce_product_variation_get_regular_price',
		'woocommerce_product_variation_get_sale_price',
	];

	private $priceResolver;

	private $wcsAtt;

	private $converter;

	private $currentProductId;

	public function __construct( PriceResolver $priceResolver, WcsAtt $wcsAtt, SchemeFieldConverter $converter ) {
		$this->priceResolver = $priceResolver;
		$this->wcsAtt        = $wcsAtt;
		$this->converter     = $converter;
	}

	public function add_hooks() {
		add_filter( 'wcsatt_price_html_args', [ $this, 'convertPriceHtmlArgs' ], 10, 3 );
		add_filter( 'wcsatt_subscription_scheme_prices', [ $this, 'convertSchemePrices' ], 10, 2 );
		add_filter( 'wcsatt_single_product_subscription_option_data', [ $this, 'convertOptionSignUpFee' ], 10, 3 );
		add_filter( 'woocommerce_subscriptions_product_sign_up_fee', [ $this, 'convertSignUpFee' ], 10, 3 );
		add_filter( 'wcsatt_product_subscription_schemes', [ $this, 'convertFixedDiscounts' ], 10, 2 );
		add_filter( 'wcsatt_single_product_subscription_dropdown_option_price_html_args', [ $this, 'hideFixedDiscountOfManualPlanPrice' ], 10, 3 );

		foreach ( self::PRICE_GETTERS as $getter ) {
			add_filter( $getter, [ $this, 'stashPricedProduct' ], -1, 2 );
		}
	}

	public function convertFixedDiscounts( $schemes, $product ) {
		if ( ! is_array( $schemes ) || ! $this->converter->isSecondaryCurrency() ) {
			return $schemes;
		}

		foreach ( $schemes as $scheme ) {
			if (
				is_object( $scheme )
				&& method_exists( $scheme, 'set_discount' )
				&& 'fixed_discount' === $scheme->get_pricing_mode()
				&& $scheme->get_discount() > 0
			) {
				$scheme->set_discount( $this->priceResolver->resolve( $scheme->get_discount() ) );
			}
		}

		return $schemes;
	}

	public function hideFixedDiscountOfManualPlanPrice( $args, $scheme, $product ) {
		if (
			! is_array( $args )
			|| ! $product instanceof WC_Product
			|| ! is_object( $scheme )
			|| ! method_exists( $scheme, 'get_key' )
			|| ! $this->converter->isSecondaryCurrency()
		) {
			return $args;
		}

		$manualRegular = $this->converter->manualFixedDiscountPlanPrice(
			$scheme,
			(string) $scheme->get_key(),
			$this->converter->clientCurrency(),
			$this->converter->originalProductId( $product->get_id() )
		);

		if ( '' !== $manualRegular ) {
			$args['allow_discount'] = false;
		}

		return $args;
	}

	public function stashPricedProduct( $price, $product ) {
		if ( $product instanceof WC_Product ) {
			$this->currentProductId = $product->get_id();
		}

		return $price;
	}

	public function convertPriceHtmlArgs( $args, $product, $schemeKey = null ) {
		$this->currentProductId = $product instanceof WC_Product ? $product->get_id() : null;

		if ( ! is_array( $args ) || ! $product instanceof WC_Product || ! $this->converter->isSecondaryCurrency() ) {
			return $args;
		}

		if ( array_key_exists( 'sign_up_fee', $args ) ) {
			if ( ! $args['sign_up_fee'] ) {
				return $args;
			}
		} elseif ( $this->wcsAtt->omitsInlineSignUpFee() ) {
			return $args;
		}

		return $this->convertArgsSignUpFee( $args, $product, $schemeKey );
	}

	private function convertArgsSignUpFee( $args, $product, $schemeKey ) {
		$scheme = $this->wcsAtt->getDisplayScheme( $product, $schemeKey );
		$fee    = is_object( $scheme ) && method_exists( $scheme, 'get_signup_fee' ) ? (float) $scheme->get_signup_fee() : 0.0;

		if ( $fee <= 0 ) {
			return $args;
		}

		$args['sign_up_fee'] = $this->resolveSchemeSignUpFee( $fee, $product, $scheme );

		return $args;
	}

	public function convertSchemePrices( $prices, $scheme ) {
		if ( ! is_array( $prices ) || ! $this->converter->isSecondaryCurrency() ) {
			return $prices;
		}

		$planId     = is_object( $scheme ) && method_exists( $scheme, 'get_key' ) ? $scheme->get_key() : '';
		$originalId = $this->converter->originalProductId( $this->currentProductId );
		$currency   = $this->converter->clientCurrency();

		foreach ( self::OVERRIDE_FIELDS as $field ) {
			if ( isset( $prices[ $field ] ) && '' !== $prices[ $field ] ) {
				$prices[ $field ] = $this->converter->resolveSchemeField( $prices[ $field ], $scheme, $planId, $field, $currency, $originalId );
			}
		}

		if ( isset( $prices['price'] ) ) {
			$regular = $prices['regular_price'] ?? '';
			$sale    = $prices['sale_price'] ?? '';

			if ( '' !== $regular ) {
				$prices['price'] = '' !== $sale && $sale < $regular ? $sale : $regular;
			} elseif ( '' !== $prices['price'] ) {
				$prices['price'] = $this->converter->resolveSchemeField( $prices['price'], $scheme, $planId, 'price', $currency, $originalId );
			}
		}

		return $prices;
	}

	public function convertSignUpFee( $signUpFee, $product, $scheme = null ) {
		if ( '' === $signUpFee || ! $this->converter->isSecondaryCurrency() ) {
			return $signUpFee;
		}

		if ( is_object( $scheme ) ) {
			return $this->convertDisplaySignUpFee( $signUpFee, $product, $scheme );
		}

		if ( ! $this->wcsAtt->productHasSchemes( $product ) ) {
			return $signUpFee;
		}

		$planId  = $this->wcsAtt->getSetSchemeKey( $product );
		$hasPlan = is_string( $planId ) && '' !== $planId;

		$activeScheme = $hasPlan ? ( $this->wcsAtt->getSchemes( $product )[ $planId ] ?? null ) : null;
		if ( $product instanceof WC_Product && is_object( $activeScheme ) && method_exists( $activeScheme, 'get_context' ) && 'global' === $activeScheme->get_context() ) {
			return $this->resolveSchemeSignUpFee( $signUpFee, $product, $activeScheme );
		}

		$originalId = $this->converter->originalProductId( $product->get_id() );
		$metaKey    = $hasPlan ? $this->converter->manualMetaKey( $planId, SchemeFieldConverter::SIGN_UP_FEE_FIELD, $this->converter->clientCurrency() ) : null;

		return $this->priceResolver->resolve( $signUpFee, $originalId, $metaKey, $hasPlan ? $planId : null );
	}

	private function convertDisplaySignUpFee( $signUpFee, $product, $scheme ) {
		if ( ! $product instanceof WC_Product || (float) $signUpFee <= 0 ) {
			return $signUpFee;
		}

		return $this->resolveSchemeSignUpFee( $signUpFee, $product, $scheme );
	}

	private function resolveSchemeSignUpFee( $fee, WC_Product $product, $scheme ) {
		$planId     = method_exists( $scheme, 'get_key' ) ? $scheme->get_key() : '';
		$originalId = $this->converter->originalProductId( $product->get_id() );

		return $this->converter->resolveSchemeField( (float) $fee, $scheme, $planId, SchemeFieldConverter::SIGN_UP_FEE_FIELD, $this->converter->clientCurrency(), $originalId );
	}

	public function convertOptionSignUpFee( $optionData, $scheme, $product ) {
		if ( ! is_array( $optionData ) || ! $product instanceof WC_Product || ! $this->converter->isSecondaryCurrency() ) {
			return $optionData;
		}

		$displayFee = $this->converter->resolveDisplaySignUpFee( $scheme, $product );

		if ( null === $displayFee ) {
			return $optionData;
		}

		$optionData['subscription_scheme']['signup_fee_formatted'] = wp_strip_all_tags( wc_price( $displayFee ) );

		return $optionData;
	}
}
