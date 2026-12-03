<?php

namespace WCML\Multicurrency\Analytics;

use WPML\FP\Obj;

class Scope {

	private const PAGES_WITHOUT_AMOUNTS = [
		'downloads',
		'stock',
		'settings',
	];

	public const ALL_CURRENCIES = 'all-currencies';

	private const REPORTS_WITH_ALL_CURRENCIES = [
		'customers',
	];

	private static $reports = null;

	private static $paths = null;

	public static function getReports() {
		self::load();

		return self::$reports;
	}

	public static function getPaths() {
		self::load();

		return self::$paths;
	}

	public static function getReportsWithAllCurrencies() {
		return array_values( array_intersect( self::getReports(), self::REPORTS_WITH_ALL_CURRENCIES ) );
	}

	public static function isAllCurrencies( $currency ) {
		return self::ALL_CURRENCIES === $currency;
	}

	public static function isReportWithAllCurrencies( $context ) {
		foreach ( self::getReportsWithAllCurrencies() as $report ) {
			if ( $context === $report || 0 === strpos( $context, $report . '_' ) ) {
				return true;
			}
		}

		return false;
	}

	public static function getFilterHooks( ?array $reports = null ) {
		$hooks = wpml_collect( null === $reports ? self::getReports() : $reports )
			->map(
				function( $report ) {
					return 'overview' === $report
						? 'woocommerce_admin_dashboard_filters'
						: "woocommerce_admin_{$report}_report_filters";
				}
			);

		return $hooks->unique()->values()->toArray();
	}

	public static function getQueryArgsHooks( ?array $reports = null ) {
		$hooks   = [];
		$reports = null === $reports ? self::getReports() : $reports;

		foreach ( $reports as $report ) {
			$hooks[] = "woocommerce_analytics_{$report}_query_args";
			$hooks[] = "woocommerce_analytics_{$report}_stats_query_args";
		}

		return $hooks;
	}

	public static function appliesToQuery( $orderStatsTable, array $whereClauses, array $joinClauses ) {
		$sql = implode( ' ', $whereClauses ) . ' ' . implode( ' ', $joinClauses );

		return false !== strpos( $sql, $orderStatsTable );
	}

	private static function wcAnalyticsClass() {
		return 'Automattic\WooCommerce\Internal\Admin\Analytics';
	}

	private static function load() {
		if ( null !== self::$reports ) {
			return;
		}

		self::$reports = [];
		self::$paths   = [];

		$analytics = self::wcAnalyticsClass();

		if ( ! method_exists( $analytics, 'get_report_pages' ) ) {
			return;
		}

		foreach ( (array) call_user_func( [ $analytics, 'get_report_pages' ] ) as $page ) {
			$path = Obj::prop( 'path', (array) $page );

			if ( ! is_string( $path ) || '' === $path ) {
				continue;
			}

			$report = (string) substr( strrchr( $path, '/' ), 1 );

			if ( '' === $report || in_array( $report, self::PAGES_WITHOUT_AMOUNTS, true ) ) {
				continue;
			}

			self::$reports[] = $report;
			self::$paths[]   = $path;
		}

		self::$reports = array_values( array_unique( self::$reports ) );
		self::$paths   = array_values( array_unique( self::$paths ) );
	}
}
