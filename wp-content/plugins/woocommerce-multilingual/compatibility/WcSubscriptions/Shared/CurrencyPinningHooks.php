<?php

namespace WCML\Compatibility\WcSubscriptions\Shared;

use WCML\Orders\Helper as OrdersHelper;
use WCML\Request\MainQuery;
use WCML\Rest\Functions;
use woocommerce_wpml;

class CurrencyPinningHooks implements \IWPML_Action {

	const PRIORITY_BEFORE_CART_RECALCULATION = MainQuery::PRIORITY_AS_SOON_AS_404_IS_KNOWN - 1;
	const PRIORITY_BEFORE_CART_DECIMALS = 9;

	private $woocommerce_wpml;

	private $wpdb;

	public function __construct( woocommerce_wpml $woocommerce_wpml, \wpdb $wpdb ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->wpdb             = $wpdb;
	}

	public function add_hooks() {
		add_action( 'init', [ $this, 'init' ], 9 );
		add_action( 'wp', [ $this, 'forceClientCurrencyOnCartPages' ], self::PRIORITY_BEFORE_CART_RECALCULATION );
		add_action( 'woocommerce_checkout_update_order_review', [ $this, 'forceClientCurrencyOnCheckoutRequests' ] );
		add_action( 'woocommerce_before_checkout_process', [ $this, 'forceClientCurrencyOnCheckoutRequests' ] );
		add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'forceClientCurrencyOnStoreApiRequests' ], self::PRIORITY_BEFORE_CART_DECIMALS );
	}

	public function init() {
		if ( ! is_admin() ) {
			$this->maybe_force_client_currency_for_subscription();
		}
	}

	public function maybe_force_client_currency_for_subscription() {
		$subscriptionId = false;
		$getData = wpml_collect( $_GET );

		if ( $getData->has( 'resubscribe' ) ) {
			$subscriptionId = (int) $getData->get( 'resubscribe' );
		} elseif ( $getData->has( 'subscription_renewal_early' ) ) {
			$subscriptionId = (int) $getData->get( 'subscription_renewal_early' );
		}

		$this->forceSubscriptionCurrency( $subscriptionId );
	}

	public function forceClientCurrencyOnCartPages(): void {
		if ( is_cart() || is_checkout() ) {
			$this->forceSubscriptionCurrency( $this->getSubscriptionIdFromCart() );
		}
	}

	public function forceClientCurrencyOnCheckoutRequests(): void {
		$this->forceSubscriptionCurrency( $this->getSubscriptionIdFromCart() );
	}

	public function forceClientCurrencyOnStoreApiRequests(): void {
		if ( Functions::isStoreAPIRequest() ) {
			$this->forceSubscriptionCurrency( $this->getSubscriptionIdFromCart() );
		}
	}

	private function getSubscriptionIdFromCart() {
		$resubscribeCartItem = function_exists( 'wcs_cart_contains_resubscribe' ) ? wcs_cart_contains_resubscribe() : false;
		if ( $resubscribeCartItem ) {
			return (int) ( $resubscribeCartItem['subscription_resubscribe']['subscription_id'] ?? 0 );
		}

		$earlyRenewalCartItem = function_exists( 'wcs_cart_contains_early_renewal' ) ? wcs_cart_contains_early_renewal() : false;
		if ( $earlyRenewalCartItem ) {
			return (int) ( $earlyRenewalCartItem['subscription_renewal']['subscription_id'] ?? 0 );
		}

		$renewalCartItem = function_exists( 'wcs_cart_contains_renewal' ) ? wcs_cart_contains_renewal() : false;
		if ( $renewalCartItem ) {
			return (int) ( $renewalCartItem['subscription_renewal']['renewal_order_id'] ?? 0 );
		}

		return false;
	}

	private function forceSubscriptionCurrency( $subscriptionId ): void {
		if ( $subscriptionId ) {
			$subscriptionCurrency = OrdersHelper::getCurrency( $subscriptionId );
			if ( $subscriptionCurrency && $this->woocommerce_wpml->multi_currency->get_client_currency() !== $subscriptionCurrency ) {
				$this->woocommerce_wpml->multi_currency->set_client_currency( $subscriptionCurrency );
				$this->addShippingConverter();
			}
		}
	}

	private function addShippingConverter(): void {
		$multiCurrency = $this->woocommerce_wpml->multi_currency;
		if ( ! $multiCurrency->shipping ) {
			$multiCurrency->shipping = new \WCML_Multi_Currency_Shipping( $multiCurrency, $this->wpdb );
		}
		if ( ! has_filter( 'woocommerce_package_rates', [ $multiCurrency->shipping, 'convert_shipping_costs_in_package_rates' ] ) ) {
			$multiCurrency->shipping->add_hooks();
		}
	}
}
