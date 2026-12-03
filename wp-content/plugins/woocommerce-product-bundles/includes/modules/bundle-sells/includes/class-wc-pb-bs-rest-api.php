<?php
/**
 * WC_PB_BS_REST_API class
 *
 * @package  WooCommerce Product Bundles
 * @since    6.13.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extend REST API to support bundle-sells.
 *
 * @class    WC_PB_BS_REST_API
 * @version  8.6.0
 */
class WC_PB_BS_REST_API {

	/**
	 * Custom REST API product field names, indicating support for getting/updating.
	 *
	 * @var array<string, string[]>
	 */
	private static $product_fields = array(
		'bundle_sell_ids'       => array( 'get', 'update' ),
		'bundle_sells_title'    => array( 'get', 'update' ),
		'bundle_sells_discount' => array( 'get', 'update' ),
	);

	/**
	 * Setup REST API bundle-sells class.
	 *
	 * @return void
	 */
	public static function init() {

		// Register WP REST API custom product fields.
		add_action( 'rest_api_init', array( __CLASS__, 'register_product_fields' ), 0 );
	}

	/**
	 * Register custom REST API fields for product requests.
	 *
	 * @return void
	 */
	public static function register_product_fields() {

		foreach ( self::$product_fields as $field_name => $field_supports ) {

			$args = array(
				'schema' => self::get_product_field_schema( $field_name ),
			);

			if ( in_array( 'get', $field_supports, true ) ) {
				$args['get_callback'] = array( __CLASS__, 'get_product_field_value' );
			}
			if ( in_array( 'update', $field_supports, true ) ) {
				$args['update_callback'] = array( __CLASS__, 'update_product_field_value' );
			}

			register_rest_field( 'product', $field_name, $args );
		}
	}

	/**
	 * Gets schema properties for PB product fields.
	 *
	 * @param  string $field_name Field name.
	 * @return array<string, mixed>|null
	 */
	public static function get_product_field_schema( $field_name ) {

		$extended_schema = self::get_extended_product_schema();
		$field_schema    = isset( $extended_schema[ $field_name ] ) ? $extended_schema[ $field_name ] : null;

		return $field_schema;
	}

	/**
	 * Gets extended (unprefixed) schema properties for products.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_extended_product_schema() {

		return array(
			'bundle_sell_ids'       => array(
				'description' => __( 'List of bundle-sells product IDs.', 'woocommerce-product-bundles' ),
				'type'        => 'array',
				'required'    => false,
				'context'     => array( 'view', 'edit' ),
				'items'       => array(
					'type' => 'integer',
				),
			),
			'bundle_sells_title'    => array(
				'description' => __( 'Text to display above the bundle-sells section.', 'woocommerce-product-bundles' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
			),
			'bundle_sells_discount' => array(
				'description' => __( 'Percentage discount applied to bundle-sells, from 0 to 100. An empty string clears the discount.', 'woocommerce-product-bundles' ),
				'arg_options' => array(
					'validate_callback' => array( 'WC_PB_Helpers', 'is_valid_discount' ),
				),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
			),

		);
	}

	/**
	 * Gets values for PB product fields.
	 *
	 * @param  array<string, mixed> $response The response object.
	 * @param  string               $field_name Field name.
	 * @param  WP_REST_Request      $request The request object.
	 * @return array<array-key, mixed>|string|false|null Field value, or null when the response has no product ID.
	 */
	public static function get_product_field_value( $response, $field_name, $request ) {  // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

		$data = null;

		if ( isset( $response['id'] ) ) {
			$product = wc_get_product( $response['id'] );
			$data    = self::get_product_field( $field_name, $product );
		}

		return $data;
	}

