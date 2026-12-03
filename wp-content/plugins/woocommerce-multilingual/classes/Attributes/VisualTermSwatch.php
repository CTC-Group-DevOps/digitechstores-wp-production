<?php

namespace WCML\Attributes;

use IWPML_Backend_Action;
use IWPML_Frontend_Action;
use WCML\Utilities\WCTaxonomies;

class VisualTermSwatch implements IWPML_Backend_Action, IWPML_Frontend_Action {

	const ATTRIBUTE_TYPE = 'wc-visual';

	const META_COLOR = 'color';
	const META_IMAGE = 'image';

	private $writing = false;

	private $deleting = [];

	private $disableTermAdjustId;

	public function __construct() {
		$this->disableTermAdjustId = function () {
			return true;
		};
	}

	public function add_hooks() {
		add_action( 'created_term_translation', [ $this, 'copyToNewTranslation' ], 10, 3 );
		add_action( 'added_term_meta', [ $this, 'syncChangedMeta' ], 10, 3 );
		add_action( 'updated_term_meta', [ $this, 'syncChangedMeta' ], 10, 3 );
		add_action( 'deleted_term_meta', [ $this, 'syncChangedMeta' ], 10, 3 );
		add_action( 'pre_delete_term', [ $this, 'markTermDeleted' ], 10, 1 );
	}

	public function copyToNewTranslation( $taxonomy, $termTaxonomyId, $languageCode ) {
		if ( ! $termTaxonomyId || ! $this->isVisualAttributeTaxonomy( $taxonomy ) ) {
			return;
		}

		$translations = $this->getTranslations( (int) $termTaxonomyId, (string) $taxonomy );
		$original     = $this->findOriginal( $translations );
		$translation  = $this->findByTermTaxonomyId( $translations, (int) $termTaxonomyId );

		if ( ! $original || ! $translation || (int) $original->element_id === (int) $termTaxonomyId ) {
			return;
		}

		$translatedTermId = (int) $translation->term_id;
		if ( ! $translatedTermId || $this->hasSwatch( $translatedTermId ) ) {
			return;
		}

		foreach ( [ self::META_COLOR, self::META_IMAGE ] as $metaKey ) {
			$this->copyKey( (int) $original->term_id, $translatedTermId, $metaKey, (string) $languageCode );
		}
	}

	public function syncChangedMeta( $metaIds, $termId, $metaKey ) {
		if (
			$this->writing
			|| ! in_array( $metaKey, [ self::META_COLOR, self::META_IMAGE ], true )
			|| isset( $this->deleting[ (int) $termId ] )
		) {
			return;
		}

		$term = $this->readTerm( (int) $termId );
		if ( ! $term || ! $this->isVisualAttributeTaxonomy( $term->taxonomy ) ) {
			return;
		}

		$translations = $this->getTranslations( (int) $term->term_taxonomy_id, $term->taxonomy );
		$original     = $this->findOriginal( $translations );
		if ( ! $original || (int) $original->element_id !== (int) $term->term_taxonomy_id ) {
			return;
		}

		foreach ( $translations as $translation ) {
			if ( ! empty( $translation->original ) || empty( $translation->term_id ) ) {
				continue;
			}
			$this->copyKey( (int) $term->term_id, (int) $translation->term_id, $metaKey, (string) $translation->language_code );
		}
	}

	public function markTermDeleted( $termId ) {
		$this->deleting[ (int) $termId ] = true;
	}

	private function copyKey( $fromTermId, $toTermId, $metaKey, $languageCode ) {
		$value   = get_term_meta( $fromTermId, $metaKey, true );
		$current = (string) get_term_meta( $toTermId, $metaKey, true );

		$this->writing = true;
		try {
			if ( '' === (string) $value ) {
				if ( '' !== $current ) {
					delete_term_meta( $toTermId, $metaKey );
				}

				return;
			}

			if ( self::META_IMAGE === $metaKey ) {
				$value = $this->translatedAttachmentId( (int) $value, $languageCode );
			}

			if ( $current !== (string) $value ) {
				update_term_meta( $toTermId, $metaKey, $value );
			}
		} finally {
			$this->writing = false;
		}
	}

	private function translatedAttachmentId( $attachmentId, $languageCode ) {
		$translatedId = (int) apply_filters( 'wpml_object_id', $attachmentId, 'attachment', true, $languageCode );

		return $translatedId ?: $attachmentId;
	}

	private function hasSwatch( $termId ) {
		return '' !== (string) get_term_meta( $termId, self::META_COLOR, true )
			|| '' !== (string) get_term_meta( $termId, self::META_IMAGE, true );
	}

	private function readTerm( $termId ) {
		add_filter( 'wpml_disable_term_adjust_id', $this->disableTermAdjustId );
		try {
			$term = get_term( $termId );
		} finally {
			remove_filter( 'wpml_disable_term_adjust_id', $this->disableTermAdjustId );
		}

		return $term instanceof \WP_Term ? $term : null;
	}

	private function getTranslations( $termTaxonomyId, $taxonomy ) {
		$elementType = 'tax_' . $taxonomy;
		$trid        = apply_filters( 'wpml_element_trid', null, $termTaxonomyId, $elementType );
		if ( ! $trid ) {
			return [];
		}

		return array_filter(
			(array) apply_filters( 'wpml_get_element_translations', null, $trid, $elementType, false, false, true ),
			'is_object'
		);
	}

	private function findOriginal( array $translations ) {
		foreach ( $translations as $translation ) {
			if ( ! empty( $translation->original ) ) {
				return $translation;
			}
		}

		return null;
	}

	private function findByTermTaxonomyId( array $translations, $termTaxonomyId ) {
		foreach ( $translations as $translation ) {
			if ( isset( $translation->element_id ) && (int) $translation->element_id === $termTaxonomyId ) {
				return $translation;
			}
		}

		return null;
	}

	private function isVisualAttributeTaxonomy( $taxonomy ) {
		if ( ! is_string( $taxonomy ) || ! WCTaxonomies::isProductAttribute( $taxonomy ) || ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return false;
		}

		foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
			if (
				is_object( $attribute )
				&& self::ATTRIBUTE_TYPE === ( $attribute->attribute_type ?? '' )
				&& wc_attribute_taxonomy_name( $attribute->attribute_name ) === $taxonomy
			) {
				return true;
			}
		}

		return false;
	}
}
