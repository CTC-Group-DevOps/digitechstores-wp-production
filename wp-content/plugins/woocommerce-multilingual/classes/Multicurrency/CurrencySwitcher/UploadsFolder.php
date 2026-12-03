<?php

namespace WCML\Multicurrency\CurrencySwitcher;

class UploadsFolder {

	public static function contains( $path, $base = null ) {
		if ( null === $base ) {
			$base = wp_upload_dir( null, false )['basedir'];
		}

		$path = (string) $path;
		$base = (string) $base;

		if ( '' === $path || '' === $base ) {
			return false;
		}

		$paths = array_values( array_unique( [ $path, self::resolve( $path ) ] ) );

		if ( class_exists( \WPML\LanguageSwitcher\UploadsFolder::class ) ) {
			foreach ( $paths as $candidate ) {
				if ( \WPML\LanguageSwitcher\UploadsFolder::contains( $candidate, $base ) ) {
					return true;
				}
			}

			return false;
		}

		$roots = self::variants( $base );

		foreach ( $paths as $one ) {
			foreach ( self::variants( $one ) as $candidate ) {
				foreach ( $roots as $root ) {
					if ( $candidate === $root || 0 === strpos( $candidate . '/', $root . '/' ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	private static function resolve( $path ) {
		$rest     = [];
		$existing = $path;

		while ( '' !== $existing && false === realpath( $existing ) ) {
			$parent = dirname( $existing );

			if ( $parent === $existing ) {
				return $path;
			}

			array_unshift( $rest, basename( $existing ) );
			$existing = $parent;
		}

		$real = '' === $existing ? false : realpath( $existing );

		return false === $real ? $path : $real . ( $rest ? '/' . implode( '/', $rest ) : '' );
	}

	private static function variants( $path ) {
		$variants = [
			self::normalize( $path ) ?: '.',
			self::normalize( self::resolve( $path ) ) ?: '.',
		];

		return array_values( array_unique( array_map( 'strtolower', $variants ) ) );
	}

	private static function normalize( $path ) {
		$path     = str_replace( '\\', '/', $path );
		$segments = [];

		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}

			if ( '..' === $segment ) {
				array_pop( $segments );
				continue;
			}

			$segments[] = $segment;
		}

		return ( 0 === strpos( $path, '/' ) ? '/' : '' ) . implode( '/', $segments );
	}
}
