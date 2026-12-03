<?php

namespace WCML\Multicurrency\CostOfGoodsSold;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use WCML\StandAlone\IStandAloneAction;

class Factory implements \IWPML_Backend_Action_Loader, \IWPML_Frontend_Action_Loader, \IWPML_Deferred_Action_Loader, IStandAloneAction {

	const FEATURE = 'cost_of_goods_sold';

	public function get_load_action() {
		return 'init';
	}

	public function create() {
		global $woocommerce_wpml;

		if ( ! wcml_is_multi_currency_on() || ! self::isFeatureEnabled() ) {
			return [];
		}

		return [ new Hooks( $woocommerce_wpml->get_multi_currency() ) ];
	}

	private static function isFeatureEnabled() {
		return class_exists( FeaturesUtil::class ) && FeaturesUtil::feature_is_enabled( self::FEATURE );
	}
}
