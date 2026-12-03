<?php

namespace WCML\TranslationPolicy;

class Loader {

	public static function editorHooks( callable $answer ): array {
		return self::isCutOver() ? [] : [ new LegacyEditorHooks( $answer ) ];
	}

	public static function productEditor(): ProductEditor {
		return self::isCutOver()
			? new PolicyProductEditor()
			: new LegacyProductEditor(
				function () {
					return wpml_load_core_tm();
				}
			);
	}

	public static function productCopies(): ProductCopies {
		return self::isCutOver() && class_exists( \WPML\TranslationPolicy\Duplicate\CopyProvenance::class )
			? new PolicyProductCopies()
			: new LegacyProductCopies();
	}

	public static function isCutOver(): bool {
		return function_exists( 'wpml_translation_policy_enabled' ) && wpml_translation_policy_enabled();
	}
}
