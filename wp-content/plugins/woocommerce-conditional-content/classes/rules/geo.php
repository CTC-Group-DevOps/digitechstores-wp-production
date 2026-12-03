<?php

class WC_Conditional_Content_Rule_Geo_Country_Code extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'geo_country_code' );
	}

	public function get_possible_rule_operators(): array {

		$operators = array(
			'==' => __( 'is', 'wc_conditional_content' ),
			'!=' => __( 'is not', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		return WC()->countries->get_allowed_countries();
	}

	public function get_condition_input_type(): string {
		return 'Select';
	}

	/**
	 * The visitor's country: geolocated from the request, with the store's
	 * base country as the fallback the collector already applies.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'geo.country' => array() );
	}

	/**
	 * Whether the visitor's country is (or is not) the selected one. A
	 * country that resolved to nothing decides false either way, as before.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries geo.country, a two-letter code or null.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || empty( $facts['geo.country'] ) ) {
			return false;
		}

		$is_match = $facts['geo.country'] === $rule_data['condition'];

		return WCCC_Compare::truth( (bool) $is_match, $rule_data['operator'] ?? '' );
	}
}
