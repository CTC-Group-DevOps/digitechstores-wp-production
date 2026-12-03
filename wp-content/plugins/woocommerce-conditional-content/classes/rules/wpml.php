<?php

class WC_Conditional_Content_Rule_Wpml_Language extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'wpml_language' );
	}


	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( "is", 'wc_conditional_content' ),
			'notin' => __( "is not", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * The active WPML language code, which the collector reports as null
	 * when WPML is not running.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'locale.language' => array() );
	}

	/**
	 * Whether the active language is (or is not) the configured one. Without
	 * WPML the fact is null and the rule decides false, as before.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries locale.language, a code or null.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $facts['locale.language'] ) ) {
			return false;
		}

		$value = $rule_data['condition'] ?? '';

		switch ( $rule_data['operator'] ?? '' ) {
			case 'in':
				return $facts['locale.language'] == $value;
			case 'notin':
				return $facts['locale.language'] != $value;
			default:
				return false;
		}
	}
}
