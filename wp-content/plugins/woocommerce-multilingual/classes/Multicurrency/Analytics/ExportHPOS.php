<?php

namespace WCML\Multicurrency\Analytics;

use WCML\COT\Helper as COTHelper;

class ExportHPOS extends Export {

	public function addJoinClauses( $clauses ) {
		$ordersMetaTable = COTHelper::getMetaTableName();
		$clauses[]       = $this->getMetaJoinClause(
			$ordersMetaTable,
			'order_id',
			'id',
			'wcmllang',
			self::JOINED_COL_LANGUAGE,
			\WCML_Orders::KEY_LANGUAGE
		);

		if ( wcml_is_multi_currency_on() ) {
			$ordersTable = COTHelper::getTableName();
			$clauses[]   = PHP_EOL . "LEFT JOIN {$ordersTable} AS wcmlcurr ON wcmlcurr.id = {$this->wpdb->prefix}wc_order_stats.order_id";
		}

		return $clauses;
	}

	public function addSelectClauses( $clauses ) {
		$clauses[] = sprintf( ', wcmllang.%s AS %s', self::JOINED_COL_LANGUAGE, self::COL_LANGUAGE );

		if ( wcml_is_multi_currency_on() ) {
			$clauses[] = sprintf( ', wcmlcurr.currency AS %s', self::COL_CURRENCY );
		}

		return $clauses;
	}
}
