<?php

namespace WCML\Synchronization;

use WCML\Utilities\CustomFieldPreferences;
use WCML\Utilities\SyncHash;
use WCML\Utilities\WCTaxonomies;
use WPML\FP\Obj;
use function WCML\functions\isCli;

class Hooks implements \IWPML_Backend_Action, \IWPML_Frontend_Action, \IWPML_DIC_Action {

	const HOOK_SYNCHRONIZE_PRODUCT_TRANSLATIONS           = 'wcml_synchronize_product_translations';
	const HOOK_SYNCHRONIZE_PRODUCT_VARIATION_TRANSLATIONS = 'wcml_synchronize_product_variation_translations';
	const HOOK_SYNCHRONIZE_PRODUCT_COMPONENT              = 'wcml_synchronize_product_component';

	const PRIORITY_BEFORE_STOCK_EMAIL_TRIGGER   = 9;
	const PRIORITY_AFTER_WPML_PRODUCT_META_COPY = 20;

	protected $woocommerceWpml;

	protected $sitepress;

	private $wpdb;

	private $manager;

	private $productsAwaitingLookupRefresh = [];

	public function __construct(
		\woocommerce_wpml $woocommerceWpml,
		\SitePress        $sitepress,
		\wpdb             $wpdb,
		SyncHash          $syncHashManager
	) {
		$this->woocommerceWpml = $woocommerceWpml;
		$this->sitepress       = $sitepress;
		$this->wpdb            = $wpdb;
		$this->manager         = new Manager(
			new Store(
				$woocommerceWpml,
		    $sitepress,
				$wpdb,
				$syncHashManager
			)
		);
	}

	public function add_hooks() {
		if ( is_admin() || isCli() ) {
			add_action( 'save_post', [ $this, 'synchronizeProductTranslationsOnSave' ], PHP_INT_MAX, 2 );
			add_action( 'set_object_terms', [ $this, 'synchronizeClearedBrand' ], 10, 6 );
			add_action( 'icl_make_duplicate', [ $this, 'synchronizeProductDuplication' ], 110, 4 );

			add_action( 'woocommerce_product_quick_edit_save', [ $this, 'synchronizeOnEditSave' ] );
			add_action( 'woocommerce_product_bulk_edit_save', [ $this, 'synchronizeOnEditSave' ] );

			add_action( 'wpml_translations_connected', [ $this, 'synchronizeConnectedTranslations' ] );
		} elseif ( wpml_is_rest_request() ) {
			add_action( 'icl_make_duplicate', [ $this, 'synchronizeProductDuplication' ], 110, 4 );
			add_action( 'wpml_translations_connected', [ $this, 'synchronizeConnectedTranslations' ] );
		}

		add_action( 'wpml_pro_translation_completed', [ $this, 'synchronizeProductTranslation' ] );

		add_action( 'wpml_translated_posts_linked_to_term', [ $this, 'synchronizeProductsLinkedToAttributeTerm' ], 10, 3 );

		add_action( self::HOOK_SYNCHRONIZE_PRODUCT_TRANSLATIONS, [ $this, 'synchronizeProductTranslations' ], 10, 3 );
		add_action( self::HOOK_SYNCHRONIZE_PRODUCT_VARIATION_TRANSLATIONS, [ $this, 'synchronizeProductVariationTranslations' ], 10, 3 );
		add_action( self::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, [ $this, 'synchronizeProductComponent' ], 10, 4 );

		add_action( 'wpml_save_product', [ $this, 'refreshTranslationsLookupTable' ], self::PRIORITY_AFTER_WPML_PRODUCT_META_COPY, 2 );
		add_action( 'wpml_after_save_post', [ $this, 'refreshTranslationsLookupTableAfterSave' ] );

		add_action( 'woocommerce_ajax_save_product_variations', [ $this, 'synchronizeProductVariationsOnAjax' ], 11 );
		add_action( 'woocommerce_bulk_edit_variations', [ $this, 'synchronizeProductVariationsOnBulkEdit' ], 10, 3 );

		add_action( 'woocommerce_product_set_stock', [ $this, 'syncProductStock' ], self::PRIORITY_BEFORE_STOCK_EMAIL_TRIGGER );
		add_action( 'woocommerce_variation_set_stock', [ $this, 'syncProductStock' ], self::PRIORITY_BEFORE_STOCK_EMAIL_TRIGGER );
	}

	private function canRunProductSynchronization( $post ) {
		if ( ! in_array( $post->post_type, [ 'product', 'product_variation' ], true ) ) {
			return false;
		}

		if ( 'auto-draft' === $post->post_status ) {
			return false;
		}

		if ( isset( $_POST['autosave'] ) ) {
			return false;
		}

		if ( isset( $_GET['action'] ) && 'trash' === $_GET['action'] ) {
			return false;
		}

		return true;
	}