	/**
	 * Updates values for bundle-sells product fields.
	 *
	 * @throws WC_REST_Exception When a bundle-sell product or setting is invalid or unsupported.
	 *
	 * @param  mixed  $field_value The field value.
	 * @param  mixed  $response The response object.
	 * @param  string $field_name The field name.
	 *
	 * @return boolean
	 */
	public static function update_product_field_value( $field_value, $response, $field_name ) {

		$product_id = false;

		if ( $response instanceof WP_Post ) {
			$product_id = absint( $response->ID );
			$product    = wc_get_product( $product_id );
		} elseif ( $response instanceof WC_Product ) {
			$product_id = $response->get_id();
			$product    = $response;
		}

		// Bail out early.
		if ( ! $product_id || ! $product instanceof WC_Product ) {
			return true;
		}

		if ( isset( self::$product_fields[ $field_name ] ) ) {

			if ( ! WC_PB_BS_Product::supports_bundle_sells( $product ) ) {

				throw new WC_REST_Exception(
					'woocommerce_rest_unsupported_bundle_sell_product_type',
					esc_html(
						sprintf(
						/* translators: %1$s: Product ID, %2$s: Product type */
							__( 'Product is of type %1$s. Bundle sells are not supported for product types: %2$s.', 'woocommerce-product-bundles' ),
							$product->get_type(),
							implode( ', ', WC_PB_BS_Product::get_unsupported_product_types() )
						)
					),
					400
				);

			}
		}

		if ( 'bundle_sell_ids' === $field_name ) {

			// No need to prepare the data. The API schema takes care of this (bundle_sell_ids are set as an array of integers).
			$bundle_sell_ids = ! empty( $field_value ) && is_array( $field_value )
				? array_map( 'intval', (array) $field_value )
				: array();

			if ( ! empty( $bundle_sell_ids ) ) {

				foreach ( $bundle_sell_ids as $bundle_sell_id ) {

					$bundle_sell_product = $bundle_sell_id > 0 ? wc_get_product( $bundle_sell_id ) : false;

					// Ensure product exists when updating/creating and is of supported type.
					if ( false === $bundle_sell_product || $product_id === $bundle_sell_id ) {
						throw new WC_REST_Exception(
							'woocommerce_rest_invalid_bundle_sell_product_id',
							esc_html(
								sprintf(
								/* translators: Product ID */
									__( 'Bundle sell product ID #%s is invalid.', 'woocommerce-product-bundles' ),
									$bundle_sell_id
								)
							),
							400
						);
					} elseif ( ! WC_PB_Helpers::can_reference_product( $bundle_sell_id ) ) {
						throw new WC_REST_Exception( 'woocommerce_rest_cannot_read_bundle_sell_product', esc_html__( 'You do not have permission to use a selected product.', 'woocommerce-product-bundles' ), 403 );
					} elseif ( $bundle_sell_product instanceof WC_Product && ! $bundle_sell_product->is_type( array( 'simple', 'subscription' ) ) ) {
						throw new WC_REST_Exception(
							'woocommerce_rest_invalid_bundle_sell_product_type',
							esc_html(
								sprintf(
								/* translators: %1$s: Product ID, %2$s: Product type */
									__( 'Bundle sell product ID %1$s is of unsupported type %2$s. Supported product types: Simple, Simple subscription.', 'woocommerce-product-bundles' ),
									$bundle_sell_id,
									$bundle_sell_product->get_type()
								)
							),
							400
						);
					}
				}

				$product->update_meta_data( '_wc_pb_bundle_sell_ids', $bundle_sell_ids );
			} else {
				$product->delete_meta_data( '_wc_pb_bundle_sell_ids' );
			}
			$product->save();

		} elseif ( 'bundle_sells_title' === $field_name ) {
			if ( ! is_string( $field_value ) ) {
				throw new WC_REST_Exception(
					'woocommerce_rest_invalid_bundle_sells_title',
					esc_html__( 'Bundle-sells title must be a string.', 'woocommerce-product-bundles' ),
					400
				);
			}
			$title = wp_kses( $field_value, WC_PB_Helpers::get_allowed_html( 'inline' ) );
			if ( '' !== $title ) {
				$product->update_meta_data( '_wc_pb_bundle_sells_title', $title );
			} else {
				$product->delete_meta_data( '_wc_pb_bundle_sells_title' );
			}
			$product->save();
		} elseif ( 'bundle_sells_discount' === $field_name ) {
			if ( ! WC_PB_Helpers::is_valid_discount( $field_value ) ) {
				throw new WC_REST_Exception(
					'woocommerce_rest_invalid_bundle_sells_discount',
					esc_html__( 'Bundle-sells discount must be a number between 0 and 100, or an empty string.', 'woocommerce-product-bundles' ),
					400
				);
			}
			if ( '' !== $field_value && 0 < (float) $field_value ) {
				$product->update_meta_data( '_wc_pb_bundle_sells_discount', wc_format_decimal( (float) $field_value ) );
			} else {
				$product->delete_meta_data( '_wc_pb_bundle_sells_discount' );
			}
			$product->save();
		}

		return true;
	}

	/**
	 * Gets bundle-sells specific product data.
	 *
	 * @param  string                $key Field key.
	 * @param  WC_Product|false|null $product Product object, or an unresolved product.
	 *
	 * @return array<array-key, mixed>|string|false Field value, or false for an unknown field.
	 */
	private static function get_product_field( $key, $product ) {

		$value = false;

		switch ( $key ) {

			case 'bundle_sell_ids':
				// No need to check the type before. get_bundle_sell_ids does the type check.
				$bundle_sell_ids = WC_PB_BS_Product::get_bundle_sell_ids( $product );
				$value           = ! empty( $bundle_sell_ids ) ? $bundle_sell_ids : array();

				break;

			case 'bundle_sells_title':
				$value = $product instanceof WC_Product && WC_PB_BS_Product::supports_bundle_sells( $product )
					? (string) WC_PB_BS_Product::get_bundle_sells_title( $product, 'edit' )
					: '';
				break;
			case 'bundle_sells_discount':
				// Return the saved setting even when the active cart discount method does not use it.
				$value = $product instanceof WC_Product && WC_PB_BS_Product::supports_bundle_sells( $product )
					? (string) $product->get_meta( '_wc_pb_bundle_sells_discount', true, 'edit' )
					: '';
				break;

		}

		return $value;
	}
}

WC_PB_BS_REST_API::init();
