<?php

namespace WCML\Synchronization\Component;

use WCML\Terms\SuspendWpmlFiltersFactory;
use WCML\Utilities\DB;
use WCML\Utilities\WCTaxonomies;
use WPML_Non_Persistent_Cache;
class Taxonomies extends Synchronizer {

	public function run( $product, $translationsIds, $translationsLanguages ) {
		$filtersSuspend = SuspendWpmlFiltersFactory::create();
		foreach ( $translationsLanguages as $translationId => $language ) {
			$this->runForTranslation( $product->ID, $translationId, $language );
		}
		$filtersSuspend->resume();
	}

	private function runForTranslation( $productId, $translationId, $language ) {
		$taxonomyExceptions = [ 'product_type', 'product_visibility' ];
		$taxonomySyncEmpty  = [ \WCML_Terms::PRODUCT_SHIPPING_CLASS ];
		$taxonomies         = $taxonomyExceptions;
		if ( $this->sitepress->get_setting( 'sync_post_taxonomies' ) ) {
			$taxonomies = get_object_taxonomies( 'product' );
		} else {
			$taxonomies = array_merge( $taxonomies, $this->getAttributeTaxonomiesOf( $productId ) );
		}

		$found    = false;
		$allTerms = WPML_Non_Persistent_Cache::get( $productId, __CLASS__, $found );
		if ( ! $found ) {
			$allTerms = wp_get_object_terms( $productId, $taxonomies );
			WPML_Non_Persistent_Cache::set( $productId, $allTerms, __CLASS__ );
		}
		if ( ! is_wp_error( $allTerms ) ) {
			foreach ( $taxonomies as $taxonomy ) {
				if ( ! apply_filters( 'wpml_is_translated_taxonomy', false, $taxonomy ) ) {
					$taxonomyExceptions[] = $taxonomy;
				}
				$ttIds          = [];
				$exceptionTerms = [];
				$terms          = array_filter(
					$allTerms,
					function ( $term ) use ( $taxonomy ) {
						return $term->taxonomy === $taxonomy;
					}
				);
				if ( ! $terms && ! in_array( $taxonomy, $taxonomySyncEmpty, true ) ) {
					continue;
				}
				foreach ( $terms as $term ) {
					if ( in_array( $term->taxonomy, $taxonomyExceptions, true ) ) {
						$exceptionTerms[] = (int) $term->term_id;
						continue;
					}
					$ttIds[] = $term->term_taxonomy_id;
				}

				if ( $this->woocommerceWpml->terms->is_translatable_wc_taxonomy( $taxonomy ) && ! in_array( $taxonomy, $taxonomyExceptions, true ) ) {
					$this->setTranslatedTerms( $ttIds, $language, $taxonomy, $translationId );
				} else {
					wp_set_post_terms( $translationId, $exceptionTerms, $taxonomy );
				}
			}
		}

	}

	private function getAttributeTaxonomiesOf( $productId ) {
		$cacheKey   = 'attribute_taxonomies_' . $productId;
		$found      = false;
		$taxonomies = WPML_Non_Persistent_Cache::get( $cacheKey, __CLASS__, $found );
		if ( $found ) {
			return $taxonomies;
		}

		$taxonomies = [];
		$attributes = get_post_meta( $productId, Attributes::PRODUCT_ATTRIBUTES_META_KEY, true );
		if ( is_array( $attributes ) ) {
			foreach ( $attributes as $attributeData ) {
				$taxonomy = is_array( $attributeData ) ? ( $attributeData['name'] ?? '' ) : '';
				if (
					! empty( $attributeData['is_taxonomy'] )
					&& is_string( $taxonomy )
					&& WCTaxonomies::isProductAttribute( $taxonomy )
					&& taxonomy_exists( $taxonomy )
				) {
					$taxonomies[] = $taxonomy;
				}
			}
		}
		$taxonomies = array_values( array_unique( $taxonomies ) );

		WPML_Non_Persistent_Cache::set( $cacheKey, $taxonomies, __CLASS__ );

		return $taxonomies;
	}

	private function setTranslatedTerms( $ttIds, $language, $taxonomy, $translationId ) {
		$ttIdsTrans  = [];
		$isAttribute = WCTaxonomies::isProductAttribute( $taxonomy );

		foreach ( $ttIds as $ttId ) {
			$ttIdTrans = $this->elementTranslations->element_id_in( $ttId, $language );
			if ( ! $ttIdTrans && $isAttribute ) {
				$ttIdTrans = $ttId;
			}
			if ( $ttIdTrans ) {
				$ttIdsTrans[] = $ttIdTrans;
			}
		}

		$ttIdsTrans = array_values( array_unique( array_map( 'intval', $ttIdsTrans ) ) );
		
		if ( empty( $ttIdsTrans ) ) {
			return;
		}

		if ( in_array( $taxonomy, [ 'product_cat', 'product_tag' ] ) ) {
			$this->sitepress->switch_lang( $language );

			try {
				wp_update_term_count( $ttIdsTrans, $taxonomy );
			} finally {
				$this->sitepress->switch_lang();
			}
		}

		$termIds = $this->wpdb->get_col(
			$this->wpdb->prepare(
				"SELECT term_id FROM {$this->wpdb->term_taxonomy} WHERE term_taxonomy_id IN (" . DB::prepareIn( $ttIdsTrans, '%d' ) . ") LIMIT %d",
				count( $ttIdsTrans )
			)
		);

		$termIds = array_unique( array_map( 'intval', $termIds ) );
		wp_set_post_terms( $translationId, $termIds, $taxonomy );
	}

}
