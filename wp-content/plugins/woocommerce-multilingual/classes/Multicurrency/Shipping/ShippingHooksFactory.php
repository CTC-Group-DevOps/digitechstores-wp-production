<?php

namespace WCML\Multicurrency\Shipping;

use WCML\StandAlone\IStandAloneAction;
use WCML\Utilities\AdminUrl;
use WCML\Utilities\RequestValue;

class ShippingHooksFactory implements \IWPML_Deferred_Action_Loader, \IWPML_Backend_Action_Loader, \IWPML_Frontend_Action_Loader, IStandAloneAction {

	public function get_load_action() {
		return 'init';
	}

	public function create() {
		global $woocommerce_wpml;
		$hooks = [];

		if ( wcml_is_multi_currency_on()
		     && $this->hasAdditionalCurrencyDefined()
		) {
			if ( $this->isShippingPageRequest() || $this->isAjaxOnShippingPageRequest() ) {
				$hooks[] = new AdminHooks( $woocommerce_wpml->get_multi_currency() );
			} else {
				$hooks[] = new FrontEndHooks( $woocommerce_wpml->get_multi_currency() );
			}
		}

		return $hooks;
	}

	private function hasAdditionalCurrencyDefined() {
		global $woocommerce_wpml;

		$available_currencies = $woocommerce_wpml->get_multi_currency()->get_currency_codes();

		return is_array( $available_currencies ) && count( $available_currencies ) > 1;
	}

	private function isShippingPageRequest() {
		return isset( $_GET['page'], $_GET['tab'] ) && AdminUrl::PAGE_WOO_SETTINGS === $_GET['page'] && 'shipping' === $_GET['tab']
		       || isset( $_GET['action'] ) && 'woocommerce_shipping_zone_methods_save_settings' === $_GET['action'];
	}

	private function isAjaxOnShippingPageRequest() {
		$shippingActions = [ 'woocommerce_shipping_zone_add_method', 'woocommerce_shipping_zone_methods_save_changes' ];

		return wp_doing_ajax()
			&& RequestValue::isOneOf( sanitize_text_field( wp_unslash( $_GET['action'] ?? '' ) ), $shippingActions );
	}
}
