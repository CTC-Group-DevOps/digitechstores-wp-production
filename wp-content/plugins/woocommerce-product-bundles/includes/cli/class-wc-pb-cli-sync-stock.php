<?php
/**
 * WC_PB_CLI_Sync_Stock class
 *
 * @package  WooCommerce Product Bundles
 * @since    7.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allows Bundle stock updates via WP-CLI.
 *
 * @class    WC_PB_CLI_Sync_Stock
 * @version  8.7.0
 */
class WC_PB_CLI_Sync_Stock {

	/**
	 * Registers the update command.
	 *
	 * @return void
	 */
	public static function register_command() {
		WP_CLI::add_command(
			'wc pb sync-stock',
			static function ( $args, $assoc_args ) {
				if ( ! isset( $assoc_args['limit'] ) ) {
					self::sync();
					return;
				}

				$raw_limit = $assoc_args['limit'];
				$limit     = is_string( $raw_limit ) || is_int( $raw_limit )
					? filter_var( $raw_limit, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) )
					: false;
				if ( false === $limit ) {
					WP_CLI::error( 'The --limit option must be a positive integer.' );
					return;
				}

				self::sync_bundles( $limit );
			},
			array(
				'shortdesc' => 'Sync stock for product bundles.',
				// Keep existing argument handling and validate only the new flag.
				'longdesc'  => "## OPTIONS\n\n[--limit=<limit>]\n: Maximum number of unsynced bundles to process.",
			)
		);
	}

	/**
	 * Sync stock for all product bundles.
	 *
	 * @return void
	 */
	public static function sync() {
		self::sync_bundles();
	}

	/**
	 * Sync stock for a batch of unsynced product bundles.
	 *
	 * @since 8.7.0
	 * @param int $limit Maximum number of bundles to process, or zero for all.
	 * @return void
	 */
	private static function sync_bundles( $limit = 0 ) {
		WP_CLI::log( 'Starting Product Bundles stock sync...' );

		$data_store = WC_Data_Store::load( 'product-bundle' );
		// The unbounded call keeps the data store's default arguments.
		$query_args = $limit ? array( array( 'limit' => $limit ) ) : array();
		$ids        = $data_store->get_bundled_items_stock_sync_status_ids( 'unsynced', ...$query_args );

		if ( empty( $ids ) ) {
			WP_CLI::success( 'No unsycned Bundles.' );
			return;
		}

		$processed_ids = array();
		$delete_ids    = array();
		foreach ( $ids as $id ) {

			$product = wc_get_product( $id );
			if ( is_a( $product, 'WC_Product' ) && $product->is_type( 'bundle' ) ) {
				$product->sync_stock();
				$processed_ids[] = $id;
			} else {
				$delete_ids[] = $id;
			}
		}

		if ( ! empty( $processed_ids ) ) {
			WP_CLI::log( sprintf( 'Synced IDs: [%s]', implode( ', ', $processed_ids ) ) );
		}

		if ( ! empty( $delete_ids ) ) {

			WP_CLI::log( sprintf( 'Discarding invalid IDs: [%s]', implode( ', ', $delete_ids ) ) );

			$data_store = WC_Data_Store::load( 'product-bundle' );
			$data_store->delete_bundled_items_stock_sync_status( $delete_ids );
		}

		WP_CLI::success( 'Task complete.' );
	}
}
