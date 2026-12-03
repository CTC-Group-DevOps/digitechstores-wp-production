<?php

namespace WCML\Utilities;

use WPML\TM\Settings\PreferenceResolver;

class CustomFieldPreferences {

	const ELEMENT_TYPE = 'post';

	private static $overrides = [];

	public static function modes( array $metaKeys ): array {
		$modes   = PreferenceResolver::modes( self::ELEMENT_TYPE, $metaKeys );
		$unknown = array_keys( $modes, null, true );
		$byRule  = $unknown ? wpml_resolve_custom_field_preferences( $unknown, self::ELEMENT_TYPE ) : [];

		foreach ( $unknown as $metaKey ) {
			$modes[ $metaKey ] = (int) ( $byRule[ $metaKey ] ?? WPML_IGNORE_CUSTOM_FIELD );
		}

		return array_replace( $modes, array_intersect_key( self::$overrides, $modes ) );
	}

	public static function withModes( array $modes, callable $callback ) {
		$previous        = self::$overrides;
		self::$overrides = array_replace( $previous, $modes );
		try {
			return $callback();
		} finally {
			self::$overrides = $previous;
		}
	}

	public static function mode( string $metaKey ): int {
		return self::modes( [ $metaKey ] )[ $metaKey ];
	}
}
