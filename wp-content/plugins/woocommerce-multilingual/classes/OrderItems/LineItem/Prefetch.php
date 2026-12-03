<?php

namespace WCML\OrderItems\LineItem;

class Prefetch {

	public function items( array $items, $targetLanguage ) {
		$ids = [];
		foreach ( $items as $item ) {
			if ( $item instanceof \WC_Order_Item_Product ) {
				$ids[ (int) $item->get_product_id() ]   = 'product';
				$ids[ (int) $item->get_variation_id() ] = 'product_variation';
			}
		}
		unset( $ids[0] );

		if ( ! $ids ) {
			return;
		}

		global $wpml_post_translations;
		if ( is_object( $wpml_post_translations ) && method_exists( $wpml_post_translations, 'prefetch_ids' ) ) {
			$wpml_post_translations->prefetch_ids( array_keys( $ids ) );
		}

		$postIds = array_keys( $ids );
		foreach ( $ids as $id => $type ) {
			$postIds[] = (int) apply_filters( 'wpml_object_id', $id, $type, true, $targetLanguage );
		}

		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( array_unique( array_filter( $postIds ) ) ), true, true );
		}
	}
}
