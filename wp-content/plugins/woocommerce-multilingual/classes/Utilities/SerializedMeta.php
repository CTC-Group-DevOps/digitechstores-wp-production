<?php

namespace WCML\Utilities;

class SerializedMeta {

	public static function isEncoded( $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = trim( $value );
		if ( 'N;' === $value ) {
			return true;
		}
		if ( strlen( $value ) < 4 || ':' !== $value[1] ) {
			return false;
		}
		$last = substr( $value, -1 );
		if ( ';' !== $last && '}' !== $last ) {
			return false;
		}
		$semicolon = strpos( $value, ';' );
		$brace     = strpos( $value, '}' );
		if ( ( false === $semicolon && false === $brace )
			|| ( false !== $semicolon && $semicolon < 3 )
			|| ( false !== $brace && $brace < 4 ) ) {
			return false;
		}
		$token = $value[0];
		switch ( $token ) {
			case 's':
				if ( '"' !== substr( $value, -2, 1 ) ) {
					return false;
				}
			case 'a':
			case 'O':
			case 'E':
				return (bool) preg_match( "/^{$token}:[0-9]+:/s", $value );
			case 'b':
			case 'i':
			case 'd':
				return (bool) preg_match( "/^{$token}:[0-9.E+-]+;$/", $value );
		}

		return false;
	}

	public static function decode( $value ) {
		if ( ! self::isEncoded( $value ) ) {
			return $value;
		}

		$value   = trim( $value );
		$decoded = @unserialize( $value, [ 'allowed_classes' => false ] );

		return false === $decoded && 'b:0;' !== $value ? $value : $decoded;
	}

	public static function withoutObjects( $value ) {
		if ( is_object( $value ) ) {
			return null;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$clean = [];
		foreach ( $value as $key => $member ) {
			if ( ! is_object( $member ) ) {
				$clean[ $key ] = self::withoutObjects( $member );
			}
		}

		return $clean;
	}

	public static function decodeWithoutObjects( $value ) {
		return self::withoutObjects( self::decode( $value ) );
	}

	public static function toStoredShape( $value, bool $wasEncoded ) {
		return $wasEncoded ? serialize( $value ) : $value;
	}
}
