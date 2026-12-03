<?php

namespace WCML\Compatibility\WcProductBundles;

use WCML\Compatibility\ComponentFactory;
use WCML\StandAlone\IStandAloneAction;
use function WCML\functions\getSitePress;
use function WCML\functions\getWooCommerceWpml;
use function WCML\functions\isStandAlone;

class Factory extends ComponentFactory implements IStandAloneAction {

	public function create() {
		$hooks = [];

		if ( wcml_is_multi_currency_on() ) {
			$hooks[] = new MulticurrencyHooks();

			if ( is_admin() ) {
				$hooks[] = new AdminOrderHooks( getWooCommerceWpml()->get_multi_currency() );
			}
		}

		if ( ! isStandAlone() ) {
			$adapter = new BundledItemsAdapter( self::getWpdb() );

			$hooks[] = $adapter;
			$hooks[] = new CartHooks( $adapter );
			$hooks[] = new AdminHooks( getSitePress() );
			$hooks[] = new LegacyItemLinks( getSitePress(), getWooCommerceWpml(), self::getWpdb() );
			$hooks[] = new BundledItemHooks();
		}

		return $hooks;
	}
}
