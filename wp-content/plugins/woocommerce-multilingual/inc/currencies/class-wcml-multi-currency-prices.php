<?php

use WCML\COT\Helper as COTHelper;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use WCML\MultiCurrency\SessionChoiceGuard;
use WCML\Orders\Helper as OrdersHelper;
use WCML\Orders\Legacy\Helper as LegacyHelper;
use WCML\ProductCache\Hooks as ProductCacheHooks;
use WCML\Request\MainQuery;
use WCML\Utilities\WcAdminPages;
use WPML\FP\Fns;
use WPML\FP\Just;
use WPML\FP\Logic;
use WPML\FP\Maybe;
use WPML\FP\Nothing;
use WPML\FP\Obj;
use WPML\FP\Str;
use WPML\LIB\WP\Hooks;
use function WCML\functions\getSitePress;
use function WPML\FP\pipe;

class WCML_Multi_Currency_Prices {

	const WC_DEFAULT_STEP = 10;

	private const RECALCULATION_SIGNATURE_SESSION_KEY = 'wcml_recalculate_totals_signature';

	private const SHIPPING_CHOICE_SESSION_KEYS = [ 'chosen_shipping_methods', 'previous_shipping_methods', 'shipping_method_counts' ];

	private const PRIORITY_AFTER_WC_STORES_TOTALS = PHP_INT_MAX;

	private const PRIORITY_BEFORE_WC_APPLIES_SALE = 9;
	private const PRIORITY_AFTER_WC_APPLIES_SALE  = 11;

	private $currency_options;

	private $multi_currency;

	private $isSavingPost = false;

	private $edited_order_currency = false;

	private $priceFilterUnlocked = true;

	private const SALE_SCHEDULE_KEYS = [ '_sale_price_dates_from', '_sale_price_dates_to' ];

	private const PRICE_META_KEYS_KEPT       = 'kept';
	private const PRICE_META_KEYS_PER_OBJECT = 'per_object';
	private const PRICE_META_KEYS_UNKNOWN    = 'unknown';

	private $priceMetaKeys;

	private $priceMetaKeysCallbacks;

	public function __construct( WCML_Multi_Currency $multi_currency, array $currency_options ) {
		$this->multi_currency   = $multi_currency;
		$this->currency_options = $currency_options;
	}

