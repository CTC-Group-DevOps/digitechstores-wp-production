<?php

class WCML_Tracking_Link {

	const WPML_HOME                 = 'https://wpml.org/';
	const WPML_ST_FAQ               = 'https://wpml.org/faq/how-to-add-string-translation-to-your-site/';
	const WPML_PURCHASE             = 'https://app.wpml.org/purchase';
	const WPML_SUPPORT              = 'https://wpml.org/forums/forum/english-support/';
	const WPML_AUTO_TRANSLATION_DOC = 'https://wpml.org/documentation/automatic-translation/';

	const WCML_MAIN_DOC                  = 'https://wpml.org/documentation/wpml-core-and-add-on-plugins/woocommerce-multilingual/';
	const WCML_MULTI_CURRENCY_DOC        = 'https://wpml.org/documentation/translating-your-contents/multi-currency-and-payment-gateways-for-woocommerce/';
	const WCML_CLEAR_CART_DOC            = 'https://wpml.org/documentation/translating-your-contents/multi-currency-and-payment-gateways-for-woocommerce/';
	const WCML_TRANSLATE_EMAILS_DOC      = 'https://wpml.org/documentation/wpml-core-and-add-on-plugins/woocommerce-multilingual/';
	const WCML_TRANSLATE_EMAILS_CAMPAIGN = 'woocommerce-emails';
	const WCML_CUSTOM_CS_TEMPLATES_DOC   = 'https://wpml.org/documentation/support/custom-currency-switcher-templates/';

	const WCML_BOOKINGS_DOC                 = 'https://wpml.org/documentation/woocommerce-extensions-compatibility/translating-woocommerce-bookings-woocommerce-multilingual/';
	const WCML_BOOKINGS_CAMPAIGN            = 'woocommerce-bookings';
	const WCML_PRODUCT_ADDONS_DOC           = 'https://wpml.org/documentation/woocommerce-extensions-compatibility/translating-woocommerce-product-add-ons-woocommerce-multilingual/';
	const WCML_PRODUCT_ADDONS_CAMPAIGN      = 'woocommerce-product-addons';
	const WCML_TAB_MANAGER_DOC              = 'https://wpml.org/documentation/woocommerce-extensions-compatibility/translating-woocommerce-tab-manager-woocommerce-multilingual/';
	const WCML_TAB_MANAGER_CAMPAIGN         = 'woocommerce-tab-manager';
	const WCML_TABLE_RATE_SHIPPING_DOC      = 'https://wpml.org/documentation/woocommerce-extensions-compatibility/translating-woocommerce-table-rate-shipping-woocommerce-multilingual/';
	const WCML_TABLE_RATE_SHIPPING_CAMPAIGN = 'woocommerce-table-rate-shipping';
	const WCML_SUBSCRIPTIONS_DOC            = 'https://wpml.org/documentation/woocommerce-extensions-compatibility/translating-woocommerce-subscriptions-woocommerce-multilingual/';
	const WCML_SUBSCRIPTIONS_CAMPAIGN       = 'woocommerce-product-subscriptions';
	const WCML_CUSTOM_PRODUCT_TABS_DOC      = 'https://wpml.org/plugin/custom-product-tabs-for-woocommerce/';

	const UTM_TERM_WIZARD = 'wcml-setup-wizard';

	public static function generate( $link, $id = false, $params = [] ) {
		$params = array_merge( [
			'utm_source'   => 'plugin',
			'utm_medium'   => 'gui',
			'utm_campaign' => 'wcml',
		], $params );

		$link = add_query_arg( $params, $link );

		if ( $id ) {
			$link .= $id;
		}

		return $link;
	}

	private static function getStandaloneParams( $isStandalone ) {
		return $isStandalone ? [ 'utm_campaign' => 'wcml-standalone' ] : [];
	}

	public static function getWpmlHome( $isStandalone = false ) {
		return self::generate( self::WPML_HOME, false, self::getStandaloneParams( $isStandalone ) );
	}

	public static function getWpmlStFaq( $isStandalone = false ) {
		return self::generate( self::WPML_ST_FAQ, false, self::getStandaloneParams( $isStandalone ) );
	}

