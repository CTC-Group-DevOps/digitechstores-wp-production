<?php

namespace WCML\Compatibility\WcSubscriptions;

use WCML\Compatibility\ComponentFactory;
use WCML\StandAlone\IStandAloneAction;
use function WCML\functions\getWooCommerceWpml;
use function WCML\functions\getSitePress;
use function WCML\functions\isStandAlone;

class Factory extends ComponentFactory implements IStandAloneAction {

	public function create() {
		$hooks = [
			new Shared\CartHooks(),
		];

		if ( wcml_is_multi_currency_on() ) {
			$hooks[] = new Shared\CurrencyPinningHooks( getWooCommerceWpml(), self::getWpdb() );
		}

		if ( ! isStandAlone() ) {
			$hooks[] = new Shared\EndpointsHooks();
			$hooks[] = new Shared\EmailHooks( getWooCommerceWpml() );
			$hooks[] = new Shared\StringsHooks( getSitePress(), \WPML_URL_Converter::getGlobalInstance() );
		}

		if ( self::isLegacyModelAvailable() ) {
			if ( wcml_is_multi_currency_on() ) {
				$hooks[] = new Legacy\MulticurrencyHooks( getWooCommerceWpml(), self::getWpdb() );
			}

			if ( ! isStandAlone() ) {
				$hooks[] = new Legacy\MultilingualHooks( self::getWpdb() );
			}
		}

		if ( self::isV9ModelAvailable() && wcml_is_multi_currency_on() ) {
			$priceResolver = new Shared\PriceResolver();
			$wcsAtt        = new V9\WcsAtt();
			$converter     = new V9\SchemeFieldConverter( getWooCommerceWpml(), $priceResolver );

			$hooks[] = new V9\MulticurrencyHooks( $priceResolver, $wcsAtt, $converter );

			if ( ! $wcsAtt->displaySignUpFeeIsFilterable() ) {
				$hooks[] = new V9\SignUpFeeDisplayStopgap( $converter, $wcsAtt );
			}

			if ( is_admin() ) {
				$hooks[] = new V9\PlanPricesController( getWooCommerceWpml(), new V9\WcsAtt() );
			}
		}

		return $hooks;
	}

	public static function isV9ModelAvailable() {
		return ( new V9\WcsAtt() )->isAvailable();
	}

	public static function isLegacyModelAvailable() {
		return ! self::isV9ModelAvailable()
			|| self::legacyProductTypesEnabled()
			|| self::legacyProductsExist();
	}

	public static function legacyProductTypesEnabled() {
		return 'yes' === get_option( 'woocommerce_subscriptions_enable_simple_subscription' )
			|| 'yes' === get_option( 'woocommerce_subscriptions_enable_variable_subscription' );
	}

	private static function legacyProductsExist() {
		$wpdb = self::getWpdb();

		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND t.slug IN (%s, %s) AND p.post_status NOT IN (%s, %s)
				LIMIT 1",
				'product_type',
				'subscription',
				'variable-subscription',
				'trash',
				'auto-draft'
			)
		);
	}
}
