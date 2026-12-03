<?php

namespace WCML\TranslationPolicy;

interface ProductCopies {

	public function copyMark( int $sourceId, int $productId, string $language, int $originalId );
}
