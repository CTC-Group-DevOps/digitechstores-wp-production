<?php
/**
 * WC_PB_NYP_Compatibility class
 *
 * @package  WooCommerce Product Bundles
 * @since    5.1.4
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NYP Compatibility.
 *
 * @version 8.7.0
 */
class WC_PB_NYP_Compatibility {

	/**
	 * NYP field name suffix.
	 *
	 * @var int|string|null
	 */
	protected static $nyp_suffix = '';

	/**
	 * Initialize!
	 *
	 * @return void
	 */
	public static function init() {

		// Support for NYP.
		add_action( 'woocommerce_bundled_product_add_to_cart', array( __CLASS__, 'nyp_price_input_support' ), 9, 2 );
		add_action( 'woocommerce_bundled_single_variation', array( __CLASS__, 'nyp_price_input_support_variable' ), 12, 2 );

		if ( version_compare( WC_Name_Your_Price()->version, '3.0', '>=' ) ) {
			add_filter( 'wc_nyp_field_suffix', array( __CLASS__, 'nyp_cart_suffix' ), 10, 2 );
		} else {
			add_filter( 'nyp_field_prefix', array( __CLASS__, 'nyp_cart_suffix' ), 10, 2 );
		}

		// Validate add to cart NYP.
		add_filter( 'woocommerce_bundled_item_add_to_cart_validation', array( __CLASS__, 'validate_bundled_item_nyp' ), 10, 5 );

		// Add NYP identifier to bundled item stamp.
		add_filter( 'woocommerce_bundled_item_cart_item_identifier', array( __CLASS__, 'bundled_item_nyp_stamp' ), 10, 2 );

		// Before and after add-to-cart handling.
		add_action( 'woocommerce_bundled_item_before_add_to_cart', array( __CLASS__, 'before_bundled_add_to_cart' ), 10, 5 );
		add_action( 'woocommerce_bundled_item_after_add_to_cart', array( __CLASS__, 'after_bundled_add_to_cart' ), 10, 5 );

		// Load child NYP data from the parent cart item data array.
		add_filter( 'woocommerce_bundled_item_cart_data', array( __CLASS__, 'get_bundled_cart_item_data_from_parent' ), 10, 2 );

		// Bundle Sells support.
		add_action( 'woocommerce_bundle_sell_before_add_to_cart', array( __CLASS__, 'before_bundle_sell_add_to_cart' ), 10, 5 );
		add_action( 'woocommerce_bundle_sell_after_add_to_cart', array( __CLASS__, 'after_bundled_add_to_cart' ), 10, 5 );
		add_filter( 'woocommerce_bundle_sell_cart_data', array( __CLASS__, 'bundle_sell_cart_data' ), 10, 2 );

		// Order editing requires the exception-based validation API fixed in NYP 3.5.0.
		if ( version_compare( WC_Name_Your_Price()->version, '3.5.0', '>=' ) ) {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_scripts' ), 20 );
			add_filter( 'woocommerce_editing_bundle_in_order_configuration', array( __CLASS__, 'admin_order_configuration' ), 10, 3 );
			add_filter( 'woocommerce_bundled_item_add_to_order_validation', array( __CLASS__, 'admin_validate_nyp' ), 10, 6 );
			add_filter( 'woocommerce_rebuild_posted_bundle_form_data', array( __CLASS__, 'restore_nyp_form_data' ), 10, 2 );
			add_filter( 'woocommerce_is_bundle_container_order_item_editable', array( __CLASS__, 'nyp_order_editable' ), 10, 2 );
			add_filter( 'woocommerce_auto_add_bundled_items', array( __CLASS__, 'nyp_auto_add' ), 10, 2 );
		}
	}

	/**
	 * Load NYP and WooCommerce's variation controller on order screens.
	 *
	 * @since 8.6.0
	 * @return void
	 */
	public static function admin_scripts() {
		if ( ! wp_script_is( 'wc-pb-admin-order-panel' ) ) {
			return;
		}
		WC_Name_Your_Price()->display->register_scripts();
		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		wp_enqueue_script( 'wc-pb-admin-order-nyp', WC_PB()->plugin_url() . '/assets/js/admin/meta-boxes-order-nyp' . $suffix . '.js', array( 'wc-pb-admin-order-panel', 'woocommerce-nyp', 'wc-add-to-cart-variation' ), WC_PB()->version, true );
	}

