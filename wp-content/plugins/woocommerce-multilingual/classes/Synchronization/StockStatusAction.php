<?php

namespace WCML\Synchronization;

use WCML\Utilities\Suspend\Filters;

class StockStatusAction {

	private $sitepress;

	private $firingIds = [];

	public function __construct( \SitePress $sitepress ) {
		$this->sitepress = $sitepress;
	}

	public function fire( $translationId, $status ) {
		if ( isset( $this->firingIds[ $translationId ] ) ) {
			return;
		}

		wp_cache_delete( $translationId, 'post_meta' );
		wp_cache_delete( 'product-' . $translationId, 'products' );
		wp_cache_delete( $translationId, 'product_cat_relationships' );
		wp_cache_delete( $translationId, 'product_tag_relationships' );

		$product = wc_get_product( $translationId );
		if ( ! $product ) {
			return;
		}

		$action = $product->is_type( 'variation' ) ? 'woocommerce_variation_set_stock_status' : 'woocommerce_product_set_stock_status';

		$this->firingIds[ $translationId ] = true;
		$suspendedFilters                  = new Filters( [ [ 'get_term', [ $this->sitepress, 'get_term_adjust_id' ], 1, 1 ] ] );
		try {
			do_action( $action, $translationId, $status, $product );
		} finally {
			$suspendedFilters->resume();
			unset( $this->firingIds[ $translationId ] );
		}
	}
}
