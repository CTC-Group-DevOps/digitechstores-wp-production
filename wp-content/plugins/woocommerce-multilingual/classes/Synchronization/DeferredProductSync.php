<?php

namespace WCML\Synchronization;

use WCML\Synchronization\Component\Stock;

class DeferredProductSync {

	const DRAIN_PRIORITY = 20;

	const FILTER_VALID_CONTEXT = 'wcml_product_synchronization_on_save_is_valid_context';

	private static $queue = [];

	private static $drainHooked = false;

	public static function enqueue( $productId ) {
		$productId = (int) $productId;
		if ( $productId <= 0 ) {
			return;
		}

		if ( ! apply_filters( self::FILTER_VALID_CONTEXT, true ) ) {
			return;
		}

		$originalId = self::resolveOriginal( $productId );
		if ( $originalId <= 0 ) {
			return;
		}

		self::$queue[ $originalId ] = true;

		if ( ! self::$drainHooked ) {
			add_action( 'shutdown', [ self::class, 'drain' ], self::DRAIN_PRIORITY );
			self::$drainHooked = true;
		}
	}

	public static function dequeue( $originalId ) {
		unset( self::$queue[ (int) $originalId ] );
	}

	public static function queued() {
		return array_keys( self::$queue );
	}

	public static function drain() {
		$done = [];

		Stock::deferCacheDeletes();
		try {
			while ( self::$queue ) {
				$ids         = array_keys( self::$queue );
				self::$queue = [];

				foreach ( $ids as $id ) {
					if ( isset( $done[ $id ] ) ) {
						continue;
					}
					$done[ $id ] = true;

					$product = get_post( $id );
					if ( $product ) {
						do_action( Hooks::HOOK_SYNCHRONIZE_PRODUCT_TRANSLATIONS, $product, [], [] );
					}
				}
			}
		} finally {
			Stock::flushCacheDeletes();
		}
	}

	public static function reset() {
		self::$queue       = [];
		self::$drainHooked = false;
	}

	private static function resolveOriginal( $productId ) {
		if ( 'product_variation' === get_post_type( $productId ) ) {
			$productId = (int) wp_get_post_parent_id( $productId );
			if ( $productId <= 0 ) {
				return 0;
			}
		}

		global $wpml_post_translations;
		$originalId = $wpml_post_translations ? $wpml_post_translations->get_original_element( $productId ) : null;

		return (int) ( $originalId ?: $productId );
	}
}
