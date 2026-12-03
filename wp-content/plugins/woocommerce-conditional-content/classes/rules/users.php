<?php


class WC_Conditional_Content_Rule_Users_Authentication extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'users_authentication' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( "is", 'wc_conditional_content' ),
			'!=' => __( "is not", 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array(
			'logged-out' => 'Logged Out',
			'logged-in'  => 'Logged In'
		);

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Select';
	}

	/**
	 * Whether the visitor is logged in.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'customer.is_logged_in' => array() );
	}

	/**
	 * Whether the visitor's authentication state is (or is not) the selected
	 * one. The condition is 'logged-in' or 'logged-out'; anything else is false.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries customer.is_logged_in.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( empty( $rule_data['condition'] ) || ! isset( $facts['customer.is_logged_in'] ) ) {
			return false;
		}

		$logged_in = (bool) $facts['customer.is_logged_in'];
		$operator  = $rule_data['operator'] ?? '';

		if ( 'logged-in' == $rule_data['condition'] ) {
			if ( '==' == $operator ) {
				return $logged_in;
			}
			if ( '!=' == $operator ) {
				return ! $logged_in;
			}
		} elseif ( 'logged-out' == $rule_data['condition'] ) {
			if ( '==' == $operator ) {
				return ! $logged_in;
			}
			if ( '!=' == $operator ) {
				return $logged_in;
			}
		}

		return false;
	}
}

class WC_Conditional_Content_Rule_Users_Role extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'users_role' );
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

		$editable_roles = get_editable_roles();

		if ( $editable_roles ) {
			foreach ( $editable_roles as $role => $details ) {
				$name            = translate_user_role( $details['name'] );
				$result[ $role ] = $name;
			}
		}

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Chosen_Select';
	}

	/**
	 * A current_user_can() result per selected role, which is what this rule
	 * has always asked - a super admin passes every capability check without
	 * holding any of the roles.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		$names = array();
		if ( ! empty( $rule_data['condition'] ) && is_array( $rule_data['condition'] ) ) {
			foreach ( $rule_data['condition'] as $role ) {
				// current_user_can() reads a numeric capability as a legacy user
				// level and emits a deprecation notice for it. Roles are always
				// slugs; a number here means the condition was left behind by a
				// different rule type that stored term ids.
				if ( is_string( $role ) && ! is_numeric( $role ) ) {
					$names[] = $role;
				}
			}
		}

		return array( 'customer.can' => array( 'capabilities' => $names ) );
	}

	/**
	 * Whether the visitor holds (or does not hold) any of the selected roles.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries customer.can, role name => bool.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		$result = false;
		foreach ( ( $facts['customer.can'] ?? array() ) as $can ) {
			if ( $can ) {
				$result = true;
				break;
			}
		}

		return WCCC_Compare::membership( (bool) $result, $rule_data['operator'] ?? '' );
	}

	public function sort_attribute_taxonomies( $taxa, $taxb ) {
		return strcmp( $taxa->attribute_name, $taxb->attribute_name );
	}

}

class WC_Conditional_Content_Rule_Users_User extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'users_user' );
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

		$users = get_users();

		if ( $users ) {
			foreach ( $users as $user ) {
				$result[ $user->ID ] = $user->display_name;
			}
		}

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Chosen_Select';
	}

	/**
	 * The current user's id.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'customer.id' => array() );
	}

	/**
	 * Whether the visitor is (or is not) one of the selected users. Compared
	 * loosely, as before: the stored ids are strings.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries customer.id.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		// A stored condition is whatever was last written to post meta, and
		// in_array() fatals on a non-array haystack.
		if ( ! isset( $rule_data['condition'] ) || ! is_array( $rule_data['condition'] ) || ! isset( $facts['customer.id'] ) ) {
			return false;
		}

		$in = in_array( $facts['customer.id'], $rule_data['condition'] );

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] ?? '' );
	}
}
