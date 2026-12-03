<?php

class WC_Conditional_Content_Rule_Stock_Status extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'stock_status' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
		    '==' => __( "is", 'wc_conditional_content' ),
		    '!=' => __( "is not", 'wc_conditional_content' ),
		);
		return $operators;
	}

	public function get_possible_rule_values(): array {
		$options = array(
		    '0' => __( 'Out of Stock', 'wc_conditional_content' ),
		    '1' => __( 'In Stock', 'wc_conditional_content' )
		);

		return $options;
	}

	public function get_condition_input_type(): string {
		return 'Select';
	}

	/**
	 * Whether the product is in stock, plus its id to tell that from no product.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.is_in_stock' => array() );
	}

	/**
	 * Whether the product's stock status is (or is not) the selected one. The
	 * condition is '1' for in stock and '0' for out, compared loosely as before.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.is_in_stock.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'], $facts['product.is_in_stock'] ) ) {
			return false;
		}

		$in = $rule_data['condition'] == 1 ? $facts['product.is_in_stock'] : ! $facts['product.is_in_stock'];

		return WCCC_Compare::truth( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Stock_Level extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'stock_level' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
		    '==' => __( "is equal to", 'wc_conditional_content' ),
		    '!=' => __( "is not equal to", 'wc_conditional_content' ),
		    '>' => __( "is greater than", 'wc_conditional_content' ),
		    '<' => __( "is less than", 'wc_conditional_content' ),
		    '>=' => __( "is greater or equal to", 'wc_conditional_content' ),
		    '<=' => __( "is less or equal to", 'wc_conditional_content' )
		);
		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * The product's stock quantity, plus its id to tell "no product" from a
	 * product whose stock is not managed.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.stock_quantity' => array() );
	}

	/**
	 * Compares the product's stock quantity against the configured amount. A
	 * product whose stock is not managed has no quantity: false whatever the
	 * operator.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.stock_quantity, null when stock is not managed.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'], $facts['product.stock_quantity'] ) ) {
			return false;
		}

		return WCCC_Compare::numeric( $facts['product.stock_quantity'], $rule_data['operator'], (float) $rule_data['condition'] );
	}

}
