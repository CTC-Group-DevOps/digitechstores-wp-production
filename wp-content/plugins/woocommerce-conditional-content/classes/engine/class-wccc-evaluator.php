<?php
/**
 * Runs stored rule groups against a subject.
 *
 * The impure middle of evaluation: resolves rule objects, collects each
 * pure rule's declared facts, applies the per-rule
 * woocommerce_conditional_content_is_match filter with the same arguments
 * it has always received, lets a third-party rule run its own is_match(),
 * and hands the verdicts to the pure WCCC_Engine::combine().
 *
 * A stored rule that resolves to no rule object - an unknown type, a type
 * whose add-on is deactivated, an entry that is not a rule - is false: its
 * group cannot match, and other groups still can.
 */
final class WCCC_Evaluator {

	/**
	 * @param mixed        $rule_groups Whatever post meta holds: array, serialized string, '' or false.
	 * @param WCCC_Subject $subject
	 * @param array        $known       Page verdicts decided earlier, shaped as
	 *                                  page_verdicts() returns them. A page-volatile
	 *                                  rule whose hash still matches takes its known
	 *                                  verdict without being collected or filtered
	 *                                  again; every other rule is decided live.
	 * @return bool True when the rules match, or when there are none at all.
	 *              Corrupt stored rules are false: hiding content that should
	 *              have shown beats showing content that should have been gated.
	 */
	public static function evaluate( $rule_groups, WCCC_Subject $subject, array $known = array() ): bool {
		$rule_groups = self::normalise( $rule_groups );

		if ( null === $rule_groups ) {
			return false;
		}

		$verdicts = array();

		foreach ( $rule_groups as $group_id => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			foreach ( $group as $rule_id => $rule ) {
				$rule_object = self::rule_object( $rule );
				if ( ! $rule_object ) {
					$verdicts[ $group_id ][ $rule_id ] = false;
					continue;
				}

				$verdict = self::known_verdict( $known, $group_id, $rule_id, $rule, $rule_object );
				if ( null === $verdict ) {
					$verdict = self::decide( $rule_object, $rule, $subject );
				}

				$verdicts[ $group_id ][ $rule_id ] = $verdict;
			}
		}

		return WCCC_Engine::combine( $rule_groups, $verdicts );
	}

	/**
	 * Decide every page-volatile rule now, exactly as evaluate() would, so
	 * the verdicts can be carried to a later evaluate() or settle().
	 *
	 * @param mixed        $rule_groups The stored value.
	 * @param WCCC_Subject $subject
	 * @return array group id => rule id => array( 'h' => rule_hash(), 'v' => bool ).
	 *               Corrupt rule groups give array(). A rule with no rule
	 *               object has no entry: evaluate() and settle() decide it
	 *               false themselves.
	 */
	public static function page_verdicts( $rule_groups, WCCC_Subject $subject ): array {
		$verdicts = array();

		foreach ( self::normalise( $rule_groups ) ?? array() as $group_id => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			foreach ( $group as $rule_id => $rule ) {
				$rule_object = self::rule_object( $rule );
				if ( ! $rule_object || WCCC_Facts::PAGE !== self::object_volatility( $rule_object, $rule ) ) {
					continue;
				}

				$verdicts[ $group_id ][ $rule_id ] = array(
					'h' => self::rule_hash( $rule ),
					'v' => self::decide( $rule_object, $rule, $subject ),
				);
			}
		}

		return $verdicts;
	}

	/**
	 * Whether the known verdicts already decide the rule groups.
	 *
	 * combine() is monotone in each verdict, so trying the open rules all
	 * true and all false bounds every answer they could still give.
	 *
	 * @param mixed $rule_groups The stored value.
	 * @param array $known       Page verdicts, shaped as page_verdicts() returns them.
	 * @return bool|null True or false when settled; null while the rules
	 *                   without a usable known verdict can still change it.
	 *                   Corrupt rules are false.
	 */
	public static function settle( $rule_groups, array $known ): ?bool {
		$rule_groups = self::normalise( $rule_groups );

		if ( null === $rule_groups ) {
			return false;
		}

		$open_true  = array();
		$open_false = array();

		foreach ( $rule_groups as $group_id => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			foreach ( $group as $rule_id => $rule ) {
				$rule_object = self::rule_object( $rule );
				$verdict     = $rule_object ? self::known_verdict( $known, $group_id, $rule_id, $rule, $rule_object ) : false;

				$open_true[ $group_id ][ $rule_id ]  = $verdict ?? true;
				$open_false[ $group_id ][ $rule_id ] = $verdict ?? false;
			}
		}

		if ( ! WCCC_Engine::combine( $rule_groups, $open_true ) ) {
			return false;
		}

		if ( WCCC_Engine::combine( $rule_groups, $open_false ) ) {
			return true;
		}

		return null;
	}

