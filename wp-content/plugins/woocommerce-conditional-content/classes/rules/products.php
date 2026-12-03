<?php

trait WC_Conditional_Content_Product_Rule_Helper {

	/**
	 * Resolve the current product from arguments, global context, or the loop ID.
	 *
	 * The chain itself now lives in WCCC_Subject so every product rule shares it.
	 */
	protected function resolve_product( $arguments ): ?WC_Product {
		return WCCC_Subject::resolve_product( $arguments );
	}
}

class WC_Conditional_Content_Rule_Product_Select extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_select' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( "is", 'wc_conditional_content' ),
			'notin' => __( "is not", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Product_Select';
	}

	/**
	 * The subject product's id. The stored condition is a list of ids, so
	 * nothing else about the product is needed.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array() );
	}

	/**
	 * Whether the subject product is one of the selected ones. The membership
	 * test is deliberately loose: the ids are stored as strings by the admin
	 * <select> and arrive from the collector as an int.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$in = in_array( $facts['product.id'], $rule_data['condition'] );

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Product_Type extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_type' );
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

		$terms = wc_conditional_content_get_product_types();
		if ( $terms && ! is_wp_error( $terms ) ) {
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
	 * The product's type terms, plus its id to tell "no product" from a
	 * product with no type terms at all.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.type_term_ids' => array() );
	}

	/**
	 * Whether any of the product's type terms is one of the selected ones.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.type_term_ids.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$terms = $facts['product.type_term_ids'] ?? array();
		if ( empty( $terms ) || ! is_array( $terms ) ) {
			return false; // The old body returned false when the product had no type terms, whatever the operator.
		}

		$in = count( array_intersect( $terms, $rule_data['condition'] ) ) > 0;

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Product_Category extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_category' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( "in", 'wc_conditional_content' ),
			'notin' => __( "not in", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array();

		$terms = wc_conditional_content_get_all_product_categories();
		if ( $terms && ! is_wp_error( $terms ) ) {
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
	 * The product's category terms, plus its id to tell "no product" from a
	 * product in no categories at all.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.category_ids' => array() );
	}

	/**
	 * Whether any of the product's categories is one of the selected ones.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.category_ids.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$terms = $facts['product.category_ids'] ?? array();
		if ( empty( $terms ) || ! is_array( $terms ) ) {
			return false; // The old body returned false when the product had no categories, whatever the operator.
		}

		$in = count( array_intersect( $terms, $rule_data['condition'] ) ) > 0;

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Product_Attribute extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_attribute' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( "has", 'wc_conditional_content' ),
			'notin' => __( "does not have", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		global $woocommerce;

		$result = array();

		$attribute_taxonomies = WC_Conditional_Content_Compatibility::wc_get_attribute_taxonomies();

		if ( $attribute_taxonomies ) {
			//usort($attribute_taxonomies, array(&$this, 'sort_attribute_taxonomies'));

			foreach ( $attribute_taxonomies as $tax ) {
				$attribute_taxonomy_name = WC_Conditional_Content_Compatibility::wc_attribute_taxonomy_name( $tax->attribute_name );
				if ( taxonomy_exists( $attribute_taxonomy_name ) ) {
					$terms = get_terms( $attribute_taxonomy_name, 'orderby=name&hide_empty=0' );
					if ( $terms && !is_wp_error($terms) ) {
						foreach ( $terms as $term ) {
							$result[ $attribute_taxonomy_name . '|' . $term->term_id ] = $tax->attribute_name . ': ' . $term->name;
						}
					}
				}
			}
		}

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Chosen_Select';
	}

	public function sort_attribute_taxonomies( $taxa, $taxb ) {
		return strcmp( $taxa->attribute_name, $taxb->attribute_name );
	}

	/**
	 * The product's terms in exactly the attribute taxonomies the condition
	 * names, plus its id to tell "no product" from a product with no terms.
	 *
	 * @param array $rule_data The stored rule; each condition is "taxonomy|term_id".
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		$taxonomies = array();
		if ( isset( $rule_data['condition'] ) && is_array( $rule_data['condition'] ) ) {
			foreach ( $rule_data['condition'] as $condition ) {
				if ( ! is_scalar( $condition ) ) {
					continue; // A nested array casts to "Array" with a warning, and names no taxonomy.
				}
				$term_data = explode( '|', (string) $condition );
				if ( count( $term_data ) >= 2 ) {
					$taxonomies[] = $term_data[0];
				}
			}
		}

		return array( 'product.id' => array(), 'product.attribute_terms' => array( 'taxonomies' => array_values( array_unique( $taxonomies ) ) ) );
	}

	/**
	 * Whether the product has any of the selected attribute terms.
	 *
	 * Every selected attribute has to be considered. This used to return
	 * from inside the loop as soon as it found ANY terms in a condition's
	 * taxonomy, so "has Red or Blue" was decided by whichever was listed
	 * first: a product tagged Blue did not match if Red came first and the
	 * product had any colour at all. Match the other multi-select rules -
	 * product_category and product_tag - where "in" means any of them.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.attribute_terms.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$terms = $facts['product.attribute_terms'] ?? array();
		$in    = false;

		foreach ( $rule_data['condition'] as $condition ) {
			if ( ! is_scalar( $condition ) ) {
				continue; // As in get_required_facts(): not a "taxonomy|term_id" entry.
			}
			$term_data = explode( '|', (string) $condition );
			if ( count( $term_data ) < 2 ) {
				continue;
			}
			if ( ! empty( $terms[ $term_data[0] ] ) && in_array( $term_data[1], $terms[ $term_data[0] ] ) ) {
				$in = true;
				break;
			}
		}

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}


class WC_Conditional_Content_Rule_Product_Tag extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_tag' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( "in", 'wc_conditional_content' ),
			'notin' => __( "not in", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array();

		$terms = wc_conditional_content_get_all_product_tags();
		if ( $terms && ! is_wp_error( $terms ) ) {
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
	 * The product's tag terms, plus its id to tell "no product" from a
	 * product with no tags at all.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.tag_ids' => array() );
	}

	/**
	 * Whether any of the product's tags is one of the selected ones.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.tag_ids.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$terms = $facts['product.tag_ids'] ?? array();
		if ( empty( $terms ) || ! is_array( $terms ) ) {
			return false; // The old body returned false when the product had no tags, whatever the operator.
		}

		$in = count( array_intersect( $terms, $rule_data['condition'] ) ) > 0;

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Product_Brand extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_brand' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( 'in', 'wc_conditional_content' ),
			'notin' => __( 'not in', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array();

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_brand',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'number'     => 0,
			)
		);
		if ( $terms && ! is_wp_error( $terms ) ) {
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
	 * The product's brand terms, plus its id to tell "no product" from a
	 * product with no brand at all.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.brand_ids' => array() );
	}

	/**
	 * Whether any of the product's brands is one of the selected ones. A
	 * product with no brand, or a store with no brand taxonomy, is false
	 * whatever the operator, as the tag rule is for a product with no tags.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.brand_ids.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$terms = $facts['product.brand_ids'] ?? array();
		if ( empty( $terms ) || ! is_array( $terms ) ) {
			return false;
		}

		$in = count( array_intersect( $terms, $rule_data['condition'] ) ) > 0;

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}

}

class WC_Conditional_Content_Rule_Product_Price extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_price' );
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
	 * The product's price, plus its id: a product with no price at all still
	 * has to be told apart from no product.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'product.id' => array(), 'product.price' => array() );
	}

	/**
	 * Compares the product's price against the configured amount. The price is
	 * the raw get_price() string and the comparisons are loose, exactly as
	 * they were when the string came straight off the product.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.price.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! array_key_exists( 'product.price', $facts ) ) {
			return false;
		}

		$price = $facts['product.price'];
		$value = (float) $rule_data['condition'];

		return WCCC_Compare::numeric( $price, $rule_data['operator'] ?? '', $value );
	}

}

class WC_Conditional_Content_Rule_Product_Custom_Field extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'product_custom_field' );
	}

	public function get_possible_rule_operators(): array {
		return array(
			'empty' => __( "is empty", 'wc_conditional_content' ),
			'notempty' => __( "is not empty", 'wc_conditional_content' ),
			'==' => __( "is equal to", 'wc_conditional_content' ),
			'!=' => __( "is not equal to", 'wc_conditional_content' ),
			'>'  => __( "is greater than", 'wc_conditional_content' ),
			'<'  => __( "is less than", 'wc_conditional_content' ),
			'>=' => __( "is greater or equal to", 'wc_conditional_content' ),
			'=<' => __( "is less or equal to", 'wc_conditional_content' )
		);
	}

	public function get_condition_input_type(): string {
		return 'Text_Text';
	}

	/**
	 * The named custom field's value and the value to match it against, both
	 * already run through this rule's extension filters by the collector.
	 * Without a field key there is nothing to read, so only the id is asked for.
	 *
	 * @param array $rule_data The stored rule; the condition carries field_key and field_value.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		$condition = isset( $rule_data['condition'] ) && is_array( $rule_data['condition'] ) ? $rule_data['condition'] : array();
		if ( ! isset( $condition['field_key'] ) ) {
			return array( 'product.id' => array() );
		}

		return array(
			'product.id'           => array(),
			'product.custom_field' => array( 'key' => $condition['field_key'], 'value' => $condition['field_value'] ?? null ),
		);
	}

	/**
	 * Compares the product's custom field against the configured value. The
	 * comparisons are loose, exactly as they were when both values came
	 * straight off the product and the filters.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries product.id and product.custom_field.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $facts['product.id'] ) || ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) || empty( $facts['product.custom_field'] ) || ! is_array( $facts['product.custom_field'] ) ) {
			return false;
		}

		$custom_field_value = $facts['product.custom_field']['value'] ?? null;
		$value              = $facts['product.custom_field']['match'] ?? null;
		$operator           = $rule_data['operator'] ?? '';

		switch ( $operator ) {
			case 'empty':
				return empty( $custom_field_value );
			case 'notempty':
				return ! empty( $custom_field_value );
			default:
				return WCCC_Compare::numeric( $custom_field_value, $operator, $value );
		}
	}

}
