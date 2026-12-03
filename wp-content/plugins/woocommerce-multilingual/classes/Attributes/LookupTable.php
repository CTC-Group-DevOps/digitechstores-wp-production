<?php

namespace WCML\Attributes;

use Automattic\WooCommerce\Internal\ProductAttributesLookup\LookupDataStore as ProductAttributesLookupDataStore;
use WCML\Terms\SuspendWpmlFiltersFactory;
use WPML\Convert\Ids;
use WPML\FP\Obj;
use WPML\LIB\WP\Hooks;
use function WPML\FP\spreadArgs;
use WPML\FP\Fns;

class LookupTable implements \IWPML_Action {

	const PRIORITY_BEFORE_LOOKUP_CALLBACK = 5;
	const PRIORITY_AFTER_LOOKUP_CALLBACK  = 20;

	private $sitepress;

	private $filtersSuspend;

	private $queuedRefreshes = [];

	private $removedLanguageRows = [];

	public function __construct( \SitePress $sitepress ) {
		$this->sitepress = $sitepress;
	}

	public function add_hooks() {
		Hooks::onAction( 'save_post' )
			->then( spreadArgs( [ $this, 'triggerUpdateForTranslations' ] ) );

		Hooks::onAction( 'wpml_translation_update' )
			->then( spreadArgs( [ $this, 'triggerUpdateForLanguageChange' ] ) );

		Hooks::onAction( 'woocommerce_run_product_attribute_lookup_update_callback', self::PRIORITY_BEFORE_LOOKUP_CALLBACK )
			->then( [ $this, 'suspendTermsFilters' ] );
		Hooks::onAction( 'woocommerce_run_product_attribute_lookup_update_callback', self::PRIORITY_AFTER_LOOKUP_CALLBACK )
			->then( [ $this, 'resumeTermsFilters' ] );

		Hooks::onFilter( 'woocommerce_attribute_lookup_regeneration_step_size' )
			->then( spreadArgs( Fns::tap( [ $this, 'regenerateTable' ] ) ) );
		Hooks::onAction( 'woocommerce_run_product_attribute_lookup_regeneration_callback', self::PRIORITY_AFTER_LOOKUP_CALLBACK )
			->then( [ $this, 'resumeTermsFilters' ] );

		Hooks::onFilter( 'pre_update_option_woocommerce_attribute_lookup_last_product_id_to_process' )
			->then( spreadArgs( [ $this, 'setLastProductIdAcrossLanguages' ] ) );
	}

	public function triggerUpdateForTranslations( $productId ) {
		if ( 'product' !== get_post_type( $productId ) || 'publish' !== get_post_status( $productId ) ) {
			return;
		}

		$hasLanguageRow = (bool) $this->sitepress->get_language_for_element( $productId, 'post_product' );
		if ( $hasLanguageRow && ! $this->isTranslation( $productId ) ) {
			return;
		}

		$this->queueRefresh( $productId );
	}

	private function isTranslation( $productId ) {
		return (bool) $this->sitepress->get_language_for_element( $productId, 'post_product' )
			&& ! $this->sitepress->is_original_content_filter( false, $productId, 'post_product' );
	}

	public function triggerUpdateForLanguageChange( $args ) {
		$elementType = Obj::prop( 'element_type', $args );
		$elementId   = (int) Obj::prop( 'element_id', $args );

		if ( ! $elementId || ! in_array( $elementType, [ 'post_product', 'post_product_variation' ], true ) ) {
			return;
		}

		$type   = Obj::prop( 'type', $args );
		$rowKey = get_current_blog_id() . ':' . $elementType . ':' . $elementId;

		if ( 'before_delete' === $type ) {
			$this->removedLanguageRows[ $rowKey ] = true;
		} elseif (
			( 'update' === $type || ( 'insert' === $type && isset( $this->removedLanguageRows[ $rowKey ] ) ) )
			&& $this->rowsAreInAnotherLanguage( $elementId, $elementType )
		) {
			$productId = 'post_product_variation' === $elementType ? (int) wp_get_post_parent_id( $elementId ) : $elementId;

			if ( $productId ) {
				$this->queueRefresh( $productId, false );
			}
		}
	}

