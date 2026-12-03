<?php

namespace WCML\Synchronization;

class ReservedStockHooks implements \IWPML_Backend_Action, \IWPML_Frontend_Action, \IWPML_DIC_Action {

	private $postTranslations;

	public function __construct( \WPML_Post_Translation $postTranslations ) {
		$this->postTranslations = $postTranslations;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_query_for_reserved_stock', [ $this, 'countReservationsOfTranslations' ], 10, 2 );
	}

	public function countReservationsOfTranslations( $query, $productId ) {
		$productId      = (int) $productId;
		$translationIds = array_unique( array_map( 'intval', $this->postTranslations->get_element_translations( $productId ) ) );

		if ( count( $translationIds ) < 2 ) {
			return $query;
		}

		$newQuery = preg_replace(
			'/stock_table\.`product_id` = ' . $productId . '(?!\d)/',
			'stock_table.`product_id` IN (' . implode( ',', $translationIds ) . ')',
			$query,
			1
		);

		return is_string( $newQuery ) ? $newQuery : $query;
	}
}