	public function add_hooks() {
		add_filter( 'wcml_raw_price_amount', [ $this, 'raw_price_filter' ], 10, 2 );

		add_filter( 'woocommerce_currency', [ $this, 'currency_filter' ] );
		add_filter( 'wcml_price_currency', [ $this, 'price_currency_filter' ] );
		add_filter( 'get_post_metadata', [ $this, 'product_price_filter' ], 10, 4 );
		add_filter( 'wcml_formatted_price', [ $this, 'formatted_price' ], 10, 2 );

		if ( $this->multi_currency->load_filters ) {
			add_filter(
				'wcml_product_price_by_currency',
				[
					$this,
					'get_product_price_in_currency',
				],
				10,
				2
			);
			add_filter( 'woocommerce_price_filter_widget_max_amount', [ $this, 'filter_widget_max_amount' ], 99 );
			add_filter( 'woocommerce_price_filter_widget_min_amount', [ $this, 'filter_widget_min_amount' ], 99 );

			add_filter( 'woocommerce_adjust_price', [ $this, 'raw_price_filter' ], 10 );

			add_filter( 'woocommerce_paypal_args', [ $this, 'filter_price_woocommerce_paypal_args' ] );
			add_filter(
				'woocommerce_get_variation_prices_hash',
				[
					$this,
					'add_currency_to_variation_prices_hash',
				]
			);
			add_filter(
				'woocommerce_cart_contents_total',
				[
					$this,
					'filter_woocommerce_cart_contents_total',
				],
				100
			);
			add_filter( 'woocommerce_cart_subtotal', [ $this, 'filter_woocommerce_cart_subtotal' ], 100, 3 );

			add_filter( 'posts_clauses', [ $this, 'price_filter_post_clauses' ], 100, 2 );

			add_action(
				'woocommerce_cart_loaded_from_session',
				[
					$this,
					'filter_currency_num_decimals_in_cart',
				]
			);

			add_filter( 'wc_price_args', [ $this, 'filter_wc_price_args' ] );
		}

		add_filter( 'wc_price_args', [ $this, 'filter_wc_price_args_on_order_admin_screen' ] );

		add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'recalculate_totals_if_unchanged' ], PHP_INT_MAX );
		add_action( 'wcml_switch_currency', [ $this, 'reloadCartAfterCurrencySwitch' ] );

		if ( MainQuery::isActionSchedulerRunner() ) {
			add_action( 'shutdown', [ $this, 'doNotSaveShopperSession' ], SessionChoiceGuard::PRIORITY_BEFORE_WC_SAVES_SESSION );
		}

		add_action( 'woocommerce_after_calculate_totals', [ $this, 'storeRecalculationSignature' ], self::PRIORITY_AFTER_WC_STORES_TOTALS );

		add_filter( 'option_woocommerce_price_thousand_sep', [ $this, 'filter_currency_thousand_sep_option' ] );
		add_filter( 'option_woocommerce_price_decimal_sep', [ $this, 'filter_currency_decimal_sep_option' ] );
		add_filter( 'option_woocommerce_price_num_decimals', [ $this, 'filter_currency_num_decimals_option' ] );
		add_filter( 'option_woocommerce_currency_pos', Fns::withoutRecursion( Fns::identity(), [ $this, 'filter_currency_position_option' ] ) );

		add_filter( 'wpml_pre_save_pro_translation', Fns::tap( [ $this, 'enableSavingPost' ] ) );
		add_action( 'wpml_pro_translation_completed', [ $this, 'disableSavingPost' ] );

		add_action( 'wc_before_products_starting_sales', [ $this, 'beforeWooCommerceAppliesSales' ] );
		add_action( 'wc_after_products_starting_sales', [ $this, 'afterWooCommerceAppliesSales' ] );
		add_action( 'wc_before_products_ending_sales', [ $this, 'beforeWooCommerceAppliesSales' ] );
		add_action( 'wc_after_products_ending_sales', [ $this, 'afterWooCommerceAppliesSales' ] );
		add_action( 'wc_product_start_scheduled_sale', [ $this, 'beforeWooCommerceAppliesSales' ], self::PRIORITY_BEFORE_WC_APPLIES_SALE );
		add_action( 'wc_product_start_scheduled_sale', [ $this, 'afterWooCommerceAppliesSales' ], self::PRIORITY_AFTER_WC_APPLIES_SALE );
		add_action( 'wc_product_end_scheduled_sale', [ $this, 'beforeWooCommerceAppliesSales' ], self::PRIORITY_BEFORE_WC_APPLIES_SALE );
		add_action( 'wc_product_end_scheduled_sale', [ $this, 'afterWooCommerceAppliesSales' ], self::PRIORITY_AFTER_WC_APPLIES_SALE );
	}

	public function enableSavingPost() {
		$this->isSavingPost = true;
	}

	public function disableSavingPost() {
		$this->isSavingPost = false;
	}

	public function beforeWooCommerceAppliesSales( $productIds ) {
		$this->enableSavingPost();
		$this->cleanProductsCache( $productIds );
	}

	public function afterWooCommerceAppliesSales( $productIds ) {
		$this->disableSavingPost();
		$this->cleanProductsCache( $productIds );
	}

	private function cleanProductsCache( $productIds ) {
		if ( ! class_exists( FeaturesUtil::class ) || ! FeaturesUtil::feature_is_enabled( ProductCacheHooks::FEATURE ) ) {
			return;
		}

		foreach ( (array) $productIds as $productId ) {
			clean_post_cache( (int) $productId );
		}
	}

	public function arePriceReadsStable() {
		return $this->priceFilterUnlocked && ! $this->isSavingPost && ! wcml_is_importing();
	}

	public function currency_filter( $currency ) {

		if ( $this->is_multi_currency_filters_loaded() ) {
			$currency = apply_filters( 'wcml_price_currency', $currency );
		}

		return $currency;
	}

	public function price_currency_filter( $currency ) {

		if ( empty( $currency ) || $this->is_multi_currency_filters_loaded() ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		return $currency;
	}

	public function filter_widget_min_amount( $min_amount ) {
		$step = $this->get_filter_widget_amount_step();

		return floor( $this->raw_price_filter( $min_amount ) / $step ) * $step;
	}

	public function filter_widget_max_amount( $max_price ) {
		$step = $this->get_filter_widget_amount_step();
		return ceil( $this->raw_price_filter( $max_price ) / $step ) * $step;
	}

	private function get_filter_widget_amount_step() {
		return max( apply_filters( 'woocommerce_price_filter_widget_step', self::WC_DEFAULT_STEP ), 1 );
	}

	public function raw_price_filter( $price, $currency = false ) {

		if ( false === $currency ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		if ( wcml_get_woocommerce_currency_option() !== $currency ) {
			$price = $this->convert_price_amount( $price, $currency );
			$price = $this->apply_rounding_rules( $price, $currency );
		}

		return $price;

	}

	public function get_product_price_in_currency( $product_id, $currency = false ) {

		if ( ! $currency ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		remove_filter(
			'get_post_metadata',
			[
				$this,
				'product_price_filter',
			],
			10
		);

		$manual_prices = $this->multi_currency->custom_prices->get_product_custom_prices( $product_id, $currency );

		if ( $manual_prices && isset( $manual_prices['_price'] ) ) {

			$price = $manual_prices['_price'];

		} else {

			$product = wc_get_product( $product_id );
			$price   = $this->raw_price_filter( wc_get_price_including_tax( $product ), $currency );

		}

		add_filter(
			'get_post_metadata',
			[
				$this,
				'product_price_filter',
			],
			10,
			4
		);

		return $price;

	}

	public function product_price_filter( $null, $object_id, $meta_key, $single ) {

		if ( $this->isSavingPost ) {
			return $null;
		}

		$keys      = null;
		$isProduct = null;
		$state     = $this->getPriceMetaKeysState();
		if ( self::PRICE_META_KEYS_KEPT === $state ) {
			$keys = $this->priceMetaKeys;
		} elseif ( self::PRICE_META_KEYS_UNKNOWN === $state ) {
			$isProduct = $this->isProduct( $object_id );
			if ( ! $isProduct ) {
				return $null;
			}
			$keys = $this->getPriceMetaKeys( $object_id );
		}
		if ( null !== $keys && ! isset( $keys[ $meta_key ] ) ) {
			return $null;
		}

		if (
			! $this->is_multi_currency_filters_loaded()
			|| ! ( $isProduct ?? $this->isProduct( $object_id ) )
		) {
			return $null;
		}

		if ( null === $keys && ! isset( $this->getPriceMetaKeys( $object_id )[ $meta_key ] ) ) {
			return $null;
		}

		if ( in_array( $meta_key, self::SALE_SCHEDULE_KEYS, true ) ) {
			return $this->get_sale_schedule_meta( $object_id, $meta_key, $single ) ?? $null;
		}

		if (
			$this->priceFilterUnlocked
			&& ! wcml_is_importing()
		) {
			$this->priceFilterUnlocked = false;
			$currency = $this->multi_currency->get_client_currency();

			$get_price_by_legacy_ccr = function() use ( $object_id, $meta_key, $single, $currency ) {
				$original_object_id = apply_filters( 'wpml_object_id', $object_id, get_post_type( $object_id ), false, getSitePress()->get_default_language() );
				$ccr_rate           = Obj::path( [ $meta_key, $currency ], (array) get_post_meta( $original_object_id, '_custom_conversion_rate', true ) );

				if (
					$ccr_rate
					&& in_array( $meta_key, [ '_price', '_regular_price', '_sale_price' ], true )
				) {
					$price_original = get_post_meta( $original_object_id, $meta_key, $single );
					if ( is_numeric( $price_original ) ) {
						return $price_original * $ccr_rate;
					}
				}
			};

			$get_manual_price = function() use ( $object_id, $meta_key, $currency ) {
				return Obj::prop( $meta_key, (array) $this->multi_currency->custom_prices->get_product_custom_prices( $object_id, $currency ) );
			};

			$get_price_by_auto_conversion = function() use ( $object_id, $meta_key, $single ) {
				$price_original = get_post_meta( $object_id, $meta_key, $single );
				if ( is_numeric( $price_original ) ) {
					return apply_filters( 'wcml_raw_price_amount', $price_original );
				}
			};

			$get_price = Logic::firstSatisfying(
				Logic::isNotNull(),
				[
					$get_price_by_legacy_ccr,
					$get_manual_price,
					$get_price_by_auto_conversion,
				]
			);

			$price = $get_price( null );

			$this->priceFilterUnlocked = true;
		}

		return $price ?? $null;
	}

	private function getPriceMetaKeys( $object_id ) {
		if ( self::PRICE_META_KEYS_KEPT === $this->getPriceMetaKeysState() ) {
			return $this->priceMetaKeys;
		}

		$keys = array_fill_keys(
			array_merge( array_filter( wcml_price_custom_fields( $object_id ), 'is_string' ), self::SALE_SCHEDULE_KEYS ),
			true
		);

		$callbacks                    = $this->getPriceFieldsCallbacks();
		$this->priceMetaKeys          = $this->canAnswerPerObject( $callbacks ) ? null : $keys;
		$this->priceMetaKeysCallbacks = $callbacks;

		return $keys;
	}

	private function getPriceMetaKeysState() {
		if ( null === $this->priceMetaKeysCallbacks || $this->getPriceFieldsCallbacks() !== $this->priceMetaKeysCallbacks ) {
			return self::PRICE_META_KEYS_UNKNOWN;
		}

		return null === $this->priceMetaKeys ? self::PRICE_META_KEYS_PER_OBJECT : self::PRICE_META_KEYS_KEPT;
	}

	private function isProduct( $object_id ) {
		return in_array( get_post_type( $object_id ), [ 'product', 'product_variation' ], true );
	}

	private function getPriceFieldsCallbacks() {
		global $wp_filter;

		return [
			isset( $wp_filter['wcml_price_custom_fields_filtered'] ) ? $wp_filter['wcml_price_custom_fields_filtered']->callbacks : [],
			isset( $wp_filter['wcml_price_custom_fields'] ) ? $wp_filter['wcml_price_custom_fields']->callbacks : [],
		];
	}

	private function canAnswerPerObject( array $callbacksByHook ) {
		foreach ( $callbacksByHook as $callbacksByPriority ) {
			foreach ( (array) $callbacksByPriority as $callbacks ) {
				foreach ( (array) $callbacks as $callback ) {
					if ( isset( $callback['accepted_args'] ) && (int) $callback['accepted_args'] > 1 ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	private function get_sale_schedule_meta( $object_id, $meta_key, $single ) {
		if ( wcml_is_importing() ) {
			return null;
		}

		$dates = $this->multi_currency->custom_prices->get_sale_price_dates_in_currency(
			$object_id,
			$this->multi_currency->get_client_currency()
		);

		if ( ! isset( $dates[ $meta_key ] ) ) {
			return null;
		}

		return $single ? $dates[ $meta_key ] : [ $dates[ $meta_key ] ];
	}

	public function convert_price_amount( $amount, $currency = false ) {

		if ( empty( $currency ) ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		if ( wcml_get_woocommerce_currency_option() !== $currency ) {

			$amount = $this->calculate_exchange_rate_price( $amount, $currency, '*' );

		}

		return $amount;

	}

	public function convert_price_amount_by_currencies( $amount, $from_currency, $to_currency ) {

		if ( wcml_get_woocommerce_currency_option() !== $to_currency ) {
			$amount = $this->calculate_exchange_rate_price( $amount, $to_currency, '*' );
		} else {
			$amount = $this->calculate_exchange_rate_price( $amount, $from_currency, '/' );
		}

		return $amount;
	}

	private function calculate_exchange_rate_price( $amount, $currency, $operator ) {

		$exchange_rates = $this->multi_currency->get_exchange_rates();

		$initialType = gettype( $amount );

		if ( isset( $exchange_rates[ $currency ] ) && is_numeric( $amount ) ) {

			if ( '*' === $operator ) {
				$amount = $amount * $exchange_rates[ $currency ];
			} elseif ( '/' === $operator ) {
				$amount = $amount / $exchange_rates[ $currency ];
			}

			if ( in_array( $currency, $this->multi_currency->get_currencies_without_cents(), true ) ) {
				$amount = $this->round_up( $amount );
			}
		} else {
			$amount = 0;
		}

		if ( 'string' === $initialType ) {
			$amount = (string) $amount;
		}

		return $amount;

	}

	public function unconvert_price_amount( $amount, $currency = false ) {

		if ( empty( $currency ) ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		if ( wcml_get_woocommerce_currency_option() !== $currency ) {

			$exchange_rates = $this->multi_currency->get_exchange_rates();

			if ( isset( $exchange_rates[ $currency ] ) && is_numeric( $amount ) ) {
				$amount = $amount / $exchange_rates[ $currency ];

				if ( in_array( $currency, $this->multi_currency->get_currencies_without_cents(), true ) ) {
					$amount = $this->round_up( $amount );
				}
			} else {
				$amount = 0;
			}
		}

		return $amount;

	}

	public function apply_rounding_rules( $price, $currency = false ) {

		if ( empty( $this->currency_options ) ) {
			global $woocommerce_wpml;
			$this->currency_options = $woocommerce_wpml->get_setting( 'currency_options' );
		}

		if ( ! $currency ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		if ( empty( $price ) ) {
			return apply_filters( 'wcml_rounded_price', $price, $currency );
		}

		$currency_options = $this->currency_options[ $currency ];

		if ( 'disabled' !== $currency_options['rounding'] ) {

			if ( $currency_options['rounding_increment'] > 1 ) {
				$price = $price / $currency_options['rounding_increment'];
			}

			switch ( $currency_options['rounding'] ) {
				case 'up':
					$rounded_price = ceil( $price );
					break;
				case 'down':
					$rounded_price = floor( $price );
					break;
				case 'nearest':
				default:
					$rounded_price = $this->round_up( $price );
					break;
			}

			if ( $rounded_price > 0 ) {
				$price = $rounded_price;
			}

			if ( $currency_options['rounding_increment'] > 1 ) {
				$price = $price * $currency_options['rounding_increment'];
			}

			if ( $price > 0 && $currency_options['auto_subtract'] && $currency_options['auto_subtract'] < $price ) {
				$price = $price - $currency_options['auto_subtract'];
			}
		} else {

			$price = round( $price, $currency_options['num_decimals'] );

		}

		return apply_filters( 'wcml_rounded_price', $price, $currency );

	}

	private function round_up( $amount ): float {
		if ( $amount - floor( $amount ) < 0.5 ) {
			return floor( $amount );
		}

		return ceil( $amount );
	}

	public function formatted_price( $amount, $currency = false ) {

		if ( false === $currency ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		$amount = $this->raw_price_filter( $amount, $currency );

		return $this->format_price_in_currency( $amount, $currency );
	}

	public function format_price_in_currency( $price, $currency ) {
		$currency_details = $this->multi_currency->get_currency_details_by_code( $currency );

		$wc_price_args = [
			'currency'           => $currency,
			'decimal_separator'  => $currency_details['decimal_sep'],
			'thousand_separator' => $currency_details['thousand_sep'],
			'decimals'           => $currency_details['num_decimals'],
			'price_format'       => $this->get_price_format_in_currency( $currency ),
		];

		return wc_price( $price, $wc_price_args );
	}

	public function filter_price_woocommerce_paypal_args( $args ) {

		foreach ( $args as $key => $value ) {
			if ( substr( $key, 0, 7 ) === 'amount_' ) {

				$currency_details = $this->multi_currency->get_currency_details_by_code( $args['currency_code'] );

				$args[ $key ] = number_format( $value, $currency_details['num_decimals'], '.', '' );
			}
		}

		return $args;
	}

	public function add_currency_to_variation_prices_hash( $data ) {

		$data['currency']            = $this->multi_currency->get_client_currency();
		$data['exchange_rates_hash'] = $this->get_exchange_rates_hash();

		return $data;

	}

	public function filter_woocommerce_cart_contents_total( $cart_contents_total ) {
		remove_filter(
			'woocommerce_cart_contents_total',
			[
				$this,
				'filter_woocommerce_cart_contents_total',
			],
			100
		);
		$this->recalculate_totals();
		$cart_contents_total = WC()->cart->get_cart_total();
		add_filter( 'woocommerce_cart_contents_total', [ $this, 'filter_woocommerce_cart_contents_total' ], 100 );

		return $cart_contents_total;
	}

	public function recalculate_totals() {
		WC()->cart->calculate_totals();
	}

	public function reloadCartAfterCurrencySwitch(): void {
		$cart = WC()->cart;
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		if ( $cart->is_empty() ) {
			return;
		}

		foreach ( $cart->get_cart() as $item ) {
			clean_post_cache( (int) $item['product_id'] );
			if ( ! empty( $item['variation_id'] ) ) {
				clean_post_cache( (int) $item['variation_id'] );
			}
		}

		( new WC_Cart_Session( $cart ) )->get_cart_from_session();
	}

	public function recalculate_totals_if_unchanged() {
		if ( MainQuery::isActionSchedulerRunner() ) {
			return;
		}

		if ( ! WC()->session instanceof WC_Session ) {
			$this->recalculate_totals();

			return;
		}

		if ( MainQuery::isPending() ) {
			add_action( 'wp', [ $this, 'recalculate_totals_if_unchanged' ], MainQuery::PRIORITY_AS_SOON_AS_404_IS_KNOWN );

			return;
		}

		if ( MainQuery::isNotFound() ) {
			return;
		}

		if ( WC()->session->get( self::RECALCULATION_SIGNATURE_SESSION_KEY ) === $this->get_cart_recalculation_signature() ) {
			return;
		}

		$this->recalculateTotalsKeepingShippingChoice( WC()->session );
		$this->storeRecalculationSignature();
	}

	private function recalculateTotalsKeepingShippingChoice( WC_Session $session ): void {
		$choice = [];
		foreach ( self::SHIPPING_CHOICE_SESSION_KEYS as $key ) {
			$value = $session->get( $key );
			if ( null !== $value ) {
				$choice[ $key ] = $value;
			}
		}

		$this->recalculate_totals();

		foreach ( $choice as $key => $value ) {
			if ( $session->get( $key ) !== $value ) {
				$session->set( $key, $value );
			}
		}
	}

	public function doNotSaveShopperSession(): void {
		if ( WC()->session instanceof WC_Session_Handler ) {
			remove_action( 'shutdown', [ WC()->session, 'save_data' ], SessionChoiceGuard::PRIORITY_WC_SAVES_SESSION );
		}
	}

	public function storeRecalculationSignature(): void {
		if ( WC()->session instanceof WC_Session && ! MainQuery::isNotFound() ) {
			WC()->session->set( self::RECALCULATION_SIGNATURE_SESSION_KEY, $this->get_cart_recalculation_signature() );
		}
	}

	private function get_cart_recalculation_signature(): string {
		return implode(
			'|',
			[
				$this->multi_currency->get_client_currency(),
				$this->get_exchange_rates_hash(),
				WC()->cart->get_cart_hash(),
			]
		);
	}

	private function get_exchange_rates_hash(): string {
		return md5( wp_json_encode( $this->multi_currency->get_exchange_rates() ) );
	}

	public function filter_woocommerce_cart_subtotal( $cart_subtotal, $compound, $cart_object ) {

		remove_filter( 'woocommerce_cart_subtotal', [ $this, 'filter_woocommerce_cart_subtotal' ], 100 );

		$cart_subtotal = $cart_object->get_cart_subtotal( $compound );

		add_filter( 'woocommerce_cart_subtotal', [ $this, 'filter_woocommerce_cart_subtotal' ], 100, 3 );

		return $cart_subtotal;
	}

	public function price_filter_post_clauses( $args, $wp_query ) {

		if ( ! isset( $_GET['max_price'] ) && ! isset( $_GET['min_price'] ) ) {
			return $args;
		}

		$is_filtered_by_woocommerce = (bool) apply_filters( 'woocommerce_enable_post_clause_filtering', $wp_query->is_main_query(), $wp_query );

		if ( ! apply_filters( 'wcml_multicurrency_price_filter_post_clauses_apply', $is_filtered_by_woocommerce, $wp_query ) ) {
			return $args;
		}

		$currency = $this->multi_currency->get_client_currency();

		if ( $currency !== wcml_get_woocommerce_currency_option() ) {
			global $wpdb;
			$min_price = isset( $_GET['min_price'] ) ? floatval( wp_unslash( $_GET['min_price'] ) ) : 0;
			$max_price = isset( $_GET['max_price'] ) ? floatval( wp_unslash( $_GET['max_price'] ) ) : PHP_INT_MAX;

			$min_price_in_default_currency = $this->unconvert_price_amount( $min_price, $currency );
			$max_price_in_default_currency = $this->unconvert_price_amount( $max_price, $currency );

			$replaceSinceWc5_1 = Str::replace(
				[ $wpdb->prepare( '%f<wc_product_meta_lookup.min_price', $max_price ), $wpdb->prepare( '%f>wc_product_meta_lookup.max_price', $min_price ) ],
				[ $wpdb->prepare( '%f<wc_product_meta_lookup.min_price', $max_price_in_default_currency ), $wpdb->prepare( '%f>wc_product_meta_lookup.max_price', $min_price_in_default_currency ) ]
			);

			$replaceBeforeWc5_1 = Str::replace(
				[ $wpdb->prepare( 'wc_product_meta_lookup.min_price >= %f', $min_price ), $wpdb->prepare( 'wc_product_meta_lookup.max_price <= %f', $max_price ) ],
				[ $wpdb->prepare( 'wc_product_meta_lookup.min_price >= %f', $min_price_in_default_currency ), $wpdb->prepare( 'wc_product_meta_lookup.max_price <= %f', $max_price_in_default_currency ) ]
			);

			return Obj::over(
				Obj::lensProp( 'where' ),
				pipe( $replaceSinceWc5_1, $replaceBeforeWc5_1 ),
				$args
			);
		}

		return $args;
	}

	public function filter_pre_selected_widget_prices_in_new_currency( $response, $to_currency, $from_currency, $params ) {

		wpml_collect( $params )->each(
			function ( $value, $key ) use ( &$response, $from_currency, $to_currency ) {
				if ( wpml_collect( [ 'min_price', 'max_price' ] )->contains( $key ) ) {
					$response[ $key ] = $this->convert_price_amount( $this->unconvert_price_amount( $value, $from_currency ), $to_currency );
				}
			}
		);

		return $response;
	}


	private function get_context_currency_code() {
		global $pagenow;

		if ( OrdersHelper::isEditingNewOrderItems() && $this->get_edited_order_currency() ) {
			$currency_code = $this->get_edited_order_currency();
		} elseif ( ( OrdersHelper::isEditingNewOrderItems() || OrdersHelper::isOrderCreateAdminScreen() ) && isset( $_COOKIE['_wcml_order_currency'] ) ) {
			$currency_code = $_COOKIE['_wcml_order_currency'];
		} elseif ( LegacyHelper::isOrderEditAdminScreen() ) {
			$currency_code = OrdersHelper::getCurrency( $_GET['post'], true );
		} elseif ( COTHelper::isOrderEditAdminScreen() && isset( $_GET['id'] ) ) {
			$currency_code = OrdersHelper::getCurrency( (int) $_GET['id'], true );
		} elseif ( isset( $_GET['page'] ) && $_GET['page'] == 'wc-reports' && isset( $_COOKIE['_wcml_reports_currency'] ) ) {
			$currency_code = $_COOKIE['_wcml_reports_currency'];
		} elseif ( isset( $_COOKIE['_wcml_dashboard_currency'] ) && is_admin() && ! defined( 'DOING_AJAX' ) && $pagenow == 'index.php' ) {
			$currency_code = $_COOKIE['_wcml_dashboard_currency'];
		} else {
			$currency_code = $this->multi_currency->get_client_currency();
		}

		return apply_filters( 'wcml_filter_currency_position', $currency_code );

	}

	private function get_edited_order_currency() {
		if ( false === $this->edited_order_currency ) {
			$this->edited_order_currency = null;

			if ( check_ajax_referer( 'calc-totals', 'security', false ) || check_ajax_referer( 'order-item', 'security', false ) ) {
				$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

				if ( $order_id && OrdersHelper::isSavedShopOrder( $order_id ) ) {
					$this->edited_order_currency = OrdersHelper::getCurrency( $order_id, true );
				}
			}
		}

		return $this->edited_order_currency;
	}

	public function filter_currency_thousand_sep_option( $value ) {
		return $this->filter_currency_option_in_global_secondary_currency( 'thousand_sep', $value );
	}

	public function filter_currency_decimal_sep_option( $value ) {
		return $this->filter_currency_option_in_global_secondary_currency( 'decimal_sep', $value );
	}

	public function filter_currency_num_decimals_option( $value ) {
		return $this->filter_currency_option_in_global_secondary_currency( 'num_decimals', $value );
	}

	public function filter_currency_position_option( $value ) {
		return $this->filter_currency_option_in_global_secondary_currency( 'position', $value );
	}

	private function filter_currency_option_in_global_secondary_currency( $option, $value ) {
		if ( WcAdminPages::isGeneralSettings() ) {
			return $value;
		}

		$default_currency = $this->multi_currency->get_default_currency();
		$currency_code    = $this->get_context_currency_code();

		if ( $currency_code !== $default_currency ) {
			$value = $this->get_currency_option( $currency_code, $option )->getOrElse( $value );
		}

		return $value;
	}

	private function get_currency_option( $currency, $option ) {
		return Maybe::fromNullable( $this->multi_currency->currencies[ $currency ][ $option ] ?? null );
	}

	public function filter_currency_num_decimals_in_cart( $cart ) {
		$cart->dp = wc_get_price_decimals();
	}

	public function filter_wc_price_args_on_order_admin_screen( $args ) {
		if ( OrdersHelper::isOrderListAdminScreen() ) {
			$args = $this->filter_wc_price_args( $args );
		}
		return $args;
	}

	public function filter_wc_price_args( $args ) {
		$currency = Obj::prop( 'currency', $args );

		if ( $currency ) {

			foreach ( [
				'decimal_sep'  => 'decimal_sep',
				'thousand_sep' => 'thousand_sep',
				'num_decimals' => 'decimals',
			] as $wcmlOption => $wcOptions ) {
				$filteredOption = $this->get_currency_option( $currency, $wcmlOption )->getOrElse( null );

				if ( null !== $filteredOption && '' !== $filteredOption ) {
					$args[ $wcOptions ] = 'decimals' === $wcOptions ? (int) $filteredOption : $filteredOption;
				}
			}

			if ( $this->get_currency_option( $currency, 'position' )->getOrElse( null ) ) {
				$args['price_format'] = $this->get_price_format_in_currency( $currency );
			}
		}

		return $args;
	}

	private function get_price_format_in_currency( $currency ) {
		$useCurrentCurrencyPos = function( $value ) use ( $currency ) {
			return $this->get_currency_option( $currency, 'position' )->getOrElse( $value );
		};

		return Hooks::callWithFilter( 'get_woocommerce_price_format', 'option_woocommerce_currency_pos', $useCurrentCurrencyPos );
	}

	public function convert_raw_woocommerce_price( $price, $currency = null ) {
		if ( null === $currency ) {
			$currency = $this->multi_currency->get_client_currency();
		}

		return apply_filters( 'wcml_raw_price_amount', $price, $currency );
	}

	public function get_original_product_price( $value, $product ) {
		return get_post_meta( $product->get_id(), '_price', 1 );
	}

	private function is_multi_currency_filters_loaded() {
		static $filters_loaded;

		if ( ! $filters_loaded ) {
			$filters_loaded = $this->multi_currency->are_filters_need_loading();
		}

		return $filters_loaded;
	}
}
