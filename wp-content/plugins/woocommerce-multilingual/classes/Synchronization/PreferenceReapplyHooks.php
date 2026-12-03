<?php

namespace WCML\Synchronization;

class PreferenceReapplyHooks implements \IWPML_Backend_Action, \IWPML_Frontend_Action, \IWPML_DIC_Action {

	const FILTER_CARRIER_POSTS   = 'wpml_preference_reapply_carrier_posts';
	const ACTION_BATCH_COMPLETED = 'wpml_preference_reapply_batch_completed';

	private $sitepress;

	private $wpdb;

	public function __construct( \SitePress $sitepress, \wpdb $wpdb ) {
		$this->sitepress = $sitepress;
		$this->wpdb      = $wpdb;
	}

	public function add_hooks() {
		add_filter( self::FILTER_CARRIER_POSTS, [ $this, 'carryVariationsByTheirProduct' ], 10, 2 );
		add_action( self::ACTION_BATCH_COMPLETED, [ $this, 'synchronizeVariationsOfTheBatch' ], 10, 2 );
	}

	public function carryVariationsByTheirProduct( $carriers, $postIds ) {
		$carriers = is_array( $carriers ) ? $carriers : [];

		foreach ( $this->parentsOf( (array) $postIds ) as $variationId => $productId ) {
			$carriers[ $variationId ] = $productId;
		}

		return $carriers;
	}

	public function synchronizeVariationsOfTheBatch( $postIds, $changes ) {
		if ( ! $postIds || ! $this->actsOnExistingTranslations( (array) $changes ) ) {
			return;
		}

		$productIds = array_values( array_unique( array_values( $this->parentsOf( (array) $postIds ) ) ) );

		foreach ( $productIds as $productId ) {
			$translationsLanguages = $this->translationsOf( $productId );
			if ( ! $translationsLanguages ) {
				continue;
			}

			do_action(
				Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT,
				get_post( $productId ),
				array_keys( $translationsLanguages ),
				$translationsLanguages,
				Store::COMPONENT_VARIATIONS
			);
		}
	}

	private function actsOnExistingTranslations( array $changes ) {
		foreach ( $changes as $change ) {
			$newPref = is_array( $change ) ? ( $change['newPref'] ?? null ) : $change;
			if ( null !== $newPref && WPML_IGNORE_CUSTOM_FIELD !== (int) $newPref ) {
				return true;
			}
		}

		return false;
	}

	private function parentsOf( array $postIds ) {
		$postIds = array_values( array_unique( array_filter( array_map( 'intval', $postIds ) ) ) );
		if ( ! $postIds ) {
			return [];
		}

		$rows = $this->wpdb->get_results(
			"SELECT ID, post_parent
			FROM {$this->wpdb->posts}
			WHERE post_type = 'product_variation'
			  AND post_parent > 0
			  AND ID IN (" . implode( ',', $postIds ) . ')'
		);

		$parents = [];
		foreach ( (array) $rows as $row ) {
			$parents[ (int) $row->ID ] = (int) $row->post_parent;
		}

		return $parents;
	}

	private function translationsOf( $productId ) {
		$productLanguage       = $this->sitepress->get_language_for_element( $productId, 'post_product' );
		$translationsLanguages = [];

		foreach ( (array) $this->sitepress->get_active_languages() as $language ) {
			$code = isset( $language['code'] ) ? (string) $language['code'] : '';
			if ( '' === $code || $code === $productLanguage ) {
				continue;
			}
			$translationId = apply_filters( 'wpml_object_id', $productId, 'product', false, $code );
			if ( $translationId && (int) $translationId !== (int) $productId ) {
				$translationsLanguages[ (int) $translationId ] = $code;
			}
		}

		return $translationsLanguages;
	}
}
