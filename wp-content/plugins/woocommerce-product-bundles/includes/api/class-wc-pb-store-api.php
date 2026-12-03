<?php
/**
 * WC_PB_Store_API class
 *
 * @package  WooCommerce Product Bundles
 * @since    6.15.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\ProductSchema;

/**
 * Extends the store public API with bundle related data for each bundle parent and child item.
 *
 * @version 8.6.0
 */
class WC_PB_Store_API {

	/**
	 * Core and extension maxima before normalization rounds them to a minimum.
	 *
	 * @var array
	 */
	private static $bundled_quantity_maxima = array();

	/**
	 * Stores the cart item key of the last bundled item.
	 *
	 * @var string|false|null
	 */
	private static $last_bundled_item_key;

	/**
	 * Stores the cart item key of the last bundled item.
	 *
	 * @var string|false|null
	 */
	private static $faked_parent_bundled_item_key;

	/**
	 * Plugin Identifier, unique to each plugin.
	 *
	 * @var string
	 */
	const IDENTIFIER = 'bundles';

	/**
	 * Custom REST API product field names, indicating support for getting/updating.
	 *
	 * @var array
	 */
	private static $product_fields = array(
		'bundled_by'                       => 0,
		'bundle_stock_status'              => 1,
		'bundle_stock_quantity'            => 1,
		'bundle_virtual'                   => 1,
		'bundle_layout'                    => 1,
		'bundle_add_to_cart_form_location' => 1,
		'bundle_editable_in_cart'          => 1,
		'bundle_sold_individually_context' => 1,
		'bundle_item_grouping'             => 1,
		'bundle_min_size'                  => 1,
		'bundle_max_size'                  => 1,
		'bundle_price'                     => 1,
		'bundled_items'                    => array(
			'bundled_item_id'                       => 1,
			'product_id'                            => 1,
			'menu_order'                            => 1,
			'quantity_min'                          => 1,
			'quantity_max'                          => 1,
			'quantity_default'                      => 1,
			'priced_individually'                   => 1,
			'shipped_individually'                  => 1,
			'override_title'                        => 1,
			'title'                                 => 1,
			'override_description'                  => 1,
			'description'                           => 1,
			'optional'                              => 1,
			'hide_thumbnail'                        => 1,
			'discount'                              => 1,
			'override_variations'                   => 1,
			'allowed_variations'                    => 1,
			'override_default_variation_attributes' => 1,
			'default_variation_attributes'          => 1,
			'single_product_visibility'             => 1,
			'cart_visibility'                       => 1,
			'order_visibility'                      => 1,
			'single_product_price_visibility'       => 1,
			'cart_price_visibility'                 => 1,
			'order_price_visibility'                => 1,
			'stock_status'                          => 1,
		),
	);

	/**
	 * Cache to store Store API product schema extension, as it's called multiple times in each request.
	 *
	 * @var array|null
	 */
	private static $product_item_schema_cache;

	/**
	 * Bootstraps the class and hooks required data.
	 *
	 * @return void
	 */
	public static function init() {

		self::extend_store();

		// Declare bundled parents for core's cart counts (WooCommerce 11.3+).
		add_filter( 'woocommerce_store_api_cart_item_parent_item_key', array( __CLASS__, 'filter_cart_item_parent_key' ), 10, 2 );

		// Aggregate cart item prices/subtotals and filter min/max/multipleof quantities.
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'filter_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_hydration_request_after_callbacks', array( __CLASS__, 'filter_cart_item_data' ), 10, 3 );

		// Enforce the same bundled quantities before mutation and in responses.
		foreach ( array( 'minimum', 'maximum', 'multiple_of', 'editable' ) as $limit ) {
			add_filter( 'woocommerce_store_api_product_quantity_' . $limit, array( __CLASS__, 'filter_bundled_quantity_limit' ), 20, 3 );
		}

		// Reject decimal-extension ratios before bundle stamps and totals are synchronized.
		add_action( 'woocommerce_after_cart_item_quantity_update', array( __CLASS__, 'validate_bundled_quantity_update' ), 0, 4 );

		// Validate bundles in the Store API and add cart errors.
		add_action( 'woocommerce_store_api_validate_cart_item', array( __CLASS__, 'validate_cart_item' ), 10, 2 );

