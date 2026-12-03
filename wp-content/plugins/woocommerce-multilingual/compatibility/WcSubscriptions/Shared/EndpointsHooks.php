<?php

namespace WCML\Compatibility\WcSubscriptions\Shared;

class EndpointsHooks implements \IWPML_Action {

	public function add_hooks() {
		add_filter( 'wcml_endpoint_keys_to_options', [ $this, 'endpoint_keys_to_options' ] );
		add_filter( 'wcml_register_endpoints_store_urls', [ $this, 'register_endpoints_store_urls' ] );
		add_filter( 'wcml_endpoints_translation_controls', [ $this, 'register_translation_controls' ] );
	}

	public function endpoint_keys_to_options( $endpoint_keys_to_options ) {
		$endpoint_keys_to_options['view-subscription']           = 'woocommerce_myaccount_view_subscription_endpoint';
		$endpoint_keys_to_options['subscriptions']               = 'woocommerce_myaccount_subscriptions_endpoint';
		$endpoint_keys_to_options['subscription-payment-method'] = 'woocommerce_myaccount_subscription_payment_method_endpoint';
		return $endpoint_keys_to_options;
	}

	public function register_endpoints_store_urls( $store_urls ) {
		$store_urls['view-subscription']           = get_option( 'woocommerce_myaccount_view_subscription_endpoint', 'view-subscription' );
		$store_urls['subscriptions']               = get_option( 'woocommerce_myaccount_subscriptions_endpoint', 'subscriptions' );
		$store_urls['subscription-payment-method'] = get_option( 'woocommerce_myaccount_subscription_payment_method_endpoint', 'subscription-payment-method' );
		return $store_urls;
	}

	public function register_translation_controls( $translation_controls ) {
		$translation_controls['view-subscription']           = 'woocommerce_myaccount_view_subscription_endpoint';
		$translation_controls['subscriptions']               = 'woocommerce_myaccount_subscriptions_endpoint';
		$translation_controls['subscription-payment-method'] = 'woocommerce_myaccount_subscription_payment_method_endpoint';
		return $translation_controls;
	}
}
