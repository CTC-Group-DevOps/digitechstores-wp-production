<?php

class WC_Conditional_Content_Rule_Sale_Status extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'sale_status' );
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
		    '0' => __( 'Not On Sale', 'wc_conditional_content' ),
		    '1' => __( 'On Sale', 'wc_conditional_content' )
		);

		return $options;
	}

	public function get_condition_input_type(): string {
		return 'Select';
	}

	/**
	 * Whether the product is on sale, plus its id to tell that from no product.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.is_on_sale' => array() );
	}

	/**
	 * Whether the product's sale status is (or is not) the selected one. The
	 * condition is '1' for on sale and '0' for not, compared loosely as before.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.is_on_sale.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'], $facts['product.is_on_sale'] ) ) {
			return false;
		}

		$in = $rule_data['condition'] == 1 ? $facts['product.is_on_sale'] : ! $facts['product.is_on_sale'];

		return WCCC_Compare::truth( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Sale_Schedule extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'sale_schedule' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
		    '>=' => __( "starts on or before", 'wc_conditional_content' ),
		    '=<' => __( "ends on or after", 'wc_conditional_content' )
		);
		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Date';
	}

	/**
	 * The sale window as Unix timestamps, plus the product's id.
	 *
	 * WooCommerce stores these as Unix timestamps, so the strtotime() this
	 * rule used to call on them returned false - and comparing against false
	 * meant "starts" always matched and "ends" never did. The collector reads
	 * them through the product object, which hands back a WC_DateTime.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.sale_from_ts' => array(), 'product.sale_to_ts' => array() );
	}

	/**
	 * Whether the configured date falls on or after the sale's start ('>=')
	 * or on or before its end ('=<'). A missing date on the product's side is
	 * false, as it always was.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id, product.sale_from_ts and product.sale_to_ts.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_scalar( $rule_data['condition'] ) ) {
			return false;
		}

		$date = strtotime( (string) $rule_data['condition'] );
		if ( false === $date ) {
			return false;
		}

		switch ( $rule_data['operator'] ) {
			case '>=':
				return isset( $facts['product.sale_from_ts'] ) && $date >= $facts['product.sale_from_ts'];
			case '=<':
				return isset( $facts['product.sale_to_ts'] ) && $date <= $facts['product.sale_to_ts'];
			default:
				return false;
		}
	}

}
