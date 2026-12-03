<?php

namespace WCML\MultiCurrency\ConfiguredAmounts;

class Declarations {

	const MEMBERSHIPS_PURCHASING_DISCOUNT = 'wc-memberships-purchasing-discount';

	const ADAPTER_OPTION = 'option';

	const ADAPTERS_RESERVED = [ 'meta', 'session' ];

	const CURRENCY_STORE = 'store';
	const CURRENCIES     = [ self::CURRENCY_STORE ];

	const WILDCARD = '*';

	const REQUIRED_KEYS = [ 'id', 'adapter', 'storage', 'active', 'amounts', 'currency' ];

	public static function all(): array {
		$rows = [
			self::membershipsPurchasingDiscount(),
		];

		foreach ( $rows as $row ) {
			self::validate( $row );
		}

		return $rows;
	}

	public static function isActive( array $row ): bool {
		return isset( $row['adapter'] ) && self::ADAPTER_OPTION === $row['adapter'] && (bool) call_user_func( $row['active'] );
	}

	public static function validate( array $row ) {
		if ( isset( $row['adapter'] ) && in_array( $row['adapter'], self::ADAPTERS_RESERVED, true ) ) {
			self::requireKeys( $row, [ 'adapter' ], [ 'adapter' ], 'row with the reserved adapter ' . $row['adapter'] );

			return;
		}

		self::requireKeys( $row, self::REQUIRED_KEYS, self::REQUIRED_KEYS, 'row' );

		if ( ! is_string( $row['id'] ) || ! preg_match( '/^[a-z0-9-]+$/', $row['id'] ) ) {
			self::reject( 'The row id must match [a-z0-9-]+.' );
		}

		$where = 'row ' . $row['id'];

		if ( self::ADAPTER_OPTION !== $row['adapter'] ) {
			self::reject( 'Unknown adapter ' . self::name( $row['adapter'] ) . ' in ' . $where . '.' );
		}

		if ( ! is_string( $row['storage'] ) || '' === $row['storage'] ) {
			self::reject( 'The storage of ' . $where . ' must be a non-empty string.' );
		}

		if ( ! is_callable( $row['active'] ) ) {
			self::reject( 'The active entry of ' . $where . ' must be callable.' );
		}

		if ( ! in_array( $row['currency'], self::CURRENCIES, true ) ) {
			self::reject( 'Unknown currency rule ' . self::name( $row['currency'] ) . ' in ' . $where . '.' );
		}

		self::validateAmounts( $row['amounts'], $where );
	}

	private static function validateAmounts( $amounts, $where ) {
		if ( ! is_array( $amounts ) || ! $amounts ) {
			self::reject( 'The amounts of ' . $where . ' must be a list of one or more amounts.' );
		}

		foreach ( $amounts as $amount ) {
			self::requireKeys( $amount, [ 'path' ], [ 'path', 'when' ], $where . ' amount' );
			self::validatePath( $amount['path'], $where . ' amount' );

			$name = implode( '/', $amount['path'] );

			if ( ! isset( $amount['when'] ) ) {
				continue;
			}

			if ( ! is_array( $amount['when'] ) ) {
				self::reject( 'The when of amount ' . $name . ' in ' . $where . ' must be a list.' );
			}

			foreach ( $amount['when'] as $clause ) {
				self::requireKeys( $clause, [ 'path', 'equals' ], [ 'path', 'equals' ], $where . ' amount ' . $name . ' when clause' );
				self::validatePath( $clause['path'], $where . ' amount ' . $name . ' when clause' );

				if ( ! is_scalar( $clause['equals'] ) ) {
					self::reject( 'The equals of a when clause of amount ' . $name . ' in ' . $where . ' must be a scalar.' );
				}

				if ( ! self::isSibling( $clause['path'], $amount['path'] ) ) {
					self::reject( 'The when path ' . implode( '/', $clause['path'] ) . ' in ' . $where . ' is not a sibling of the amount ' . $name . '.' );
				}
			}
		}
	}

	private static function isSibling( array $whenPath, array $amountPath ) {
		$last   = end( $whenPath );
		$parent = array_slice( $whenPath, 0, -1 );

		return self::WILDCARD !== $last
			&& count( $parent ) < count( $amountPath )
			&& array_slice( $amountPath, 0, count( $parent ) ) === $parent;
	}

	private static function validatePath( $path, $where ) {
		$valid = is_array( $path ) && $path && array_values( $path ) === $path;

		if ( $valid ) {
			foreach ( $path as $segment ) {
				if ( ! ( is_int( $segment ) || ( is_string( $segment ) && '' !== $segment ) ) ) {
					$valid = false;
				}
			}
		}

		if ( ! $valid ) {
			self::reject( 'The path of ' . $where . ' must be a list of one or more segments (keys, or * for every element).' );
		}
	}

	private static function requireKeys( $entry, array $required, array $allowed, $where ) {
		if ( ! is_array( $entry ) ) {
			self::reject( 'The ' . $where . ' must be an array.' );
		}

		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $entry ) ) {
				self::reject( 'Missing key ' . $key . ' in ' . $where . '.' );
			}
		}

		foreach ( array_keys( $entry ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				self::reject( 'Unknown key ' . self::name( $key ) . ' in ' . $where . '.' );
			}
		}
	}

	private static function reject( $message ) {
		throw new \InvalidArgumentException( esc_html( $message ) );
	}

	private static function name( $value ) {
		return is_scalar( $value ) ? (string) $value : gettype( $value );
	}

	private static function membershipsPurchasingDiscount() {
		return [
			'id'       => self::MEMBERSHIPS_PURCHASING_DISCOUNT,
			'adapter'  => self::ADAPTER_OPTION,
			'storage'  => 'wc_memberships_rules',
			'active'   => static function () {
				return class_exists( 'WC_Memberships' );
			},
			'amounts'  => [
				[
					'path' => [ self::WILDCARD, 'discount_amount' ],
					'when' => [
						[
							'path'   => [ self::WILDCARD, 'rule_type' ],
							'equals' => 'purchasing_discount',
						],
						[
							'path'   => [ self::WILDCARD, 'discount_type' ],
							'equals' => 'amount',
						],
					],
				],
			],
			'currency' => self::CURRENCY_STORE,
		];
	}
}
