<?php

namespace WCML\MultiCurrency\ConfiguredAmounts;

use WCML\MultiCurrency\ConfiguredAmount;

class OptionAdapter implements \IWPML_Action {

	private $rowsByOption = [];

	private $kept = [];

	public function __construct( array $rows ) {
		foreach ( $rows as $row ) {
			if ( isset( $row['adapter'] ) && Declarations::ADAPTER_OPTION === $row['adapter'] ) {
				$this->rowsByOption[ $row['storage'] ][] = $row;
			}
		}
	}

	public function add_hooks() {
		foreach ( array_keys( $this->rowsByOption ) as $option ) {
			add_filter( 'option_' . $option, [ $this, 'read' ], 10, 2 );
			add_filter( 'pre_update_option_' . $option, [ $this, 'write' ], 10, 3 );
		}
	}

	public function read( $value, $option ) {
		if ( isset( $this->kept[ $option ] ) ) {
			return $this->kept[ $option ]['served'];
		}

		$rows = $this->activeRows( $option );

		if ( ! $rows || ! is_array( $value ) || ! self::convertsInThisRequest() ) {
			return $value;
		}

		$this->kept[ $option ] = self::convert( $value, $rows );

		return $this->kept[ $option ]['served'];
	}

	public function write( $value, $oldValue, $option ) {
		if ( ! isset( $this->kept[ $option ] ) || ! is_array( $value ) ) {
			return $value;
		}

		$kept = $this->kept[ $option ];

		foreach ( $kept['paths'] as $keys ) {
			$incoming = self::get( $value, $keys );

			if ( $incoming['found'] && self::isSameAmount( $incoming['value'], self::get( $kept['served'], $keys )['value'] ) ) {
				$value = self::set( $value, $keys, self::get( $kept['raw'], $keys )['value'] );
			}
		}

		$this->kept[ $option ] = self::convert( $value, $this->activeRows( $option ) );

		return $value;
	}

	private function activeRows( $option ) {
		if ( ! isset( $this->rowsByOption[ $option ] ) ) {
			return [];
		}

		return array_values( array_filter( $this->rowsByOption[ $option ], [ Declarations::class, 'isActive' ] ) );
	}

	private static function convertsInThisRequest() {
		global $woocommerce_wpml;

		$multiCurrency = isset( $woocommerce_wpml->multi_currency ) ? $woocommerce_wpml->multi_currency : null;

		if (
			! $multiCurrency instanceof \WCML_Multi_Currency
			|| wcml_user_store_is_pending( \WCML_Multi_Currency::CURRENCY_STORAGE_KEY )
			|| ! $multiCurrency->get_client_currency()
		) {
			return false;
		}

		return (bool) $multiCurrency->are_filters_need_loading();
	}

	private static function convert( array $raw, array $rows ) {
		$served        = $raw;
		$paths         = [];
		$storeCurrency = wcml_get_woocommerce_currency_option();

		foreach ( $rows as $row ) {
			foreach ( $row['amounts'] as $amount ) {
				foreach ( self::expand( $raw, $amount['path'] ) as $keys ) {
					$stored = self::get( $raw, $keys )['value'];

					if ( ! is_numeric( $stored ) || ! self::holds( $raw, $keys, isset( $amount['when'] ) ? $amount['when'] : [] ) ) {
						continue;
					}

					$served  = self::set( $served, $keys, ConfiguredAmount::convert( $stored, $row['id'], $storeCurrency ) );
					$paths[] = $keys;
				}
			}
		}

		return [
			'raw'    => $raw,
			'served' => $served,
			'paths'  => $paths,
		];
	}

	private static function expand( $value, array $path, array $prefix = [] ) {
		if ( ! $path ) {
			return [ $prefix ];
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		$segment = array_shift( $path );
		$keys    = Declarations::WILDCARD === $segment ? array_keys( $value ) : ( array_key_exists( $segment, $value ) ? [ $segment ] : [] );
		$found   = [];

		foreach ( $keys as $key ) {
			$found = array_merge( $found, self::expand( $value[ $key ], $path, array_merge( $prefix, [ $key ] ) ) );
		}

		return $found;
	}

	private static function holds( array $value, array $keys, array $when ) {
		foreach ( $when as $clause ) {
			$clauseKeys = [];
			foreach ( $clause['path'] as $position => $segment ) {
				$clauseKeys[] = Declarations::WILDCARD === $segment ? $keys[ $position ] : $segment;
			}

			$found = self::get( $value, $clauseKeys );

			if ( ! $found['found'] || $found['value'] !== $clause['equals'] ) {
				return false;
			}
		}

		return true;
	}

	private static function get( $value, array $keys ) {
		foreach ( $keys as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return [
					'found' => false,
					'value' => null,
				];
			}

			$value = $value[ $key ];
		}

		return [
			'found' => true,
			'value' => $value,
		];
	}

	private static function set( array $value, array $keys, $replacement ) {
		$key = array_shift( $keys );

		$value[ $key ] = $keys ? self::set( $value[ $key ], $keys, $replacement ) : $replacement;

		return $value;
	}

	private static function isSameAmount( $incoming, $served ) {
		return is_numeric( $incoming ) && is_numeric( $served ) && (float) $incoming === (float) $served;
	}
}
