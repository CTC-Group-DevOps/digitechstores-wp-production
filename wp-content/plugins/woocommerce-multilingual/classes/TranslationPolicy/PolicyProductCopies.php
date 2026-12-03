<?php

namespace WCML\TranslationPolicy;

use WPML\TranslationPolicy\Duplicate\CopyProvenance;
use WPML\TranslationPolicy\Duplicate\DuplicateReaders;

class PolicyProductCopies implements ProductCopies {

	public function copyMark( int $sourceId, int $productId, string $language, int $originalId ) {
		delete_post_meta( $productId, DuplicateReaders::META );

		if ( DuplicateReaders::isCopy( $sourceId ) ) {
			CopyProvenance::create()->write( $productId, $language, $originalId );
		}
	}
}
