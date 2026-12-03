<?php

namespace WCML\Loader;

use WCML_Dependencies;
use WPML_Action_Filter_Loader;

class EarlyHookClasses {

	public static function all() {
		return [
			\WCML_Switch_Lang_Request::class,
			\WCML_Cart_Switch_Lang_Functions::class,
			\WCML\AdminTexts\Hooks::class,
		];
	}

	public static function load( WCML_Dependencies $dependencies, WPML_Action_Filter_Loader $loader ) {
		if ( (bool) $dependencies->check() ) {
			$loader->load( self::all() );
		}
	}
}
