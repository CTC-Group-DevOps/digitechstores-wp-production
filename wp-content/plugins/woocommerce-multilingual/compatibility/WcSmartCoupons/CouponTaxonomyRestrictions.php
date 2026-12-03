<?php

namespace WCML\Compatibility\WcSmartCoupons;

use WCML\TranslationGroup\Equivalence;
use WCML\TranslationGroup\ReadContext;

class CouponTaxonomyRestrictions implements \IWPML_Action {

	const META_KEY = 'wc_sc_taxonomy_restrictions';

	private $wpdb;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_coupon_get_' . self::META_KEY, [ $this, 'expand_restrictions' ] );
	}

	public function expand_restrictions( $restrictions ) {
		if ( ! is_array( $restrictions ) || ReadContext::isEditingScreenFor( 'shop_coupon' ) ) {
			return $restrictions;
		}

		foreach ( $restrictions as $index => $row ) {
			if ( is_array( $row ) && ! empty( $row['tax'] ) && ! empty( $row['val'] ) && is_array( $row['val'] ) ) {
				$restrictions[ $index ]['val'] = $this->expand_slugs( array_values( $row['val'] ), (string) $row['tax'] );
			}
		}

		return $restrictions;
	}

	private function expand_slugs( array $slugs, $taxonomy ) {
		$wpdb  = $this->wpdb;
		$slugs = array_map( 'strval', $slugs );

		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.slug FROM {$wpdb->terms} AS t
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = t.term_id
				WHERE tt.taxonomy = %s AND t.slug IN (" . implode( ',', array_fill( 0, count( $slugs ), '%s' ) ) . ')',
				array_merge( [ $taxonomy ], $slugs )
			)
		);

		$termIds = [];
		foreach ( (array) $found as $term ) {
			$termIds[] = (int) $term->term_id;
		}

		if ( ! $termIds ) {
			return $slugs;
		}

		$others = array_values( array_diff( Equivalence::expandTerms( $termIds, $taxonomy ), $termIds ) );

		if ( ! $others ) {
			return $slugs;
		}

		$translated = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT slug FROM {$wpdb->terms} WHERE term_id IN (" . implode( ',', array_fill( 0, count( $others ), '%d' ) ) . ')',
				$others
			)
		);

		return array_values( array_unique( array_merge( $slugs, array_map( 'strval', (array) $translated ) ) ) );
	}
}
