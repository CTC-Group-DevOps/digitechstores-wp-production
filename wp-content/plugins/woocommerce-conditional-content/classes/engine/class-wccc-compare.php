<?php
/**
 * The comparators the rules share.
 *
 * Plain data in, bool out, no reads of anything: this class is linted pure
 * alongside the rules that call it. An operator the family does not know
 * returns false - the fail-closed rule the engine applies everywhere.
 *
 * The switches are loose (==, not ===) on purpose. They replace bodies that
 * compared collected values against stored conditions loosely for a decade,
 * and a stored '10' has to keep equalling a collected 10.0.
 */
final class WCCC_Compare {

	/**
	 * Compare two numbers under one of the six operator keys the rule UIs
	 * offer. '=<' is the legacy spelling of '<=' that rules saved by old
	 * versions still carry; both mean the same thing.
	 *
	 * @param mixed            $actual   The collected value. Custom-field values (any unserialised
	 *                                   meta) and unmanaged stock (null) arrive here as they did
	 *                                   in the inlined bodies; the loose switch handles them the same.
	 * @param mixed            $operator '==', '!=', '>', '<', '>=', '<=' or '=<'.
	 * @param int|float|string $expected The configured condition.
	 * @return bool False for any other operator.
	 */
	public static function numeric( $actual, $operator, $expected ): bool {
		switch ( $operator ) {
			case '==':
				return $actual == $expected;
			case '!=':
				return $actual != $expected;
			case '>':
				return $actual > $expected;
			case '<':
				return $actual < $expected;
			case '>=':
				return $actual >= $expected;
			case '=<':
			case '<=':
				return $actual <= $expected;
			default:
				return false;
		}
	}

	/**
	 * Apply an equality operator to a truth the caller has already worked out
	 * ("the product is on sale", "the day is Tuesday").
	 *
	 * @param bool  $holds    Whether the configured condition holds.
	 * @param mixed $operator '==' or '!='.
	 * @return bool False for any other operator.
	 */
	public static function truth( bool $holds, $operator ): bool {
		switch ( $operator ) {
			case '==':
				return $holds;
			case '!=':
				return ! $holds;
			default:
				return false;
		}
	}

	/**
	 * Apply a membership operator to a membership the caller has already
	 * worked out ("the product is one of the selected products").
	 *
	 * @param bool  $in       Whether the subject is in the configured set.
	 * @param mixed $operator 'in' or 'notin'.
	 * @return bool False for any other operator.
	 */
	public static function membership( bool $in, $operator ): bool {
		switch ( $operator ) {
			case 'in':
				return $in;
			case 'notin':
				return ! $in;
			default:
				return false;
		}
	}
}
