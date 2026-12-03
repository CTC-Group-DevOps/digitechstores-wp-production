<?php

class WCML_gravityforms implements \IWPML_Action {

	private $woocommerce_wpml;

	public function __construct( woocommerce_wpml $woocommerce_wpml ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
	}

	public function add_hooks() {
		add_action( 'wcml_after_duplicate_product_post_meta', [ $this, 'sync_gf_data' ], 10, 2 );
	}

	public function sync_gf_data( $original_product_id, $trnsl_product_id ) {
		if ( $this->woocommerce_wpml->is_wpml_prior_4_2() ) {
			$wcml_settings      = get_option( '_wcml_settings' );
			$is_using_tm_editor = $wcml_settings['trnsl_interface'];
		} else {
			$is_using_tm_editor = ! \WCML\TranslationPolicy\Loader::productEditor()->usesNativeEditor( (int) $original_product_id );
		}

		if ( $is_using_tm_editor ) {
			$orig_gf = $this->get_gf_data( $original_product_id );

			if ( $orig_gf ) {
				$trnsl_gf = $this->get_gf_data( $trnsl_product_id );

				if ( ! $trnsl_gf ) {
					update_post_meta( $trnsl_product_id, '_gravity_form_data', $orig_gf );
				} else {
					$trnsl_gf['id']                        = $orig_gf['id'];
					$trnsl_gf['display_title']             = $orig_gf['display_title'];
					$trnsl_gf['display_description']       = $orig_gf['display_description'];
					$trnsl_gf['disable_woocommerce_price'] = $orig_gf['disable_woocommerce_price'];
					$trnsl_gf['disable_calculations']      = $orig_gf['disable_calculations'];
					$trnsl_gf['disable_label_subtotal']    = $orig_gf['disable_label_subtotal'];
					$trnsl_gf['disable_label_options']     = $orig_gf['disable_label_options'];
					$trnsl_gf['disable_label_total']       = $orig_gf['disable_label_total'];
					$trnsl_gf['disable_anchor']            = $orig_gf['disable_anchor'];

					update_post_meta( $trnsl_product_id, '_gravity_form_data', $trnsl_gf );
				}
			}
		}
	}

	private function get_gf_data( $product_id ) {
		$gf_data = \WCML\Utilities\SerializedMeta::decodeWithoutObjects( get_post_meta( $product_id, '_gravity_form_data', true ) );

		return is_array( $gf_data ) ? $gf_data : [];
	}
}
