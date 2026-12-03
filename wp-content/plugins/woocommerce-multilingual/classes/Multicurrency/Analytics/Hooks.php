<?php

namespace WCML\Multicurrency\Analytics;

use WCML\COT\Helper as COTHelper;
use WCML\Orders\Helper as OrdersHelper;
use WCML\Utilities\Resources;
use WCML\Rest\Functions;
use WCML\StandAlone\IStandAloneAction;
use WPML\FP\Obj;
use WPML\FP\Fns;
use WCML\Utilities\WpAdminPages;

class Hooks implements \IWPML_Action, IStandAloneAction {

	private $woocommerce_wpml;

	private $wpdb;

	private $requestedCurrencyForReport;

	private $exportedReport;

	private $joinClausesByContext = [];

	public function __construct( \woocommerce_wpml $woocommerce_wpml, \wpdb $wpdb ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->wpdb             = $wpdb;
	}

	public function add_hooks() {
		if ( Functions::isReportPage() ) {
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAssets' ] );
		}

		$allCurrenciesHooks = Scope::getQueryArgsHooks( Scope::getReportsWithAllCurrencies() );

		wpml_collect( Scope::getQueryArgsHooks() )->each(
			function( $hook ) use ( $allCurrenciesHooks ) {
				add_filter(
					$hook,
					in_array( $hook, $allCurrenciesHooks, true )
						? [ $this, 'addCurrencyArgWithAllCurrenciesDefault' ]
						: [ $this, 'addCurrencyArg' ]
				);
			}
		);

		add_filter( 'woocommerce_analytics_clauses_join', [ $this, 'rememberJoinClauses' ], 10, 2 );
		add_filter( 'woocommerce_analytics_clauses_where', [ $this, 'addWhere' ], 10, 2 );

		add_action( 'woocommerce_admin_report_export', [ $this, 'saveRequestedCurrencyForReport' ], -PHP_INT_MAX, 4 );
		add_filter( 'rest_request_before_callbacks', [ $this, 'saveRequestedCurrencyFromExportRequest' ], 10, 3 );
	}

	public function enqueueAssets() {
		$multiCurrency = $this->woocommerce_wpml->get_multi_currency();
		$currencies    = $multiCurrency->get_currency_codes();
		$enqueue       = Resources::enqueueApp( 'multicurrencyAnalytics' );

		$enqueue(
			[
				'name' => 'wcmlAnalytics',
				'data' => [
					'strings'             => [
						/* translators: Column heading and field label for the currency of an order, in the WooCommerce analytics reports, the payment-gateway settings and the plugin's multicurrency screen. Noun, singular. */
						'currencyLabel'      => __( 'Currency', 'woocommerce-multilingual' ),
						/* translators: Value of the currency filter on the WooCommerce Customers report. It shows the customers of every currency. */
						'allCurrenciesLabel' => __( 'All currencies', 'woocommerce-multilingual' ),
					],
					'filterItems'         => $this->getCurrencyFilterItems( $currencies ),
					'currencyConfigs'     => $this->getCurrencyConfigs( $currencies, $multiCurrency ),
					'filterHooks'         => Scope::getFilterHooks(),
					'allCurrenciesFilter' => [
						'value' => Scope::ALL_CURRENCIES,
						'hooks' => Scope::getFilterHooks( Scope::getReportsWithAllCurrencies() ),
					],
				],
			]
		);

		$source = Resources::getAppUrl( 'multicurrencyAnalytics' );
		echo '<link rel="preload" href="' . esc_url( $source ) . '" as="script" />', "\n";
	}

	private function getCurrencyFilterItems( $currencies ) {
		$currencyLabels = get_woocommerce_currencies();

		return wpml_collect( $currencies )
			->map(
				function( $currency ) use ( $currencyLabels ) {
					return [
						'value' => $currency,
						'label' => $currencyLabels[ $currency ],
					];
				}
			)->toArray();
	}

	private function getCurrencyConfigs( $currencies, $multiCurrency ) {
		return wpml_collect( $currencies )
			->mapWithKeys(
				function( $currency ) use ( $multiCurrency ) {
					$get = Obj::prop( Fns::__, $multiCurrency->get_currency_details_by_code( $currency ) );

					return [
						$currency => [
							'code'              => $currency,
							'symbol'            => html_entity_decode( get_woocommerce_currency_symbol( $currency ) ),
							'symbolPosition'    => $get( 'position' ),
							'thousandSeparator' => $get( 'thousand_sep' ),
							'decimalSeparator'  => $get( 'decimal_sep' ),
							'precision'         => $get( 'num_decimals' ),
						],
					];
				}
			)->toArray();
	}

