<?php

namespace WCML\TranslationPolicy;

use WPML\TranslationPolicy\Policy\Constraints;
use WPML\TranslationPolicy\Policy\Policy;
use WPML\TranslationPolicy\Policy\PolicyTable;

class PolicyProductEditor implements ProductEditor {

	const SOURCE = 'wcml';

	const REASON = 'product_editor';

	public function usesNativeEditor( int $originalProductId ): bool {
		return PolicyTable::EDITOR_NATIVE === Policy::editor( $originalProductId );
	}

	public function setWpmlEditorAsDefault() {
		Constraints::setDefault( self::SOURCE, PolicyTable::SCOPE_TYPE, 'product', PolicyTable::EDITOR_WPML, null, self::REASON );
	}
}
