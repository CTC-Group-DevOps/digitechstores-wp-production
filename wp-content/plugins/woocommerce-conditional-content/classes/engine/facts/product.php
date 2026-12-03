<?php
/**
 * Facts about the subject product. Every collector returns null (or an
 * empty array where the fact is a list) when the subject has no product;
 * product rules check product.id and decide false in that case.
 */
add_action( 'wccc_register_facts', 'wccc_register_product_facts', 0 );

/**
 * Register the product-scoped collectors.
 *
 * Runs on wccc_register_facts, which WCCC_Facts fires once, lazily.
 */
function wccc_register_product_facts() {
	WCCC_Facts::register( 'product.id', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		return $s->product ? $s->product->get_id() : null;
	} );

	WCCC_Facts::register( 'product.type_term_ids', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		if ( ! $s->product ) {
			return array();
		}
		$terms = wp_get_post_terms( $s->product->get_id(), 'product_type', array( 'fields' => 'ids' ) );

		return ( $terms && ! is_wp_error( $terms ) ) ? array_values( $terms ) : array();
	} );

	WCCC_Facts::register( 'product.category_ids', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		$terms = $s->product ? $s->product->get_category_ids() : array();

		return is_array( $terms ) ? array_values( $terms ) : array();
	} );

	WCCC_Facts::register( 'product.tag_ids', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		$terms = $s->product ? $s->product->get_tag_ids() : array();

		return is_array( $terms ) ? array_values( $terms ) : array();
	} );

	// WooCommerce registers product_brand from 9.6; without it the lookup is
	// a WP_Error and the product has no brands.
	WCCC_Facts::register( 'product.brand_ids', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		if ( ! $s->product ) {
			return array();
		}
		$terms = wp_get_post_terms( $s->product->get_id(), 'product_brand', array( 'fields' => 'ids' ) );

		return ( $terms && ! is_wp_error( $terms ) ) ? array_values( $terms ) : array();
	} );

	// Raw get_price() string, not cast: the old comparison was string-vs-float
	// and PHP 8 treats '' == 0.0 as false, so casting would change an edge.
	WCCC_Facts::register( 'product.price', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		return $s->product ? $s->product->get_price() : null;
	} );

	WCCC_Facts::register( 'product.attribute_terms', WCCC_Facts::PAGE, function ( WCCC_Subject $s, array $params ) {
		$out = array();
		foreach ( (array) ( $params['taxonomies'] ?? array() ) as $taxonomy ) {
			$taxonomy = (string) $taxonomy;
			$terms    = $s->product ? wp_get_post_terms( $s->product->get_id(), $taxonomy, array( 'fields' => 'ids' ) ) : array();
			$out[ $taxonomy ] = ( $terms && ! is_wp_error( $terms ) ) ? array_values( $terms ) : array();
		}

		return $out;
	} );

	// Both rule-specific extension filters run here, at collection, so
	// decide() never calls apply_filters(). The second filter receives the
	// condition value and the already-filtered product value, as before.
	WCCC_Facts::register( 'product.custom_field', WCCC_Facts::PAGE, function ( WCCC_Subject $s, array $params ) {
		if ( ! $s->product || ! array_key_exists( 'key', $params ) ) {
			return null;
		}

		$key   = $params['key'];
		$value = $params['value'] ?? null;

		$custom_field_value = $s->product->get_meta( $key, true );
		if ( '' === $custom_field_value ) {
			$custom_field_value = get_post_meta( $s->product->get_id(), $key, true );
		}

		$custom_field_value = apply_filters( 'wc_conditional_content_product_custom_field_value', $custom_field_value, $key, $s->product );
		$value              = apply_filters( 'wc_conditional_content_product_custom_field_value_to_match', $value, $key, $s->product, $custom_field_value );

		return array( 'value' => $custom_field_value, 'match' => $value );
	} );

	// is_in_stock()/is_on_sale(), not the raw status: WooCommerce applies
	// its own filters inside those, and the old rules went through them.
	WCCC_Facts::register( 'product.is_in_stock', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		return $s->product ? (bool) $s->product->is_in_stock() : null;
	} );

	WCCC_Facts::register( 'product.stock_quantity', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		return $s->product ? $s->product->get_stock_quantity() : null;
	} );

	WCCC_Facts::register( 'product.is_on_sale', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		return $s->product ? (bool) $s->product->is_on_sale() : null;
	} );

	WCCC_Facts::register( 'product.sale_from_ts', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		$d = $s->product ? $s->product->get_date_on_sale_from() : null;

		return $d ? $d->getTimestamp() : null;
	} );

	WCCC_Facts::register( 'product.sale_to_ts', WCCC_Facts::PAGE, function ( WCCC_Subject $s ) {
		$d = $s->product ? $s->product->get_date_on_sale_to() : null;

		return $d ? $d->getTimestamp() : null;
	} );
}
