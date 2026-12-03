<?php
/**
 * woocommerce_product_addons class
 * */
if ( ! class_exists( 'WC_Conditional_Content' ) ) {

	/**
	 * The main class for Conditional Content
	 */
	class WC_Conditional_Content {

		private static $instance;

		/**
		 * Boots up the conditional content extension.
		 */
		public static function register() {
			if ( empty( self::$instance ) ) {
				self::$instance = new WC_Conditional_Content();
			}
		}

		private static $version = null;


		/**
		 * Creates a new instance of the WC_Conditional_Content class.
		 */
		public function __construct() {
			//include some defaults via our filters
			add_filter( 'wc_conditional_content_get_locations', array( $this, 'default_locations' ), 0 );
			add_filter( 'wc_conditional_content_get_rule_types', array( $this, 'default_rule_types' ), 0 );
			add_filter( 'wc_conditional_content_get_rule_operators', array( $this, 'default_rule_operators' ), 0 );

			//Include some core functions
			include 'classes/class-wc-conditional-content-compatibility.php';
			include 'woocommerce-conditional-content-functions.php';

			//Include our default rule classes
			include 'classes/rules/base.php';
			include 'classes/engine/interface-wccc-pure-rule.php';
			include 'classes/engine/class-wccc-subject.php';
			include 'classes/engine/class-wccc-facts.php';
			include 'classes/engine/class-wccc-engine.php';
			include 'classes/engine/class-wccc-compare.php';
			include 'classes/engine/class-wccc-evaluator.php';
			include 'classes/rules/pure.php';
			include 'classes/engine/facts/request.php';
			include 'classes/engine/facts/product.php';
			include 'classes/engine/facts/customer.php';
			include 'classes/engine/facts/cart.php';
			include 'classes/rules/general.php';
			include 'classes/rules/products.php';
			include 'classes/rules/schedule.php';
			include 'classes/rules/stock.php';
			include 'classes/rules/store.php';
			include 'classes/rules/sales.php';
			include 'classes/rules/users.php';
			include 'classes/rules/taxonomy.php';
			include 'classes/rules/wordpress.php';

			include 'classes/rules/cart.php';

			include 'classes/rules/geo.php';
			include 'classes/rules/wpml.php';

			//REST controller for the private post types: readable only by their editors.
			include 'classes/class-wccc-rest-private-posts-controller.php';

			//Include and register the taxonomy for storing the content blocks and their rules.
			include 'classes/class-wc-conditional-content-taxonomy.php';
			WC_Conditional_Content_Taxonomy::register();

			//Condition sets: named rule sets, edited with the same metabox.
			include 'classes/class-wccc-condition-sets.php';
			WCCC_Condition_Sets::register();

			//The block that places a content block in the site editor; registered on every request.
			include 'classes/blocks/class-wccc-content-block.php';
			WCCC_Content_Block::register();

			//The Style and Tone a content block renders with.
			include 'classes/class-wccc-content-style.php';
			WCCC_Content_Style::register();

			//Cart-dependent blocks render as a sealed placeholder, evaluated after the page loads.
			include 'classes/blocks/class-wccc-deferred.php';

			//One batched REST request decides every deferred block on the page.
			include 'classes/class-wccc-evaluate-endpoint.php';
			WCCC_Evaluate_Endpoint::register();

			//Conditions on any block: the attribute, the render gate and the editor preview.
			include 'classes/blocks/class-wccc-block-conditions.php';
			WCCC_Block_Conditions::register();

			//Include the admin interface builder and its input field types.
			include 'classes/class-wc-conditional-content-input-builder.php';
			include 'classes/inputs/input.php';
			include 'classes/inputs/html-always.php';
			include 'classes/inputs/text.php';
			include 'classes/inputs/text-text.php';
			include 'classes/inputs/date.php';
			include 'classes/inputs/select.php';
			include 'classes/inputs/product-select.php';
			include 'classes/inputs/cart-product-select.php';
			include 'classes/inputs/cart-category-select.php';
			include 'classes/inputs/chosen-select.php';
			include 'classes/inputs/order-status.php';

			include 'admin/class-wc-conditional-content-admin-controller.php';
			include 'classes/class-wc-conditional-content-display.php';

			/*
			 * Only the wiring is request-dependent, not the class definitions.
			 *
			 * These includes used to live inside this branch, so which classes
			 * existed depended on the kind of request. That made
			 * woocommerce_conditional_content_get_input_object() answer
			 * differently on the front end than in wp-admin, and it made the
			 * plugin impossible to load whole in a test process. Declaring the
			 * classes costs ~3ms on a cold OPcache and effectively nothing warm.
			 */
			if ( is_admin() || defined( 'DOING_AJAX' ) ) {
				WC_Conditional_Content_Admin_Controller::register();
			} else {
				WC_Conditional_Content_Display::register();
			}
		}

		/**
		 * Hooked into wc_conditional_content_get_rule_types to get the default list of rule types.
		 *
		 * @param array $types Current list, if any, of rule types.
		 *
		 * @return array the list of rule types.
		 */
		public function default_rule_types( $types ): array {
			$types = array(
				__( 'General', 'wc_conditional_content' )  => array(
					'general_always' => __( 'Always', 'wc_conditional_content' ),
				),
				__( 'Product', 'wc_conditional_content' )  => array(
					'product_select'    => __( 'Products', 'wc_conditional_content' ),
					'product_type'      => __( 'Product Type', 'wc_conditional_content' ),
					'product_category'  => __( 'Product Category', 'wc_conditional_content' ),
					'product_attribute' => __( 'Product Attributes', 'wc_conditional_content' ),
					'product_tag'       => __( 'Product Tag', 'wc_conditional_content' ),
					'product_price'     => __( 'Product Price', 'wc_conditional_content' ),
					'product_custom_field' => __( 'Product Custom Field', 'wc_conditional_content' ),
				),
				__( 'Schedule', 'wc_conditional_content' ) => array(
					'schedule_date' => __( 'Date', 'wc_conditional_content' ),
					'schedule_day'  => __( 'Day', 'wc_conditional_content' ),
					'schedule_time' => __( 'Time', 'wc_conditional_content' ),
				),
				__( 'Stock', 'wc_conditional_content' )    => array(
					'stock_status' => __( 'Stock Status', 'wc_conditional_content' ),
					'stock_level'  => __( 'Stock Level', 'wc_conditional_content' ),
				),
				__( 'Sales', 'wc_conditional_content' )    => array(
					'sale_schedule' => __( 'Sale Date', 'wc_conditional_content' ),
					'sale_status'   => __( 'Sale Status', 'wc_conditional_content' ),
				),
				__( 'Membership', 'wc_conditional_content' ) => array(
					'users_user'           => __( 'User', 'wc_conditional_content' ),
					'users_role'           => __( 'Role', 'wc_conditional_content' ),
					'users_authentication' => __( 'Authentication', 'wc_conditional_content' ),
				),
				__( 'Store', 'wc_conditional_content' )    => array(
					'store_order_count' => __( 'Order Count and Status', 'wc_conditional_content' ),
					'store_order_history' => __( 'Ordered Product(s)', 'wc_conditional_content' ),
					'store_total_spent' => __( 'Total Spent', 'wc_conditional_content' ),
					'store_last_order_days' => __( 'Days Since Last Order', 'wc_conditional_content' ),
				),
				__( 'Cart', 'wc_conditional_content' )     => array(
					'cart_quantity'           => __( 'Cart Total Quantity', 'wc_conditional_content' ),
					'cart_total'              => __( 'Cart Total Monetary Amount', 'wc_conditional_content' ),
					'cart_product'            => __( 'Cart Products', 'wc_conditional_content' ),
					'cart_category'           => __( 'Cart Categories', 'wc_conditional_content' ),
					'cart_line_item_product'  => __( 'Cart Line Item Product', 'wc_conditional_content' ),
					'cart_line_item_quantity' => __( 'Cart Line Item Quantity', 'wc_conditional_content' ),
				),
				__( 'Geography', 'wc_conditional_content' ) => array(
					'geo_country_code' => __( 'Country', 'wc_conditional_content' ),
					'wpml_language'    => __( 'WPML Language Code', 'wc_conditional_content' ),
				),
				__( 'Taxonomy', 'wc_conditional_content' ) => array(
					'taxonomy_product_category' => __( 'Product Category Archive' ),
				),
					__( 'Page', 'wc_conditional_content' )     => array(
						'page_select'          => __( 'Page', 'wc_conditional_content' ),
						'post_type_select'     => __( 'Post Type', 'wc_conditional_content' ),
						'post_location_select' => __( 'Singular or Archive', 'wc_conditional_content' ),
					),
			);

			// WooCommerce registers product_brand on init, from 9.6.
			if ( taxonomy_exists( 'product_brand' ) ) {
				$types[ __( 'Product', 'wc_conditional_content' ) ]['product_brand'] = __( 'Product Brand', 'wc_conditional_content' );
			}

			return $types;
		}

		/**
		 * Hooked into wc_conditional_content_get_rule_operators.  Get's the default list of rule operators.
		 *
		 * @param array $operators The current list, if any, of operators for rule types.
		 *
		 * @return array
		 */
		public function default_rule_operators( $operators ) {
			$operators = array(
				'==' => __( 'is equal to', 'wc_conditional_content' ),
				'!=' => __( 'is not equal to', 'wc_conditional_content' ),
			);

			return $operators;
		}

		/**
		 * Hooked into wc_conditional_content_get_locations.  Get's a list of actions and filters which can be used to
		 * output conditional content.
		 *
		 * @param array $locations The current list, if any, of configured action hooks and filters.
		 *
		 * @return array
		 */
		public function default_locations( $locations ) {
			$locations = array(
				'woocommerce'    => array(
					'title'       => __( 'WooCommerce', 'wc_conditional_content' ),
					'description' => __( 'The single product page', 'wc_conditional_content' ),
					'hooks'       => array(
						'woocommerce_before_main_content' => array(
							'action'      => 'woocommerce_before_main_content',
							'priority'    => 0,
							'title'       => __( 'Before main content', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_main_content'  => array(
							'action'      => 'woocommerce_after_main_content',
							'priority'    => 0,
							'title'       => __( 'After main content', 'wc_conditional_content' ),
							'description' => '',
						),
					),
				),
				'shop'           => array(
					'title'       => __( 'Shop', 'wc_conditional_content' ),
					'description' => __( 'The single product page', 'wc_conditional_content' ),
					'hooks'       => array(
						'woocommerce_before_shop_loop' => array(
							'action'      => 'woocommerce_before_shop_loop',
							'priority'    => 0,
							'title'       => __( 'Before shop loop', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_shop_loop'  => array(
							'action'      => 'woocommerce_after_shop_loop',
							'priority'    => 0,
							'title'       => __( 'After shop loop', 'wc_conditional_content' ),
							'description' => '',
						),
					),
				),
				'single-product' => array(
					'title'       => __( 'Single Product', 'wc_conditional_content' ),
					'description' => __( 'The single product page', 'wc_conditional_content' ),
					'hooks'       => array(
						'woocommerce_before_single_product_summary' => array(
							'action'      => 'woocommerce_before_single_product_summary',
							'priority'    => 0,
							'title'       => __( 'Before single product summary', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_single_product_summary' => array(
							'action'      => 'woocommerce_after_single_product_summary',
							'priority'    => 0,
							'title'       => __( 'After single product summary', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_show_product_sale_flash' => array(
							'action'      => 'woocommerce_before_single_product_summary',
							'priority'    => 11,
							'title'       => __( 'After sale flash', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_show_product_images'  => array(
							'action'      => 'woocommerce_before_single_product_summary',
							'priority'    => 21,
							'title'       => __( 'After product images', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_template_single_title' => array(
							'action'      => 'woocommerce_single_product_summary',
							'priority'    => 6,
							'title'       => __( 'After product title', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_template_single_price' => array(
							'action'      => 'woocommerce_single_product_summary',
							'priority'    => 11,
							'title'       => __( 'After product price', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_template_single_excerpt' => array(
							'action'      => 'woocommerce_single_product_summary',
							'priority'    => 21,
							'title'       => __( 'After product description', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_template_single_add_to_cart' => array(
							'action'      => 'woocommerce_single_product_summary',
							'priority'    => 31,
							'title'       => __( 'After add to cart', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_template_single_meta' => array(
							'action'      => 'woocommerce_single_product_summary',
							'priority'    => 41,
							'title'       => __( 'After product meta', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_template_single_sharing' => array(
							'action'      => 'woocommerce_single_product_summary',
							'priority'    => 51,
							'title'       => __( 'After product sharing', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_output_product_data_tabs' => array(
							'action'      => 'woocommerce_after_single_product_summary',
							'priority'    => 11,
							'title'       => __( 'After product data tabs', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_output_related_products' => array(
							'action'      => 'woocommerce_after_single_product_summary',
							'priority'    => 21,
							'title'       => __( 'After related products', 'wc_conditional_content' ),
							'description' => '',
						),
					),
				),
				'cart' => array(
					'title'       => __( 'Classic Cart', 'wc_conditional_content' ),
					'description' => __( 'The classic cart page', 'wc_conditional_content' ),
					'hooks'       => array(
						'woocommerce_before_cart' => array(
							'action'      => 'woocommerce_before_cart',
							'priority'    => 0,
							'title'       => __( 'Before cart', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_before_cart_table' => array(
							'action'      => 'woocommerce_before_cart_table',
							'priority'    => 0,
							'title'       => __( 'Before cart table', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_cart_table' => array(
							'action'      => 'woocommerce_after_cart_table',
							'priority'    => 0,
							'title'       => __( 'After cart table', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_before_cart_totals' => array(
							'action'      => 'woocommerce_before_cart_totals',
							'priority'    => 0,
							'title'       => __( 'Before cart totals', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_before_proceed_to_checkout' => array(
							'action'      => 'woocommerce_proceed_to_checkout',
							'priority'    => 5,
							'title'       => __( 'Before checkout button', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_proceed_to_checkout' => array(
							'action'      => 'woocommerce_proceed_to_checkout',
							'priority'    => 30,
							'title'       => __( 'After checkout button', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_cart' => array(
							'action'      => 'woocommerce_after_cart',
							'priority'    => 0,
							'title'       => __( 'After cart', 'wc_conditional_content' ),
							'description' => '',
						),
					),
				),
				'checkout' => array(
					'title'       => __( 'Classic Checkout', 'wc_conditional_content' ),
					'description' => __( 'The classic checkout page', 'wc_conditional_content' ),
					'hooks'       => array(
						'woocommerce_before_checkout_form' => array(
							'action'      => 'woocommerce_before_checkout_form',
							'priority'    => 0,
							'title'       => __( 'Before checkout form', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_checkout_before_customer_details' => array(
							'action'      => 'woocommerce_checkout_before_customer_details',
							'priority'    => 0,
							'title'       => __( 'Before customer details', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_checkout_after_customer_details' => array(
							'action'      => 'woocommerce_checkout_after_customer_details',
							'priority'    => 0,
							'title'       => __( 'After customer details', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_checkout_before_order_review' => array(
							'action'      => 'woocommerce_checkout_before_order_review',
							'priority'    => 0,
							'title'       => __( 'Before order review', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_review_order_before_payment' => array(
							'action'      => 'woocommerce_review_order_before_payment',
							'priority'    => 0,
							'title'       => __( 'Before payment methods', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_review_order_before_submit' => array(
							'action'      => 'woocommerce_review_order_before_submit',
							'priority'    => 0,
							'title'       => __( 'Before place order button', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_review_order_after_submit' => array(
							'action'      => 'woocommerce_review_order_after_submit',
							'priority'    => 0,
							'title'       => __( 'After place order button', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_checkout_form' => array(
							'action'      => 'woocommerce_after_checkout_form',
							'priority'    => 0,
							'title'       => __( 'After checkout form', 'wc_conditional_content' ),
							'description' => '',
						),
					),
				),
				'order-received' => array(
					'title'       => __( 'Order Received', 'wc_conditional_content' ),
					'description' => __( 'The order received page', 'wc_conditional_content' ),
					'hooks'       => array(
						'woocommerce_before_thankyou' => array(
							'action'      => 'woocommerce_before_thankyou',
							'priority'    => 0,
							'title'       => __( 'Before order details', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_thankyou' => array(
							'action'      => 'woocommerce_thankyou',
							'priority'    => 20,
							'title'       => __( 'After order details', 'wc_conditional_content' ),
							'description' => '',
						),
					),
				),
				'mini-cart' => array(
					'title'       => __( 'Classic Mini Cart', 'wc_conditional_content' ),
					'description' => __( 'The classic mini cart widget', 'wc_conditional_content' ),
					'hooks'       => array(
						'woocommerce_before_mini_cart' => array(
							'action'      => 'woocommerce_before_mini_cart',
							'priority'    => 0,
							'title'       => __( 'Before mini cart', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_widget_shopping_cart_before_buttons' => array(
							'action'      => 'woocommerce_widget_shopping_cart_before_buttons',
							'priority'    => 0,
							'title'       => __( 'Before mini cart buttons', 'wc_conditional_content' ),
							'description' => '',
						),
						'woocommerce_after_mini_cart' => array(
							'action'      => 'woocommerce_after_mini_cart',
							'priority'    => 0,
							'title'       => __( 'After mini cart', 'wc_conditional_content' ),
							'description' => '',
						),
					),
				),
			);

			return $locations;
		}

		/** Helper Functions **************************************************************** */

		/**
		 * Return a nonce field.
		 *
		 * @access public
		 *
		 * @param mixed $action
		 * @param bool $referer (default: true)
		 * @param bool $echo_output
		 *
		 * @return string
		 */
		public static function nonce_field( $action, bool $referer = true, bool $echo_output = true ): string {
			return wp_nonce_field( 'wcccaction-' . $action, '_n', $referer, $echo_output );
		}

		/**
		 * Return a url with a nonce appended.
		 *
		 * @access public
		 *
		 * @param string $action
		 * @param string $url (default: '')
		 *
		 * @return string
		 */
		public static function nonce_url( $action, $url = '' ) {
			return add_query_arg(
				array(
					'_n'         => wp_create_nonce( 'wcccaction-' . $action ),
					'wcccaction' => $action,
				),
				$url
			);
		}

		public static function plugin_version(): string {
			// Read from the header rather than a second copy that has to be
			// remembered. This was hardcoded '2.1.4' while the plugin shipped
			// 2.3.13, and it is the cache-buster on the admin CSS and JS - so
			// every admin asset change since 2.1.4 shipped behind a stale cache.
			if ( null === self::$version ) {
				$data           = get_file_data( __DIR__ . '/woocommerce-conditional-content.php', array( 'Version' => 'Version' ) );
				self::$version  = $data['Version'] ?: '0';
			}

			return self::$version;
		}

		/**
		 * Get the plugin url.
		 *
		 * @access public
		 * @return string
		 */
		public static function plugin_url(): string {
			return plugins_url( basename( plugin_dir_path( __FILE__ ) ), basename( __FILE__ ) );
		}

		/**
		 * Get the plugin path.
		 *
		 * @access public
		 * @return string
		 */
		public static function plugin_path(): string {
			return untrailingslashit( plugin_dir_path( __FILE__ ) );
		}
	}

}

/*
 * Register the main conditional content class.
 */
WC_Conditional_Content::register();
