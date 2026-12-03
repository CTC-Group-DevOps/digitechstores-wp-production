<?php
/**
 * A rule that has been split into declared facts and a pure decision.
 *
 * get_required_facts() names the plain-data facts decide() will read, with
 * any parameters the collector needs to scope the read (a taxonomy list, a
 * meta key, an order status). decide() may touch nothing but its two
 * arguments - no WordPress, no WooCommerce, no globals, no clock, no
 * filters. tests/engine/test-rule-purity.php enforces that mechanically.
 */
interface WCCC_Pure_Rule {

	/**
	 * @param array $rule_data The stored rule: rule_type, operator, condition.
	 * @return array<string, array> Fact name => collector params (empty array when none).
	 */
	public function get_required_facts( array $rule_data ): array;

	/**
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Exactly the facts declared, keyed by name. A declared
	 *                         fact with no collector is absent, not null.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool;
}
