<?php

namespace WCML\Synchronization;

class TranslationPriceData {

	private static $deferred = 0;

	private static $recorded = [];

	public static function defer() {
		self::$deferred++;
	}

	public static function resume() {
		self::$deferred = max( 0, self::$deferred - 1 );
		if ( self::$deferred ) {
			return [];
		}

		$recorded       = array_keys( self::$recorded );
		self::$recorded = [];

		return $recorded;
	}

	public static function refresh( $productId ) {
		$productId = (int) $productId;
		if ( ! $productId ) {
			return;
		}

		wp_cache_delete( $productId, 'post_meta' );

		$product = wc_get_product( $productId );
		if ( $product instanceof \WC_Product_Variable && ! self::priceRowsMatchVariations( $product, $productId ) ) {
			$product->get_data_store()->sync_price( $product );
			return;
		}

		wcml_product_data_store_cpt()->update_lookup_table_data( $productId );
	}

	private static function priceRowsMatchVariations( $product, $productId ) {
		if ( metadata_exists( 'post', $productId, '_regular_price' ) || metadata_exists( 'post', $productId, '_sale_price' ) ) {
			return false;
		}

		$childIds       = array_map( 'intval', (array) $product->get_visible_children() );
		$variationPrice = [];
		if ( $childIds ) {
			foreach ( $childIds as $childId ) {
				wp_cache_delete( $childId, 'post_meta' );
			}
			update_meta_cache( 'post', $childIds );
			foreach ( $childIds as $childId ) {
				$variationPrice = array_merge( $variationPrice, (array) get_post_meta( $childId, '_price', false ) );
			}
		}

		return self::distinctPrices( $variationPrice ) === self::distinctPrices( (array) get_post_meta( $productId, '_price', false ) );
	}

	private static function distinctPrices( $prices ) {
		$prices = array_values( array_unique( array_filter( array_map( 'strval', $prices ), 'strlen' ) ) );
		sort( $prices, SORT_NUMERIC );

		return $prices;
	}

	public static function clearAndRefresh( $productIds ) {
		foreach ( array_unique( array_map( 'intval', $productIds ) ) as $productId ) {
			if ( ! $productId ) {
				continue;
			}
			if ( self::$deferred ) {
				self::$recorded[ $productId ] = true;
				continue;
			}
			wc_delete_product_transients( $productId );
			self::refresh( $productId );
		}
	}
}
