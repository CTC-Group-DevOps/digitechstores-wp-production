<?php


namespace WCML\Reports\Products;


use WCML\Rest\Functions;

class Query implements \IWPML_REST_Action {

	public function add_hooks() {
		if ( Functions::isAnalyticsRestRequest() ) {
			add_filter( 'woocommerce_analytics_products_select_query', [ $this, 'translateProductTitles' ] );
			add_filter( 'woocommerce_analytics_variations_select_query', [ $this, 'translateProductTitles' ] );
		}
	}

	public function translateProductTitles( $results ) {
		$results->data = wpml_collect( $results->data )
			->map( function( $row ) {
				if ( empty( $row['extended_info']['name'] ) ) {
					return $row;
				}

				$row['product_id'] = apply_filters( 'wpml_object_id', $row['product_id'], get_post_type( $row['product_id'] ), true );

				if ( ! empty( $row['variation_id'] ) ) {
					$row['variation_id'] = apply_filters( 'wpml_object_id', $row['variation_id'], 'product_variation', true );
				}

				$product = $this->getDisplayedProduct( $row );
				if ( $product ) {
					$row['extended_info']['name'] = $product->get_name();
				}

				if ( isset( $row['extended_info']['category_ids'] ) ) {
					$row['extended_info']['category_ids'] = wpml_collect( $row['extended_info']['category_ids'] )
						->map( function( $id ) {
							return apply_filters( 'wpml_object_id', $id, 'product_cat', true );
						} )->toArray();
				}

				return $row;
			} )->toArray();

		return $results;
	}

	private function getDisplayedProduct( $row ) {
		if ( ! empty( $row['variation_id'] ) ) {
			$variation = wc_get_product( $row['variation_id'] );
			if ( $variation ) {
				return $variation;
			}
		}

		return wc_get_product( $row['product_id'] );
	}
}
