<?php

namespace WCML\Compatibility\WcProductBundles;

use WPML\FP\Obj;

class AdminHooks implements \IWPML_Action {

	const META_SELLS_TITLE = '_wc_pb_bundle_sells_title';

	private $sitepress;

	public function __construct( $sitepress ) {
		$this->sitepress = $sitepress;
	}

	public function add_hooks() {
		if ( is_admin() ) {
			add_filter( 'woocommerce_json_search_found_products', [ $this, 'woocommerce_json_search_filter_found_products' ] );
		}

		add_filter( 'wpml_custom_field_values_for_post_signature', [ __CLASS__, 'adjust_bundle_sells_product_signature' ], 10, 2 );
	}

	public function woocommerce_json_search_filter_found_products( $found_products ) {
		foreach ( $found_products as $id => $product_name ) {
			if ( $this->sitepress->get_language_for_element( $id, 'post_' . get_post_type( $id ) ) !== $this->sitepress->get_current_language() ) {
				unset( $found_products[ $id ] );
			}
		}

		return $found_products;
	}

	public static function adjust_bundle_sells_product_signature( $values, $postId ) {
		return Obj::assoc( self::META_SELLS_TITLE, get_post_meta( $postId, self::META_SELLS_TITLE, true ), $values );
	}
}
