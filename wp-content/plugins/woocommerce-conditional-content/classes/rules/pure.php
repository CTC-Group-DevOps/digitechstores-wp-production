<?php
/**
 * Base for a rule that has been split into declared facts and a pure decision.
 *
 * is_match() is the template that keeps the old public contract - and the
 * 568 tests that call it - working unchanged: build the subject the old way,
 * collect the declared facts, decide, then run the verdict through
 * return_is_match() with the same arguments it has always received. It is
 * final so a subclass cannot quietly reintroduce I/O by overriding it; put
 * the read in a collector and the logic in decide().
 */
abstract class WC_Conditional_Content_Rule_Pure extends WC_Conditional_Content_Rule_Base implements WCCC_Pure_Rule {

	/**
	 * The template: build the subject from the raw arguments, collect exactly
	 * the declared facts, decide from them, and return through
	 * return_is_match() with those same raw arguments - so the
	 * woocommerce_conditional_content_is_match filter sees what it always has.
	 *
	 * @param array      $rule_data The stored rule; a non-array is treated as empty.
	 * @param array|null $arguments Arguments passed to the action / filter which
	 *                              triggered this attempted match.
	 * @return bool
	 */
	final public function is_match( $rule_data, $arguments = null ): bool {
		$rule_data = is_array( $rule_data ) ? $rule_data : array();
		$subject   = WCCC_Subject::from_globals( $arguments );
		$facts     = WCCC_Facts::collect( $this->get_required_facts( $rule_data ), $subject );

		return $this->return_is_match( WCCC_Engine::decide_rule( $this, $rule_data, $facts ), $rule_data, $arguments );
	}
}
