<?php


class WC_Conditional_Content_Rule_Taxonomy_Product_Category extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'taxonomy_product_category' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( "is", 'wc_conditional_content' ),
			'notin' => __( "is not", 'wc_conditional_content' ),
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
		return 'Chosen_Select';
	}

	/**
	 * The subset of the selected terms that is the archive being rendered,
	 * so is_product_category() runs in the collector and not here.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		$ids = isset( $rule_data['condition'] ) && is_array( $rule_data['condition'] ) ? array_values( $rule_data['condition'] ) : array();

		return array( 'archive.product_category_ids' => array( 'term_ids' => $ids ) );
	}

	/**
	 * Whether any of the selected categories is the current archive.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries archive.product_category_ids, the
	 *                         matching subset of the requested term ids, or
	 *                         false when the page is unknown, which matches nothing.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		if ( false === ( $facts['archive.product_category_ids'] ?? null ) ) {
			return false;
		}

		$in = ! empty( $facts['archive.product_category_ids'] );

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}
