<?php

namespace WCML\PaymentGateways;

class BacsChosenAccount {

	const ALL    = 'all';
	const ALL_IN = 'all_in';

	const DEFAULT_POSITION = '0';

	public static function namesOneAccount( $value ) {
		return ! in_array( (string) $value, [ self::ALL, self::ALL_IN ], true );
	}

	public static function find( $value, array $accounts ) {
		$value = (string) $value;

		if ( self::isKey( $value ) ) {
			foreach ( $accounts as $index => $account ) {
				if ( BacsAccountCurrencies::getKey( $account ) === $value ) {
					return $index;
				}
			}

			return null;
		}

		return array_key_exists( $value, $accounts ) ? $value : null;
	}

	public static function toPanelValue( $value, array $accounts ) {
		$value = null === $value ? self::DEFAULT_POSITION : (string) $value;

		if ( ! self::namesOneAccount( $value ) ) {
			return $value;
		}

		$index = self::find( $value, $accounts );

		return null === $index ? self::ALL : BacsAccountCurrencies::getKey( $accounts[ $index ] );
	}

	public static function rekeyBeforeAccountsUpdate( $value, $old_value ) {
		$option   = \WCML_Payment_Gateway::OPTION_KEY . 'bacs';
		$settings = get_option( $option, [] );
		$old      = is_array( $old_value ) ? array_values( $old_value ) : [];

		if ( ! is_array( $settings ) || ! $old ) {
			return $value;
		}

		$changed = false;
		foreach ( $settings as $currency => $setting ) {
			if ( ! is_array( $setting ) ) {
				continue;
			}

			$stored = array_key_exists( 'value', $setting ) ? (string) $setting['value'] : self::DEFAULT_POSITION;
			if ( self::namesOneAccount( $stored ) && ! self::isKey( $stored ) && isset( $old[ (int) $stored ] ) && ctype_digit( $stored ) ) {
				$settings[ $currency ]['value'] = BacsAccountCurrencies::getKey( $old[ (int) $stored ] );
				$changed                        = true;
			}
		}

		if ( $changed ) {
			update_option( $option, $settings );
		}

		return $value;
	}

	private static function isKey( $value ) {
		return 0 === strpos( $value, BacsAccountCurrencies::KEY_PREFIX );
	}
}
