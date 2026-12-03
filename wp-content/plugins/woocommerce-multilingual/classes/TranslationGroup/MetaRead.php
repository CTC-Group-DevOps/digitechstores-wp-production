<?php

namespace WCML\TranslationGroup;

class MetaRead {

	private static $reading = [];

	public static function expand( $check, $objectId, $metaKey, $postType, callable $expand ) {
		$objectId = (int) $objectId;

		if (
			null !== $check
			|| $objectId < 1
			|| get_post_type( $objectId ) !== $postType
			|| ReadContext::isEditingScreenFor( $postType )
		) {
			return $check;
		}

		$key = $objectId . '|' . $metaKey;
		if ( isset( self::$reading[ $key ] ) ) {
			return $check;
		}

		self::$reading[ $key ] = true;
		try {
			$values = get_post_meta( $objectId, $metaKey, false );
		} finally {
			unset( self::$reading[ $key ] );
		}

		if ( ! is_array( $values ) || ! $values ) {
			return $check;
		}

		return array_map(
			function ( $value ) use ( $expand ) {
				return is_array( $value ) ? $expand( $value ) : $value;
			},
			$values
		);
	}
}
