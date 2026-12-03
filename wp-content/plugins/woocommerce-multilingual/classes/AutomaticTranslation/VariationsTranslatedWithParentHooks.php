<?php

namespace WCML\AutomaticTranslation;

class VariationsTranslatedWithParentHooks implements \IWPML_Backend_Action, \IWPML_Frontend_Action {

	public function add_hooks() {
		add_filter( 'wpml_exclude_post_from_auto_translate', [ __CLASS__, 'excludeVariation' ], 10, 2 );
	}

	public static function excludeVariation( $isExcluded, $postId ) {
		return $isExcluded || 'product_variation' === get_post_type( $postId );
	}
}
