<?php

namespace WCML\TranslationPolicy;

use WPML_TM_Post_Edit_TM_Editor_Mode;

class LegacyProductEditor implements ProductEditor {

	private $translationManagement;

	public function __construct( callable $translationManagement ) {
		$this->translationManagement = $translationManagement;
	}

	public function usesNativeEditor( int $originalProductId ): bool {
		return ! WPML_TM_Post_Edit_TM_Editor_Mode::is_using_tm_editor( null, $originalProductId );
	}

	public function setWpmlEditorAsDefault() {
		$translationManagement = call_user_func( $this->translationManagement );

		$translationManagement->settings[ WPML_TM_Post_Edit_TM_Editor_Mode::TM_KEY_FOR_POST_TYPE_USE_NATIVE ]['product'] = false;
		$translationManagement->save_settings();
	}
}
