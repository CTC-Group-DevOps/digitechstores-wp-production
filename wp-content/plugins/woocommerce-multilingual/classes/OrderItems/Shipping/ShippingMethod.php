<?php

namespace WCML\OrderItems\Shipping;

use WCML\OrderItems\Translator;
use woocommerce_wpml;
use wpdb;
class ShippingMethod implements Translator {

	private $woocommerce_wpml;

	private $wpdb;

	private $shippingMethods = [];

	private $titleRows = [];

	public function __construct( woocommerce_wpml $woocommerce_wpml, wpdb $wpdb ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->wpdb             = $wpdb;
	}

	public function translateItem( $item, $targetLanguage ) {
		if ( ! $item instanceof \WC_Order_Item_Shipping ) {
			return;
		}

		$shippingId = $item->get_method_id();
		if ( ! $shippingId ) {
			return;
		}

		$shippingTitle      = $item->get_method_title();
		$shippingInstanceId = $item->get_instance_id();

		$canGetStoredShippingMethods = class_exists( '\WC_Shipping_Zones' );
		if ( ! $canGetStoredShippingMethods ) {
			return;
		}

		$shippingMethod = $this->getShippingMethod( $shippingInstanceId );
		if ( false === $shippingMethod ) {
			return;
		}
		if ( $shippingTitle === $shippingMethod->get_title() ) {
			$item->set_method_title(
				$this->woocommerce_wpml->shipping->translate_shipping_method_title(
					$shippingTitle,
					$shippingId . $shippingInstanceId,
					$targetLanguage
				)
			);
			return;
		}

		$itemShippingMethodData = $this->getTitleRow(
			$shippingTitle,
			str_replace( ':', '', $shippingId . $shippingInstanceId ) . \WCML_WC_Shipping::NAME_SUFFIX
		);

		if ( ! $itemShippingMethodData ) {
			return;
		}

		if ( $targetLanguage === $itemShippingMethodData->itemMethodTitleLanguage ) {
			return;
		}

		$item->set_method_title(
			$this->woocommerce_wpml->shipping->translate_shipping_method_title(
				$itemShippingMethodData->originalMethodTitle,
				$shippingId . $shippingInstanceId,
				$targetLanguage
			)
		);
	}

	private function getShippingMethod( $instanceId ) {
		if ( ! array_key_exists( $instanceId, $this->shippingMethods ) ) {
			$this->shippingMethods[ $instanceId ] = \WC_Shipping_Zones::get_shipping_method( $instanceId );
		}

		return $this->shippingMethods[ $instanceId ];
	}

	private function getTitleRow( $title, $name ) {
		$key = $name . "\0" . $title;
		if ( ! array_key_exists( $key, $this->titleRows ) ) {
			$this->titleRows[ $key ] = $this->wpdb->get_row( $this->wpdb->prepare(
				"SELECT s.value as originalMethodTitle, st.language as itemMethodTitleLanguage FROM {$this->wpdb->prefix}icl_strings AS s
					LEFT JOIN {$this->wpdb->prefix}icl_string_translations AS st
					ON st.string_id = s.id
					WHERE s.context = %s
					AND st.value = %s
					AND s.name = %s
					LIMIT 1
				",
				\WCML_WC_Shipping::STRINGS_CONTEXT,
				$title,
				$name
			) );
		}

		return $this->titleRows[ $key ];
	}

}
