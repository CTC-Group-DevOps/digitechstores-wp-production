<?php
/**
 * The pure half of rule evaluation.
 *
 * Nothing in this class may read WordPress, WooCommerce, globals, the clock
 * or a filter. It receives already-collected facts and already-computed
 * verdicts and combines them. tests/engine/test-rule-purity.php lints the
 * rule classes; this file is kept honest by review.
 */
final class WCCC_Engine {

	/**
	 * Ask one pure rule for its verdict. Exists so the pure call site is a
	 * single, greppable line and so a rule's return is always a real bool.
	 */
	public static function decide_rule( WCCC_Pure_Rule $rule, array $rule_data, array $facts ): bool {
		return (bool) $rule->decide( $rule_data, $facts );
	}

	/**
	 * Combine per-rule verdicts the way stored rule groups are meant to read:
	 * groups OR together, rules within a group AND together.
	 *
	 * A rule with no verdict is false, so its group does not match. A group
	 * with no rules does not match. No groups at all means the content is
	 * unconditional.
	 *
	 * @param array $rule_groups Stored rule groups, keyed group id => rule id => rule data.
	 * @param array $verdicts    Booleans keyed the same way.
	 * @return bool
	 */
	public static function combine( array $rule_groups, array $verdicts ): bool {
		if ( empty( $rule_groups ) ) {
			return true; // Always display the content if no rules have been configured.
		}

		foreach ( $rule_groups as $group_id => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			$result = null;

			foreach ( $group as $rule_id => $rule ) {
				$match  = ! empty( $verdicts[ $group_id ][ $rule_id ] );
				$result = ( null === $result ) ? $match : ( $result && $match );
			}

			if ( $result ) {
				return true;
			}
		}

		return false;
	}
}
