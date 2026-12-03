<?php

namespace WCML\OrderItems\LineItem;

use WCML\OrderItems\OrderAware;
use WCML\OrderItems\Translator;

class Variation implements Translator, OrderAware {

	private $order;

	public function setOrder( $order ) {
		$this->order = $order;
	}

	public function translateItem( $item, $targetLanguage ) {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}

		$productId           = $item->get_product_id();
		$translatedProductId = apply_filters( 'wpml_object_id', $productId, 'product', true, $targetLanguage );
		if ( $productId && $productId !== $translatedProductId ) {
			$item->set_product_id( $translatedProductId );
		}

		$variationId           = $item->get_variation_id();
		$translatedVariationId = apply_filters( 'wpml_object_id', $variationId, 'product_variation', true, $targetLanguage );
		if ( $variationId && $variationId !== $translatedVariationId ) {
			$item->set_variation_id( $translatedVariationId );
			$item->set_name( wc_get_product( $translatedVariationId )->get_name() );
		}

		if ( $variationId ) {
			$this->update_attribute_item_meta_value( $item, $translatedVariationId );
		}
	}

	private function update_attribute_item_meta_value( $item, $variationId ) {
		foreach ( $item->get_meta_data() as $meta_data ) {
			$data            = $meta_data->get_data();
			$attributeExists = metadata_exists( 'post', $variationId, 'attribute_' . $data['key'] );
			if ( $attributeExists ) {
				$attributeValue = get_post_meta( $variationId, 'attribute_' . $data['key'], true );

				$order = '' === $attributeValue ? $this->getOrder( $item ) : null;
				if ( $order ) {
					$productId = $item->get_product_id();
					$options   = $this->get_attribute_options( $productId, $data['key'] );

					$orderLanguage  = $order->get_meta( \WCML_Orders::KEY_LANGUAGE );
					$orderProductId = apply_filters( 'wpml_object_id', $productId, 'product', false, $orderLanguage );
					$orderOptions   = $this->get_attribute_options( $orderProductId, $data['key'] );

					$position = array_search( $data['value'], $orderOptions, true );
					if ( false !== $position && isset( $options[ $position ] ) ) {
						$attributeValue = $options[ $position ];
					}
				}

				if ( $attributeValue && $attributeValue !== $data['value'] ) {
					$item->update_meta_data( $data['key'], $attributeValue, $data['id'] ?? 0 );
				}
			}
		}
	}

	private function getOrder( $item ) {
		if ( $this->order instanceof \WC_Order && (int) $this->order->get_id() === (int) $item->get_order_id() ) {
			return $this->order;
		}

		return $item->get_order();
	}

	private function get_attribute_options( $productId, $attribute ) {
		$product    = $productId ? wc_get_product( $productId ) : false;
		$attributes = $product ? $product->get_attributes() : [];

		return isset( $attributes[ $attribute ] ) ? $attributes[ $attribute ]->get_options() : [];
	}

}
