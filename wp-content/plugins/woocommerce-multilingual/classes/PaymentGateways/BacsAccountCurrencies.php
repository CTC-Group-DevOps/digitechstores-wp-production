<?php

namespace WCML\PaymentGateways;

class BacsAccountCurrencies {

	const OPTION = 'wcml_bacs_accounts_currencies';

	const KEY_PREFIX = 'acct-';

	public static function getKey( $account ) {
		$account   = is_array( $account ) ? $account : (array) $account;
		$normalize = function ( $value ) {
			return strtoupper( (string) preg_replace( '/\s+/', '', is_scalar( $value ) ? (string) $value : '' ) );
		};

		$iban   = $normalize( $account['iban'] ?? '' );
		$number = $normalize( $account['account_number'] ?? '' );

		if ( '' !== $iban ) {
			$identity = 'iban:' . $iban;
		} elseif ( '' !== $number ) {
			$identity = 'number:' . $number . '|' . trim( (string) ( $account['sort_code'] ?? '' ) );
		} else {
			$identity = 'name:' . trim( (string) ( $account['account_name'] ?? '' ) );
		}

		return self::KEY_PREFIX . md5( $identity );
	}

	public static function get( array $accounts ) {
		$stored = get_option( self::OPTION, [] );

		return is_array( $stored ) ? self::resolve( $stored, $accounts ) : [];
	}

	public static function getCurrency( $account, array $currencies ) {
		return $currencies[ self::getKey( $account ) ] ?? '';
	}

	public static function save( array $accounts, array $changes ) {
		$currencies = self::get( $accounts );
		$keys       = array_map( [ self::class, 'getKey' ], array_values( $accounts ) );

		foreach ( $changes as $key => $currency ) {
			if ( ! in_array( (string) $key, $keys, true ) ) {
				continue;
			}
			if ( '' === $currency ) {
				unset( $currencies[ $key ] );
			} elseif ( self::isCurrencyCode( $currency ) ) {
				$currencies[ $key ] = $currency;
			}
		}

		$written = [];
		foreach ( $keys as $key ) {
			if ( isset( $currencies[ $key ] ) ) {
				$written[ $key ] = $currencies[ $key ];
			}
		}

		update_option( self::OPTION, $written );
	}

	public static function rekeyBeforeAccountsUpdate( $value, $old_value ) {
		$stored = get_option( self::OPTION, [] );

		if ( is_array( $stored ) && self::hasPositionKeys( $stored ) ) {
			update_option( self::OPTION, self::resolve( $stored, is_array( $old_value ) ? $old_value : [] ) );
		}

		return $value;
	}

	private static function resolve( array $stored, array $accounts ) {
		$accounts   = array_values( $accounts );
		$currencies = [];

		foreach ( $stored as $key => $currency ) {
			if ( ! self::isPositionKey( $key ) && self::isCurrencyCode( $currency ) ) {
				$currencies[ (string) $key ] = $currency;
			}
		}

		foreach ( $stored as $key => $currency ) {
			if ( self::isPositionKey( $key ) && self::isCurrencyCode( $currency ) && isset( $accounts[ (int) $key ] ) ) {
				$account_key = self::getKey( $accounts[ (int) $key ] );
				if ( ! isset( $currencies[ $account_key ] ) ) {
					$currencies[ $account_key ] = $currency;
				}
			}
		}

		return $currencies;
	}

	private static function hasPositionKeys( array $stored ) {
		foreach ( array_keys( $stored ) as $key ) {
			if ( self::isPositionKey( $key ) ) {
				return true;
			}
		}

		return false;
	}

	private static function isPositionKey( $key ) {
		return is_int( $key ) || ctype_digit( (string) $key );
	}

	private static function isCurrencyCode( $currency ) {
		return is_string( $currency ) && 1 === preg_match( '/^[A-Z]{3}$/', $currency );
	}
}