	private function isProductSynchronizationValidContext() {
		global $pagenow, $wp;
		$isDuplicating  = (bool) apply_filters( 'wpml_is_operation', false, 'make_duplicates' );
		$isApiRequest   = ! empty( $wp->query_vars['wc-api-version'] );
		$isValidContext = isCli()
			|| $isDuplicating
			|| $isApiRequest
			|| in_array( $pagenow, [ 'post.php', 'post-new.php', 'admin.php' ], true );

		return apply_filters( 'wcml_product_synchronization_on_save_is_valid_context', $isValidContext );
	}

	public function synchronizeClearedBrand( $objectId, $terms, $ttIds, $taxonomy, $append, $oldTtIds ) {
		if ( \WCML_Terms::PRODUCT_BRAND !== $taxonomy || $append || $ttIds || ! $oldTtIds ) {
			return;
		}

		if ( ! $this->sitepress->get_setting( 'sync_post_taxonomies' ) ) {
			return;
		}

		if ( apply_filters( 'wpml_is_translated_taxonomy', false, $taxonomy ) ) {
			return;
		}

		$product = get_post( $objectId );
		if ( ! $product || 'product' !== $product->post_type || ! $this->manager->isOriginalProduct( $product ) ) {
			return;
		}

		foreach ( $this->manager->getElementTranslations( $objectId ) as $translationId ) {
			if ( (int) $translationId !== (int) $objectId ) {
				wp_set_post_terms( (int) $translationId, [], $taxonomy );
			}
		}
	}

	public function synchronizeProductTranslationsOnSave( $postId, $post ) {
		if ( 'product_variation' === $post->post_type ) {
			$this->setVariationLanguageDetails( $postId, $post );
			return;
		}

		if ( ! $this->canRunProductSynchronization( $post ) ) {
			return;
		}
		if ( ! $this->isProductSynchronizationValidContext() ) {
			return;
		}

		$originalProduct = $this->manager->getOriginalProduct( $post );
		if ( $this->woocommerceWpml->is_wpml_prior_4_2() ) {
			$is_using_native_editor = ! $this->woocommerceWpml->settings['trnsl_interface'];
		} else {
			$is_using_native_editor = \WCML\TranslationPolicy\Loader::productEditor()->usesNativeEditor( (int) $originalProduct->ID );
		}

		if ( $is_using_native_editor ) {
			$this->synchronizeProductTranslationsOnSaveInNativeEditor( $postId, $post );
			return;
		}

		$this->manager->setContext( $this->getContext() );
		$this->manager->run( $post );
		$this->manager->setContext( null );
	}

	private function getContext() {
		$isUpdatingProductFromEditScreen = isset( $_POST['action'] ) && 'editpost' === sanitize_key( wp_unslash( $_POST['action'] ) );

		if ( $isUpdatingProductFromEditScreen ) {
			return Manager::CONTEXT_PRODUCT_EDIT_SCREEN_UPDATE;
		}

		return null;
	}

	private function setVariationLanguageDetails( $variationId, $variation ) {
		$productId                  = (int) $variation->post_parent;
		$productLanguage            = $this->sitepress->get_language_for_element( $productId, 'post_product' );
		if ( ! $productLanguage ) {
			return;
		}
		$productInOriginalLanguage = $this->woocommerceWpml->products->is_original_product( $productId );
		if ( ! $productInOriginalLanguage ) {
			return;
		}
		$variationLanguageDetails = $this->sitepress->get_element_language_details( $variationId, 'post_product_variation' );
		if ( ! is_object( $variationLanguageDetails ) ) {
			$this->sitepress->set_element_language_details( $variationId, 'post_product_variation', null, $productLanguage );
		}
	}

	private function synchronizeProductTranslationsOnSaveInNativeEditor( $postId, $post ) {
		$originalProduct = $this->manager->getOriginalProduct( $post );
		if ( $originalProduct->ID === $postId ) {
			$this->manager->run( $post );
			return;
		}

		$originalLanguage = $this->manager->getElementLanguage( $originalProduct->ID );
		$currentLanguage  = $this->sitepress->get_current_language();

		if ( $originalLanguage === $currentLanguage ) {
			$this->manager->run( $post );
			return;
		}

		if ( ! empty( $_POST['wp-preview'] ) ) {
			return;
		}

		$postId = apply_filters( 'wpml_object_id', $postId, 'product', false, $currentLanguage );

		$this->manager->run( $originalProduct, [ $postId ], [ $postId => $currentLanguage ] );
		if ( $postId ) {
			$this->sitepress->copy_custom_fields( $originalProduct->ID, $postId );
		}
	}