	/**
	 * Print the native template required by WooCommerce's variation controller.
	 *
	 * @since 8.6.0
	 * @deprecated 8.7.0
	 * @return void
	 */
	public static function admin_variation_template() {
		wc_deprecated_function( __METHOD__, '8.7.0', 'WC_PB_Admin::admin_variation_template' );
		// WC_PB_Admin loads only in admin; keep the released behavior elsewhere.
		if ( class_exists( 'WC_PB_Admin' ) ) {
			WC_PB_Admin::admin_variation_template();
		} else {
			wc_get_template( 'single-product/add-to-cart/variation.php' );
		}
	}

	/**
	 * Whether the order form should show an item's NYP input: the form hides prices by filtering the priced-individually flag.
	 *
	 * @since 8.6.0
	 * @param WC_Bundled_Item $item Bundled item.
	 * @return bool
	 */
	protected static function is_order_form_nyp( $item ) {
		$data    = $item->get_data();
		$product = $item->get_product();
		return doing_action( 'wp_ajax_woocommerce_configure_bundle_order_item' ) && isset( $data['priced_individually'] ) && 'yes' === $data['priced_individually'] && $product && $product->is_type( array( 'simple', 'variable' ) ) && WC_PB()->compatibility->is_nyp( $product ) && version_compare( WC_Name_Your_Price()->version, '3.5.0', '>=' );
	}

	/**
	 * Include the chosen unit price and native order-item totals in an admin edit.
	 *
	 * @since 8.6.0
	 * @param mixed $configuration Posted configuration.
	 * @param mixed $bundle Product bundle.
	 * @param mixed $item Container order item.
	 * @return mixed
	 */
	public static function admin_order_configuration( $configuration, $bundle, $item ) {
		if ( ! doing_action( 'wp_ajax_woocommerce_edit_bundle_in_order' ) || ! is_array( $configuration ) || ! $bundle instanceof WC_Product_Bundle || ! $item instanceof WC_Order_Item_Product ) {
			return $configuration;
		}
		foreach ( $bundle->get_bundled_items() as $id => $bundled_item ) {
			if ( ! $bundled_item->is_priced_individually() || ! isset( $configuration[ $id ] ) || ! is_array( $configuration[ $id ] ) || ( isset( $configuration[ $id ]['args'] ) && ! is_array( $configuration[ $id ]['args'] ) ) ) {
				continue;
			}
			$product = ! empty( $configuration[ $id ]['variation_id'] ) ? wc_get_product( $configuration[ $id ]['variation_id'] ) : $bundled_item->get_product();
			if ( ! $product || ! $product->is_type( array( 'simple', 'variation' ) ) || ! WC_Name_Your_Price_Helpers::is_nyp( $product ) ) {
				continue;
			}
			// The AJAX handler parses serialized fields into POST; NYP reads REQUEST and applies its public price filter.
			$field              = 'nyp-' . $id;
			$_REQUEST[ $field ] = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? $_POST[ $field ] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- The admin AJAX handler verifies the nonce and order-edit capability; NYP unslashes and sanitizes this input.
			$price              = WC_Name_Your_Price_Helpers::get_posted_price( $product, '-' . $id );

			$configuration[ $id ]['nyp'] = $price;
			if ( ! is_numeric( $price ) || ! is_finite( (float) $price ) || (float) $price < 0 ) {
				continue; // The native NYP validator rejects this before any order items are added.
			}
			$quantity                                 = isset( $configuration[ $id ]['quantity'] ) ? absint( $configuration[ $id ]['quantity'] ) : absint( $bundled_item->get_quantity( 'default' ) );
			$price                                    = WC_PB_Product_Prices::get_discounted_price( $price, $bundled_item->get_discount( '', $product ) );
			$total                                    = wc_get_price_excluding_tax(
				$product,
				array(
					'price' => $price,
					'qty'   => $quantity * $item->get_quantity(),
				)
			);
			$configuration[ $id ]['args']['subtotal'] = isset( $configuration[ $id ]['args']['subtotal'] ) ? $configuration[ $id ]['args']['subtotal'] : $total;
			$configuration[ $id ]['args']['total']    = isset( $configuration[ $id ]['args']['total'] ) ? $configuration[ $id ]['args']['total'] : $total;
		}
		return $configuration;
	}

