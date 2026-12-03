<?php

namespace WCML\Multicurrency\Analytics;

use WPML\FP\Obj;

abstract class Export implements \IWPML_Backend_Action, \IWPML_REST_Action, \IWPML_DIC_Action {

	const COL_LANGUAGE = 'language';
	const COL_CURRENCY = 'currency';

	const JOINED_COL_LANGUAGE = 'wcml_language';
	const JOINED_COL_CURRENCY = 'wcml_currency';

	protected $wpdb;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_analytics_clauses_join_orders_subquery', [ $this, 'addJoinClauses' ] );
		add_filter( 'woocommerce_analytics_clauses_select_orders_subquery', [ $this, 'addSelectClauses' ] );
		add_filter( 'woocommerce_analytics_clauses_join_products_subquery', [ $this, 'addJoinClauses' ] );
		add_filter( 'woocommerce_analytics_clauses_select_products_subquery', [ $this, 'addSelectClauses' ] );

		/* translators: Language of an order or a product, in the WooCommerce analytics reports and their exported files. Used as a column heading and as the label of the language filter. Noun. */
		add_filter( 'woocommerce_report_orders_export_columns', $this->addColumnTitle( self::COL_LANGUAGE, __( 'Language', 'woocommerce-multilingual' ) ) );
		add_filter( 'woocommerce_report_orders_prepare_export_item', $this->copyProp( self::COL_LANGUAGE ), 10, 2 );

		if ( wcml_is_multi_currency_on() ) {
			/* translators: Column heading and field label for the currency of an order, in the WooCommerce analytics reports, the payment-gateway settings and the plugin's multicurrency screen. Noun, singular. */
			add_filter( 'woocommerce_report_orders_export_columns', $this->addColumnTitle( self::COL_CURRENCY, __( 'Currency', 'woocommerce-multilingual' ) ) );
			add_filter( 'woocommerce_report_orders_prepare_export_item', $this->copyProp( self::COL_CURRENCY ), 10, 2 );
			/* translators: Column heading and field label for the currency of an order, in the WooCommerce analytics reports, the payment-gateway settings and the plugin's multicurrency screen. Noun, singular. */
			add_filter( 'woocommerce_report_products_export_columns', $this->addColumnTitle( self::COL_CURRENCY, __( 'Currency', 'woocommerce-multilingual' ) ) );
			add_filter( 'woocommerce_report_products_prepare_export_item', $this->copyProp( self::COL_CURRENCY ), 10, 2 );
		}
	}

	private function addColumnTitle( $column, $title ) {
		return Obj::assoc( $column, $title );
	}

	abstract public function addJoinClauses( $clauses );

	abstract public function addSelectClauses( $clauses );

	protected function getMetaJoinClause( $table, $idColumn, $metaIdColumn, $alias, $column, $metaKey ) {
		return PHP_EOL . sprintf(
			"LEFT JOIN ( SELECT %1\$s_meta.%2\$s, %1\$s_meta.meta_value AS %3\$s FROM %4\$s AS %1\$s_meta WHERE %1\$s_meta.meta_key = '%5\$s'"
			. " AND %1\$s_meta.%6\$s = ( SELECT MIN( %1\$s_first.%6\$s ) FROM %4\$s AS %1\$s_first WHERE %1\$s_first.%2\$s = %1\$s_meta.%2\$s AND %1\$s_first.meta_key = '%5\$s' )"
			. " ) AS %1\$s ON %1\$s.%2\$s = %7\$swc_order_stats.order_id",
			$alias,
			$idColumn,
			$column,
			$table,
			esc_sql( $metaKey ),
			$metaIdColumn,
			$this->wpdb->prefix
		);
	}

	public function copyProp( $column ) {
		return function ( $export_item, $item ) use ( $column ) {
			return Obj::assoc( $column, Obj::prop( $column, $item ), $export_item );
		};
	}
}