	/**
	 * How volatile the answer is: the highest rule_volatility() among every
	 * rule.
	 *
	 * Corrupt rules are page-static: they decide a constant false, so there
	 * is nothing about the world left to watch.
	 *
	 * @param mixed $rule_groups
	 * @return string One of WCCC_Facts::PAGE, VISITOR, CART.
	 */
	public static function volatility( $rule_groups ): string {
		$volatilities = array();

		foreach ( self::normalise( $rule_groups ) ?? array() as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			foreach ( $group as $rule ) {
				$volatilities[] = self::rule_volatility( $rule );
			}
		}

		return WCCC_Facts::highest( $volatilities );
	}

	/**
	 * How volatile one rule's answer is: the highest volatility among the
	 * facts it declares. A rule we cannot see inside counts as cart. A rule
	 * with no rule object is a constant false, so it watches nothing.
	 *
	 * @param mixed $rule One stored rule.
	 * @return string One of WCCC_Facts::PAGE, VISITOR, CART.
	 */
	public static function rule_volatility( $rule ): string {
		$rule_object = self::rule_object( $rule );

		return $rule_object ? self::object_volatility( $rule_object, $rule ) : WCCC_Facts::PAGE;
	}

	/**
	 * A short fingerprint of one stored rule, so a verdict decided for it
	 * can tell when the rule has been edited since.
	 *
	 * @param array $rule One stored rule.
	 * @return string 12 hex characters.
	 */
	public static function rule_hash( array $rule ): string {
		return substr( md5( (string) wp_json_encode( $rule ) ), 0, 12 );
	}

	/**
	 * One rule's live verdict: collect, decide, filter for a pure rule; the
	 * rule's own is_match() for a third-party one.
	 */
	private static function decide( WC_Conditional_Content_Rule_Base $rule_object, array $rule, WCCC_Subject $subject ): bool {
		if ( $rule_object instanceof WCCC_Pure_Rule ) {
			$facts   = WCCC_Facts::collect( $rule_object->get_required_facts( $rule ), $subject );
			$verdict = WCCC_Engine::decide_rule( $rule_object, $rule, $facts );
			$verdict = $rule_object->return_is_match( $verdict, $rule, $subject->arguments );
		} else {
			$verdict = $rule_object->is_match( $rule, $subject->arguments );
		}

		return (bool) $verdict;
	}

	/**
	 * The known verdict for one rule, when it is usable: well formed, its
	 * hash matches the rule as stored now, and the rule is page-volatile.
	 *
	 * @return bool|null Null when the rule must be decided live.
	 */
	private static function known_verdict( array $known, $group_id, $rule_id, array $rule, WC_Conditional_Content_Rule_Base $rule_object ): ?bool {
		$entry = isset( $known[ $group_id ] ) && is_array( $known[ $group_id ] ) ? ( $known[ $group_id ][ $rule_id ] ?? null ) : null;

		if ( ! is_array( $entry ) || ! isset( $entry['h'], $entry['v'] ) ) {
			return null;
		}

		if ( self::rule_hash( $rule ) !== $entry['h'] || WCCC_Facts::PAGE !== self::object_volatility( $rule_object, $rule ) ) {
			return null;
		}

		return (bool) $entry['v'];
	}

	private static function object_volatility( WC_Conditional_Content_Rule_Base $rule_object, array $rule ): string {
		if ( ! $rule_object instanceof WCCC_Pure_Rule ) {
			return WCCC_Facts::CART;
		}

		$volatilities = array();
		foreach ( array_keys( $rule_object->get_required_facts( $rule ) ) as $name ) {
			$volatilities[] = WCCC_Facts::volatility_of( $name );
		}

		return WCCC_Facts::highest( $volatilities );
	}

	/**
	 * Absent rules and corrupt rules are not the same value.
	 *
	 * @param mixed $rule_groups The stored value.
	 * @return array|null The groups; array() when nothing was ever saved ('',
	 *                    false, null); null when the value is truthy but is
	 *                    not rule groups, which callers must fail closed on.
	 */
	private static function normalise( $rule_groups ): ?array {
		$rule_groups = maybe_unserialize( $rule_groups );

		if ( is_array( $rule_groups ) ) {
			return $rule_groups;
		}

		return $rule_groups ? null : array();
	}

	private static function rule_object( $rule ): ?WC_Conditional_Content_Rule_Base {
		if ( ! is_array( $rule ) || ! isset( $rule['rule_type'] ) || ! is_string( $rule['rule_type'] ) ) {
			return null;
		}

		return woocommerce_conditional_content_get_rule_object( $rule['rule_type'] );
	}
}
