<?php

class WC_Conditional_Content_Rule_Cart_Total extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'cart_total' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( "is equal to", 'wc_conditional_content' ),
			'!=' => __( "is not equal to", 'wc_conditional_content' ),
			'>'  => __( "is greater than", 'wc_conditional_content' ),
			'<'  => __( "is less than", 'wc_conditional_content' ),
			'>=' => __( "is greater or equal to", 'wc_conditional_content' ),
			'=<' => __( "is less or equal to", 'wc_conditional_content' )
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * The cart total, with the store's tax setting already applied: the
	 * collector decides whether tax is included, because decide() cannot ask.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'cart.total' => array() );
	}

	/**
	 * Compares the cart total against the configured amount.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries cart.total, a float.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		$price = $facts['cart.total'] ?? 0.0;
		$value = (float) ( $rule_data['condition'] ?? 0 );

		return WCCC_Compare::numeric( $price, $rule_data['operator'] ?? '', $value );
	}

}

class WC_Conditional_Content_Rule_Cart_Quantity extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'cart_quantity' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( "is equal to", 'wc_conditional_content' ),
			'!=' => __( "is not equal to", 'wc_conditional_content' ),
			'>'  => __( "is greater than", 'wc_conditional_content' ),
			'<'  => __( "is less than", 'wc_conditional_content' ),
			'>=' => __( "is greater or equal to", 'wc_conditional_content' ),
			'=<' => __( "is less or equal to", 'wc_conditional_content' )
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * The summed quantity of every cart line.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'cart.quantity' => array() );
	}

	/**
	 * Compares the number of items in the cart against the configured quantity.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries cart.quantity, the summed line quantities.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		$found_quantity = $facts['cart.quantity'] ?? 0;
		$value          = (float) ( $rule_data['condition'] ?? 0 );

		return WCCC_Compare::numeric( $found_quantity, $rule_data['operator'] ?? '', $value );
	}

}

class WC_Conditional_Content_Rule_Cart_Product extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'cart_product' );
	}

	public function get_possible_rule_operators(): array {

		$operators = array(
			'<'  => __( "contains less than", 'wc_conditional_content' ),
			'>'  => __( "contains at least", 'wc_conditional_content' ),
			'==' => __( "contains exactly", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Cart_Product_Select';
	}

	/**
	 * One plain row per cart line. The rows carry both ids, so the '0'
	 * sentinel and a selected variation are both answered from the same fact.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'cart.lines' => array() );
	}

	/**
	 * How many of the selected products the cart holds, compared against the
	 * configured quantity. '0' among the products means "any product".
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries cart.lines, a list of plain line rows.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$products = $rule_data['condition']['products'] ?? array();
		$quantity = $rule_data['condition']['qty'] ?? 0;
		if ( ! is_array( $products ) ) {
			return false;
		}

		$found_quantity = 0;
		foreach ( ( $facts['cart.lines'] ?? array() ) as $line ) {
			if ( in_array( '0', $products ) ) {
				$found_quantity += $line['quantity'];
			} elseif ( in_array( $line['product_id'], $products ) || ( ! empty( $line['variation_id'] ) && in_array( $line['variation_id'], $products ) ) ) {
				$found_quantity += $line['quantity'];
			}
		}

		switch ( $rule_data['operator'] ?? '' ) {
			case '<':
				// Was >=, so a cart holding exactly 3 satisfied "contains less
				// than 3". cart_category has always used > for the same label.
				return $quantity > $found_quantity;
			case '>':
				return $quantity <= $found_quantity;
			case '==':
				return $quantity == $found_quantity;
			default:
				return false;
		}
	}

}

class WC_Conditional_Content_Rule_Cart_Category extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'cart_category' );
	}

	public function get_possible_rule_operators(): array {

		$operators = array(
			'<'  => __( "contains less than", 'wc_conditional_content' ),
			'>'  => __( "contains at least", 'wc_conditional_content' ),
			'==' => __( "contains exactly", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array();

		$terms = wc_conditional_content_get_all_product_categories();
		if ( $terms && !is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$result[ $term->term_id ] = $term->name;
			}
		}

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Cart_Category_Select';
	}

	/**
	 * One plain row per cart line. Each row's category ids are already
	 * resolved through the parent for a variation.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'cart.lines' => array() );
	}

	/**
	 * How many items from the selected categories the cart holds, compared
	 * against the configured quantity.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries cart.lines, a list of plain line rows.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$categories = $rule_data['condition']['categories'] ?? array();
		$quantity   = $rule_data['condition']['qty'] ?? 0;
		if ( ! is_array( $categories ) ) {
			return false;
		}

		$found_quantity = 0;
		foreach ( ( $facts['cart.lines'] ?? array() ) as $line ) {
			if ( ! empty( $line['category_ids'] ) && count( array_intersect( $line['category_ids'], $categories ) ) > 0 ) {
				$found_quantity += $line['quantity'];
			}
		}

		switch ( $rule_data['operator'] ?? '' ) {
			case '<':
				return $quantity > $found_quantity;
			case '>':
				return $quantity <= $found_quantity;
			case '==':
				return $quantity == $found_quantity;
			default:
				return false;
		}
	}

}

class WC_Conditional_Content_Rule_Cart_Line_Item_Product extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'cart_line_item_product' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( "in", 'wc_conditional_content' ),
			'notin' => __( "not in", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Product_Select';
	}

	/**
	 * The product id of the line item the triggering hook passed, and nothing
	 * else: a hook that passes no line item leaves this rule with nothing to
	 * decide from, exactly as it always has.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'line_item.product_id' => array() );
	}

	/**
	 * Whether the line item's product is one of the selected products.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries line_item.product_id, an int or null.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['line_item.product_id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$in = in_array( $facts['line_item.product_id'], $rule_data['condition'] );

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Cart_Line_Item_Quantity extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'cart_line_item_quantity' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( "is equal to", 'wc_conditional_content' ),
			'!=' => __( "is not equal to", 'wc_conditional_content' ),
			'>'  => __( "is greater than", 'wc_conditional_content' ),
			'<'  => __( "is less than", 'wc_conditional_content' ),
			'>=' => __( "is greater or equal to", 'wc_conditional_content' ),
			'=<' => __( "is less or equal to", 'wc_conditional_content' )
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * The quantity of the line item the triggering hook passed. A hook that
	 * passes no line item leaves the fact null, which counts as zero below -
	 * as it did before.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'line_item.quantity' => array() );
	}

	/**
	 * Compares the line item's quantity against the configured quantity.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries line_item.quantity, a number or null.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		$quantity       = $rule_data['condition'] ?? 0; //The quantity input.
		$found_quantity = $facts['line_item.quantity'] ?? 0;

		return WCCC_Compare::numeric( $found_quantity, $rule_data['operator'] ?? '', $quantity );
	}

}
