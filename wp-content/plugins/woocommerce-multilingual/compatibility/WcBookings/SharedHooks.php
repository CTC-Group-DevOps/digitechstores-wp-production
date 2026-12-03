<?php

namespace WCML\Compatibility\WcBookings;

use WC_Product;
use WCML_Bookings;
use WCML\Utilities\Resources;

class SharedHooks implements \IWPML_Action {

	private $wpdb;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function add_hooks() {
		add_action( 'init', [ __CLASS__, 'load_assets' ] );
		add_filter( 'wcml_multi_currency_ajax_actions', [ __CLASS__, 'wcml_multi_currency_is_ajax' ] );

		add_action( 'admin_menu', [ $this, 'bind_calendar_cache_clear' ], PHP_INT_MAX );
	}

	public function bind_calendar_cache_clear() {
		if ( ! function_exists( 'get_plugin_page_hookname' ) ) {
			return;
		}

		add_action(
			'load-' . get_plugin_page_hookname( 'booking_calendar', 'edit.php?post_type=' . WCML_Bookings::POST_TYPE ),
			[ $this, 'clear_transient_fields' ]
		);
	}

	public static function load_assets( $externalProductType = false ) {
		global $pagenow;

		$productId = $pagenow == 'post.php' && isset( $_GET['post'] ) ? (int) $_GET['post'] : false;

		if ( $productId && get_post_type( $productId ) === 'product' ) {
			$product     = wc_get_product( $productId );
			$productType = $product->get_type();

			if ( ( self::isBooking( $product ) || $productType === $externalProductType ) || $pagenow == 'post-new.php' ) {
				wp_register_style( 'wcml-bookings-css', WCML_PLUGIN_URL . '/compatibility/res/css/wcml-bookings.css', [], Resources::getAssetVersion( '/compatibility/res/css/wcml-bookings.css' ) );
				wp_enqueue_style( 'wcml-bookings-css' );

				wp_register_script( 'wcml-bookings-js', WCML_PLUGIN_URL . '/compatibility/res/js/wcml-bookings.js', [ 'jquery' ], Resources::getAssetVersion( '/compatibility/res/js/wcml-bookings.js' ), true );
				wp_enqueue_script( 'wcml-bookings-js' );
			}
		}
	}

	public static function wcml_multi_currency_is_ajax( $actions ) {
		$actions[] = 'wc_bookings_calculate_costs';

		return $actions;
	}

	public function clear_transient_fields() {
		$this->wpdb->query(
			"
                DELETE FROM {$this->wpdb->options}
		        WHERE option_name LIKE '%book_dr_%'
		    "
		);
	}

	public static function isBooking( $product ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}

		return $product && $product->get_type() === 'booking';
	}
}
