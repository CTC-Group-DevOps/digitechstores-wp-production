<?php

namespace WCML\TranslationPolicy;

interface ProductEditor {

	public function usesNativeEditor( int $originalProductId ): bool;

	public function setWpmlEditorAsDefault();
}
