<?php

namespace WCML\OrderItems\LineItem;

use function WPML\Container\make;
use WCML\OrderItems\Translator;
use WCML\OrderItems\TranslatorFactory;

class Factory implements TranslatorFactory {

	const ORDER_ITEM_TYPE = 'line_item';

	private $translators = [];

	public function getTranslator( $item ) {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return null;
		}

		if ( self::ORDER_ITEM_TYPE !== $item->get_type() ) {
			return null;
		}

		return $this->get( $item->get_variation_id() ? Variation::class : Product::class );
	}

	private function get( $class ) {
		if ( ! isset( $this->translators[ $class ] ) ) {
			$this->translators[ $class ] = make( $class );
		}

		return $this->translators[ $class ];
	}
}