	/**
	 * Validate a selected NYP amount before the order writer saves any items.
	 *
	 * @since 8.6.0
	 * @param mixed $valid Existing validation result.
	 * @param mixed $bundle Bundle product.
	 * @param mixed $item Bundled item.
	 * @param mixed $quantity Selected quantity.
	 * @param mixed $variation_id Selected variation.
	 * @param mixed $configuration Bundle configuration.
	 * @return mixed
	 * @throws Exception When the native NYP validator rejects the price.
	 */
	public static function admin_validate_nyp( $valid, $bundle, $item, $quantity, $variation_id, $configuration ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! doing_action( 'wp_ajax_woocommerce_edit_bundle_in_order' ) || ! $item instanceof WC_Bundled_Item || ! $item->is_priced_individually() || ! is_array( $configuration ) ) {
			return $valid;
		}
		$product = $variation_id ? wc_get_product( $variation_id ) : $item->get_product();
		if ( $product && $product->is_type( array( 'simple', 'variation' ) ) && WC_Name_Your_Price_Helpers::is_nyp( $product ) ) {
			$price = isset( $configuration[ $item->get_id() ]['nyp'] ) ? $configuration[ $item->get_id() ]['nyp'] : '';
			if ( is_numeric( $price ) && ! is_finite( (float) $price ) ) {
				$price = ''; // NYP rejects an empty price but its numeric check can otherwise accept NAN.
			}
			try {
				WC_Name_Your_Price()->cart->validate_price(
					$product,
					$quantity,
					$price,
					'',
					array(
						'context'         => 'add-to-order',
						'throw_exception' => true,
					)
				);
			} catch ( Exception $e ) {
				// The admin alert needs plain text; NYP formats prices as HTML.
				throw new Exception( esc_html( wp_strip_all_tags( $e->getMessage() ) ) );
			}
		}
		return $valid;
	}

	/**
	 * Restore saved NYP amounts using the input's store number format.
	 *
	 * @since 8.6.0
	 * @param mixed $form_data Form fields.
	 * @param mixed $configuration Stored configuration.
	 * @return mixed
	 */
	public static function restore_nyp_form_data( $form_data, $configuration ) {
		if ( ! doing_action( 'wp_ajax_woocommerce_configure_bundle_order_item' ) || ! is_array( $form_data ) || ! is_array( $configuration ) ) {
			return $form_data;
		}
		foreach ( $configuration as $id => $data ) {
			if ( is_array( $data ) && isset( $data['nyp'] ) && is_numeric( $data['nyp'] ) ) {
				$form_data[ 'nyp-' . $id ] = WC_Name_Your_Price_Helpers::format_price( (float) $data['nyp'] );
			}
		}
		return $form_data;
	}

	/**
	 * Simple NYP products also require order configuration.
	 *
	 * @since 8.6.0
	 * @param mixed $editable Existing editable flag.
	 * @param mixed $bundle Bundle product.
	 * @return mixed
	 */
	public static function nyp_order_editable( $editable, $bundle ) {
		if ( false !== $editable || ! $bundle instanceof WC_Product_Bundle ) {
			return $editable;
		}
		foreach ( $bundle->get_bundled_items() as $item ) {
			$product = $item->get_product();
			if ( $product && $item->is_priced_individually() && $product->is_type( array( 'simple', 'variable' ) ) && WC_PB()->compatibility->is_nyp( $product ) ) {
				return true;
			}
		}
		return $editable;
	}

	/**
	 * Leave NYP bundles unconfigured until an administrator supplies their prices.
	 *
	 * @since 8.6.0
	 * @param mixed $auto_add Existing automatic population flag.
	 * @param mixed $bundle Bundle product.
	 * @return mixed
	 */
	public static function nyp_auto_add( $auto_add, $bundle ) {
		return true === $auto_add && self::nyp_order_editable( false, $bundle ) ? false : $auto_add;
	}

	/**
	 * Support for bundled item NYP.
	 *
	 * @param  int             $product_id - The product ID.
	 * @param  WC_Bundled_Item $item     - The bundled item.
	 * @return void
	 */
	public static function nyp_price_input_support( $product_id, $item ) {

		global $product;

		$the_product = ! empty( WC_PB_Compatibility::$compat_product ) ? WC_PB_Compatibility::$compat_product : $product;

		// Bail out early.
		if ( ! is_a( $the_product, 'WC_Product' ) ) {
			return;
		}

		// In admin context `is_priced_individually` is filtered to return false. See function ajax_bundle_order_item_form.
		if ( 'bundle' === $the_product->get_type() && false === $item->is_priced_individually() && ! self::is_order_form_nyp( $item ) ) {
			return;
		}

		if ( 'simple' === $item->product->get_type() ) {

			self::$nyp_suffix = $item->get_id();

			if ( $item->is_optional() || ! $item->get_quantity( 'min' ) ) {
				add_filter( 'wc_nyp_data_attributes', array( __CLASS__, 'nyp_data_attributes' ) );
			}

			WC_Name_Your_Price()->display->display_price_input( $product_id, self::nyp_cart_suffix( false, $product_id ) );

			remove_filter( 'wc_nyp_data_attributes', array( __CLASS__, 'nyp_data_attributes' ) );

			self::$nyp_suffix = '';
		}
	}

	/**
	 * Support for bundled variable item NYP.
	 *
	 * @param  int             $product_id - The product ID.
	 * @param  WC_Bundled_Item $item     - The bundled item.
	 * @return void
	 */
	public static function nyp_price_input_support_variable( $product_id, $item ) {

		global $product;

		$the_product = ! empty( WC_PB_Compatibility::$compat_product ) ? WC_PB_Compatibility::$compat_product : $product;

		// Bail out early.
		if ( ! is_a( $the_product, 'WC_Product' ) ) {
			return;
		}

		// In admin context `is_priced_individually` is filtered to return false. See function ajax_bundle_order_item_form.
		if ( 'bundle' === $the_product->get_type() && false === $item->is_priced_individually() && ! self::is_order_form_nyp( $item ) ) {
			return;
		}

		self::$nyp_suffix = $item->get_id();

		if ( $item->is_optional() || ! $item->get_quantity( 'min' ) ) {
			add_filter( 'wc_nyp_data_attributes', array( __CLASS__, 'nyp_data_attributes' ) );
		}

		add_filter( 'wc_nyp_force_display_price_input', '__return_true' );

		WC_Name_Your_Price()->display->display_price_input( $product_id, self::nyp_cart_suffix( false, $product_id ) );

		remove_filter( 'wc_nyp_force_display_price_input', '__return_true' );

		remove_filter( 'wc_nyp_data_attributes', array( __CLASS__, 'nyp_data_attributes' ) );

		self::$nyp_suffix = '';
	}

	/**
	 * Adds bundled item's optional setting to the NYP attributes.
	 *
	 * @since  6.0.4
	 *
	 * @param  array $attributes - The array of attributes.
	 * @return array
	 */
	public static function nyp_data_attributes( $attributes ) {
		$attributes['optional'] = 'yes';
		return $attributes;
	}

	/**
	 * Sets a unique suffix for unique NYP products. The suffix is set and re-set globally before validating and adding to cart.
	 *
	 * @param  string|false $suffix - The suffix.
	 * @param  int          $product_id - The product ID.
	 * @return string|false
	 */
	public static function nyp_cart_suffix( $suffix, $product_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

		if ( ! empty( self::$nyp_suffix ) ) {
			$suffix = '-' . self::$nyp_suffix;
		}

		if ( ! empty( WC_PB_Compatibility::$bundle_prefix ) ) {
			$suffix = '-' . self::$nyp_suffix . '-' . WC_PB_Compatibility::$bundle_prefix;
		}

		return $suffix;
	}

	/**
	 * Add nyp identifier to bundled item stamp, in order to generate new cart ids for bundles with different nyp configurations.
	 *
	 * @param  array  $bundled_item_stamp - The bundled item stamp.
	 * @param  string $bundled_item_id - The bundled item ID.
	 * @return array
	 */
	public static function bundled_item_nyp_stamp( $bundled_item_stamp, $bundled_item_id ) {

		$nyp_data = array();

		// Set nyp suffix.
		self::$nyp_suffix = $bundled_item_id;

		$bundled_product_id   = $bundled_item_stamp['product_id'];
		$bundled_variation_id = ! empty( $bundled_item_stamp['variation_id'] ) ? $bundled_item_stamp['variation_id'] : 0;

		$nyp_data = WC_Name_Your_Price()->cart->add_cart_item_data( $nyp_data, $bundled_product_id, $bundled_variation_id );

		// Reset nyp suffix.
		self::$nyp_suffix = '';

		if ( ! empty( $nyp_data['nyp'] ) ) {
			$bundled_item_stamp['nyp'] = $nyp_data['nyp'];
		}

		return $bundled_item_stamp;
	}

	/**
	 * Validate bundled item NYP.
	 *
	 * @param  bool              $add - Whether to add the item to the cart.
	 * @param  WC_Bundled_Item   $bundle - The bundle.
	 * @param  WC_Product_Bundle $bundled_item - The bundled item.
	 * @param  int               $quantity - The quantity.
	 * @param  int               $variation_id - The variation ID.
	 * @return bool
	 */
	public static function validate_bundled_item_nyp( $add, $bundle, $bundled_item, $quantity, $variation_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

		// Ordering again? When ordering again, do not revalidate.
		$order_again = isset( $_GET['order_again'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( wc_clean( $_GET['_wpnonce'] ), 'woocommerce-order_again' );// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		if ( $order_again ) {
			return $add;
		}

		$bundled_item_id = $bundled_item->get_id();
		$product_id      = $bundled_item->get_product_id();

		if ( $bundled_item->is_priced_individually() ) {

			self::$nyp_suffix = $bundled_item_id;

			if ( ! WC_Name_Your_Price()->cart->validate_add_cart_item( true, $product_id, $quantity, $variation_id ) ) {
				$add = false;
			}

			self::$nyp_suffix = '';
		}

		return $add;
	}

	/**
	 * Runs after adding a bundled item to the cart.
	 *
	 * @param  int   $product_id - The product ID.
	 * @param  int   $quantity - The quantity.
	 * @param  int   $variation_id - The variation ID.
	 * @param  array $variations - The variations.
	 * @param  array $bundled_item_cart_data - The bundled item cart data.
	 * @return void
	 */
	public static function after_bundled_add_to_cart( $product_id, $quantity, $variation_id, $variations, $bundled_item_cart_data ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

		// Reset nyp suffix.
		self::$nyp_suffix = '';

		add_filter( 'woocommerce_add_cart_item_data', array( WC_Name_Your_Price()->cart, 'add_cart_item_data' ), 5, 3 );
	}

	/**
	 * Runs before adding a bundled item to the cart.
	 *
	 * @param  int   $product_id - The product ID.
	 * @param  int   $quantity - The quantity.
	 * @param  int   $variation_id - The variation ID.
	 * @param  array $variations - The variations.
	 * @param  array $bundled_item_cart_data - The bundled item cart data.
	 * @return void
	 */
	public static function before_bundled_add_to_cart( $product_id, $quantity, $variation_id, $variations, $bundled_item_cart_data ) {

		// Set nyp suffix.
		self::$nyp_suffix = $bundled_item_cart_data['bundled_item_id'];

		remove_filter( 'woocommerce_add_cart_item_data', array( WC_Name_Your_Price()->cart, 'add_cart_item_data' ), 5 );
	}

	/**
	 * Retrieve child cart item data from the parent cart item data array, if necessary.
	 *
	 * @param  array $bundled_item_cart_data - The bundled item cart data.
	 * @param  array $cart_item_data - The cart item data.
	 * @return array
	 */
	public static function get_bundled_cart_item_data_from_parent( $bundled_item_cart_data, $cart_item_data ) {

		// NYP cart item data is already stored in the composite_data array, so we can grab it from there instead of allowing NYP to re-add it.
		if ( isset( $bundled_item_cart_data['bundled_item_id'] ) && isset( $cart_item_data['stamp'][ $bundled_item_cart_data['bundled_item_id'] ]['nyp'] ) ) {
			$bundled_item_cart_data['nyp'] = $cart_item_data['stamp'][ $bundled_item_cart_data['bundled_item_id'] ]['nyp'];
		}

		return $bundled_item_cart_data;
	}

	/**
	 * Runs before adding a bundle sell item to the cart.
	 *
	 * @param  int    $product_id
	 * @param  int    $quantity
	 * @param  int    $variation_id
	 * @param  array  $variations
	 * @param  array  $bundled_item_cart_data
	 * @return void
	 */
	public static function before_bundle_sell_add_to_cart( $product_id, $quantity, $variation_id, $variations, $bundled_item_cart_data ) {

		// Set nyp suffix.
		self::$nyp_suffix = $bundled_item_cart_data['bundle_sell_id'];

		remove_filter( 'woocommerce_add_cart_item_data', array( WC_Name_Your_Price()->cart, 'add_cart_item_data' ), 5 );
	}

	/**
	 * Add NYP value to bundle sell cart item data.
	 *
	 * @param  array  $bundled_item_cart_data
	 * @param array   $bundle_sell_configuration
	 * @return array
	 */
	public static function bundle_sell_cart_data( $bundled_item_cart_data, $bundle_sell_configuration ) {
		return array_merge( $bundled_item_cart_data, self::bundled_item_nyp_stamp( $bundle_sell_configuration, $bundled_item_cart_data['bundle_sell_id'] ) );
	}

	/**
	 * Sets a unique prefix for unique NYP products. The prefix is set and re-set globally before validating and adding to cart.
	 *
	 * @param  string|false $prefix - The prefix.
	 * @param  int          $product_id - The product ID.
	 * @return string|false
	 * @deprecated 6.2.2
	 */
	public static function nyp_cart_prefix( $prefix, $product_id ) {
		wc_deprecated_function( __METHOD__, '6.2.2', 'Method has been renamed nyp_cart_suffix' );
		return self::nyp_cart_suffix( $prefix, $product_id );
	}

}
WC_PB_NYP_Compatibility::init();