	public function synchronizeProductDuplication( $productId, $language, $duplicatedPostData, $duplicatedProductId ) {
		if ( 'product' !== $duplicatedPostData['post_type'] ) {
			return;
		}

		$product         = get_post( $productId );
		$originalProduct = $this->manager->getOriginalProduct( $product );

		CustomFieldPreferences::withModes(
			[ '_variation_description' => WPML_COPY_CUSTOM_FIELD ],
			fn() => $this->manager->runProductComponents( $originalProduct, [ $duplicatedProductId ], [ $duplicatedProductId => $language ] )
		);

		$this->notifyCopiedFieldsOfDuplicate( (int) $productId, (int) $duplicatedProductId );
	}

	private function notifyCopiedFieldsOfDuplicate( $masterId, $duplicateId ) {
		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id ASC",
				$duplicateId
			)
		);

		$valuesByKey = [];
		foreach ( (array) $rows as $row ) {
			$valuesByKey[ (string) $row->meta_key ][] = $row->meta_value;
		}
		if ( ! $valuesByKey ) {
			return;
		}

		$modes = CustomFieldPreferences::modes( array_map( 'strval', array_keys( $valuesByKey ) ) );
		foreach ( $valuesByKey as $metaKey => $values ) {
			if ( WPML_COPY_CUSTOM_FIELD === (int) ( $modes[ (string) $metaKey ] ?? WPML_IGNORE_CUSTOM_FIELD ) ) {
				do_action( 'wpml_after_copy_custom_field', $masterId, $duplicateId, (string) $metaKey, $values );
			}
		}
	}

	public function synchronizeProductsLinkedToAttributeTerm( $translatedPostIds, $termTaxonomyId, $taxonomy ) {
		if ( 0 !== strpos( (string) $taxonomy, WCTaxonomies::TAXONOMY_PREFIX_ATTRIBUTE ) ) {
			return;
		}

		foreach ( (array) $translatedPostIds as $translatedPostId ) {
			$this->synchronizeProductTranslation( (int) $translatedPostId );
		}
	}

	public function synchronizeProductTranslation( $translatedProductId ) {
		if ( 'product' !== get_post_type( $translatedProductId ) ) {
			return;
		}

		$translatedProduct = get_post( $translatedProductId );
		$originalProduct   = $this->manager->getOriginalProduct( $translatedProduct );

		if ( $originalProduct ) {
			$translationsLanguages = [
				$translatedProductId => $this->manager->getElementLanguage( $translatedProductId ),
			];
			$this->manager->runProductComponents( $originalProduct, [ $translatedProductId ], $translationsLanguages );
			$this->sitepress->copy_custom_fields( $originalProduct->ID, $translatedProductId );
		}
	}

	public function synchronizeConnectedTranslations( $data = [] ) {
		$postType = Obj::prop( 'post_type', $data );
		if ( 'product' !== $postType ) {
			return;
		}

		$newTrid      = Obj::prop( 'new_trid', $data );
		$translations = $this->sitepress->get_element_translations( $newTrid, 'post_' . $postType );
		if ( ! $translations ) {
			return;
		}

		$postId      = Obj::prop( 'post_id', $data );
		$setAsSource = Obj::prop( 'set_as_source', $data );

		remove_action( 'wpml_translations_connected', [ $this, 'synchronizeConnectedTranslations' ] );
		try {
			foreach ( $translations as $translation ) {
				if ( $setAsSource && ! $translation->original ) {
					$productId           = $postId;
					$translatedProductId = $translation->element_id;
					$language            = $translation->language_code;
					break;
				} elseif ( ! $setAsSource && $translation->original ) {
					$productId           = $translation->element_id;
					$translatedProductId = $postId;
					$language = $this->sitepress->get_language_for_element( $translatedProductId, 'post_' . $postType )
						?: $this->sitepress->get_current_language();
					break;
				}
			}

			if ( isset( $productId, $translatedProductId, $language ) ) {
				$product = get_post( $productId );
				$this->manager->runProductComponents( $product, [ $translatedProductId ], [ $translatedProductId => $language ] );
				$this->sitepress->copy_custom_fields( $productId, $translatedProductId );
				$this->woocommerceWpml->translation_editor->create_product_translation_package( $productId, $newTrid, $language, ICL_TM_COMPLETE );
			}
		} finally {
			add_action( 'wpml_translations_connected', [ $this, 'synchronizeConnectedTranslations' ] );
		}
	}

	public function synchronizeOnEditSave( $productObject ) {
		$productId       = $productObject->get_id();
		$product         = get_post( $productId );
		$isOriginal      = $this->manager->isOriginalProduct( $product );
		$originalProduct = $this->manager->getOriginalProduct( $product );
		$translations    = $this->manager->getElementTranslations( $productId );

		if ( ! $translations ) {
			return;
		}

		$this->manager->setContext( Manager::CONTEXT_PRODUCT_BULK_OR_QUICK_EDIT );

		if ( ! $isOriginal ) {
			$language = $this->manager->getElementLanguage( $productId );
			$this->manager->runProductComponents( $originalProduct, [ $productId ], [ $productId => $language ] );
		} else {
			$translationsLanguages = [];
			foreach ( $translations as $index => $translation ) {
				if ( $productId === (int) $translation ) {
					unset( $translations[ $index ] );
				} else {
					$translationsLanguages[ $translation ] = $this->manager->getElementLanguage( $translation );
				}
			}

			if ( ! empty( $translations ) ) {
				$this->manager->runProductComponents( $originalProduct, $translations, $translationsLanguages );
				$this->productsAwaitingLookupRefresh[ $productId ] = true;
			}
		}

		$this->manager->setContext( null );
	}

	public function synchronizeProductTranslations( $product, $translationsIds = [], $translationsLanguages = [] ) {
		if ( ! $this->canRunProductSynchronization( $product ) ) {
			return;
		}
		$this->manager->run( $product, $translationsIds, $translationsLanguages );
	}

	public function synchronizeProductVariationTranslations( $variation, $variationTranslations, $variationTranslationsLanguages ) {
		$this->manager->runProductVariationComponents( $variation, $variationTranslations, $variationTranslationsLanguages );
	}

	public function synchronizeProductComponent( $product, $translationsIds, $translationsLanguages, $componentName ) {
		if ( ! $this->canRunProductSynchronization( $product ) ) {
			return;
		}
		$this->manager->runComponent( $product, $translationsIds, $translationsLanguages, $componentName );
	}

	public function synchronizeProductVariationsOnAjax( $productId ) {
		$product    = get_post( $productId );
		$isOriginal = $this->manager->isOriginalProduct( $product );

		if ( ! $isOriginal ) {
			return;
		}

		$translations = $this->manager->getElementTranslations( $productId );
		if ( empty( $translations ) ) {
			return;
		}

		$translationsLanguages = [];
		foreach ( $translations as $index => $translation ) {
			if ( $productId === (int) $translation ) {
				unset( $translations[ $index ] );
			} else {
				$translationsLanguages[ $translation ] = $this->manager->getElementLanguage( $translation );
			}
		}

		$this->manager->runComponent( $product, $translations, $translationsLanguages, Store::COMPONENT_VARIATIONS );
		$this->manager->runComponent( $product, $translations, $translationsLanguages, Store::COMPONENT_ATTRIBUTES );
	}

	public function refreshTranslationsLookupTable( int $productId, bool $isPostTranslation = false ): void {
		if ( $isPostTranslation || 'product' !== get_post_type( $productId ) ) {
			return;
		}

		$wcmlDataStore = wcml_product_data_store_cpt();

		foreach ( $this->manager->getElementTranslations( $productId ) as $translationId ) {
			if ( $productId === (int) $translationId ) {
				continue;
			}

			wp_cache_delete( $translationId, 'post_meta' );
			$wcmlDataStore->update_lookup_table_data( $translationId );
		}
	}

	public function refreshTranslationsLookupTableAfterSave( $postId ): void {
		$productId = (int) $postId;
		if ( ! isset( $this->productsAwaitingLookupRefresh[ $productId ] ) ) {
			return;
		}

		unset( $this->productsAwaitingLookupRefresh[ $productId ] );
		$this->refreshTranslationsLookupTable( $productId );
	}

	public function synchronizeProductVariationsOnBulkEdit( $bulkAction, $data, $productId ) {
		$this->synchronizeProductVariationsOnAjax( $productId );
	}

	public function syncProductStock( $product ) {
		$productId    = $product->get_id();
		$translations = $this->manager->getElementTranslations( $productId, false, false );
		if ( empty( $translations ) ) {
			return;
		}

		$translationsLanguages = [];
		foreach ( $translations as $index => $translation ) {
			if ( $productId === (int) $translation ) {
				unset( $translations[ $index ] );
			} else {
				$translationsLanguages[ $translation ] = $this->manager->getElementLanguage( $translation );
			}
		}

		$this->manager->runComponent( get_post( $productId ), $translations, $translationsLanguages, Store::COMPONENT_STOCK );

		$wcml_data_store = wcml_product_data_store_cpt();
		wp_cache_delete( $productId, 'post_meta' );
		wp_cache_delete( 'product-' . $productId, 'products' );
		delete_transient( 'wc_product_children_' . $productId );
		$wcml_data_store->update_lookup_table_data( $productId );

		foreach( $translations as $translation ) {
			wp_cache_delete( $translation, 'post_meta' );
			wp_cache_delete( 'product-' . $translation, 'products' );
			delete_transient( 'wc_product_children_' . $translation );
			$wcml_data_store->update_lookup_table_data( $translation );
		}

		delete_transient( 'wc_low_stock_count' );
		delete_transient( 'wc_outofstock_count' );
	}

}
