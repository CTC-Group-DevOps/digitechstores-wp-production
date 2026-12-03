<?php

namespace WCML\Rest\Store;

use WCML\Reviews\AllLanguagesSetting;
use WPML\FP\Fns;

class ReviewsHooks implements \IWPML_Action {

	public function add_hooks() {
		if ( AllLanguagesSetting::isOn() ) {
			add_action( 'wpml_is_comment_query_filtered', Fns::always( false ) );
			add_action( 'pre_get_comments', [ $this, 'widenProductIds' ] );
		}
	}

	public function widenProductIds( $query ) {
		if ( 'review' !== $query->query_vars['type'] || empty( $query->query_vars['post__in'] ) ) {
			return;
		}

		$ids = [];
		foreach ( wp_parse_id_list( $query->query_vars['post__in'] ) as $productId ) {
			$ids[] = (int) $productId;

			$trid = apply_filters( 'wpml_element_trid', null, $productId, 'post_product' );
			if ( $trid ) {
				foreach ( (array) apply_filters( 'wpml_get_element_translations', null, $trid, 'post_product' ) as $translation ) {
					if ( $translation->element_id ) {
						$ids[] = (int) $translation->element_id;
					}
				}
			}
		}

		$query->query_vars['post__in'] = array_values( array_unique( $ids ) );
	}
}
