<?php
/**
 * Page, post type and singular/archive rules.
 *
 * These describe the page being viewed - the main queried object - and not
 * the post a loop happens to be on. Their facts are collected in
 * classes/engine/facts/request.php.
 */

class WC_Conditional_Content_Rule_Page_Select extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'page_select' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( 'is', 'wc_conditional_content' ),
			'notin' => __( 'is not', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array();

		$pages = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'nopaging'    => true,
				'order'       => 'ASC',
				'orderby'     => 'menu_order title',
			)
		);

		if ( $pages ) {
			foreach ( $pages as $page ) {
				$result[ $page->ID ] = $page->post_title;
			}
		}

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Chosen_Select';
	}

	/**
	 * The page being viewed.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'page.id' => array() );
	}

	/**
	 * Whether the page being viewed is one of the selected pages. A view that
	 * is no page at all is not one of them. The membership test is loose: the
	 * ids are stored as strings by the admin <select>.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries page.id: null when no page is viewed, false
	 *                         when the page is unknown, which matches nothing.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		if ( false === ( $facts['page.id'] ?? null ) ) {
			return false;
		}

		$in = ! empty( $facts['page.id'] ) && in_array( $facts['page.id'], $rule_data['condition'] );

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] );
	}
}

class WC_Conditional_Content_Rule_Post_Type_Select extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'post_type_select' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in'    => __( 'is one of', 'wc_conditional_content' ),
			'notin' => __( 'is not one of', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array();

		$types = get_post_types( array( 'public' => true ), 'objects' );

		foreach ( $types as $type ) {
			$result[ $type->name ] = $type->labels->name;
		}

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Chosen_Select';
	}

	/**
	 * The post type of the page being viewed.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'page.post_type' => array() );
	}

	/**
	 * Whether the post type being viewed, singular or as its archive, is one
	 * of the selected types. A view with no post type is not one of them.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries page.post_type: null when the view has none,
	 *                         false when the page is unknown, which matches nothing.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_array( $rule_data['condition'] ) ) {
			return false;
		}

		$type = $facts['page.post_type'] ?? null;

		if ( false === $type ) {
			return false;
		}

		$in = is_string( $type ) && '' !== $type && in_array( $type, $rule_data['condition'], true );

		return WCCC_Compare::membership( (bool) $in, $rule_data['operator'] );
	}
}

class WC_Conditional_Content_Rule_Post_Location_Select extends WC_Conditional_Content_Rule_Pure {

	public function __construct() {
		parent::__construct( 'post_location_select' );
	}

	public function get_possible_rule_operators(): array {
		$operators = array(
			'in' => __( 'is', 'wc_conditional_content' ),
		);

		return $operators;
	}

	public function get_possible_rule_values(): array {
		$result = array(
			'singular' => __( 'Singular', 'wc_conditional_content' ),
			'archive'  => __( 'Archive / Category Page', 'wc_conditional_content' ),
			'both'     => __( 'Both', 'wc_conditional_content' ),
		);

		return $result;
	}

	public function get_condition_input_type(): string {
		return 'Select';
	}

	/**
	 * Whether the page being viewed is singular or an archive.
	 *
	 * @param array $rule_data The stored rule.
	 * @return array<string, array>
	 */
	public function get_required_facts( array $rule_data ): array {
		return array( 'page.view' => array() );
	}

	/**
	 * Whether the view is the selected kind: singular, archive, or either.
	 *
	 * @param array $rule_data The stored rule.
	 * @param array $facts     Carries page.view: 'singular', 'archive', null, or
	 *                         false when the page is unknown.
	 * @return bool
	 */
	public function decide( array $rule_data, array $facts ): bool {
		if ( ! isset( $rule_data['condition'], $rule_data['operator'] ) || ! is_string( $rule_data['condition'] ) || 'in' !== $rule_data['operator'] ) {
			return false;
		}

		$view = $facts['page.view'] ?? null;

		switch ( $rule_data['condition'] ) {
			case 'singular':
				return 'singular' === $view;
			case 'archive':
				return 'archive' === $view;
			case 'both':
				return 'singular' === $view || 'archive' === $view;
			default:
				return false;
		}
	}
}
