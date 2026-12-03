<?php

namespace WCML\Reports\Language;

use WCML\COT\Helper as COTHelper;
use WCML\Multicurrency\Analytics\Export;
use WCML\Multicurrency\Analytics\Scope;
use WCML\Rest\Functions;
use WCML\Utilities\Resources;
use WPML\FP\Obj;

class Filter implements \IWPML_Action {

	public const PARAM = Export::COL_LANGUAGE;

	public const ALL = 'all';

	private const REPORTS_WITHOUT_LANGUAGE = [ 'customers' ];

	private const PRIORITY_BEFORE_EVERY_EXPORT_CALLBACK = -PHP_INT_MAX;

	private $wpdb;

	private $requestedLanguageForReport;

	private $joinClausesByContext = [];

	private $languageNames;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function add_hooks() {
		if ( Functions::isReportPage() ) {
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAssets' ] );
		}

		wpml_collect( Scope::getQueryArgsHooks( self::getReports() ) )->each(
			function( $hook ) {
				add_filter( $hook, [ $this, 'addLanguageArg' ] );
			}
		);

		add_filter( 'woocommerce_analytics_clauses_join', [ $this, 'rememberJoinClauses' ], 10, 2 );
		add_filter( 'woocommerce_analytics_clauses_where', [ $this, 'addWhere' ], 10, 2 );

		add_action( 'woocommerce_admin_report_export', [ $this, 'saveRequestedLanguageForReport' ], self::PRIORITY_BEFORE_EVERY_EXPORT_CALLBACK, 4 );
		add_filter( 'rest_request_before_callbacks', [ $this, 'saveRequestedLanguageFromExportRequest' ], 10, 3 );
	}

	public function enqueueAssets() {
		$enqueue = Resources::enqueueApp( 'reportsLanguage' );

		$enqueue(
			[
				'name' => 'wcmlLanguageFilter',
				'data' => [
					'strings'      => [
						/* translators: Language of an order or a product, in the WooCommerce analytics reports and their exported files. Used as a column heading and as the label of the language filter. Noun. */
						'languageLabel' => __( 'Language', 'woocommerce-multilingual' ),
					],
					'param'        => self::PARAM,
					'defaultValue' => self::ALL,
					'filterItems'  => $this->getFilterItems(),
					'filterHooks'  => Scope::getFilterHooks( self::getReports() ),
				],
			]
		);

		$source = Resources::getAppUrl( 'reportsLanguage' );
		echo '<link rel="preload" href="' . esc_url( $source ) . '" as="script" />', "\n";
	}

	private function getFilterItems() {
		$items = [
			[
				'value' => self::ALL,
				/* translators: Entry of the language filter of the WooCommerce analytics reports. It shows the figures of every language of the shop. */
				'label' => __( 'All languages', 'woocommerce-multilingual' ),
			],
		];

		foreach ( $this->getLanguageNames() as $code => $name ) {
			$items[] = [
				'value' => $code,
				'label' => $name,
			];
		}

		return $items;
	}

	public function addLanguageArg( $args ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}

		$language = $this->getLanguage();

		return Obj::assoc( self::PARAM, $language ? $language : self::ALL, $args );
	}

	public function rememberJoinClauses( $clauses, $context = '' ) {
		$this->joinClausesByContext[ $context ] = (array) $clauses;

		return $clauses;
	}

	public function addWhere( $clauses, $context = '' ) {
		$clauses  = (array) $clauses;
		$language = $this->getLanguage();

		if ( ! $language || self::isReportWithoutLanguage( (string) $context ) ) {
			return $clauses;
		}

		$orderStatsTable = $this->wpdb->prefix . 'wc_order_stats';
		$joinClauses     = $this->joinClausesByContext[ $context ] ?? [];

		if ( ! Scope::appliesToQuery( $orderStatsTable, $clauses, $joinClauses ) ) {
			return $clauses;
		}

		$clauses[] = COTHelper::isUsageEnabled()
			? $this->getMetaCondition( (string) COTHelper::getMetaTableName(), 'order_id', $language )
			: $this->getMetaCondition( $this->wpdb->postmeta, 'post_id', $language );

		return $clauses;
	}

	private function getMetaCondition( $metaTable, $idColumn, $language ) {
		if ( '' === $metaTable ) {
			return 'AND 1 = 0';
		}

		$wpdb = $this->wpdb;

		return $wpdb->prepare(
			"AND EXISTS (
				SELECT 1 FROM {$metaTable}
				  WHERE {$idColumn} = {$wpdb->prefix}wc_order_stats.order_id
				  AND meta_key = %s
				  AND meta_value = %s
			)",
			\WCML_Orders::KEY_LANGUAGE,
			$language
		);
	}

	public function saveRequestedLanguageForReport( $page, $id, $type, $args ) {
		if ( in_array( $type, self::getReports(), true ) ) {
			$this->requestedLanguageForReport = $this->sanitizeLanguage( Obj::prop( self::PARAM, (array) $args ) );
		}
	}

	public function saveRequestedLanguageFromExportRequest( $response, $handler, $request ) {
		$reportType = Functions::getReportExportType( $request );

		if ( $reportType && in_array( $reportType, self::getReports(), true ) ) {
			$this->requestedLanguageForReport = $this->sanitizeLanguage(
				Obj::prop( self::PARAM, (array) $request->get_param( 'report_args' ) )
			);
		}

		return $response;
	}

	private function getLanguage() {
		if ( ! empty( $this->requestedLanguageForReport ) ) {
			return $this->requestedLanguageForReport;
		}

		if ( ! Functions::isReportPage() && ! Functions::isAnalyticsRestRequest() ) {
			return null;
		}

		return $this->sanitizeLanguage( Obj::prop( self::PARAM, $_GET ) );
	}

	private function sanitizeLanguage( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}

		$language = sanitize_text_field( wp_unslash( (string) $value ) );
		$names    = $this->getLanguageNames();

		return isset( $names[ $language ] ) ? $language : null;
	}

	private function getLanguageNames() {
		if ( null === $this->languageNames ) {
			$this->languageNames = Names::get();
		}

		return $this->languageNames;
	}

	private static function getReports() {
		return array_values( array_diff( Scope::getReports(), self::REPORTS_WITHOUT_LANGUAGE ) );
	}

	private static function isReportWithoutLanguage( $context ) {
		foreach ( self::REPORTS_WITHOUT_LANGUAGE as $report ) {
			if ( $context === $report || 0 === strpos( $context, $report . '_' ) ) {
				return true;
			}
		}

		return false;
	}
}