		// Prevent access to the checkout block.
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'validate_draft_order' ) );

		// Validate removal of mandatory bundled items.
		add_action( 'woocommerce_remove_mandatory_bundled_cart_item', array( __CLASS__, 'validate_mandatory_bundled_cart_item_removal' ), 10, 2 );
	}

	/**
	 * Registers the actual data into each endpoint.
	 *
	 * @return void
	 */
	public static function extend_store() {

		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartItemSchema::IDENTIFIER,
				'namespace'       => self::IDENTIFIER,
				'data_callback'   => array( __CLASS__, 'extend_cart_item_data' ),
				'schema_callback' => array( __CLASS__, 'extend_cart_item_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => ProductSchema::IDENTIFIER,
				'namespace'       => self::IDENTIFIER,
				'data_callback'   => array( __CLASS__, 'extend_product_item_data' ),
				'schema_callback' => array( __CLASS__, 'extend_product_item_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Declare bundled children to core's cart quantity display.
	 *
	 * @since 8.5.17
	 * @param mixed $parent_item_key Parent key from earlier callbacks.
	 * @param mixed $cart_item Cart item supplied to the filter.
	 * @return mixed
	 */
	public static function filter_cart_item_parent_key( $parent_item_key, $cart_item ) {
		if ( is_array( $cart_item ) && wc_pb_maybe_is_bundled_cart_item( $cart_item ) && is_string( $cart_item['bundled_by'] ) ) {
			return $cart_item['bundled_by'];
		}

		return $parent_item_key;
	}

	/**
	 * Register product bundle data into cart items endpoint.
	 *
	 * @param array $cart_item Cart item data.
	 * @return array $item_data
	 */
	public static function extend_cart_item_data( $cart_item ) {

		$item_data = array();

		if ( wc_pb_is_bundle_container_cart_item( $cart_item ) ) {

			if ( ! $cart_item['data']->is_type( 'bundle' ) ) {
				return $item_data;
			}

			$bundle = $cart_item['data'];

			// Reset last item key.
			self::$last_bundled_item_key = false;
			// Reset faked parent item key.
			self::$faked_parent_bundled_item_key = false;

			$is_price_visible        = true;
			$is_subtotal_visible     = true;
			$is_visible              = true;
			$is_cart_meta_visible    = false;
			$is_summary_meta_visible = false;

			$bundled_cart_items     = wc_pb_get_bundled_cart_items( $cart_item );
			$bundled_cart_item_keys = array_keys( $bundled_cart_items );

			// Hide entire item?
			if ( false === WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'parent_item' ) ) {
				$is_visible = false;
			}

			// Find and store last item.
			if ( $bundled_cart_items ) {
				foreach ( $bundled_cart_items as $bundled_cart_item_key => $bundled_cart_item ) {

					$bundled_item = $bundle->get_bundled_item( $bundled_cart_item['bundled_item_id'] );

					if ( $bundled_item && $bundled_item->is_visible( 'cart' ) ) {
						self::$last_bundled_item_key = $bundled_cart_item_key;
					}

					if ( $bundled_cart_item_keys[0] === $bundled_cart_item_key && WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'faked_parent_item' ) ) {
						self::$faked_parent_bundled_item_key = $bundled_cart_item_key;
					}
				}
			}

			// Hide price?
			if ( empty( $cart_item['data']->get_price() ) && false === WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'aggregated_prices' ) && WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'component_multiselect' ) ) {
				$is_price_visible = false;
			}

			// Hide subtotal?
			if ( empty( $cart_item['line_subtotal'] ) && false === WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'aggregated_subtotals' ) && WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'component_multiselect' ) ) {
				$is_subtotal_visible = false;
			}

			// Is bundled item meta visible?
			if ( WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'parent_cart_item_meta' ) ) {
				$is_cart_meta_visible    = true;
				$is_summary_meta_visible = true;
			}

			if ( WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'parent_item' ) && WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'child_item_indent' ) ) {
				$is_summary_meta_visible = true;
			}

			$item_data['bundled_items'] = $cart_item['bundled_items'];
			$item_data['bundle_data']   = array(
				'configuration'             => $cart_item['stamp'],
				'is_editable'               => $bundle->is_editable_in_cart( $cart_item ),
				'is_price_hidden'           => ! $is_price_visible,
				'is_subtotal_hidden'        => ! $is_subtotal_visible,
				'is_hidden'                 => ! $is_visible,
				'is_meta_hidden_in_cart'    => ! $is_cart_meta_visible,
				'is_meta_hidden_in_summary' => ! $is_summary_meta_visible,
			);

			// phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
		} elseif ( $container_item = wc_pb_get_bundled_cart_item_container( $cart_item ) ) {

			$bundle = $container_item['data'];

			if ( ! $bundle->is_type( 'bundle' ) ) {
				return $item_data;
			}

			$bundled_item = $bundle->get_bundled_item( $cart_item['bundled_item_id'] );

			if ( ! $bundled_item ) {
				return $item_data;
			}

			$is_indented                  = false;
			$is_price_hidden              = false;
			$is_subtotal_hidden           = false;
			$is_thumbnail_hidden          = false;
			$is_visible                   = true;
			$is_last                      = self::$last_bundled_item_key === $cart_item['key'];
			$is_faked_parent_item         = self::$faked_parent_bundled_item_key === $cart_item['key'];
			$is_parent_visible            = false;
			$is_removable                 = false;
			$is_subtotal_aggregated       = false;
			$has_parent_with_cart_meta    = false;
			$has_parent_with_summary_meta = false;

			if ( ! $is_faked_parent_item ) {

				// Hide thumbnail?
				if ( false === $bundled_item->is_thumbnail_visible() ) {
					$is_thumbnail_hidden = true;
				}

				// Hide entire item?
				if ( false === $bundled_item->is_visible( 'cart' ) ) {
					$is_visible = false;
				}

				// Indent item?
				if ( WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'child_item_indent' ) ) {
					$is_indented                  = true;
					$has_parent_with_summary_meta = true;
				}

				// Parent item has meta?
				if ( WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'parent_cart_item_meta' ) ) {
					$has_parent_with_cart_meta    = true;
					$has_parent_with_summary_meta = true;
				}

				// Removable?
				if ( $bundled_item->is_optional() || $bundled_item->get_quantity( 'min' ) === 0 ) {
					$is_removable = true;
				}

				// Removes the parent?
				$is_parent_visible = WC_Product_Bundle::group_mode_has( $bundle->get_group_mode(), 'parent_item' );
				if ( ! $is_removable && ! $is_parent_visible ) {
					$is_removable = true;
				}
			}

			// Aggregate subtotals?
			if ( WC_Product_Bundle::group_mode_has( $container_item['data']->get_group_mode(), 'aggregated_subtotals' ) ) {
				$is_subtotal_aggregated = true;
			}

			// Hide price/subtotal?
			if ( false === $bundled_item->is_priced_individually() ) {

				$is_price_hidden    = WC_Product_Bundle::group_mode_has( $container_item['data']->get_group_mode(), 'aggregated_prices' ) && empty( $cart_item['data']->get_price() );
				$is_subtotal_hidden = WC_Product_Bundle::group_mode_has( $container_item['data']->get_group_mode(), 'aggregated_subtotals' ) && empty( $cart_item['line_subtotal'] );

			} elseif ( false === $bundled_item->is_price_visible( 'cart' ) ) {
				$is_price_hidden    = true;
				$is_subtotal_hidden = true;
			}

			if ( empty( $cart_item['data']->get_price() ) ) {
				$is_price_hidden = true;
			}

			if ( empty( $cart_item['line_subtotal'] ) ) {
				$is_subtotal_hidden = true;
			}

			$item_data['bundled_by']        = $cart_item['bundled_by'];
			$item_data['bundled_item_data'] = array(
				'bundle_id'              => $container_item['product_id'],
				'bundled_item_id'        => $cart_item['bundled_item_id'],
				'is_removable'           => $is_removable,
				'is_indented'            => $is_indented,
				'is_subtotal_aggregated' => $is_subtotal_aggregated,
				'is_parent_visible'      => $is_parent_visible,
				'is_last'                => $is_last,
				'is_price_hidden'        => $is_price_hidden,
				'is_subtotal_hidden'     => $is_subtotal_hidden,
				'is_thumbnail_hidden'    => $is_thumbnail_hidden,
				'is_hidden_in_cart'      => ! $is_visible || $has_parent_with_cart_meta,
				'is_hidden_in_summary'   => ! $is_visible || $has_parent_with_summary_meta,
			);
		}

		return $item_data;
	}

	/**
	 * Register product bundle schema into cart items endpoint.
	 *
	 * @return array Registered schema.
	 */
	public static function extend_cart_item_schema() {
		return array(
			'bundled_by'        => array(
				'description' => __( 'Cart item key of bundle that contains this item.', 'woocommerce-product-bundles' ),
				'type'        => array( 'string', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'bundled_items'     => array(
				'description' => __( 'List of cart item keys grouped by this bundle.', 'woocommerce-product-bundles' ),
				'type'        => array( 'array', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'bundle_data'       => array(
				'description' => __( 'Bundle data.', 'woocommerce-product-bundles' ),
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'bundled_item_data' => array(
				'description' => __( 'ID of this bundled item.', 'woocommerce-product-bundles' ),
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Aggregates bundle container item prices.
	 *
	 * @param array $item_data Cart item data.
	 * @param array $cart_item Cart item.
	 * @return void
	 */
	private static function filter_container_cart_item_prices( &$item_data, $cart_item ) {

		if ( ! $cart_item['data']->is_type( 'bundle' ) ) {
			return;
		}

		if ( ! WC_Product_Bundle::group_mode_has( $cart_item['data']->get_group_mode(), 'aggregated_prices' ) ) {
			return;
		}

		/**
		 * 'woocommerce_store_api_before_bundle_aggregated_totals_calculation' hook.
		 *
		 * @since 6.20.0
		 *
		 * @param  array  $item_data  Cart item data.
		 * @param  array  $cart_item  Cart item.
		 */
		do_action( 'woocommerce_store_api_before_bundle_aggregated_totals_calculation', $item_data, $cart_item );

		$item_data['prices']->raw_prices['price']         = self::prepare_money_response( WC_PB()->display->get_container_cart_item_price_amount( $cart_item, 'price' ), wc_get_rounding_precision(), PHP_ROUND_HALF_UP );
		$item_data['prices']->raw_prices['regular_price'] = self::prepare_money_response( WC_PB()->display->get_container_cart_item_price_amount( $cart_item, 'regular_price' ), wc_get_rounding_precision(), PHP_ROUND_HALF_UP );
		$item_data['prices']->raw_prices['sale_price']    = self::prepare_money_response( WC_PB()->display->get_container_cart_item_price_amount( $cart_item, 'sale_price' ), wc_get_rounding_precision(), PHP_ROUND_HALF_UP );

		/**
		 * 'woocommerce_store_api_after_bundle_aggregated_totals_calculation' hook.
		 *
		 * @since 6.20.0
		 *
		 * @param  array  $item_data  Cart item data.
		 * @param  array  $cart_item  Cart item.
		 */
		do_action( 'woocommerce_store_api_after_bundle_aggregated_totals_calculation', $item_data, $cart_item );
	}

	/**
	 * Aggregates bundle container item subtotals.
	 *
	 * @param array $item_data Cart item data.
	 * @param array $cart_item Cart item.
	 * @return void
	 */
	private static function filter_container_cart_item_totals( &$item_data, $cart_item ) {

		if ( ! $cart_item['data']->is_type( 'bundle' ) ) {
			return;
		}

		if ( ! WC_Product_Bundle::group_mode_has( $cart_item['data']->get_group_mode(), 'aggregated_subtotals' ) ) {
			return;
		}

		$decimals = isset( $item_data['totals']->currency_minor_unit ) ? $item_data['totals']->currency_minor_unit : wc_get_price_decimals();

		$item_data['totals']->line_total        = self::prepare_money_response( WC_PB()->display->get_container_cart_item_subtotal_amount( $cart_item, 'total' ), $decimals );
		$item_data['totals']->line_total_tax    = self::prepare_money_response( WC_PB()->display->get_container_cart_item_subtotal_amount( $cart_item, 'tax' ), $decimals );
		$item_data['totals']->line_subtotal     = self::prepare_money_response( WC_PB()->display->get_container_cart_item_subtotal_amount( $cart_item, 'subtotal' ), $decimals );
		$item_data['totals']->line_subtotal_tax = self::prepare_money_response( WC_PB()->display->get_container_cart_item_subtotal_amount( $cart_item, 'subtotal_tax' ), $decimals );
	}

	/**
	 * Adjust bundle container item quantity limits to keep max quantity limited by bundled item stock.
	 *
	 * @param array $item_data Cart item data.
	 * @param array $cart_item Cart item.
	 * @return void
	 */
	private static function filter_container_cart_item_quantity_limits( &$item_data, $cart_item ) {

		if ( ! $cart_item['data']->is_type( 'bundle' ) ) {
			return;
		}

		$bundled_cart_items = wc_pb_get_bundled_cart_items( $cart_item );
		if ( $bundled_cart_items ) {

			foreach ( $bundled_cart_items as $bundled_cart_item ) {

				$bundle_quantity = $cart_item['quantity'];

				if ( $bundled_cart_item['data']->managing_stock() && ! $bundled_cart_item['data']->backorders_allowed() ) {

					$max_bundled_item_stock_quantity = $bundled_cart_item['data']->get_stock_quantity();

					if ( $max_bundled_item_stock_quantity > 0 ) {
						// Limit container max quantity based on child item stock quantity.
						$item_data['quantity_limits']->maximum = min( $item_data['quantity_limits']->maximum, floor( $max_bundled_item_stock_quantity / $bundled_cart_item['quantity'] ) * $bundle_quantity );
					}
				}
			}
		}
	}

	/**
	 * Filter container cart item permalink to support cart editing.
	 *
	 * @param array $item_data Cart item data.
	 * @param array $cart_item Cart item.
	 * @return void
	 */
	private static function filter_container_cart_item_permalink( &$item_data, $cart_item ) {

		if ( wc_pb_is_bundle_container_cart_item( $cart_item ) ) {

			$bundle = $cart_item['data'];

			if ( ! $bundle->is_type( 'bundle' ) ) {
				return;
			}

			$item_data['permalink'] = add_query_arg( array( 'quantity' => $cart_item['quantity'] ), $bundle->get_permalink( $cart_item ) );

			if ( $bundle->is_editable_in_cart( $cart_item ) ) {

				$trimmed_short_description = '';

				if ( $item_data['short_description'] ) {
					$trimmed_short_description = '<p class="wc-block-components-product-metadata__description-text">' . wp_trim_words( $item_data['short_description'], 12 ) . '</p>';
				}

				$edit_link                      = esc_url( add_query_arg( array( 'update-bundle' => $cart_item['key'] ), $item_data['permalink'] ) );
				$item_data['short_description'] = '<p class="wc-block-cart-item__edit"><a class="wc-block-cart-item__edit-link" href="' . $edit_link . '">' . __( 'Edit item', 'woocommerce-product-bundles' ) . '</a></p>' . $trimmed_short_description;
			}
		}
	}

	/**
	 * Apply bundle-relative limits before Store API quantity updates.
	 *
	 * @since 8.5.13
	 * @param mixed      $value     Quantity limit.
	 * @param WC_Product $product   Cart product.
	 * @param array|null $cart_item Cart item, when present.
	 * @return mixed
	 */
	public static function filter_bundled_quantity_limit( $value, $product, $cart_item ) {
		if ( ! is_array( $cart_item ) || ! $product instanceof WC_Product || $product->is_sold_individually() || ! wc_pb_is_bundled_cart_item( $cart_item ) ) {
			return $value;
		}

		// Core normalization holds a snapshot while a parent update synchronizes live children.
		if ( isset( $cart_item['key'], $cart_item['quantity'], WC()->cart->cart_contents[ $cart_item['key'] ]['quantity'] ) && WC()->cart->cart_contents[ $cart_item['key'] ]['quantity'] !== $cart_item['quantity'] ) {
			if ( is_numeric( $value ) && 'woocommerce_store_api_product_quantity_editable' !== current_filter() ) {
				return WC()->cart->cart_contents[ $cart_item['key'] ]['quantity'];
			}
			return $value;
		}

		$parent = wc_pb_get_bundled_cart_item_container( $cart_item );
		if ( ! $parent || ! $parent['data']->is_type( 'bundle' ) || ! is_numeric( $parent['quantity'] ) || $parent['quantity'] <= 0 ) {
			return $value;
		}
		$item = $parent['data']->get_bundled_item( $cart_item['bundled_item_id'] );
		if ( ! $item ) {
			return $value;
		}

		$minimum = $item->get_quantity( 'min' );
		$maximum = $item->get_quantity( 'max' );
		if ( ! is_numeric( $minimum ) || ( '' !== $maximum && ! is_numeric( $maximum ) ) ) {
			return $value;
		}

		$limit = current_filter();
		if ( 'woocommerce_store_api_product_quantity_editable' === $limit ) {
			return is_bool( $value ) ? $value && ( '' === $maximum || (float) $minimum !== (float) $maximum ) : $value;
		}
		if ( ! is_numeric( $value ) ) {
			return $value;
		}
		if ( 'woocommerce_store_api_product_quantity_minimum' === $limit ) {
			return max( $value, $minimum * $parent['quantity'] );
		}
		if ( 'woocommerce_store_api_product_quantity_maximum' === $limit ) {
			if ( isset( $cart_item['key'] ) ) {
				self::$bundled_quantity_maxima[ $cart_item['key'] ] = $value;
			}
			return '' === $maximum ? $value : min( $value, $maximum * $parent['quantity'] );
		}

		// An extension step applies per bundle, as in the classic cart, so it scales with the bundle quantity.
		// Bundled quantities are whole numbers per bundle: a decimal step is first raised to its smallest whole multiple.
		if ( $value > 0 && $value <= PHP_INT_MAX && $parent['quantity'] <= PHP_INT_MAX ) {
			$step_per_bundle = $value;
			if ( floor( $value ) !== (float) $value ) {
				$divisor   = (float) $value;
				$remainder = 1.0;
				while ( $remainder ) {
					$next      = round( fmod( $divisor, $remainder ), 8 );
					$divisor   = $remainder;
					$remainder = $next;
				}
				$step_per_bundle = $value / $divisor;
			}
			return $step_per_bundle * $parent['quantity'];
		}

		return $value;
	}

	/**
	 * Roll back invalid ratios before the changed quantity reaches bundle synchronization.
	 *
	 * @since 8.5.13
	 * @throws RouteException When a child quantity violates its bundle configuration.
	 * @param string  $key          Cart item key.
	 * @param mixed   $quantity     New quantity.
	 * @param mixed   $old_quantity Previous quantity.
	 * @param WC_Cart $cart         Cart instance.
	 * @return void
	 */
	public static function validate_bundled_quantity_update( $key, $quantity, $old_quantity, $cart ) {
		$request = WC_PB_Core_Compatibility::get_api_request();
		if ( ! WC_PB_Core_Compatibility::is_store_api_request() || ! $request || $request['key'] !== $key || ! $cart instanceof WC_Cart || ! is_numeric( $quantity ) ) {
			return;
		}
		$cart_item = $cart->get_cart_item( $key );
		$parent    = wc_pb_get_bundled_cart_item_container( $cart_item );
		if ( ! $parent || ! $parent['data']->is_type( 'bundle' ) || $cart_item['data']->is_sold_individually() || ! is_numeric( $parent['quantity'] ) || $parent['quantity'] <= 0 ) {
			return;
		}
		$item = $parent['data']->get_bundled_item( $cart_item['bundled_item_id'] );
		if ( ! $item ) {
			return;
		}
		$ratio   = $quantity / $parent['quantity'];
		$minimum = $item->get_quantity( 'min' );
		$maximum = $item->get_quantity( 'max' );
		if ( ! is_numeric( $minimum ) || ( '' !== $maximum && ! is_numeric( $maximum ) ) ) {
			return;
		}
		if ( $ratio < $minimum || ( '' !== $maximum && $ratio > $maximum ) || abs( $ratio - round( $ratio ) ) > 0.00000001 || ( isset( self::$bundled_quantity_maxima[ $key ] ) && $quantity > self::$bundled_quantity_maxima[ $key ] ) ) {
			// WC_Cart has only assigned quantity at this point; avoid re-entering its update hooks.
			$cart->cart_contents[ $key ]['quantity'] = $old_quantity;
			throw new RouteException( 'woocommerce_rest_cart_invalid_product_bundle', esc_html__( 'The bundle contains an invalid item quantity.', 'woocommerce-product-bundles' ), 400 );
		}
	}

	/**
	 * Convert monetary values from WooCommerce to string based integers, using
	 * the smallest unit of a currency.
	 *
	 * @param string|float $amount   The amount to format.
	 * @param int          $decimals The number of decimals.
	 * @param int          $rounding_mode The rounding mode.
	 * @return string
	 */
	private static function prepare_money_response( $amount, $decimals = 2, $rounding_mode = PHP_ROUND_HALF_UP ) {
		return woocommerce_store_api_get_formatter( 'money' )->format(
			$amount,
			array(
				'decimals'      => $decimals,
				'rounding_mode' => $rounding_mode,
			)
		);
	}

	/**
	 * Transform REST API data into Store API format.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Field value from REST API.
	 * @return mixed Transformed value for Store API.
	 */
	private static function transform_rest_to_store_data( $field, $value ) {
		switch ( $field ) {
			case 'bundle_price':
				// Store API expects prices in a different format.
				if ( is_array( $value ) && isset( $value['price'] ) ) {
					return woocommerce_store_api_get_formatter( 'currency' )->format(
						array(
							'price'         => array(
								'min' => array(
									'incl_tax' => self::prepare_money_response( $value['price']['min']['incl_tax'] ),
									'excl_tax' => self::prepare_money_response( $value['price']['min']['excl_tax'] ),
								),
								'max' => array(
									'incl_tax' => self::prepare_money_response( $value['price']['max']['incl_tax'] ),
									'excl_tax' => self::prepare_money_response( $value['price']['max']['excl_tax'] ),
								),
							),
							'regular_price' => array(
								'min' => array(
									'incl_tax' => self::prepare_money_response( $value['regular_price']['min']['incl_tax'] ),
									'excl_tax' => self::prepare_money_response( $value['regular_price']['min']['excl_tax'] ),
								),
								'max' => array(
									'incl_tax' => self::prepare_money_response( $value['regular_price']['max']['incl_tax'] ),
									'excl_tax' => self::prepare_money_response( $value['regular_price']['max']['excl_tax'] ),
								),
							),
						)
					);
				}
				break;

			case 'bundle_stock_status':
			case 'bundle_layout':
			case 'bundle_add_to_cart_form_location':
			case 'bundle_sold_individually_context':
			case 'bundle_item_grouping':
			case 'bundle_min_size': // these can be uninitialized, so return as string to preserve state.
			case 'bundle_max_size':
			case 'quantity_min':
			case 'quantity_max':
			case 'quantity_default':
				// Store API expects these as strings.
				return (string) $value;

			case 'bundle_virtual':
			case 'bundle_editable_in_cart':
			case 'override_title':
			case 'override_description':
			case 'optional':
			case 'hide_thumbnail':
			case 'override_variations':
			case 'override_default_variation_attributes':
				// Store API expects booleans.
				return (bool) $value;

			case 'bundle_stock_quantity':
			case 'menu_order':
				// Store API expects integers.
				return (int) $value;

			case 'bundled_items':
				// Transform each bundled item's data.
				if ( is_array( $value ) ) {
					return array_map(
						function ( $item ) {
							if ( ! is_array( $item ) ) {
								return $item;
							}
							$transformed = array();
							foreach ( $item as $key => $val ) {
								$transformed[ $key ] = self::transform_rest_to_store_data( $key, $val );
							}
							return $transformed;
						},
						$value
					);
				}
				return $value;
		}

		return $value;
	}

	/**
	 * Extend Store API's product endpoint to include information about the bundle product.
	 *
	 * Reuses REST API's methods, but filters the properties using self::$product_fields.
	 *
	 * @param WC_Product $product Product to extend the API data with.
	 *
	 * @return array
	 */
	public static function extend_product_item_data( WC_Product $product ): array {
		$bundle_data = array();

		if ( ! $product->is_type( 'bundle' ) ) {
			return $bundle_data;
		}

		foreach ( self::$product_fields as $field => $include_field ) {
			// if the field is bundled_items array, only include allowed data properties.
			if ( 'bundled_items' === $field ) {
				$all_bundled_items     = WC_PB_REST_API::get_product_field( $field, $product );
				$product_ids           = array_filter( array_map( 'absint', wp_list_pluck( $all_bundled_items, 'product_id' ) ) );
				$bundle_data[ $field ] = array();

				if ( $product_ids && function_exists( '_prime_post_caches' ) ) {
					_prime_post_caches( $product_ids, false, false );
				}

				foreach ( $all_bundled_items as $item_properties ) {
					$product_id = isset( $item_properties['product_id'] ) ? absint( $item_properties['product_id'] ) : 0;
					if ( ! self::can_read_bundled_product( $product_id ) ) {
						continue;
					}

					$filtered_properties = array_filter(
						$item_properties,
						function ( $item_property ) use ( $field ) {
							return isset( self::$product_fields[ $field ][ $item_property ] ) && self::$product_fields[ $field ][ $item_property ];
						},
						ARRAY_FILTER_USE_KEY
					);

					$bundle_data[ $field ][] = self::transform_rest_to_store_data( $field, $filtered_properties );
				}
			} elseif ( $include_field ) {
				$value                 = WC_PB_REST_API::get_product_field( $field, $product );
				$bundle_data[ $field ] = self::transform_rest_to_store_data( $field, $value );
			}
		}

		return $bundle_data;
	}

	/**
	 * Whether the current Store API caller may read a bundled product.
	 *
	 * @since 8.5.12
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private static function can_read_bundled_product( $product_id ) {
		return WC_PB_Helpers::can_read_product( $product_id );
	}

	/**
	 * Extend Store API product endpoint's schema to include information about the bundle product.
	 *
	 * @return array
	 */
	public static function extend_product_item_schema(): array {
		if ( isset( self::$product_item_schema_cache ) ) {
			return self::$product_item_schema_cache;
		}

		$rest_api_schema = WC_PB_REST_API::get_extended_product_schema();
		// REST API uses `id` and `bundled_item_id` fairly liberally, but only the latter is accepted by the Store API.
		if ( isset( $rest_api_schema['bundled_items']['items']['properties']['id'] ) ) {
			$temp = $rest_api_schema['bundled_items']['items']['properties']['id'];

			unset( $rest_api_schema['bundled_items']['items']['properties']['id'] );
			$rest_api_schema['bundled_items']['items']['properties']['bundled_item_id'] = $temp;
		}

		$store_api_schema = array_filter(
			$rest_api_schema,
			function ( $field ) {
				return isset( self::$product_fields[ $field ] ) && self::$product_fields[ $field ];
			},
			ARRAY_FILTER_USE_KEY
		);

		// Make sure to respect the bundled_items.
		$bundled_items_properties                                 = $rest_api_schema['bundled_items']['items']['properties'];
		$store_api_schema['bundled_items']['items']['properties'] = array_filter(
			$bundled_items_properties,
			function ( $item_property ) {
				return isset( self::$product_fields['bundled_items'][ $item_property ] ) && self::$product_fields['bundled_items'][ $item_property ];
			},
			ARRAY_FILTER_USE_KEY
		);

		self::$product_item_schema_cache = $store_api_schema;
		return self::$product_item_schema_cache;
	}

	/*
	|--------------------------------------------------------------------------
	| Callbacks.
	|--------------------------------------------------------------------------
	*/

	/**
	 * Filter store API responses to:
	 *
	 * - aggregate bundle container prices/subtotals;
	 * - keep min/max/step quantity fields in sync.
	 *
	 * @param  WP_REST_Response $response The response data.
	 * @param  WP_REST_Server   $server The server instance.
	 * @param  WP_REST_Request  $request The request instance.
	 * @return WP_REST_Response
	 */
	public static function filter_cart_item_data( $response, $server, $request ) {

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( strpos( $request->get_route(), 'wc/store' ) === false ) {
			return $response;
		}

		$response_data = $response->get_data();
		$data          = isset( $response_data['__experimentalCart'] ) ? (array) $response_data['__experimentalCart'] : $response_data;

		if ( empty( $data['items'] ) ) {
			return $response;
		}

		if ( ! WC()->cart ) {
			return $response;
		}

		$cart = WC()->cart->get_cart();

		foreach ( $data['items'] as &$item_data ) {

			$cart_item_key = $item_data['key'];
			$cart_item     = isset( $cart[ $cart_item_key ] ) ? $cart[ $cart_item_key ] : null;

			if ( is_null( $cart_item ) ) {
				continue;
			}

			/**
			 * StoreAPI returns the following fields as
			 * - object (/wc/store/v1/cart)
			 * - array (/wc/store/v1/cart/extensions)
			 *
			 * Casting them to objects, to avoid PHP8+ fatal errors.
			 *
			 * @see https://github.com/woocommerce/woocommerce-product-bundles/issues/1096
			 * @see https://github.com/woocommerce/woocommerce-blocks/issues/7275
			 */
			$item_data['quantity_limits'] = (object) $item_data['quantity_limits'];
			$item_data['prices']          = (object) $item_data['prices'];
			$item_data['totals']          = (object) $item_data['totals'];
			$item_data['extensions']      = (object) $item_data['extensions'];

			if ( wc_pb_is_bundle_container_cart_item( $cart_item ) ) {

				self::filter_container_cart_item_prices( $item_data, $cart_item );
				self::filter_container_cart_item_totals( $item_data, $cart_item );
				self::filter_container_cart_item_quantity_limits( $item_data, $cart_item );
				self::filter_container_cart_item_permalink( $item_data, $cart_item );

			}
		}

		if ( isset( $response_data['__experimentalCart'] ) ) {
			$response_data['__experimentalCart'] = is_object( $response_data['__experimentalCart'] ) ? (object) $data : $data;
		} else {
			$response_data = $data;
		}

		$response->set_data( $response_data );

		return $response;
	}

	/**
	 * Validate bundle in Store API context.
	 *
	 * @throws RouteException If there is a validation error.
	 *
	 * @param  array $bundle Bundle data.
	 * @param  array $cart_item Cart item data.
	 * @return void
	 */
	public static function validate_cart_item( $bundle, $cart_item ) {

		if ( wc_pb_is_bundle_container_cart_item( $cart_item ) ) {
			try {
				WC_PB()->cart->validate_bundle_configuration( $cart_item['data'], $cart_item['quantity'], $cart_item['stamp'], 'cart' );
			} catch ( Exception $e ) {
				$notice = $e->getMessage();
				throw new RouteException( 'woocommerce_store_api_invalid_bundle_configuration', esc_html( $notice ) );
			}
		}
	}

	/**
	 * Prevents access to the checkout block if a bundle in the cart is misconfigured.
	 *
	 * @throws RouteException If there is a validation error.
	 * @param  WC_Order $order  The order object.
	 * @return void
	 */
	public static function validate_draft_order( $order ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		foreach ( WC()->cart->cart_contents as $cart_item_key => $cart_item ) {
			self::validate_cart_item( $cart_item['data'], $cart_item );
		}
	}

	/**
	 * Prevent removal of mandatory bundled items with a visible parent.
	 *
	 * @throws RouteException If the cart item is mandatory.
	 *
	 * @param  string  $cart_item_key The cart item key.
	 * @param  WC_Cart $cart The cart object.
	 * @return void
	 */
	public static function validate_mandatory_bundled_cart_item_removal( $cart_item_key, $cart ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

		if ( ! WC_PB_Core_Compatibility::is_store_api_request( 'cart/remove-item' ) ) {
			return;
		}

		$notice = __( 'This product is a mandatory part of a bundle and cannot be removed.', 'woocommerce-product-bundles' );
		throw new RouteException( 'woocommerce_store_api_mandatory_bundled_item', esc_html( $notice ) );
	}
}