	public static function getWpmlPurchase( $isStandalone = false ) {
		return self::toConfiguredEstate( self::generate( self::WPML_PURCHASE, false, self::getStandaloneParams( $isStandalone ) ) );
	}

	private static function toConfiguredEstate( $link ) {
		$helper = '\WPML\Core\SharedKernel\Component\WpmlOrgClient\Domain\WpmlOrgOrigin';
		if ( class_exists( $helper ) ) {
			return $helper::map( $link );
		}

		$production = 'https://app.wpml.org';
		if ( 0 !== strpos( $link, $production ) ) {
			return $link;
		}

		return self::appOrigin( $production ) . substr( $link, strlen( $production ) );
	}

	private static function appOrigin( $production ) {
		if ( ! defined( 'WPML_ORG_ORIGIN' ) || ! is_string( constant( 'WPML_ORG_ORIGIN' ) ) ) {
			return $production;
		}

		$origin = rtrim( trim( (string) constant( 'WPML_ORG_ORIGIN' ) ), '/' );
		if ( '' === $origin ) {
			return $production;
		}

		if ( ! preg_match( '#^https?://#i', $origin ) ) {
			$origin = 'https://' . $origin;
		}

		if ( ! preg_match( '#^(https?://)(.+)$#i', $origin, $matches ) ) {
			return $production;
		}

		if ( 'wpml.org' === strtolower( $matches[2] ) ) {
			return $production;
		}

		if ( 0 === strpos( strtolower( $matches[2] ), 'app.' ) ) {
			return $origin;
		}

		return $matches[1] . 'app.' . $matches[2];
	}

	public static function getWpmlSupport() {
		return self::generate( self::WPML_SUPPORT );
	}

	public static function getWpmlAutoTranslationDoc() {
		return self::generate( self::WPML_AUTO_TRANSLATION_DOC );
	}

	public static function getWcmlMainDoc( $id = false, $params = [] ) {
		return self::generate( self::WCML_MAIN_DOC, $id, $params );
	}

	public static function getWcmlMultiCurrencyDoc( $id = false, $params = [] ) {
		return self::generate( self::WCML_MULTI_CURRENCY_DOC, $id, $params );
	}

	public static function getWcmlCustomCurrencySwitcherDoc( $id = false ) {
		return self::generate( self::WCML_CUSTOM_CS_TEMPLATES_DOC, $id );
	}

	public static function getWcmlClearCartDoc() {
		return self::generate( self::WCML_CLEAR_CART_DOC );
	}

	public static function getWcmlTranslateEmailsDoc() {
		return self::generate( self::WCML_TRANSLATE_EMAILS_DOC, false, [
			'utm_campaign' => self::WCML_TRANSLATE_EMAILS_CAMPAIGN,
		] ) . '#multilingual-woocommerce-emails-customers-receive-notifications-in-their-language';
	}

	public static function getWcmlBookingsDoc() {
		return self::generate( self::WCML_BOOKINGS_DOC, false, [
			'utm_campaign' => self::WCML_BOOKINGS_CAMPAIGN,
		] );
	}

	public static function getWcmlProductAddonsDoc() {
		return self::generate( self::WCML_PRODUCT_ADDONS_DOC, false, [
			'utm_campaign' => self::WCML_PRODUCT_ADDONS_CAMPAIGN,
		] );
	}

	public static function getWcmlTabManagerDoc() {
		return self::generate( self::WCML_TAB_MANAGER_DOC, false, [
			'utm_campaign' => self::WCML_TAB_MANAGER_CAMPAIGN,
		] );
	}

	public static function getWcmlTableRateShippingDoc() {
		return self::generate( self::WCML_TABLE_RATE_SHIPPING_DOC, false, [
			'utm_campaign' => self::WCML_TABLE_RATE_SHIPPING_CAMPAIGN,
		] );
	}

	public static function getWcmlSubscriptionsDoc() {
		return self::generate( self::WCML_SUBSCRIPTIONS_DOC, false, [
			'utm_campaign' => self::WCML_SUBSCRIPTIONS_CAMPAIGN,
		] );
	}

	public static function getWcmlCustomProductTabs() {
		return self::generate( self::WCML_CUSTOM_PRODUCT_TABS_DOC );
	}

}
