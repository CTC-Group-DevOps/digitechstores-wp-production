<?php

namespace WCML\Reports\Language;

use WPML\FP\Obj;

class Names {

	public static function get() {
		$names = [];

		foreach ( (array) apply_filters( 'wpml_active_languages', null ) as $code => $language ) {
			$name = Obj::prop( 'translated_name', (array) $language );

			$names[ (string) $code ] = is_string( $name ) && '' !== $name ? $name : (string) $code;
		}

		return $names;
	}
}
