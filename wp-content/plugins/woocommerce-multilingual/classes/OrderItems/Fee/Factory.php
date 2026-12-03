<?php

namespace WCML\OrderItems\Fee;

use WCML\OrderItems\Translator;
use WCML\OrderItems\TranslatorFactory;

use function WPML\Container\make;

class Factory implements TranslatorFactory {

	public const ORDER_ITEM_TYPE = 'fee';

	private $translators = [];

	public function getTranslator( $item ) {
		if ( ! $item instanceof \WC_Order_Item_Fee ) {
			return null;
		}

		if ( self::ORDER_ITEM_TYPE !== $item->get_type() ) {
			return null;
		}

		$orderItemFeeTranslators = [];
		$orderItemFeeTranslators = (array) apply_filters( 'wcml_order_item_fee_translators', $orderItemFeeTranslators );

		foreach ( $orderItemFeeTranslators as $metaKey => $class ) {
			if ( is_a( $class, Translator::class, true ) && $item->meta_exists( (string) $metaKey ) ) {
				return $this->get( $class );
			}
		}

		return null;
	}

	private function get( string $class ): Translator {
		if ( ! isset( $this->translators[ $class ] ) ) {
			$this->translators[ $class ] = make( $class );
		}

		return $this->translators[ $class ];
	}
}
