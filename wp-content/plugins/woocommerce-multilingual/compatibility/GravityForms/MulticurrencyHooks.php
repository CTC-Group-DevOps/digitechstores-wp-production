<?php

namespace WCML\Compatibility\GravityForms;

use WCML\MultiCurrency\ConfiguredAmount;
use WCML\Request\Ajax;

class MulticurrencyHooks implements \IWPML_Action {

	const AJAX_ACTION_UPDATED_PRICE = 'gforms_get_updated_price';

	const PRIORITY_BEFORE_ADDON_AJAX = 9;

	const CONTEXT_CART_ITEM_TOTAL   = 'woocommerce-gravityforms-product-addons/cart-item-total';
	const CONTEXT_POSTED_FORM_TOTAL = 'woocommerce-gravityforms-product-addons/posted-form-total';

	const FILTER_GRAVITY_FORMS_CURRENCY = 'gform_currency';

	const CART_ITEM_FORM_PRICES_CURRENCY = 'wcml_gform_prices_currency';

	const PRIORITY_AFTER_ADDON_CART_ITEM_DATA = 11;

	public function add_hooks() {
		add_filter( 'wcml_multi_currency_ajax_actions', [ $this, 'add_ajax_action' ] );
		add_filter( 'woocommerce_gforms_get_cart_item_total', [ $this, 'convertCartItemTotal' ], 10, 2 );
		add_filter( 'woocommerce_add_cart_item_data', [ $this, 'rememberFormPricesCurrency' ], self::PRIORITY_AFTER_ADDON_CART_ITEM_DATA );
		add_filter( 'woocommerce_order_again_cart_item_data', [ $this, 'rememberOrderFormPricesCurrency' ], self::PRIORITY_AFTER_ADDON_CART_ITEM_DATA, 3 );
		add_filter( 'woocommerce_gforms_use_ajax', [ $this, 'useAjaxPriceUpdateInOtherCurrency' ] );

		Ajax::listen(
			self::AJAX_ACTION_UPDATED_PRICE,
			[ $this, 'convertPostedFormTotal' ],
			'Gravity Forms Product Add-Ons price update: a public endpoint of the add-on that changes nothing; WCML only converts the posted form total to the shopper currency',
			self::PRIORITY_BEFORE_ADDON_AJAX,
			1,
			true
		);
	}

	public function add_ajax_action( $actions ) {
		$actions[] = 'get_updated_price';
		$actions[] = self::AJAX_ACTION_UPDATED_PRICE;
		return $actions;
	}

	public function useAjaxPriceUpdateInOtherCurrency( $useAjax ) {
		$baseCurrency = wcml_get_woocommerce_currency_option();

		if ( apply_filters( 'wcml_price_currency', $baseCurrency ) !== $baseCurrency ) {
			return true;
		}

		return $useAjax;
	}

	public function rememberFormPricesCurrency( $cartItemData ) {
		if (
			! is_array( $cartItemData )
			|| ! isset( $cartItemData['_gravity_form_lead'] )
			|| isset( $cartItemData[ self::CART_ITEM_FORM_PRICES_CURRENCY ] )
		) {
			return $cartItemData;
		}

		$cartItemData[ self::CART_ITEM_FORM_PRICES_CURRENCY ] = $this->getFormPricesCurrency() ?: wcml_get_woocommerce_currency_option();

		return $cartItemData;
	}

	public function rememberOrderFormPricesCurrency( $cartItemData, $item, $order ) {
		if ( ! is_array( $cartItemData ) || ! isset( $cartItemData['_gravity_form_lead'] ) || ! $order instanceof \WC_Order ) {
			return $cartItemData;
		}

		$orderCurrency = $order->get_currency();

		$cartItemData[ self::CART_ITEM_FORM_PRICES_CURRENCY ] = has_filter( self::FILTER_GRAVITY_FORMS_CURRENCY ) && $orderCurrency
			? $orderCurrency
			: wcml_get_woocommerce_currency_option();

		return $cartItemData;
	}

	public function convertCartItemTotal( $total, $cartItem = [] ) {
		if ( ! is_numeric( $total ) || ! (float) $total ) {
			return $total;
		}

		return ConfiguredAmount::convert( (float) $total, self::CONTEXT_CART_ITEM_TOTAL, $this->getCartItemFormPricesCurrency( $cartItem ) );
	}

	private function getCartItemFormPricesCurrency( $cartItem ) {
		$currency = is_array( $cartItem ) ? ( $cartItem[ self::CART_ITEM_FORM_PRICES_CURRENCY ] ?? null ) : null;

		return is_string( $currency ) && $currency ? $currency : $this->getFormPricesCurrency();
	}

	public function convertPostedFormTotal() {
		if ( ! isset( $_POST['gform_total'] ) || ! is_numeric( $_POST['gform_total'] ) ) {
			return;
		}

		$_POST['gform_total'] = (string) ConfiguredAmount::convert( (float) $_POST['gform_total'], self::CONTEXT_POSTED_FORM_TOTAL, $this->getFormPricesCurrency() );
	}

	private function getFormPricesCurrency() {
		if ( ! has_filter( self::FILTER_GRAVITY_FORMS_CURRENCY ) ) {
			return null;
		}

		$currency = \GFCommon::get_currency();

		return is_string( $currency ) && $currency ? $currency : null;
	}

}
