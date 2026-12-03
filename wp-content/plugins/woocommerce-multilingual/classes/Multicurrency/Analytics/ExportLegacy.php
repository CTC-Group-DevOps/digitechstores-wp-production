<?php

namespace WCML\Multicurrency\Analytics;

use WCML\Orders\Helper as OrdersHelper;

class ExportLegacy extends Export {

	public function addJoinClauses( $clauses ) {
		$clauses[] = $this->getPostMetaJoinClause( 'wcmllang', self::JOINED_COL_LANGUAGE, \WCML_Orders::KEY_LANGUAGE );

		if ( wcml_is_multi_currency_on() ) {
			$clauses[] = $this->getPostMetaJoinClause( 'wcmlcurr', self::JOINED_COL_CURRENCY, OrdersHelper::KEY_LEGACY_CURRENCY );
		}

		return $clauses;
	}

	private function getPostMetaJoinClause( $alias, $column, $metaKey ) {
		return $this->getMetaJoinClause( $this->wpdb->postmeta, 'post_id', 'meta_id', $alias, $column, $metaKey );
	}

	public function addSelectClauses( $clauses ) {
		$clauses[] = sprintf( ', wcmllang.%s AS %s', self::JOINED_COL_LANGUAGE, self::COL_LANGUAGE );

		if ( wcml_is_multi_currency_on() ) {
			$clauses[] = sprintf( ', wcmlcurr.%s AS %s', self::JOINED_COL_CURRENCY, self::COL_CURRENCY );
		}

		return $clauses;
	}
}
