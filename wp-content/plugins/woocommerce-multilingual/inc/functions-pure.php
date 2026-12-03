<?php
namespace WCML\functions;

use WPML\FP\Obj;

use function WPML\FP\curryN;

if ( ! function_exists( 'WCML\functions\capitalizeFirst' ) ) {
	function capitalizeFirst( $text ) {
		return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}
}

if ( ! function_exists( 'WCML\functions\getId' ) ) {
	function getId( $object = null ) {
		$getId = function ( $object ) {
			return is_object( $object ) && method_exists( $object, 'get_id' )
				? $object->get_id()
				: Obj::prop( 'ID', $object );
		};
		return call_user_func_array( curryN( 1, $getId ), func_get_args() );
	}
}

if ( ! function_exists( 'WCML\functions\mayShowTranslationToShopper' ) ) {
	function mayShowTranslationToShopper( $id, $translatedId ) {
		if ( ! $translatedId || (int) $translatedId === (int) $id ) {
			return true;
		}

		if ( ! \WPML\Translation\ElementVisibility::currentUserCanUseAsTranslation( (int) $translatedId ) ) {
			return false;
		}

		$parentId = 'product_variation' === get_post_type( (int) $translatedId ) ? (int) wp_get_post_parent_id( (int) $translatedId ) : 0;

		return ! $parentId || \WPML\Translation\ElementVisibility::currentUserCanUseAsTranslation( $parentId );
	}
}