	public function addCurrencyArg( $args ) {
		return Obj::assoc( 'currency', $this->getCurrencyForReport( false ), $args );
	}

	public function addCurrencyArgWithAllCurrenciesDefault( $args ) {
		return Obj::assoc( 'currency', $this->getCurrencyForReport( true ), $args );
	}

	public function rememberJoinClauses( $clauses, $context = '' ) {
		$this->joinClausesByContext[ $context ] = (array) $clauses;

		return $clauses;
	}

	public function addWhere( $clauses, $context = '' ) {
		$clauses         = (array) $clauses;
		$orderStatsTable = $this->wpdb->prefix . 'wc_order_stats';
		$joinClauses     = $this->joinClausesByContext[ $context ] ?? [];

		if ( ! Scope::appliesToQuery( $orderStatsTable, $clauses, $joinClauses ) ) {
			return $clauses;
		}

		$currency = $this->getCurrencyForReport( Scope::isReportWithAllCurrencies( (string) $context ) );

		return Scope::isAllCurrencies( $currency )
			? $clauses
			: $this->addCurrencyCondition( $clauses, $currency );
	}

	private function addCurrencyCondition( array $clauses, $currency ) {
		if ( COTHelper::isUsageEnabled() ) {
			$orderTable = COTHelper::getTableName();

			$clauses[] = $this->wpdb->prepare(
				"AND EXISTS (
					SELECT 1 FROM {$orderTable}
					  WHERE id = {$this->wpdb->prefix}wc_order_stats.order_id
					  AND currency = %s
				)",
				$currency
			);
		} else {
			$clauses[] = $this->wpdb->prepare(
				"AND EXISTS (
					SELECT 1 FROM {$this->wpdb->postmeta}
					  WHERE post_id = {$this->wpdb->prefix}wc_order_stats.order_id
					  AND meta_key = '" . OrdersHelper::KEY_LEGACY_CURRENCY . "'
					  AND meta_value = %s
				)",
				$currency
			);
		}

		return $clauses;
	}

	public function saveRequestedCurrencyForReport( $page, $id, $type, $args ) {
		if ( in_array( $type, Scope::getReports(), true ) ) {
			$this->requestedCurrencyForReport = $this->sanitizeCurrency( Obj::prop( 'currency', (array) $args ) );
			$this->exportedReport             = $type;
		}
	}

	public function saveRequestedCurrencyFromExportRequest( $response, $handler, $request ) {
		$reportType = Functions::getReportExportType( $request );

		if ( $reportType && in_array( $reportType, Scope::getReports(), true ) ) {
			$this->requestedCurrencyForReport = $this->sanitizeCurrency(
				Obj::prop( 'currency', (array) $request->get_param( 'report_args' ) )
			);
			$this->exportedReport             = $reportType;
		}

		return $response;
	}

	private function getRequestedCurrency() {
		if ( ! empty( $this->requestedCurrencyForReport ) ) {
			return $this->requestedCurrencyForReport;
		}

		$mustUseDashboardCookie = WpAdminPages::isDashboard()
									|| \WCML_Admin_Currency_Selector::isDashboardWidgetRequest();

		$rawCurrency = $mustUseDashboardCookie
			? Obj::prop( '_wcml_dashboard_currency', $_COOKIE )
			: Obj::prop( 'currency', $_GET );

		return $this->sanitizeCurrency( $rawCurrency );
	}

	private function getCurrencyForReport( $defaultsToAllCurrencies ) {
		$currency = $this->getRequestedCurrency();

		if ( $currency && ! Scope::isAllCurrencies( $currency ) ) {
			return $currency;
		}

		return $defaultsToAllCurrencies && $this->isAllCurrenciesReportRequest()
			? Scope::ALL_CURRENCIES
			: wcml_get_woocommerce_currency_option();
	}

	private function isAllCurrenciesReportRequest() {
		$reports = Scope::getReportsWithAllCurrencies();

		if ( null !== $this->exportedReport ) {
			return in_array( $this->exportedReport, $reports, true );
		}

		foreach ( $reports as $report ) {
			if ( Functions::isReportDataRequest( $report ) ) {
				return true;
			}
		}

		return false;
	}

	private function sanitizeCurrency( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}

		$raw = sanitize_text_field( wp_unslash( (string) $value ) );

		if ( Scope::isAllCurrencies( $raw ) ) {
			return Scope::ALL_CURRENCIES;
		}

		$currency = strtoupper( $raw );

		return $this->woocommerce_wpml->get_multi_currency()->is_currency_active( $currency ) ? $currency : null;
	}

}
