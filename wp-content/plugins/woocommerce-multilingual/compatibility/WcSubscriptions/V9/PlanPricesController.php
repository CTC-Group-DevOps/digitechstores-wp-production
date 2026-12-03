<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use WC_Product;
use WCML\Request\Ajax;
use woocommerce_wpml;
use WCML\Utilities\Resources;

class PlanPricesController implements \IWPML_Backend_Action {

	const OPEN_ACTION = 'wcml_wcsatt_plan_prices';
	const SAVE_ACTION = 'wcml_wcsatt_save_plan_prices';
	const NONCE       = 'wcml_wcsatt_plan_prices';

	private $woocommerce_wpml;

	private $wcsAtt;

	public function __construct( woocommerce_wpml $woocommerce_wpml, WcsAtt $wcsAtt ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->wcsAtt           = $wcsAtt;
	}

	public function add_hooks() {
		$policy = [
			'capability' => [ 'edit_products', 'manage_woocommerce' ],
			'nonce'      => [ self::NONCE, 'nonce' ],
		];
		Ajax::register( self::OPEN_ACTION, $policy, [ $this, 'ajaxOpen' ] );
		Ajax::register( self::SAVE_ACTION, $policy, [ $this, 'ajaxSave' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	public function enqueue() {
		$mounts = $this->screenMounts();

		if ( empty( $mounts ) ) {
			return;
		}

		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style(
			'wcml-wcsatt-plan-prices',
			WCML_PLUGIN_URL . '/dist/css/wcsattPlanPrices/styles.css',
			[ 'wp-components' ],
			Resources::getAssetVersion( '/dist/css/wcsattPlanPrices/styles.css' )
		);
		wp_enqueue_script(
			'wcml-wcsatt-plan-prices',
			WCML_PLUGIN_URL . '/dist/js/wcsattPlanPrices/app.js',
			[ 'jquery', 'wp-element', 'wp-components' ],
			Resources::getAssetVersion( '/dist/js/wcsattPlanPrices/app.js' ),
			true
		);

		wp_localize_script(
			'wcml-wcsatt-plan-prices',
			'wcml_wcsatt_plan_prices',
			[
				'ajaxurl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE ),
				'openAction' => self::OPEN_ACTION,
				'saveAction' => self::SAVE_ACTION,
				'inputName'  => PlanPricesPayload::INPUT_NAME,
				'mounts'     => $mounts,
				'button'     => $this->buttonHtml(),
				'decimalSep' => wc_get_price_decimal_separator(),
				'strings'    => [
					'title'         => __( 'Manual plan prices', 'woocommerce-multilingual' ),
					'save'          => __( 'Save', 'woocommerce-multilingual' ),
					'cancel'        => __( 'Cancel', 'woocommerce-multilingual' ),
					'error'         => __( 'Could not load the plan prices. Please try again.', 'woocommerce-multilingual' ),
					'auto'          => __( 'Calculate prices in other currencies automatically', 'woocommerce-multilingual' ),
					'manual'        => __( 'Set prices in other currencies manually', 'woocommerce-multilingual' ),
					'hint'          => __( 'Plans added above appear here after the product is saved.', 'woocommerce-multilingual' ),
					'storewideEdit' => __( 'Edit their prices in Subscriptions settings.', 'woocommerce-multilingual' ),
				],
			]
		);
	}

	private function screenMounts() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'product' === $screen->post_type ) {
			$product = wc_get_product( get_the_ID() );

			return [
				[
					'selector'  => '#wcsatt-product-plans-root',
					'context'   => 'product',
					'productId' => (int) get_the_ID(),
					'hasPlans'  => $product instanceof WC_Product && $this->wcsAtt->hasOwnPlans( $product ),
				],
			];
		}

		if ( $screen && 'woocommerce_page_wc-settings' === $screen->id && 'subscriptions' === filter_input( INPUT_GET, 'tab' ) ) {
			return [
				[
					'selector'  => '#wcsatt-storewide-plans-root',
					'context'   => 'storewide',
					'productId' => 0,
				],
			];
		}

		return [];
	}

	private function buttonHtml() {
		return sprintf(
			'<div class="wcml-wcsatt-trigger"><button type="button" class="button js-wcml-wcsatt-open" title="%2$s">%1$s</button></div>',
			esc_html__( 'Manually set plan prices', 'woocommerce-multilingual' ),
			esc_attr__( 'Set per-currency prices for each subscription plan.', 'woocommerce-multilingual' )
		);
	}

	public function ajaxOpen() {
		$context = $this->authorizedContext();

		wp_send_json_success( PlanPricesPayload::build( $context ) );
	}

	public function ajaxSave() {
		$context = $this->authorizedContext();
		$posted = isset( $_POST[ PlanPricesPayload::INPUT_NAME ] ) && is_array( $_POST[ PlanPricesPayload::INPUT_NAME ] )
			? wp_unslash( $_POST[ PlanPricesPayload::INPUT_NAME ] )
			: [];

		$context->save( PlanPricesInput::sanitize( $posted ) );

		wp_send_json_success();
	}

	private function authorizedContext() {
		if ( ! wp_verify_nonce( $this->requestNonce(), self::NONCE ) ) {
			wp_send_json_error( [ 'message' => 'invalid_nonce' ], 403 );
		}

		$context = $this->contextFromRequest();

		if ( ! $context ) {
			wp_send_json_error( [ 'message' => 'invalid_context' ], 400 );
		}

		if ( ! current_user_can( $context->capability() ) ) {
			wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
		}

		return $context;
	}

	private function contextFromRequest() {
		$kind = isset( $_POST['context'] ) ? sanitize_text_field( wp_unslash( $_POST['context'] ) ) : '';

		if ( 'product' === $kind ) {
			$product = wc_get_product( isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0 );

			return $product instanceof WC_Product
				? new ProductPlanPricesContext( $this->woocommerce_wpml, $this->wcsAtt, $product )
				: null;
		}

		if ( 'storewide' === $kind ) {
			return new StorewidePlanPricesContext( $this->woocommerce_wpml, $this->wcsAtt );
		}

		return null;
	}

	private function requestNonce() {
		return isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	}
}
