<?php

namespace WCML\OrderItems\LineItem;

use IWPML_Backend_Action;
use IWPML_DIC_Action;
use IWPML_Frontend_Action;
use WCML\OrderItems\Hooks;

class AttributeTermNameHooks implements IWPML_Backend_Action, IWPML_Frontend_Action, IWPML_DIC_Action {

	public function add_hooks() {
		add_filter( 'woocommerce_order_item_display_meta_value', [ $this, 'termNameInLineLanguage' ], Hooks::PRIORITY_BEFORE_SITE_FILTERS, 3 );
	}

	public function termNameInLineLanguage( $displayValue, $meta, $item ) {
		if (
			! $item instanceof \WC_Order_Item_Product
			|| ! isset( $meta->key, $meta->value )
			|| ! is_string( $meta->value )
			|| ! taxonomy_exists( $meta->key )
		) {
			return $displayValue;
		}

		$language = $this->getLineLanguage( $item );
		if ( ! $language || apply_filters( 'wpml_current_language', null ) === $language ) {
			return $displayValue;
		}

		do_action( 'wpml_switch_language', $language );
		try {
			$term = get_term_by( 'slug', $meta->value, $meta->key );
		} finally {
			do_action( 'wpml_switch_language', null );
		}

		return $term instanceof \WP_Term && '' !== $term->name ? $term->name : $displayValue;
	}

	private function getLineLanguage( \WC_Order_Item_Product $item ): ?string {
		$variationId = (int) $item->get_variation_id();
		$elementId   = $variationId ?: (int) $item->get_product_id();
		if ( ! $elementId ) {
			return null;
		}

		$language = apply_filters(
			'wpml_element_language_code',
			null,
			[
				'element_id'   => $elementId,
				'element_type' => $variationId ? 'product_variation' : 'product',
			]
		);

		return is_string( $language ) ? $language : null;
	}
}
