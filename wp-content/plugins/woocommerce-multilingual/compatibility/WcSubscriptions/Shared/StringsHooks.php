<?php

namespace WCML\Compatibility\WcSubscriptions\Shared;

use SitePress;
use WC_Subscription;
use WPML_URL_Converter;

class StringsHooks implements \IWPML_Action {

	private $sitepress;

	private $url_converter;

	public function __construct( SitePress $sitepress, WPML_URL_Converter $url_converter ) {
		$this->sitepress     = $sitepress;
		$this->url_converter = $url_converter;
	}

	public function add_hooks() {
		add_action( 'init', [ $this, 'init' ], 9 );
		add_filter( 'woocommerce_subscription_lengths', [ $this, 'woocommerce_subscription_lengths' ], 10, 2 );

		if ( WPML_LANGUAGE_NEGOTIATION_TYPE_DOMAIN === (int) $this->sitepress->get_setting( 'language_negotiation_type' ) ) {
			add_filter( 'wc_subscriptions_site_url', [ $this, 'allowing_different_domains' ], 10, 4 );
		}
	}

	public function init() {
		if ( ! is_admin() ) {
			add_filter( 'wcml_should_translate_order_items', [ $this, 'translateSubscriptionProductItems' ], 10, 3 );
		}
	}

	public function woocommerce_subscription_lengths( $subscription_ranges, $subscription_period ) {

		if ( is_array( $subscription_ranges ) ) {
			foreach ( $subscription_ranges as $period => $ranges ) {
				if ( is_array( $ranges ) ) {
					foreach ( $ranges as $range ) {
						$new_subscription_ranges[ $period ][] = apply_filters( 'wpml_translate_single_string', $range, 'wc_subscription_ranges', $range );
					}
				}
			}
		}

		return isset( $new_subscription_ranges ) ? $new_subscription_ranges : $subscription_ranges;
	}

	public function translateSubscriptionProductItems( $translateOrderItems, $items, $order ) {
		if ( $order instanceof WC_Subscription ) {
			return true;
		}
		return $translateOrderItems;
	}

	public function allowing_different_domains( $url, $path, $scheme, $blog_id ) {
		$domains = $this->sitepress->get_setting( 'language_domains' );
		$domains = $domains ? $domains : [];

		$default_domain = $this->url_converter->get_abs_home();
		array_unshift( $domains, $default_domain );

		$normalized_domains = array_map(
			function( $d ) {
				$host = wp_parse_url( $d, PHP_URL_HOST );

				return $host ? $host : $d;
			},
			$domains
		);

		$default_domain_host = wp_parse_url( $url, PHP_URL_HOST );
		$default_domain_host = $default_domain_host ? $default_domain_host : $url;

		$current_domain_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$current_domain_host = $current_domain_host ? $current_domain_host : home_url();

		if ( in_array( $default_domain_host, $normalized_domains, true ) && in_array( $current_domain_host, $normalized_domains, true ) ) {
			$scheme     = wp_is_using_https() ? 'https' : 'http';
			$url_scheme = wp_parse_url( $url, PHP_URL_SCHEME );

			return ( $url_scheme ? $url_scheme : $scheme ) . '://' . $current_domain_host;
		}

		return $url;
	}
}
