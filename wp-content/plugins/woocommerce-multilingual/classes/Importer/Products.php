<?php

namespace WCML\Importer;

use WCML\Synchronization\DeferredProductSync;
use WPML\LIB\WP\Hooks;
use function WPML\FP\spreadArgs;
use function WCML\functions\getId;
class Products implements \IWPML_Backend_Action {

	public function add_hooks() {
		Hooks::onAction( 'woocommerce_product_import_inserted_product_object' )
			->then( spreadArgs( [ $this, 'synchronizeProducts' ] ) );
	}

	public function synchronizeProducts( $product ) {
		$productId = getId( $product );
		do_action( 'wpml_sync_all_custom_fields', $productId );

		$parentId = $this->getParentOfVariationOfAnOriginal( (int) $productId );
		if ( $parentId ) {
			DeferredProductSync::enqueue( $parentId );
			return;
		}

		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_TRANSLATIONS, get_post( $productId ), [], [] );
	}

	private function getParentOfVariationOfAnOriginal( $productId ) {
		if ( 'product_variation' !== get_post_type( $productId ) ) {
			return 0;
		}

		$parentId = (int) wp_get_post_parent_id( $productId );
		if ( $parentId <= 0 ) {
			return 0;
		}

		global $wpml_post_translations;
		if ( $wpml_post_translations && null !== $wpml_post_translations->get_source_lang_code( $parentId ) ) {
			return 0;
		}

		return $parentId;
	}

}
