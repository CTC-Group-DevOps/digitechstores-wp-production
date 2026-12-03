<?php

namespace WCML\Compatibility\WcPayPalPayments;

class MultilingualHooks implements \IWPML_Action {

	const DEFAULT_LOCALES = [
		'ar' => 'ar_SA',
		'en' => 'en_US',
		'es' => 'es_MX',
		'fr' => 'fr_FR',
		'pt' => 'pt_PT',
	];

	const APPLE_PAY_LOCALES = [
		'ar' => 'ar_AB',
		'ca' => 'ca_ES',
		'de' => 'de_DE',
		'hi' => 'hi_IN',
		'hr' => 'hr_HR',
		'ms' => 'ms_MY',
		'no' => 'nb_NO',
		'ro' => 'ro_RO',
		'tr' => 'tr_TR',
		'uk' => 'uk_UA',
		'vi' => 'vi_VN',
	];

	const GOOGLE_PAY_LANGUAGES = [ 'ar', 'bg', 'ca', 'zh', 'hr', 'cs', 'da', 'nl', 'en', 'et', 'fi', 'fr', 'de', 'el', 'id', 'it', 'ja', 'ko', 'ms', 'no', 'pl', 'pt', 'ru', 'sr', 'sk', 'sl', 'es', 'sv', 'th', 'tr', 'uk' ];

	private $paypal_locales;

	public function add_hooks() {
		if ( ! is_admin() ) {
			add_filter( 'woocommerce_paypal_payments_smart_buttons_locale', [ $this, 'set_current_language_locale' ] );
			add_filter( 'woocommerce_paypal_payments_applepay_button_language', [ $this, 'set_apple_pay_locale' ] );
			add_filter( 'woocommerce_paypal_payments_googlepay_button_language', [ $this, 'set_google_pay_locale' ] );
		}
	}

	public function set_current_language_locale( $locale ) {
		$subtags        = explode( '_', get_locale() );
		$language       = 'nb' === $subtags[0] ? 'no' : $subtags[0];
		$paypal_locales = $this->get_paypal_locales();

		if ( isset( $subtags[1] ) && in_array( $language . '_' . $subtags[1], $paypal_locales, true ) ) {
			return $language . '_' . $subtags[1];
		}

		if ( 0 === strpos( (string) $locale, $language . '_' ) ) {
			return $locale;
		}

		if ( isset( self::DEFAULT_LOCALES[ $language ] ) && in_array( self::DEFAULT_LOCALES[ $language ], $paypal_locales, true ) ) {
			return self::DEFAULT_LOCALES[ $language ];
		}

		foreach ( $paypal_locales as $paypal_locale ) {
			if ( 0 === strpos( $paypal_locale, $language . '_' ) ) {
				return $paypal_locale;
			}
		}

		return $locale;
	}

	public function set_apple_pay_locale( $locale ) {
		if ( '' === $this->set_current_language_locale( '' ) ) {
			return self::APPLE_PAY_LOCALES[ explode( '_', get_locale() )[0] ] ?? $locale;
		}

		$paypal_locale = $this->set_current_language_locale( $locale );
		$language      = explode( '_', $paypal_locale )[0];

		return isset( self::APPLE_PAY_LOCALES[ $language ] ) ? self::APPLE_PAY_LOCALES[ $language ] : $paypal_locale;
	}

	public function set_google_pay_locale( $locale ) {
		$paypal_locale = $this->set_current_language_locale( $locale );
		$language      = explode( '_', $paypal_locale )[0];
		$wp_language   = explode( '_', get_locale() )[0];

		if ( $language !== $wp_language && in_array( $wp_language, self::GOOGLE_PAY_LANGUAGES, true ) ) {
			return get_locale();
		}

		return in_array( $language, self::GOOGLE_PAY_LANGUAGES, true ) ? $paypal_locale : $locale;
	}

	private function get_paypal_locales() {
		if ( null === $this->paypal_locales ) {
			try {
				$locales = \WooCommerce\PayPalCommerce\PPCP::container()->get( 'wcgateway.wp-paypal-locales-map' );
			} catch ( \Throwable $e ) {
				return [];
			}

			$this->paypal_locales = array_values( array_filter( array_map( 'strval', array_keys( (array) $locales ) ) ) );
		}

		return $this->paypal_locales;
	}
}
