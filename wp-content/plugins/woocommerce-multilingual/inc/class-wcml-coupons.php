<?php

use WCML\TranslationGroup\Equivalence;

class WCML_Coupons {

	public function add_hooks() {
		add_action( 'admin_init', [ $this, 'icl_adjust_terms_filtering' ] );

		add_filter( 'woocommerce_coupon_get_product_ids', [ $this, 'expand_product_ids' ] );
		add_filter( 'woocommerce_coupon_get_excluded_product_ids', [ $this, 'expand_product_ids' ] );
		add_filter( 'woocommerce_coupon_get_product_categories', [ $this, 'expand_category_ids' ] );
		add_filter( 'woocommerce_coupon_get_excluded_product_categories', [ $this, 'expand_category_ids' ] );
	}

	public function expand_product_ids( $product_ids ) {
		return is_array( $product_ids ) ? Equivalence::expandPosts( $product_ids ) : $product_ids;
	}

	public function expand_category_ids( $category_ids ) {
		return is_array( $category_ids ) ? Equivalence::expandTerms( $category_ids, 'product_cat' ) : $category_ids;
	}

	public function icl_adjust_terms_filtering() {
		if ( is_admin() && isset( $_GET['action'] ) && $_GET['action'] == 'woocommerce_json_search_products_and_variations' ) {
			global $icl_adjust_id_url_filter_off;
			$icl_adjust_id_url_filter_off = true;
		}
	}

}
