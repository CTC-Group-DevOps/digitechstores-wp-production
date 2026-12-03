<?php

namespace WCML\OrderItems\LineItem;

use IWPML_Backend_Action;
use IWPML_DIC_Action;
use IWPML_Frontend_Action;

class ConsistentValuesHooks implements IWPML_Backend_Action, IWPML_Frontend_Action, IWPML_DIC_Action {

	public function add_hooks() {
		add_action( 'woocommerce_before_order_item_object_save', [ $this, 'beforeSave' ] );
		add_filter( 'woocommerce_order_get_items', [ $this, 'forCartSetup' ], 20 );
	}

	public function beforeSave( $item ) {
		self::matchVariation( $item );
	}

	public function forCartSetup( $items ) {
		if ( $items && $this->isCartSetupFromAnOrder() ) {
			foreach ( $items as $item ) {
				self::matchVariation( $item );
			}
		}

		return $items;
	}

	public static function matchVariation( $item ) {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return false;
		}

		$variationId = (int) $item->get_variation_id();
		if ( ! $variationId ) {
			return false;
		}

		$changed = false;
		foreach ( $item->get_meta_data() as $meta ) {
			$data = $meta->get_data();
			$key  = isset( $data['key'] ) ? $data['key'] : '';
			if ( ! is_string( $key ) || '' === $key || '_' === $key[0] ) {
				continue;
			}

			$value = get_post_meta( $variationId, 'attribute_' . $key, true );
			if ( ! is_string( $value ) || '' === $value || $value === $data['value'] ) {
				continue;
			}

			$item->update_meta_data( $key, $value, isset( $data['id'] ) ? $data['id'] : 0 );
			$changed = true;
		}

		return $changed;
	}

	private function isCartSetupFromAnOrder() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'GET' !== $method ) {
			return false;
		}

		return isset( $_GET['pay_for_order'], $_GET['key'] )
			|| isset( $_GET['resubscribe'] )
			|| isset( $_GET['subscription_renewal_early'] )
			|| isset( $_GET['order_again'] );
	}
}