	private function rowsAreInAnotherLanguage( $elementId, $elementType ) {
		global $wpdb;

		$language = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT language_code FROM {$wpdb->prefix}icl_translations WHERE element_id = %d AND element_type = %s",
				$elementId,
				$elementType
			)
		);
		if ( ! $language ) {
			return false;
		}

		if ( 'post_product_variation' === $elementType ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DISTINCT term_id, taxonomy FROM {$wpdb->prefix}wc_product_attributes_lookup WHERE product_id = %d",
					$elementId
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DISTINCT term_id, taxonomy FROM {$wpdb->prefix}wc_product_attributes_lookup WHERE product_or_parent_id = %d",
					$elementId
				)
			);
		}

		foreach ( $rows ?: [] as $row ) {
			if ( (int) Ids::convert( (int) $row->term_id, $row->taxonomy, true, $language ) !== (int) $row->term_id ) {
				return true;
			}
		}

		return false;
	}

	private function queueRefresh( $productId, $decideAtShutdown = true ) {
		$savedOnBlogId = get_current_blog_id();
		$key           = $savedOnBlogId . ':' . $productId;

		if ( isset( $this->queuedRefreshes[ $key ] ) ) {
			$this->queuedRefreshes[ $key ] = $this->queuedRefreshes[ $key ] && $decideAtShutdown;

			return;
		}
		$this->queuedRefreshes[ $key ] = $decideAtShutdown;

		Hooks::onAction( 'shutdown' )
			->then( function() use ( $productId, $savedOnBlogId, $key ) {
				$this->refreshLookupTable( $productId, $savedOnBlogId, (bool) $this->queuedRefreshes[ $key ] );
			} );
	}

	private function refreshLookupTable( $productId, $savedOnBlogId, $decideAtShutdown = true ) {
		$savedOnAnotherBlog    = get_current_blog_id() !== $savedOnBlogId;
		$hasTermsClausesFilter = null;

		if ( $savedOnAnotherBlog ) {
			switch_to_blog( $savedOnBlogId );
		}

		try {
			if ( $decideAtShutdown && ! $this->isTranslation( $productId ) ) {
				return;
			}

			$product = wc_get_product( $productId );

			if ( $product ) {
				$hasTermsClausesFilter = $this->adjustTermsFilters();

				wc_get_container()->get( ProductAttributesLookupDataStore::class )->on_product_changed( $product );
			}
		} catch ( \Throwable $e ) {
			return;
		} finally {
			if ( $hasTermsClausesFilter ) {
				$this->restoreTermsFilters( $hasTermsClausesFilter );
			}

			if ( $savedOnAnotherBlog ) {
				restore_current_blog();
			}
		}
	}

	public function suspendTermsFilters() {
		if ( ! $this->filtersSuspend ) {
			$this->filtersSuspend = $this->adjustTermsFilters();
		}
	}

	public function resumeTermsFilters() {
		if ( $this->filtersSuspend ) {
			$this->restoreTermsFilters( $this->filtersSuspend );
			$this->filtersSuspend = null;
		}
	}

	public function adjustTermsFilters() {
		add_filter( 'woocommerce_product_get_attributes', [ $this, 'translateAttributeOptions' ], 10, 2 );
		add_filter( 'woocommerce_product_variation_get_attributes', [ $this, 'translateVariationTerms' ], 10, 2 );

		return SuspendWpmlFiltersFactory::create();
	}

	private function restoreTermsFilters( $filtersSuspend ) {
		$filtersSuspend->resume();

		remove_filter( 'woocommerce_product_get_attributes', [ $this, 'translateAttributeOptions' ] );
		remove_filter( 'woocommerce_product_variation_get_attributes', [ $this, 'translateVariationTerms' ] );
	}

	public function translateAttributeOptions( $attributes, $product ) {
		$language = $this->sitepress->get_language_for_element(
			$product->get_id(),
			'post_product'
		);

		if ( $language ) {
			$getTranslatedOptions = function( $attribute, $taxonomy ) use ( $language ) {
				$attribute->set_options( array_values( array_unique( (array) Ids::convert( $attribute->get_options(), $taxonomy, true, $language ) ) ) );

				return $attribute;
			};

			$attributes = wpml_collect( $attributes )
				->map( $getTranslatedOptions )
				->toArray();
		}

		return $attributes;
	}

	public function translateVariationTerms( $attributes, $product ) {
		$language = $this->sitepress->get_language_for_element(
			$product->get_id(),
			'post_product_variation'
		);

		if ( $language ) {
			$getTranslatedSlug = function( $slug, $taxonomy ) use ( $language ) {
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( false === $term ) {
					return $slug;
				}
				$termId         = Ids::convert( $term->term_id, $taxonomy, true, $language );
				$translatedTerm = get_term( $termId, $taxonomy );

				return Obj::prop( 'slug', $translatedTerm );
			};

			$attributes = wpml_collect( $attributes )
				->map( $getTranslatedSlug )
				->toArray();
		}

		return $attributes;
	}

	public function regenerateTable() {
		$this->suspendTermsFilters();
		$this->suppressLanguageFilterOnProductQueries();
	}

	public function setLastProductIdAcrossLanguages( $lastProductId ) {
		$this->suppressLanguageFilterOnProductQueries();

		$ids = wc_get_products(
			[
				'return'  => 'ids',
				'limit'   => 1,
				'orderby' => [ 'ID' => 'DESC' ],
			]
		);

		return $ids ? (int) $ids[0] : $lastProductId;
	}

	private function suppressLanguageFilterOnProductQueries() {
		add_filter( 'woocommerce_product_object_query_args', Obj::assoc( 'suppress_filters', true ) );
	}

}
