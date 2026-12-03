<?php

use WCML\Utilities\DB;
use WPML\FP\Fns;
use WPML\FP\Maybe;
use WPML\FP\Obj;
use WCML\Utilities\Resources;
use function WPML\FP\invoke;

class WCML_Custom_Prices {

	const CACHE_GROUP = 'product_custom_prices';

	const PRICE_META_PREFIXES = [ '_price', '_regular_price', '_sale_price', '_wcml_schedule', '_min_variation', '_max_variation' ];

	const PRIORITY_AFTER_WC_APPLIES_SALE = 11;

	private $woocommerce_wpml;
	private $wpdb;

	private $product_ids_with_custom_prices = [];

	public function __construct( woocommerce_wpml $woocommerce_wpml, wpdb $wpdb ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->wpdb             = $wpdb;
	}

	public function add_hooks() {
		add_filter( 'init', [ $this, 'custom_prices_init' ] );

		add_action( 'added_post_meta', [ $this, 'clear_cache_on_price_meta_write' ], 10, 3 );
		add_action( 'updated_post_meta', [ $this, 'clear_cache_on_price_meta_write' ], 10, 3 );
		add_action( 'deleted_post_meta', [ $this, 'clear_cache_on_price_meta_write' ], 10, 3 );
		add_action( 'before_delete_post', [ $this, 'clear_cache_on_product_delete' ] );
	}

	public function custom_prices_init() {

		if ( is_admin() ) {
			add_action( 'woocommerce_ajax_save_product_variations', [ $this, 'sync_product_variations_custom_prices_on_ajax' ] );

			add_action( 'save_post_product', [ $this, 'save_custom_prices' ] );
			add_action( 'save_post_product_variation', [ $this, 'sync_product_variations_custom_prices' ] );
			add_action( 'woocommerce_variation_options', [ $this, 'add_individual_variation_nonce' ], 10, 3 );

			add_action( 'woocommerce_product_options_pricing', [ $this, 'woocommerce_product_options_custom_pricing' ] );
			add_action( 'woocommerce_product_after_variable_attributes', [ $this, 'woocommerce_product_after_variable_attributes_custom_pricing' ], 10, 3 );

		} else {
			add_filter( 'woocommerce_product_is_on_sale', [ $this, 'filter_product_is_on_sale' ], 10, 2 );
			add_filter( 'woocommerce_variation_prices', [ $this, 'exclude_hidden_variation_prices_from_prices' ], 10, 2 );
			add_filter( 'woocommerce_variable_price_html', [ $this, 'hide_price_html_without_visible_variations' ], 10, 2 );
		}

		add_action( 'woocommerce_variation_is_visible', [ $this, 'filter_product_variations_with_custom_prices' ], 10, 2 );

		add_filter( 'loop_shop_post_in', [ $this, 'filter_products_with_custom_prices' ], 100 );
		add_filter( 'woocommerce_related_products', [ $this, 'filter_related_products_with_custom_prices' ] );
		add_filter( 'woocommerce_shortcode_products_query', [ $this, 'filter_shortcode_products_query' ] );
		add_action( 'parse_query', [ $this, 'filter_block_product_grid_query' ] );
		add_filter( 'query_loop_block_query_vars', [ $this, 'filter_product_collection_query_vars' ], 20, 2 );
		add_filter( 'woocommerce_is_purchasable', [ $this, 'check_product_with_custom_prices' ], 10, 2 );

		add_action( 'wc_after_products_starting_sales', [ $this, 'maybe_set_sale_prices' ] );
		add_action( 'wc_after_products_ending_sales', [ $this, 'maybe_remove_sale_prices' ] );
		add_action( 'wc_product_start_scheduled_sale', [ $this, 'set_sale_prices_on_product_sale_start' ], self::PRIORITY_AFTER_WC_APPLIES_SALE );
		add_action( 'wc_product_end_scheduled_sale', [ $this, 'remove_sale_prices_on_product_sale_end' ], self::PRIORITY_AFTER_WC_APPLIES_SALE );
	}

	public function add_individual_variation_nonce( $loop, $variation_data, $variation ) {

		wp_nonce_field( 'wcml_save_custom_prices_variation_' . $variation->ID, '_wcml_custom_prices_variation_' . $variation->ID . '_nonce' );

	}

