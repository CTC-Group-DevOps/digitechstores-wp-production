<?php

namespace WCML\TranslationPolicy;

class LegacyProductCopies implements ProductCopies {

	const META = '_icl_lang_duplicate_of';

	public function copyMark( int $sourceId, int $productId, string $language, int $originalId ) {
		if ( get_post_meta( $sourceId, self::META ) ) {
			update_post_meta( $productId, self::META, $originalId );
		}
	}
}
