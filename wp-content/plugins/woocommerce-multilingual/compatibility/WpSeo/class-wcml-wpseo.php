<?php

class WCML_WPSEO implements \IWPML_Action {

	public function add_hooks() {

		add_filter( 'wcml_product_content_label', [ $this, 'wpseo_custom_field_label' ], 10, 2 );

		if ( 'all' === WPML\FP\Obj::prop( 'clang', $_GET ) ) {
			add_filter( 'wpseo_robots_array', [ $this, 'noindex_all_comments_page' ], 10, 1 );
		}

		if ( defined( 'WPSEO_VERSION' ) && defined( 'WPSEO_PATH' ) && isset( $_GET['page'] ) && \WCML\Utilities\AdminUrl::PAGE_WPML_WCML == $_GET['page'] && isset( $_GET['tab'] ) && \WCML\Utilities\AdminUrl::TAB_PRODUCTS == $_GET['tab'] ) {
			if ( version_compare( WPSEO_VERSION, '3', '<' ) ) {
				require_once WPSEO_PATH . 'admin/class-metabox.php';
			} elseif ( file_exists( WPSEO_PATH . 'admin/metabox/class-metabox.php' ) ) {
				require_once WPSEO_PATH . 'admin/metabox/class-metabox.php';
			}
		}
	}

	public function wpseo_custom_field_label( $field, $product_id ) {
		global $woocommerce_wpml, $wpseo_metabox;

		$yoast_seo_fields = [ '_yoast_wpseo_focuskw', '_yoast_wpseo_title', '_yoast_wpseo_metadesc' ];

		if ( ! is_array( \WCML\Utilities\SerializedMeta::decode( get_post_meta( $product_id, $field, true ) ) ) ) {

			if ( ! is_null( $wpseo_metabox ) && in_array( $field, $yoast_seo_fields ) ) {

				$wpseo_metabox_values = $wpseo_metabox->get_meta_boxes( 'product' );

				$label = $wpseo_metabox_values[ str_replace( '_yoast_wpseo_', '', $field ) ]['title'];

				return $label;
			}
		}

		return $field;
	}

	public function noindex_all_comments_page( $robotsArray ) {
		if ( isset( $robotsArray['index'] ) ) {
			unset( $robotsArray['index'] );
		}
		$robotsArray['noindex'] = 'noindex';
		return $robotsArray;
	}

}

