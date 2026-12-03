<?php

namespace WCML\Fulfillments\ShippingProviders;

use Automattic\WooCommerce\Admin\Features\Fulfillments\Providers\CustomShippingProvider;
use IWPML_Backend_Action;
use IWPML_Frontend_Action;
use WCML_WC_Shipping;

class Hooks implements IWPML_Backend_Action, IWPML_Frontend_Action {

	const TAXONOMY = 'wc_fulfillment_shipping_provider';

	const STRINGS_CONTEXT = WCML_WC_Shipping::STRINGS_CONTEXT;

	const NAME_SUFFIX = '_fulfillment_shipping_provider_name';

	const FILTER_PRIORITY = 30;

	public function add_hooks() {
		add_action( 'created_' . self::TAXONOMY, [ $this, 'registerName' ] );
		add_action( 'edited_' . self::TAXONOMY, [ $this, 'registerName' ] );
		add_action( 'delete_' . self::TAXONOMY, [ $this, 'unregisterName' ], 10, 3 );
		add_filter( 'woocommerce_fulfillment_shipping_providers', [ $this, 'translateProviders' ], self::FILTER_PRIORITY );
	}

	public function registerName( $termId ) {
		if ( ! $this->isActive() ) {
			return;
		}

		$term = get_term( (int) $termId, self::TAXONOMY );

		if ( $term instanceof \WP_Term && '' !== (string) $term->name ) {
			do_action( 'wpml_register_single_string', self::STRINGS_CONTEXT, self::getStringName( $term->slug ), $term->name );
		}
	}

	public function unregisterName( $termId, $ttId, $deletedTerm = null ) {
		if ( $deletedTerm instanceof \WP_Term && function_exists( 'icl_unregister_string' ) ) {
			icl_unregister_string( self::STRINGS_CONTEXT, self::getStringName( $deletedTerm->slug ) );
		}
	}

	public function translateProviders( $providers ) {
		if ( ! is_array( $providers ) || ! $this->isActive() ) {
			return $providers;
		}

		$language = $this->getCurrentLanguage();

		foreach ( $providers as $key => $provider ) {
			if ( ! $provider instanceof CustomShippingProvider ) {
				continue;
			}

			$name       = $provider->get_name();
			$translated = apply_filters( 'wpml_translate_single_string', $name, self::STRINGS_CONTEXT, self::getStringName( $provider->get_key() ), $language );

			if ( is_string( $translated ) && '' !== $translated && $translated !== $name ) {
				$providers[ $key ] = new CustomShippingProvider(
					$provider->get_key(),
					$translated,
					$provider->get_icon(),
					$provider->get_tracking_url( '__PLACEHOLDER__' )
				);
			}
		}

		return $providers;
	}

	public static function getStringName( $slug ) {
		return $slug . self::NAME_SUFFIX;
	}

	private function isActive() {
		return taxonomy_exists( self::TAXONOMY );
	}

	private function getCurrentLanguage() {
		$language = apply_filters( 'wpml_current_language', null );

		if ( in_array( $language, [ 'all', null, false, '' ], true ) ) {
			$language = apply_filters( 'wpml_default_language', null );
		}

		return is_string( $language ) && '' !== $language ? $language : null;
	}
}
