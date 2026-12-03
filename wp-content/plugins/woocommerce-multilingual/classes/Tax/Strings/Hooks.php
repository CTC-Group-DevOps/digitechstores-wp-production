<?php

namespace WCML\Tax\Strings;

use IWPML_Backend_Action;
use IWPML_Frontend_Action;
use WCML\Orders\Helper as OrdersHelper;
use WCML_Orders;

class Hooks implements IWPML_Backend_Action, IWPML_Frontend_Action {

	const STRINGS_CONTEXT = 'admin_texts_woocommerce_tax';

	const ORDER_ITEMS_ACTIONS = [
		'woocommerce_calc_line_taxes',
		'woocommerce_add_order_tax',
		'woocommerce_add_order_item',
		'woocommerce_remove_order_item',
		'woocommerce_add_order_fee',
		'woocommerce_add_order_shipping',
		'woocommerce_add_coupon_discount',
		'woocommerce_remove_order_coupon',
		'woocommerce_save_order_items',
	];

	public function add_hooks() {
		add_action( 'woocommerce_tax_rate_added', [ $this, 'registerLabelString' ], 10, 2 );
		add_action( 'woocommerce_tax_rate_updated', [ $this, 'registerLabelString' ], 10, 2 );
		add_filter( 'woocommerce_rate_label', [ $this, 'translateLabelString' ], 10, 2 );
	}

	public function translateLabelString( $label, $taxId ) {

		$stringId = icl_get_string_id( $label, self::STRINGS_CONTEXT, $this->getStringName( $taxId ) );

		if ( ! $stringId ) {
			$this->migrateStringToTaxIdName( $taxId, $label );
		}

		return icl_translate(
			self::STRINGS_CONTEXT,
			$this->getStringName( $taxId ),
			$label,
			false,
			$label,
			$this->getTargetLanguage()
		);
	}

	public function registerLabelString( $taxId, $taxRate ) {
		if ( ! empty( $taxRate['tax_rate_name'] ) ) {
			$this->registerString( $taxId, $taxRate['tax_rate_name'] );
		}
	}

	private function registerString( $taxId, $label ) {
		return icl_register_string( self::STRINGS_CONTEXT, $this->getStringName( $taxId ), $label );
	}

	private function migrateStringToTaxIdName( $taxId, $label ) {
		$newStringId = $this->registerString( $taxId, $label );

		$oldStringId = icl_get_string_id( $label, 'woocommerce taxes', $label );

		$oldStringTranslations = icl_get_string_translations_by_id( $oldStringId );

		foreach ( $oldStringTranslations as $languageCode => $translation ) {
			icl_add_string_translation(
				$newStringId,
				$languageCode,
				$translation['value'],
				ICL_STRING_TRANSLATION_COMPLETE
			);
		}
	}

	private function getStringName( $taxId ) {
		return 'tax_label_' . $taxId;
	}

	private function getTargetLanguage() {
		$postData = wpml_collect( $_POST );

		if ( OrdersHelper::isSendingOrderDetails( $postData ) ) {
			return WCML_Orders::getLanguage( (int) $postData->get( 'post_ID' ) );
		}

		if ( OrdersHelper::isOrderScreenSubmit( $postData ) ) {
			$isNewOrder = in_array( $postData->get( 'post_status' ), [ 'auto-draft', 'draft' ], true );

			return $this->getOrderItemsLanguage( (int) $postData->get( 'post_ID' ), $isNewOrder );
		}

		if ( in_array( $postData->get( 'action' ), self::ORDER_ITEMS_ACTIONS, true ) ) {
			return $this->getOrderItemsLanguage( (int) $postData->get( 'order_id' ) );
		}

		return null;
	}

	private function getOrderItemsLanguage( int $orderId, ?bool $isNewOrder = null ): ?string {
		$language = $orderId ? WCML_Orders::getLanguage( $orderId ) : false;

		if ( ! $language && ( $isNewOrder ?? $this->isNewOrder( $orderId ) ) && isset( $_COOKIE[ WCML_Orders::DASHBOARD_COOKIE_NAME ] ) ) {
			$language = sanitize_key( wp_unslash( $_COOKIE[ WCML_Orders::DASHBOARD_COOKIE_NAME ] ) );
		}

		return $language ?: null;
	}

	private function isNewOrder( int $orderId ): bool {
		$order = $orderId ? wc_get_order( $orderId ) : false;

		return ! $order || 'auto-draft' === $order->get_status();
	}

}
