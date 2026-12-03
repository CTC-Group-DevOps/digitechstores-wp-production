<?php

class WC_Conditional_Content_Rule_Schedule_Date extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'schedule_date' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'>=' => __( "starts", 'wc_conditional_content' ),
			'<=' => __( "ends", 'wc_conditional_content' )
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Date';
	}

	/**
	 * The site's calendar date. The collector uses current_time() rather than
	 * date(), which reads the SERVER timezone. On a UTC host with an Auckland
	 * store these differ by a calendar day, so a schedule started or ended a
	 * day early or late for every store not on server time.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'now.site_date' => array() );
	}

	/**
	 * Compares the site's date against the configured one: '>=' is the date
	 * the window starts on, '<=' the date it ends on.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries now.site_date.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'], $facts['now.site_date'] ) || ! is_scalar( $rule_data['condition'] ) ) {
			return false;
		}

		$date = strtotime( (string) $rule_data['condition'] );
		$now  = strtotime( (string) $facts['now.site_date'] );
		if ( false === $date || false === $now ) {
			return false;
		}

		switch ( $rule_data['operator'] ) {
			case '>=':
				return $now >= $date;
			case '<=':
				return $now <= $date;
			default:
				return false;
		}
	}

}


class WC_Conditional_Content_Rule_Schedule_Day extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'schedule_day' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( "is", 'wc_conditional_content' ),
			'!=' => __( "is not", 'wc_conditional_content' )
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {

		$options = array(
			'0' => __( 'Sunday', 'wc_conditional_content' ),
			'1' => __( 'Monday', 'wc_conditional_content' ),
			'2' => __( 'Tuesday', 'wc_conditional_content' ),
			'3' => __( 'Wednesday', 'wc_conditional_content' ),
			'4' => __( 'Thursday', 'wc_conditional_content' ),
			'5' => __( 'Friday', 'wc_conditional_content' ),
			'6' => __( 'Saturday', 'wc_conditional_content' )
		);

		return $options;
	}


	public function get_condition_input_type(): string {
		return 'Select';
	}

	/**
	 * The site's day of the week, 0..6. Server timezone again: a UTC host
	 * serving an Auckland store reported Saturday while the store was on
	 * Sunday, which is why the collector uses current_time().
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'now.site_day' => array() );
	}

	/**
	 * Compares the site's day of the week against the configured one.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries now.site_day.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'], $facts['now.site_day'] ) ) {
			return false;
		}

		$day = intval( $rule_data['condition'] );

		return WCCC_Compare::truth( $facts['now.site_day'] == $day, $rule_data['operator'] ?? '' );
	}

}


class WC_Conditional_Content_Rule_Schedule_Time extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'schedule_time' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'==' => __( "is equal to", 'wc_conditional_content' ),
			'!=' => __( "is not equal to", 'wc_conditional_content' ),
			'>'  => __( "is greater than", 'wc_conditional_content' ),
			'<'  => __( "is less than", 'wc_conditional_content' ),
			'>=' => __( "is greater or equal to", 'wc_conditional_content' ),
			'<=' => __( "is less or equal to", 'wc_conditional_content' )
		);

		return $operators;
	}

	public function get_condition_input_type(): string {
		return 'Text';
	}

	/**
	 * The site's wall-clock time. Already site-local, so the collector is not
	 * a timezone fix: date_i18n() runs its output through translation filters,
	 * which is a strange thing to then hand to strtotime(). current_time() is
	 * the same value without that exposure.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'now.site_time' => array() );
	}

	/**
	 * Compares the site's time of day against the configured one. The operator
	 * directions are exactly the old switch's: '>' reads "now is past the
	 * configured time".
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries now.site_time.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'], $facts['now.site_time'] ) || ! is_scalar( $rule_data['condition'] ) ) {
			return false;
		}

		// Base 0 pins both parses to the same day, so the result depends on
		// the two strings and nothing else.
		$time = strtotime( (string) $rule_data['condition'], 0 );
		$now  = strtotime( (string) $facts['now.site_time'], 0 );
		if ( false === $time || false === $now ) {
			return false;
		}

		switch ( $rule_data['operator'] ) {
			case '==':
				return $time == $now;
			case '!=':
				return $time != $now;
			case '>':
				return $time < $now;
			case '<':
				return $now < $time;
			case '>=':
				return $time <= $now;
			case '<=':
				return $now <= $time;
			default:
				return false;
		}
	}

}
