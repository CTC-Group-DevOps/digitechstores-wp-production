<?php

class WC_Conditional_Content_Rule_General_Always extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'general_always' );
	}

	public function get_possible_rule_operators(): array {
		return [];
	}

	public function get_possible_rule_values(): array {
		return [];
	}

	public function get_condition_input_type(): string {
		return 'Html_Always';
	}

	/**
	 * Reads nothing: the answer does not depend on the world.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array> Empty.
	 */
	public function get_required_facts( array $rule_data ): array {
		return array();
	}

	/**
	 * Always matches - no operator, no condition, nothing compared.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     No facts are declared, so this is empty.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		return true;
	}

}



