<?php

class WC_Conditional_Content_Rule_Store_Order_Count extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'store_order_count' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( 'is equal to', 'wc_conditional_content' ),
			'!=' => __( 'is not equal to', 'wc_conditional_content' ),
			'>'  => __( 'is greater than', 'wc_conditional_content' ),
			'<'  => __( 'is less than', 'wc_conditional_content' ),
			'>=' => __( 'is greater or equal to', 'wc_conditional_content' ),
			'<=' => __( 'is less or equal to', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Order_Status';
	}

	/**
	 * The visitor's order count for the selected status, and nothing at all
	 * when the condition is malformed: decide() returns false for a non-array
	 * condition without reading the count, and the old is_match() returned
	 * false before it ever reached the query. An empty status list makes the
	 * collector loop zero times.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		if ( ! isset( $rule_data['condition'] ) || ! is_array( $rule_data['condition'] ) ) {
			return array( 'customer.order_counts' => array( 'statuses' => array() ) );
		}

		// A condition array with no status still asks, with the empty status the
		// old get_order_count() passed straight to wc_get_orders().
		$status = $rule_data['condition']['status'] ?? '';

		return array( 'customer.order_counts' => array( 'statuses' => array( (string) $status ) ) );
	}

	/**
	 * Compares the visitor's order count for the selected status against the
	 * configured quantity. A visitor with no user id counts zero - the
	 * collector's job, not this one's.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries customer.order_counts, status => int.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$value  = $rule_data['condition']['qty'] ?? 0;
		$status = (string) ( $rule_data['condition']['status'] ?? '' );
		$count  = $facts['customer.order_counts'][ $status ] ?? 0;

		return WCCC_Compare::numeric( $count, $rule_data['operator'] ?? '', $value );
	}
}


class WC_Conditional_Content_Rule_Store_Order_History extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'store_order_history' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( 'has purchased', 'wc_conditional_content' ),
			'notin' => __( 'has not purchased', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Product_Select';
	}

	/**
	 * Whether the visitor has bought each of the selected products.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		$ids = isset( $rule_data['condition'] ) && is_array( $rule_data['condition'] ) ? array_values( $rule_data['condition'] ) : array();

		return array( 'customer.has_purchased' => array( 'product_ids' => $ids ) );
	}

	/**
	 * Whether the visitor has purchased (or has not purchased) any one of the
	 * selected products.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries customer.has_purchased, product id => bool.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$bought = false;
		foreach ( $rule_data['condition'] as $product_id ) {
			if ( ! empty( $facts['customer.has_purchased'][ (int) $product_id ] ) ) {
				$bought = true;
				break;
			}
		}

		return WCCC_Compare::membership( (bool) $bought, $rule_data['operator'] ?? '' );
	}
}

class WC_Conditional_Content_Rule_Store_Total_Spent extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'store_total_spent' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( 'is equal to', 'wc_conditional_content' ),
			'!=' => __( 'is not equal to', 'wc_conditional_content' ),
			'>'  => __( 'is greater than', 'wc_conditional_content' ),
			'<'  => __( 'is less than', 'wc_conditional_content' ),
			'>=' => __( 'is greater or equal to', 'wc_conditional_content' ),
			'<=' => __( 'is less or equal to', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * What the visitor has spent in the store.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'customer.total_spent' => array() );
	}

	/**
	 * Compares what the visitor has spent against the configured amount. A
	 * guest has spent nothing - the collector's job. A condition that is no
	 * amount is false.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries customer.total_spent, a float.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_numeric( $rule_data['condition'] ) ) {
			return false;
		}

		return WCCC_Compare::numeric( floatval( $facts['customer.total_spent'] ?? 0 ), $rule_data['operator'], floatval( $rule_data['condition'] ) );
	}
}

class WC_Conditional_Content_Rule_Store_Last_Order_Days extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'store_last_order_days' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( 'is equal to', 'wc_conditional_content' ),
			'!=' => __( 'is not equal to', 'wc_conditional_content' ),
			'>'  => __( 'is greater than', 'wc_conditional_content' ),
			'<'  => __( 'is less than', 'wc_conditional_content' ),
			'>=' => __( 'is greater or equal to', 'wc_conditional_content' ),
			'<=' => __( 'is less or equal to', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * Whole days since the visitor's most recent paid order.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'customer.days_since_last_order' => array() );
	}

	/**
	 * Compares the days since the visitor's last order against the configured
	 * number. A guest, or a customer who has never ordered, has no last order:
	 * false whatever the operator. A condition that is no number is false.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries customer.days_since_last_order, an int or null.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		$days = $facts['customer.days_since_last_order'] ?? null;

		if ( ! is_int( $days ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_numeric( $rule_data['condition'] ) ) {
			return false;
		}

		return WCCC_Compare::numeric( $days, $rule_data['operator'], floatval( $rule_data['condition'] ) );
	}
}