	public function get_product_custom_prices( $product_id, $currency = false ) {
		if ( empty( $currency ) ) {
			$currency = $this->woocommerce_wpml->multi_currency->get_client_currency();
		}

		if ( wcml_get_woocommerce_currency_option() === $currency ) {
			return false;
		}

		$original_product_id = $this->woocommerce_wpml->products->get_original_product_id( $product_id );
		$cache_key           = $original_product_id . '_' . $currency;
		$cache_found         = false;
		$cache_custom_prices = $this->read_cache( $cache_key, $cache_found );
		if ( $cache_found ) {
			return $cache_custom_prices;
		}

		$product_meta  = get_post_custom( $original_product_id );
		$custom_prices = [];

		if ( ! empty( $product_meta['_wcml_custom_prices_status'][0] ) ) {
			foreach ( wcml_price_custom_fields( $product_id ) as $key ) {
				if ( isset( $product_meta[ $key . '_' . $currency ][0] ) ) {
					$custom_prices[ $key ] = $product_meta[ $key . '_' . $currency ][0];
				}
			}
		}

		if ( ! isset( $custom_prices['_price'] ) ) {
			wp_cache_set( $cache_key, false, self::CACHE_GROUP );

			return false;
		}

		$current__price_value = $custom_prices['_price'];

		if ( $this->is_date_range_set( $product_meta, $currency ) && ! $this->is_on_sale_date_range( $product_meta, $currency ) ) {
			$custom_prices['_sale_price'] = '';
			$custom_prices['_price']      = $custom_prices['_regular_price'];
		}

		if ( $custom_prices['_price'] !== $current__price_value ) {
			update_post_meta( $product_id, '_price_' . $currency, $custom_prices['_price'] );
		}

		if ( ! empty( $product_meta['_min_variation_price'] ) && is_array( $product_meta['_min_variation_price'] ) && $product_meta['_min_variation_price'] !== [ '' ] ) {

			static $product_min_max_prices = [];

			if ( ! isset( $product_min_max_prices[ $product_id ] ) && 'product' === get_post_type( $product_id ) ) {

				$product_min_max_prices[ $product_id ] = [];

				$variation_ids = $this->wpdb->get_col( $this->wpdb->prepare( "SELECT ID FROM {$this->wpdb->posts} WHERE post_parent = %d", $product_id ) );

				$rows = $this->wpdb->get_results(
					"SELECT post_id, meta_key, meta_value FROM {$this->wpdb->postmeta}
					WHERE meta_key IN ('_price', '_regular_price', '_sale_price', '_price_$currency', '_regular_price_$currency', '_sale_price_$currency')
						AND post_id IN (" . DB::prepareIn( $variation_ids, '%d' ) . ')'
				);

				$extractPricesByType = function( $rows, $key ) use ( $currency, $variation_ids ) {
					$prices   = wp_list_pluck( wp_list_filter( $rows, [ 'meta_key' => $key . '_' . $currency ] ), 'meta_value', 'post_id' );
					$defaults = wp_list_pluck( wp_list_filter( $rows, [ 'meta_key' => $key ] ), 'meta_value', 'post_id' );

					foreach ( $variation_ids as $id ) {
						if ( empty( $prices[ $id ] ) && isset( $defaults[ $id ] ) ) {
							$prices[ $id ] = apply_filters( 'wcml_raw_price_amount', $defaults[ $id ] );
						}
					}

					return $prices;
				};

				$regular_prices = $extractPricesByType( $rows, '_regular_price' );
				$sale_prices    = $extractPricesByType( $rows, '_sale_price' );
				$prices         = $extractPricesByType( $rows, '_price' );

				if ( ! empty( $regular_prices ) ) {
					$product_min_max_prices[ $product_id ]['_min_variation_regular_price'] = min( $regular_prices );
					$product_min_max_prices[ $product_id ]['_max_variation_regular_price'] = max( $regular_prices );
				}

				if ( ! empty( $sale_prices ) ) {
					$product_min_max_prices[ $product_id ]['_min_variation_sale_price'] = min( $sale_prices );
					$product_min_max_prices[ $product_id ]['_max_variation_sale_price'] = max( $sale_prices );
				}

				if ( ! empty( $prices ) ) {
					$product_min_max_prices[ $product_id ]['_min_variation_price'] = min( $prices );
					$product_min_max_prices[ $product_id ]['_max_variation_price'] = max( $prices );
				}
			}

			if ( isset( $product_min_max_prices[ $product_id ]['_min_variation_regular_price'] ) ) {
				$custom_prices['_min_variation_regular_price'] = $product_min_max_prices[ $product_id ]['_min_variation_regular_price'];
			}

			if ( isset( $product_min_max_prices[ $product_id ]['_max_variation_regular_price'] ) ) {
				$custom_prices['_max_variation_regular_price'] = $product_min_max_prices[ $product_id ]['_max_variation_regular_price'];
			}

			if ( isset( $product_min_max_prices[ $product_id ]['_min_variation_sale_price'] ) ) {
				$custom_prices['_min_variation_sale_price'] = $product_min_max_prices[ $product_id ]['_min_variation_sale_price'];
			}
			if ( isset( $product_min_max_prices[ $product_id ]['_max_variation_sale_price'] ) ) {
				$custom_prices['_max_variation_sale_price'] = $product_min_max_prices[ $product_id ]['_max_variation_sale_price'];
			}

			if ( isset( $product_min_max_prices[ $product_id ]['_min_variation_price'] ) ) {
				$custom_prices['_min_variation_price'] = $product_min_max_prices[ $product_id ]['_min_variation_price'];
			}
			if ( isset( $product_min_max_prices[ $product_id ]['_max_variation_price'] ) ) {
				$custom_prices['_max_variation_price'] = $product_min_max_prices[ $product_id ]['_max_variation_price'];
			}
		}

		$custom_prices = apply_filters( 'wcml_product_custom_prices', $custom_prices, $product_id, $currency );

		wp_cache_set( $cache_key, $custom_prices, self::CACHE_GROUP );

		return $custom_prices;
	}

	protected function read_cache( $key, &$found ) {
		$hit   = false;
		$value = wp_cache_get( $key, self::CACHE_GROUP, false, $hit );
		$found = (bool) $hit;

		return $value;
	}

	public function clear_product_custom_prices_cache( $product_id ) {
		$this->product_ids_with_custom_prices = [];

		if ( ! $this->woocommerce_wpml->multi_currency instanceof WCML_Multi_Currency ) {
			return;
		}

		$original_product_id = $this->woocommerce_wpml->products->get_original_product_id( $product_id );

		foreach ( array_keys( $this->woocommerce_wpml->multi_currency->get_currencies() ) as $currency ) {
			wp_cache_delete( $original_product_id . '_' . $currency, self::CACHE_GROUP );
		}
	}

	public function clear_cache_on_price_meta_write( $meta_id, $object_id, $meta_key ) {
		if ( ! $this->is_price_meta_key( (string) $meta_key ) ) {
			return;
		}

		$post_type = get_post_type( $object_id );

		if ( 'product' === $post_type ) {
			$this->clear_product_custom_prices_cache( $object_id );
		} elseif ( 'product_variation' === $post_type ) {
			$this->clear_product_custom_prices_cache( $object_id );
			$parent_id = wp_get_post_parent_id( $object_id );
			if ( $parent_id ) {
				$this->clear_product_custom_prices_cache( $parent_id );
			}
		}
	}

	public function clear_cache_on_product_delete( $post_id ) {
		if ( in_array( get_post_type( $post_id ), [ 'product', 'product_variation' ], true ) ) {
			$this->clear_product_custom_prices_cache( $post_id );
		}
	}

	private function is_price_meta_key( $meta_key ) {
		if ( '_wcml_custom_prices_status' === $meta_key ) {
			return true;
		}

		foreach ( self::PRICE_META_PREFIXES as $prefix ) {
			if ( 0 === strpos( $meta_key, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	public function get_sale_price_dates_in_currency( $product_id, $currency ) {
		if ( wcml_get_woocommerce_currency_option() === $currency ) {
			return null;
		}

		$original_product_id = $this->woocommerce_wpml->products->get_original_product_id( $product_id );

		if ( ! get_post_meta( $original_product_id, '_wcml_custom_prices_status', true ) ) {
			return null;
		}

		$date_from = get_post_meta( $original_product_id, '_sale_price_dates_from_' . $currency, true );
		$date_to   = get_post_meta( $original_product_id, '_sale_price_dates_to_' . $currency, true );

		if ( ! $date_from && ! $date_to ) {
			return null;
		}

		return [
			'_sale_price_dates_from' => $date_from,
			'_sale_price_dates_to'   => $date_to ? (string) $this->get_end_of_day( (int) $date_to ) : $date_to,
		];
	}

	private function is_date_range_set( $product_meta, $currency ) {

		$get_currency_schedule = function ( $suffix ) use ( $product_meta ) {
			return Obj::path( [
					'_sale_price_dates_from' . $suffix,
					0
				], $product_meta ) || Obj::path( [ '_sale_price_dates_to' . $suffix, 0 ], $product_meta );
		};

		return $get_currency_schedule( '' ) || $get_currency_schedule( "_$currency" );
	}

	private function is_on_sale_date_range( $product_meta, $currency ) {
		$own    = $this->get_sale_date( $product_meta, '_sale_price_dates_from_' . $currency )
			|| $this->get_sale_date( $product_meta, '_sale_price_dates_to_' . $currency );
		$suffix = $own ? '_' . $currency : '';
		$from   = $this->get_sale_date( $product_meta, '_sale_price_dates_from' . $suffix );
		$to     = $this->get_sale_date( $product_meta, '_sale_price_dates_to' . $suffix );
		$to     = $own ? $this->get_end_of_day( $to ) : $to;
		$now    = current_time( 'timestamp' );

		return ( ! $from || $now >= $from ) && ( ! $to || $now <= $to );
	}

	private function get_end_of_day( $timestamp ) {
		return $timestamp && 0 === $timestamp % DAY_IN_SECONDS ? $timestamp + DAY_IN_SECONDS - 1 : $timestamp;
	}

	private function get_sale_date( $product_meta, $key ) {
		return (int) Obj::pathOr( 0, [ $key, 0 ], $product_meta );
	}

	public function woocommerce_product_options_custom_pricing() {
		global $pagenow;

		$this->load_custom_prices_js_css();

		if ( ( isset( $_GET['post'] ) && ( get_post_type( $_GET['post'] ) !== 'product' || ! $this->woocommerce_wpml->products->is_original_product( $_GET['post'] ) ) ) ||
			( isset( $_GET['post_type'] ) && $_GET['post_type'] === 'product' && isset( $_GET['source_lang'] ) ) ) {
			return;
		}

		$product_id = 'new';

		if ( $pagenow === 'post.php' && isset( $_GET['post'] ) && get_post_type( $_GET['post'] ) == 'product' ) {
			$product_id = $_GET['post'];
		}

		$this->custom_pricing_output( $product_id );

		do_action( 'wcml_after_custom_prices_block', $product_id );

		wp_nonce_field( 'wcml_save_custom_prices', '_wcml_custom_prices_nonce' );

	}

	public function woocommerce_product_after_variable_attributes_custom_pricing( $loop, $variation_data, $variation ) {

		if ( $this->woocommerce_wpml->products->is_original_product( $variation->post_parent ) ) {

			echo '<tr><td>';
			$this->custom_pricing_output( $variation->ID );
			echo '</td></tr>';

		}

	}

	private function load_custom_prices_js_css() {
		wp_register_style( 'wpml-wcml-prices', WCML_PLUGIN_URL . '/res/css/wcml-prices.css', null, Resources::getAssetVersion( '/res/css/wcml-prices.css' ) );
		wp_register_script( 'wcml-tm-scripts-prices', WCML_PLUGIN_URL . '/res/js/prices' . WCML_JS_MIN . '.js', [ 'jquery' ], Resources::getAssetVersion( '/res/js/prices' . WCML_JS_MIN . '.js' ), true );

		wp_enqueue_style( 'wpml-wcml-prices' );
		wp_enqueue_script( 'wcml-tm-scripts-prices' );
	}

	private function custom_pricing_output( $post_id = false ) {

		$custom_prices_ui = new WCML_Custom_Prices_UI( $this->woocommerce_wpml, $post_id );
		$custom_prices_ui->show();

	}

	public function check_product_with_custom_prices( $is_purchasable, WC_Product $product ) {

		if ( $this->is_filtering_products_with_custom_prices_enabled() && is_product() ) {

			$original_id = $this->woocommerce_wpml->products->get_original_product_id( $product->get_id() );

			if (
				! $this->is_custom_prices_set_for_product( $original_id ) &&
				! $this->has_purchasable_variation_with_custom_prices( $original_id, $product )
			) {
				return false;
			}
		}

		return $is_purchasable;
	}

	private function has_purchasable_variation_with_custom_prices( $original_id, WC_Product $product ) {
		if ( ! $this->woocommerce_wpml->products->is_variable_product( $original_id ) ) {
			return false;
		}

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if (
				$variation &&
				$variation->is_purchasable() &&
				$this->is_custom_prices_set_for_product( $this->woocommerce_wpml->products->get_original_product_id( $variation_id ) )
			) {
				return true;
			}
		}

		return false;
	}

	public function filter_product_variations_with_custom_prices( $is_visible, $variation_id ) {
		$is_product = is_product() || 'product_variation' === get_post_type( $variation_id );

		if ( $this->is_filtering_products_with_custom_prices_enabled() && $is_product ) {

			$orig_child_id = $this->woocommerce_wpml->products->get_original_product_id( $variation_id );

			if ( ! $this->is_custom_prices_set_for_product( $orig_child_id ) ) {
				return false;
			}
		}

		return $is_visible;
	}

	public function filter_products_with_custom_prices( $filtered_posts ) {

		if ( $this->is_filtering_products_with_custom_prices_enabled() ) {

			$matched_products = $this->get_product_ids_with_custom_prices();

			if ( sizeof( $filtered_posts ) == 0 ) {
				$filtered_posts   = $matched_products;
				$filtered_posts[] = 0;
			} else {
				$filtered_posts   = array_intersect( $filtered_posts, $matched_products );
				$filtered_posts[] = 0;
			}
		}

		return $filtered_posts;
	}

	public function get_product_ids_with_custom_prices() {

		$client_currency = $this->woocommerce_wpml->multi_currency->get_client_currency();

		if ( isset( $this->product_ids_with_custom_prices[ $client_currency ] ) ) {
			return $this->product_ids_with_custom_prices[ $client_currency ];
		}

		$matched_products = [];
		$matched_products_query = $this->wpdb->get_results(
			"
			SELECT DISTINCT ID, post_parent, post_type FROM {$this->wpdb->posts}
			INNER JOIN {$this->wpdb->postmeta} ON ID = post_id
			WHERE post_type IN ( 'product', 'product_variation' ) AND post_status = 'publish' AND meta_key = '_wcml_custom_prices_status' AND meta_value = 1
		",
			OBJECT_K
		);

		if ( $matched_products_query ) {

			remove_filter( 'get_post_metadata', [ $this->woocommerce_wpml->multi_currency->prices, 'product_price_filter' ], 10 );
			foreach ( $matched_products_query as $product ) {
				if ( ! get_post_meta( $product->ID, '_price_' . $client_currency, true ) ) {
					continue;
				}
				if ( 'product' === $product->post_type ) {
					$matched_products[] = apply_filters( 'wpml_object_id', $product->ID, 'product', true );
				}
				if ( $product->post_parent > 0 && ! in_array( (int) $product->post_parent, array_map( 'intval', $matched_products ), true ) ) {
					$matched_products[] = apply_filters( 'wpml_object_id', $product->post_parent, get_post_type( $product->post_parent ), true );
				}
			}
			$groupedProducts = [];

			$groupedProductRawData = $this->wpdb->get_results(
				"SELECT post_id, meta_value
				 FROM {$this->wpdb->postmeta}
				 INNER JOIN {$this->wpdb->posts} ON {$this->wpdb->postmeta}.post_id = {$this->wpdb->posts}.ID
				 WHERE meta_key = '_children' AND {$this->wpdb->posts}.post_type = 'product' AND {$this->wpdb->posts}.post_status = 'publish'"
			);

			foreach ( $groupedProductRawData as $rawData ) {
				$ProductChildIdsRaw = \WCML\Utilities\SerializedMeta::decode( $rawData->meta_value );

				if ( ! is_array( $ProductChildIdsRaw ) || empty( $ProductChildIdsRaw ) ) {
					continue;
				}

				$AllProductChildrenHaveCustomPrices = true;

				foreach ( $ProductChildIdsRaw as $ProductChildId ) {
					if ( ! in_array( (int) $ProductChildId, array_map( 'intval', $matched_products ), true ) ) {
						$AllProductChildrenHaveCustomPrices = false;
						break;
					}
				}

				if ( $AllProductChildrenHaveCustomPrices ) {
					$groupedProducts[] = $rawData->post_id;
				}
			}

			$matched_products = array_merge( $matched_products, $groupedProducts );

			add_filter( 'get_post_metadata', [ $this->woocommerce_wpml->multi_currency->prices, 'product_price_filter' ], 10, 4 );
		}

		$this->product_ids_with_custom_prices[ $client_currency ] = $matched_products;

		return $matched_products;
	}

	public function filter_related_products_with_custom_prices( $related_products ) {

		if ( $this->is_filtering_products_with_custom_prices_enabled() ) {
			$related_products = array_values( array_intersect( $related_products, $this->get_product_ids_with_custom_prices() ) );
		}

		return $related_products;
	}

	public function filter_shortcode_products_query( $query_args ) {

		if ( $this->is_filtering_products_with_custom_prices_enabled() ) {
			$query_args['post__in'] = $this->restrict_ids_to_custom_prices( isset( $query_args['post__in'] ) ? (array) $query_args['post__in'] : [] );
		}

		return $query_args;
	}

	public function filter_block_product_grid_query( $query ) {

		if (
			$query instanceof \Automattic\WooCommerce\Blocks\Utils\BlocksWpQuery &&
			$this->is_filtering_products_with_custom_prices_enabled()
		) {
			$query->query_vars['post__in'] = $this->restrict_ids_to_custom_prices( isset( $query->query_vars['post__in'] ) ? (array) $query->query_vars['post__in'] : [] );
		}
	}

	public function filter_product_collection_query_vars( $query, $block = null ) {

		$is_product_collection = $block && ! empty( $block->context['query']['isProductCollectionBlock'] );

		if ( $is_product_collection && $this->is_filtering_products_with_custom_prices_enabled() ) {
			$query['post__in'] = $this->restrict_ids_to_custom_prices( isset( $query['post__in'] ) ? (array) $query['post__in'] : [] );
		}

		return $query;
	}

	private function restrict_ids_to_custom_prices( array $ids ) {

		$matched = array_map( 'intval', $this->get_product_ids_with_custom_prices() );

		if ( empty( $ids ) ) {
			return empty( $matched ) ? [ 0 ] : $matched;
		}

		$ids = array_values( array_intersect( array_map( 'intval', $ids ), $matched ) );

		return empty( $ids ) ? [ 0 ] : $ids;
	}

	public function exclude_hidden_variation_prices_from_prices( $prices_array, $product ) {
		if ( ! $this->is_filtering_products_with_custom_prices_enabled() ) {
			return $prices_array;
		}

		$visible_prices = $this->get_visible_variation_prices( $prices_array, $product );

		return empty( $visible_prices['price'] ) ? $prices_array : $visible_prices;
	}

	public function hide_price_html_without_visible_variations( $price_html, $product ) {
		if ( ! $this->is_filtering_products_with_custom_prices_enabled() ) {
			return $price_html;
		}

		$visible_prices = $this->get_visible_variation_prices( $product->get_variation_prices( true ), $product );

		return empty( $visible_prices['price'] ) ? '' : $price_html;
	}

	private function get_visible_variation_prices( $prices_array, $product ) {
		foreach ( $prices_array['price'] as $variation_id => $price ) {
			if ( ! apply_filters( 'woocommerce_variation_is_visible', true, $variation_id, $product->get_id() ) ) {
				unset( $prices_array['price'][ $variation_id ] );
				unset( $prices_array['regular_price'][ $variation_id ] );
				unset( $prices_array['sale_price'][ $variation_id ] );
			}
		}

		return $prices_array;
	}

	private function is_filtering_products_with_custom_prices_enabled() {

		return wcml_is_multi_currency_on() &&
		       isset( $this->woocommerce_wpml->settings['display_custom_prices'] ) &&
		       $this->woocommerce_wpml->settings['display_custom_prices'] &&
		       $this->woocommerce_wpml->multi_currency->get_client_currency() !== wcml_get_woocommerce_currency_option();
	}

	public function save_custom_prices( $post_id ) {
		if ( WCML_MULTI_CURRENCIES_INDEPENDENT !== $this->woocommerce_wpml->settings['enable_multi_currency'] ) {
			return;
		}

		$nonce = filter_input( INPUT_POST, '_wcml_custom_prices_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( isset( $_POST['_wcml_custom_prices'] ) && isset( $nonce ) && wp_verify_nonce( $nonce, 'wcml_save_custom_prices' ) ) {
			$original_product_id = $this->woocommerce_wpml->products->get_original_product_id( $post_id );
			if ( empty( $original_product_id ) ) {
				return;
			}

			$this->save_custom_prices_without_post_form( $original_product_id, $_POST );
		}
	}

	public function save_custom_prices_on_rest( $post_id, $wpRestRequest ) {
		if ( WCML_MULTI_CURRENCIES_INDEPENDENT !== $this->woocommerce_wpml->settings['enable_multi_currency'] ) {
			return;
		}

		$original_product_id = $this->woocommerce_wpml->products->get_original_product_id( $post_id );
		if ( empty( $original_product_id ) ) {
			return;
		}

		$rest2post = [];

		$rest2post['_wcml_custom_prices'] = [
			$original_product_id => null,
			'new'    => null
		];

		$rest2post['_custom_sale_price']            = [];
		$rest2post['_custom_regular_price']         = [];
		$rest2post['_wcml_schedule']                = [];
		$rest2post['_custom_sale_price_dates_from'] = [];
		$rest2post['_custom_sale_price_dates_to']   = [];
		if( isset( $wpRestRequest['custom_prices'] ) && is_array( $wpRestRequest['custom_prices'] ) ) {
			foreach ( $wpRestRequest['custom_prices'] as $code => $currency ) {
				$rest2post['_wcml_custom_prices']['new'] = (int) true;

				$rest2post['_custom_regular_price'][ $code ]         = $currency['regular_price'] ?? null;
				$rest2post['_custom_sale_price'][ $code ]            = $currency['sale_price'] ?? null;
				$rest2post['_wcml_schedule'][ $code ]                = null;
				$rest2post['_custom_sale_price_dates_from'][ $code ] = null;
				$rest2post['_custom_sale_price_dates_to'][ $code ]   = null;
			}
		}

		$this->save_custom_prices_without_post_form( $original_product_id, $rest2post );
	}

	private function save_custom_prices_without_post_form( $post_id, array $formPostData ) {
		if ( WCML_MULTI_CURRENCIES_INDEPENDENT !== $this->woocommerce_wpml->settings['enable_multi_currency'] ) {
			return;
		}

		if ( ! $this->woocommerce_wpml->products->is_variable_product( $post_id ) ) {
			if ( isset( $formPostData['_wcml_custom_prices'][ $post_id ] ) || isset( $formPostData['_wcml_custom_prices']['new'] ) ) {
				$wcml_custom_prices_option = $formPostData['_wcml_custom_prices'][ $post_id ] ?? $formPostData['_wcml_custom_prices']['new'];
			} else {
				$current_option            = get_post_meta( $post_id, '_wcml_custom_prices_status', true );
				$wcml_custom_prices_option = $current_option ?: 0;
			}
			update_post_meta( $post_id, '_wcml_custom_prices_status', $wcml_custom_prices_option );

			if ( $wcml_custom_prices_option == 1 ) {
				$currencies = $this->woocommerce_wpml->multi_currency->get_currencies();
				foreach ( $currencies as $code => $currency ) {
					if( !isset( $formPostData['_custom_regular_price'][ $code ] ) ) {
						continue;
					}

					$sale_price    = wc_format_decimal( $formPostData['_custom_sale_price'][ $code ] ?? null );
					$regular_price = wc_format_decimal( $formPostData['_custom_regular_price'][ $code ] );
					$schedule      = $formPostData['_wcml_schedule'][ $code ];
					$date_from     = $schedule && isset( $formPostData['_custom_sale_price_dates_from'][ $code ] ) ? strtotime( $formPostData['_custom_sale_price_dates_from'][ $code ] ) : '';
					$date_to       = $schedule && isset( $formPostData['_custom_sale_price_dates_to'][ $code ] ) ? $this->get_end_of_day( strtotime( $formPostData['_custom_sale_price_dates_to'][ $code ] ) ) : '';

					$custom_prices = apply_filters(
						'wcml_update_custom_prices_values',
						[
							'_regular_price'         => $regular_price,
							'_sale_price'            => $sale_price,
							'_wcml_schedule'         => $schedule,
							'_sale_price_dates_from' => $date_from,
							'_sale_price_dates_to'   => $date_to,
						],
						$code,
						$post_id
					);
					$product_price = $this->update_custom_prices( $post_id, $custom_prices, $code );

					do_action( 'wcml_after_save_custom_prices', $post_id, $product_price, $custom_prices, $code );
				}
			}
		}
	}

	public function update_custom_prices( $post_id, $custom_prices, $code ) {
		$defaults = [
			'_sale_price_dates_to'   => '',
			'_sale_price_dates_from' => '',
			'_sale_price'            => '',
		];

		$custom_prices = array_merge( $defaults, $custom_prices );

		foreach ( $custom_prices as $custom_price_key => $custom_price_value ) {
			update_post_meta( $post_id, $custom_price_key . '_' . $code, $custom_price_value );
		}

		if ( $this->is_sale_price_valid( $custom_prices ) ) {
			$price = stripslashes( $custom_prices['_sale_price'] );
		} else {
			$price = stripslashes( $custom_prices['_regular_price'] );
			$this->validate_and_update_sale_price_dates( $post_id, $code, $custom_prices );
		}

		$price = $price ?: null;
		update_post_meta( $post_id, '_price_' . $code, $price );
		do_action( 'wcml_after_save_custom_prices', $post_id, $price, $custom_prices, $code );

		return $price;
	}

	private function validate_and_update_sale_price_dates( $post_id, $code, array $custom_prices ) {
		$date_from = $custom_prices['_sale_price_dates_from'];
		$date_to   = $custom_prices['_sale_price_dates_to'];
		if ( $date_to ) {
			if ( $date_to < strtotime( 'NOW', current_time( 'timestamp' ) ) ) {
				update_post_meta( $post_id, '_sale_price_dates_from_' . $code, '' );
				update_post_meta( $post_id, '_sale_price_dates_to_' . $code, '' );
			} elseif ( ! $date_from ) {
				update_post_meta(
					$post_id,
					'_sale_price_dates_from_' . $code,
					strtotime( 'NOW', current_time( 'timestamp' ) )
				);
			}
		}
	}

	protected function is_sale_price_valid( array $custom_prices ) {
		$sale_price_dates_from = $custom_prices['_sale_price_dates_from'];
		$sale_price_dates_to   = $custom_prices['_sale_price_dates_to'];
		$not_depend_on_date    = $sale_price_dates_to === '' && $sale_price_dates_from === '';
		$valid_sale_date       = $sale_price_dates_from < strtotime( 'NOW', current_time( 'timestamp' ) );

		return $custom_prices['_sale_price'] !== '' && ( $not_depend_on_date || $valid_sale_date );
	}

	public function sync_product_variations_custom_prices_on_ajax( $product_id ) {
		Maybe::fromNullable( wc_get_product( $product_id ) )
			->map( invoke( 'get_children' ) )
			->map( Fns::map( [ $this, 'sync_product_variations_custom_prices' ] ) );
	}

	public function sync_product_variations_custom_prices( $product_id ) {

		if ( isset( $_POST['_wcml_custom_prices'][ $product_id ] ) ) {

			$nonce = filter_input( INPUT_POST, '_wcml_custom_prices_variation_' . $product_id . '_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
			if ( isset( $_POST['_wcml_custom_prices'][ $product_id ] ) && isset( $nonce ) && wp_verify_nonce( $nonce, 'wcml_save_custom_prices_variation_' . $product_id ) ) {
				update_post_meta( $product_id, '_wcml_custom_prices_status', $_POST['_wcml_custom_prices'][ $product_id ] );
				$currencies = $this->woocommerce_wpml->multi_currency->get_currencies();

				if ( $_POST['_wcml_custom_prices'][ $product_id ] == 1 ) {
					foreach ( $currencies as $code => $currency ) {
						$sale_price    = wc_format_decimal( $_POST['_custom_variation_sale_price'][ $code ][ $product_id ] );
						$regular_price = wc_format_decimal( $_POST['_custom_variation_regular_price'][ $code ][ $product_id ] );
						$date_from     = strtotime( $_POST['_custom_variation_sale_price_dates_from'][ $code ][ $product_id ] );
						$date_to       = isset( $_POST['_custom_variation_sale_price_dates_to'][ $code ][ $product_id ] ) ? $this->get_end_of_day( strtotime( sanitize_text_field( wp_unslash( $_POST['_custom_variation_sale_price_dates_to'][ $code ][ $product_id ] ) ) ) ) : false;
						$schedule      = $_POST['_wcml_schedule'][ $code ][ $product_id ];

						$custom_prices = apply_filters(
							'wcml_update_custom_prices_values',
							[
								'_regular_price'         => $regular_price,
								'_sale_price'            => $sale_price,
								'_wcml_schedule'         => $schedule,
								'_sale_price_dates_from' => $date_from,
								'_sale_price_dates_to'   => $date_to,
							],
							$code,
							$product_id
						);

						$this->update_custom_prices( $product_id, $custom_prices, $code );
					}
				}
			}
		}
	}

	private function is_on_sale( $product_object ) {
		$custom_prices = $this->get_product_custom_prices( $product_object->get_id() );

		return $custom_prices
			   && array_key_exists( '_sale_price', $custom_prices )
			   && array_key_exists( '_regular_price', $custom_prices )
			   && '' !== $custom_prices['_sale_price']
			   && $custom_prices['_sale_price'] !== $custom_prices['_regular_price'];
	}

	public function filter_product_is_on_sale( $on_sale, $product_object ) {
		if (
			! $on_sale &&
			WCML_MULTI_CURRENCIES_INDEPENDENT === $this->woocommerce_wpml->settings['enable_multi_currency'] &&
			$this->is_custom_prices_set_for_product( $product_object->get_id() )
		) {
			$on_sale = $this->is_on_sale( $product_object );
		}

		return $on_sale;
	}

	private function is_custom_prices_set_for_product( $product_id ) {
		return (bool) apply_filters( 'wcml_product_has_custom_prices', (bool) get_post_meta( $product_id, '_wcml_custom_prices_status', true ), $product_id );
	}

	public function maybe_set_sale_prices( $product_ids ) {
		foreach ( $product_ids as $product_id ) {
			if ( $this->is_custom_prices_set_for_product( $product_id ) ) {
				$this->apply_sale_state_in_currencies( $product_id, 'start' );
			}
		}
	}

	public function set_sale_prices_on_product_sale_start( $product_id ) {
		$this->maybe_set_sale_prices( [ (int) $product_id ] );
	}

	public function remove_sale_prices_on_product_sale_end( $product_id ) {
		$this->maybe_remove_sale_prices( [ (int) $product_id ] );
	}

	public function maybe_remove_sale_prices( $product_ids ) {

		foreach ( $product_ids as $product_id ) {

			$product = wc_get_product( $product_id );
			$is_product_on_sale = $product && $product->is_on_sale( 'edit' );

			if ( $is_product_on_sale || ! $this->is_custom_prices_set_for_product( $product_id ) ) {
				continue;
			}

			$this->apply_sale_state_in_currencies( $product_id, 'end' );
		}
	}

	private function apply_sale_state_in_currencies( $product_id, $mode ) {
		$product_meta = get_post_custom( $product_id );

		foreach ( $this->woocommerce_wpml->multi_currency->get_currencies() as $code => $currency ) {
			$regular_price = (string) Obj::pathOr( '', [ '_regular_price_' . $code, 0 ], $product_meta );
			if ( '' === $regular_price ) {
				continue;
			}

			$has_own_schedule = (bool) Obj::pathOr( false, [ '_wcml_schedule_' . $code, 0 ], $product_meta );

			if ( 'end' === $mode ) {
				if ( ! $has_own_schedule ) {
					update_post_meta( $product_id, '_price_' . $code, $regular_price );
					update_post_meta( $product_id, '_sale_price_' . $code, '' );
				}
				continue;
			}

			$is_window_open = $this->is_on_sale_date_range( $product_meta, $code );
			if ( $has_own_schedule && ! $is_window_open ) {
				continue;
			}

			$sale_price = (string) Obj::pathOr( '', [ '_sale_price_' . $code, 0 ], $product_meta );
			$price      = '' !== $sale_price && $is_window_open ? $sale_price : $regular_price;

			update_post_meta( $product_id, '_price_' . $code, $price ?: null );
		}
	}
}
