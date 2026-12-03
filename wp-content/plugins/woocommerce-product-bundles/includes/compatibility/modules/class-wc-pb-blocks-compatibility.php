<?php
/**
 * WC_PB_Blocks_Compatibility class
 *
 * @package  WooCommerce Product Bundles
 * @since    6.15.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Blocks Compatibility.
 *
 * @version 8.5.17
 */
class WC_PB_Blocks_Compatibility {

	/**
	 * Initialize.
	 *
	 * @return void
	 */
	public static function init() {

		if ( ! did_action( 'woocommerce_blocks_loaded' ) ) {
			return;
		}

		require_once WC_PB_ABSPATH . 'includes/api/class-wc-pb-store-api.php';
		require_once WC_PB_ABSPATH . 'includes/blocks/class-wc-pb-checkout-blocks-integration.php';

		WC_PB_Store_API::init();

		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'mark_product_query' ), 20 );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_in_stock_products' ), 20 );

		add_action(
			'woocommerce_blocks_cart_block_registration',
			function ( $registry ) {
				$registry->register( WC_PB_Checkout_Blocks_Integration::instance() );
			}
		);

		add_action(
			'woocommerce_blocks_mini-cart_block_registration',
			function ( $registry ) {
				$registry->register( WC_PB_Checkout_Blocks_Integration::instance() );
			}
		);

		add_action(
			'woocommerce_blocks_checkout_block_registration',
			function ( $registry ) {
				$registry->register( WC_PB_Checkout_Blocks_Integration::instance() );
			}
		);
	}

	/**
	 * Flag product block queries, so that their stock filter can be adjusted in 'pre_get_posts'.
	 *
	 * @since 8.5.17
	 *
	 * @param  mixed $query Query arguments.
	 * @return mixed
	 */
	public static function mark_product_query( $query ) {
		if ( is_array( $query ) && 'product' === ( $query['post_type'] ?? '' ) ) {
			$query['wc_pb_product_block'] = true;
		}
		return $query;
	}

	/**
	 * Exclude bundles with insufficient stock from product block queries that are filtered by stock status, but not by 'outofstock'.
	 * Bundles keep their own '_stock_status' meta; child availability is stored separately.
	 * Runs on 'pre_get_posts', as filter blocks strip the stock meta query from these arguments to count products.
	 *
	 * @since 8.5.17
	 *
	 * @param mixed $wp_query Query.
	 * @return void
	 */
	public static function filter_in_stock_products( $wp_query ) {
		if ( ! $wp_query instanceof WP_Query || ! $wp_query->get( 'wc_pb_product_block' ) ) {
			return;
		}

		$meta_query = (array) $wp_query->get( 'meta_query' );
		if ( 'OR' === strtoupper( $meta_query['relation'] ?? 'AND' ) ) {
			return;
		}

		foreach ( $meta_query as $clause ) {
			if ( ! is_array( $clause ) || '_stock_status' !== ( $clause['key'] ?? '' ) || ! in_array( strtoupper( $clause['compare'] ?? '=' ), array( '=', 'IN' ), true ) ) {
				continue;
			}
			$statuses = wp_parse_list( $clause['value'] ?? array() );
			if ( $statuses && ! in_array( 'outofstock', $statuses, true ) ) {

				/**
				 * Bundle product store behind WooCommerce's dispatcher.
				 *
				 * @var WC_Product_Bundle_Data_Store_CPT $data_store
				 */
				$data_store   = WC_Data_Store::load( 'product-bundle' );
				$excluded_ids = $data_store->get_bundled_items_stock_status_ids( 'outofstock' );
				// FilterData short-circuits WP_Query through posts_pre_query; use native stock and term APIs.
				$types        = $excluded_ids ? wp_get_object_terms( $excluded_ids, 'product_type', array( 'fields' => 'all_with_object_id' ) ) : array();
				$excluded_ids = is_wp_error( $types ) ? array() : wp_list_pluck( wp_list_filter( $types, array( 'slug' => 'bundle' ) ), 'object_id' );

				if ( $wp_query->get( 'post__in' ) ) {
					$included_ids = array_values( array_diff( $wp_query->get( 'post__in' ), $excluded_ids ) );
					$wp_query->set( 'post__in', $included_ids ? $included_ids : array( 0 ) );
				} else {
					$wp_query->set( 'post__not_in', array_unique( array_merge( (array) $wp_query->get( 'post__not_in' ), $excluded_ids ) ) );
				}
				return;
			}
		}
	}
}

WC_PB_Blocks_Compatibility::init();
