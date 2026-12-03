<?php

/**
 * The main admin controller for Conditional Content.
 *
 * Handles adding the meta boxes to the wccc post type and manages the saving of data.
 */
class WC_Conditional_Content_Admin_Controller {

	/**
	 * The single instance of the WC_Conditional_Content_Admin_Controller class
	 *
	 * @var WC_Conditional_Content_Admin_Controller
	 */
	private static $instance;

	/**
	 * Registers a single instance of the WC_Conditional_Content_Admin_Controller class
	 */
	public static function register(): void {
		if ( null === self::$instance ) {
			self::$instance = new WC_Conditional_Content_Admin_Controller();
		}
	}

	/**
	 * Returns a single instance of the WC_Conditional_Content_Admin_Controller class.
	 *
	 * @return WC_Conditional_Content_Admin_Controller
	 */
	public static function instance() {
		self::register();

		return self::$instance;
	}

	/**
	 * Registers the settings and rules metabox for the wccc post type.  Called from the metabox callback as defined in
	 * WC_Conditional_Content_Taxonomy.
	 */
	public static function add_metaboxes() {
		$instance = self::instance();
		add_meta_box( 'wccc_settings', 'Output Settings', array( $instance, 'settings_metabox' ), 'wccc', 'side', 'low' );
		add_meta_box( 'wccc_rules', 'Rules', array( $instance, 'rules_metabox' ), 'wccc', 'normal', 'high' );
	}

	/**
	 * Creates a new instance of the WC_Conditional_Content_Admin_Controller class
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'on_enqueue_scripts' ), 100 );

		// Save Data
		add_action( 'save_post', array( $this, 'save_data' ), 10, 2 );

		add_action( 'admin_notices', array( $this, 'unpublished_notice' ) );

		// Hook up the ajax actions
		add_action( 'wp_ajax_wccc_change_rule_type', array( $this, 'ajax_render_rule_choice' ) );
		add_filter( 'gutenberg_can_edit_post_type', array( $this, 'disable_gutenberg' ), 10, 2 );
		add_filter( 'use_block_editor_for_post_type', array( $this, 'disable_gutenberg' ), 10, 2 );
	}

	public function disable_gutenberg( $is_enabled, $post_type ) {
		// wccc_condition_set is deliberately absent: it declares no 'editor' support,
		// which core already treats as classic-only (pinned by test_the_post_type_is_not_block_edited).
		if ( $post_type === 'wccc' ) {
			return false;
		}

		return $is_enabled;
	}

	/*
	 * Load the required scripts and style sheets on the wccc post type admin screens.
	 */

	public function on_enqueue_scripts( $handle ) {
		global $post_type, $woocommerce;

		// Edit screens only: a list screen has no rules metabox, so the builder
		// template the app reads on DOM ready is not there.
		if ( ( $handle === 'post-new.php' || $handle === 'post.php' ) && in_array( $post_type, array( 'wccc', WCCC_Condition_Sets::POST_TYPE ), true ) ) {
			// styles.
			$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
			wp_enqueue_style( 'woocommerce_admin_styles', WC()->plugin_url() . '/assets/css/admin.css', array(), WC_Conditional_Content::plugin_version() );
			wp_enqueue_style( 'wccc-admin-app', WC_Conditional_Content::plugin_url() . '/assets/admin/css/wccc-admin-app.css', array(), WC_Conditional_Content::plugin_version() );

			// chosen
			wp_enqueue_style( 'chosen', WC_Conditional_Content::plugin_url() . '/assets/css/chosen.css', array(), WC_Conditional_Content::plugin_version() );
			wp_register_script( 'chosen', WC_Conditional_Content::plugin_url() . '/assets/js/chosen/chosen.jquery' . $suffix . '.js', array( 'jquery' ), WC_Conditional_Content_Compatibility::get_wc_version(), true );

			// woocommerce
			wp_enqueue_style( 'jquery-ui-datepicker' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
			wp_enqueue_style( 'jquery-ui-style' );
			wp_enqueue_style( 'wp-color-picker' );
			if ( 'wccc' === $post_type ) {
				wp_enqueue_style( WCCC_Content_Style::HANDLE, WCCC_Content_Style::url(), array(), WC_Conditional_Content::plugin_version() );
			}

			// enhanced dropdowns
			wp_register_script( 'selectWoo', WC()->plugin_url() . '/assets/js/selectWoo/selectWoo.full.min.js', array( 'jquery' ), WC_Conditional_Content_Compatibility::get_wc_version(), true );
			wp_register_script(
				'wc-enhanced-select',
				WC()->plugin_url() . '/assets/js/admin/wc-enhanced-select.min.js',
				array(
					'jquery',
					'selectWoo',
				),
				WC_Conditional_Content_Compatibility::get_wc_version(),
				true
			);
			wp_localize_script(
				'wc-enhanced-select',
				'wc_enhanced_select_params',
				array(
					'i18n_no_matches'           => _x( 'No matches found', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_ajax_error'           => _x( 'Loading failed', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_input_too_short_1'    => _x( 'Please enter 1 or more characters', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_input_too_short_n'    => _x( 'Please enter %qty% or more characters', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_input_too_long_1'     => _x( 'Please delete 1 character', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_input_too_long_n'     => _x( 'Please delete %qty% characters', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_selection_too_long_1' => _x( 'You can only select 1 item', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_selection_too_long_n' => _x( 'You can only select %qty% items', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_load_more'            => _x( 'Loading more results&hellip;', 'enhanced select', 'woocommerce-plugin-framework' ),
					'i18n_searching'            => _x( 'Searching&hellip;', 'enhanced select', 'woocommerce-plugin-framework' ),
					'ajax_url'                  => admin_url( 'admin-ajax.php' ),
					'search_products_nonce'     => wp_create_nonce( 'search-products' ),
					'search_customers_nonce'    => wp_create_nonce( 'search-customers' ),
				)
			);

			wp_enqueue_script( 'jquery-ui-datepicker' );
			wp_enqueue_script(
				'wccc-admin-app',
				WC_Conditional_Content::plugin_url() . '/assets/admin/js/wccc-admin-app.js',
				array(
					'jquery',
					'jquery-ui-datepicker',
					'underscore',
					'backbone',
					'selectWoo',
					'wc-enhanced-select',
					'chosen',
				),
				WC_Conditional_Content::plugin_version(),
				true
			);

			$data = array(
				'ajax_nonce'            => wp_create_nonce( 'wcccaction-admin' ),
				'plugin_url'            => WC_Conditional_Content::plugin_url(),
				'ajax_url'              => admin_url( 'admin-ajax.php' ),
				'ajax_chosen'           => wp_create_nonce( 'json-search' ),
				'search_products_nonce' => wp_create_nonce( 'search-products' ),
				'text_or'               => __( 'or when these conditions are matched', 'wc_conditional_content' ),
				'text_apply_when'       => WCCC_Condition_Sets::POST_TYPE === $post_type ? __( 'This set matches when these conditions are met:', 'wc_conditional_content' ) : __( 'Apply this content when these conditions are matched:', 'wc_conditional_content' ),
				'remove_text'           => __( 'Remove', 'wc_conditional_content' ),
			);

			wp_localize_script( 'wccc-admin-app', 'WCCCParams', $data );

			if ( 'wccc' === $post_type ) {
				wp_enqueue_script(
					'wccc-style-presets',
					WC_Conditional_Content::plugin_url() . '/assets/admin/js/wccc-style-presets.js',
					array( 'jquery', 'wp-color-picker' ),
					WC_Conditional_Content::plugin_version(),
					true
				);
			}
		}
	}

	/**
	 * Warns on the edit screen of a content block or condition set that is not
	 * published, since only a published one displays or matches. Reads the
	 * current screen and the global post; prints nothing for a published or
	 * scheduled post, an auto-draft, any other post type or any other screen.
	 */
	public function unpublished_notice(): void {
		global $post;

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! $post instanceof WP_Post ) {
			return;
		}

		if ( in_array( $post->post_status, array( 'publish', 'future', 'auto-draft' ), true ) ) {
			return;
		}

		if ( 'wccc' === $post->post_type ) {
			$message = __( 'Not published. This content block never displays.', 'wc_conditional_content' );
		} elseif ( WCCC_Condition_Sets::POST_TYPE === $post->post_type ) {
			$message = __( 'Not published. This condition set never matches.', 'wc_conditional_content' );
		} else {
			return;
		}

		echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Renders the rules metabox.
	 */
	public function rules_metabox() {
		include 'views/metabox-rules.php';
	}

	/**
	 * Renders the settings metabox.
	 */
	public function settings_metabox() {
		include 'views/metabox-settings.php';
	}

	/**
	 * Saves the data for the wccc and wccc_condition_set post types. A condition set posts no output settings, so only the rules are written for it.
	 *
	 * @param int $post_id Post ID.
	 * @param WP_Post $post Post Object.
	 *
	 * @return null
	 */
	public function save_data( $post_id, $post ) {
		if ( empty( $post_id ) || empty( $post ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( is_int( wp_is_post_revision( $post ) ) ) {
			return;
		}
		if ( is_int( wp_is_post_autosave( $post ) ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, array( 'wccc', WCCC_Condition_Sets::POST_TYPE ), true ) ) {
			return;
		}

		if ( ! isset( $_POST['wccc_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wccc_meta_nonce'] ), 'wccc_save_meta' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( 'wccc' === $post->post_type && isset( $_POST['wccc_settings_location'] ) ) {
			$location = explode( ':', sanitize_text_field( wp_unslash( $_POST['wccc_settings_location'] ) ) );
			$settings = array(
				'location' => $location[0] ?? '',
				'hook'     => $location[1] ?? '',
			);

			if ( 'custom' === $settings['hook'] ) {
				$settings['custom_hook']          = isset( $_POST['wccc_settings_location_custom_hook'] ) ? sanitize_text_field( wp_unslash( $_POST['wccc_settings_location_custom_hook'] ) ) : '';
				$settings['custom_priority']      = isset( $_POST['wccc_settings_location_custom_priority'] ) ? absint( $_POST['wccc_settings_location_custom_priority'] ) : 10;
				$settings['custom_accepted_args'] = isset( $_POST['wccc_settings_location_custom_accepted_args'] ) ? absint( $_POST['wccc_settings_location_custom_accepted_args'] ) : 0;
			} else {
				$settings['custom_hook']          = '';
				$settings['custom_priority']      = '';
				$settings['custom_accepted_args'] = 0;
			}

			// The edit screen has no Type field: a block keeps the type it has.
			$stored           = maybe_unserialize( get_post_meta( $post_id, '_wccc_settings', true ) );
			$settings['type'] = is_array( $stored ) && isset( $stored['type'] ) ? $stored['type'] : 'single';

			if ( isset( $_POST['wccc_settings_style'] ) ) {
				$settings = array_merge(
					$settings,
					WCCC_Content_Style::sanitize(
						sanitize_text_field( wp_unslash( $_POST['wccc_settings_style'] ) ),
						isset( $_POST['wccc_settings_tone'] ) ? sanitize_text_field( wp_unslash( $_POST['wccc_settings_tone'] ) ) : '',
						isset( $_POST['wccc_settings_color'] ) ? sanitize_text_field( wp_unslash( $_POST['wccc_settings_color'] ) ) : ''
					)
				);
			} elseif ( is_array( $stored ) ) {
				// A save that posts no style fields keeps the style the block has.
				$settings = array_merge( $settings, array_intersect_key( $stored, array_flip( array( 'style', 'tone', 'color' ) ) ) );
			}

			update_post_meta( $post_id, '_wccc_settings', $settings );
		}

		if ( isset( $_POST['wccc_rule'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_rules() validates every value by shape.
			$rules = $this->sanitize_rules( wp_unslash( $_POST['wccc_rule'] ) );
			$rules = $this->keep_unavailable_rules( $rules, get_post_meta( $post_id, 'wccc_rule', true ) );

			// Nothing survived sanitisation. A set with no rules is the same state
			// as a set that posted none, and the editor re-seeds "Always" for it.
			if ( empty( $rules ) && WCCC_Condition_Sets::POST_TYPE === $post->post_type ) {
				$rules = WCCC_Condition_Sets::default_rules();
			}

			// update_post_meta() unslashes, and the rules are already unslashed.
			update_post_meta( $post_id, 'wccc_rule', wp_slash( $rules ) );
		} elseif ( WCCC_Condition_Sets::POST_TYPE === $post->post_type ) {
			// The editor re-seeds an "Always" row when a set has no rules; store that
			// same row so what the merchant sees is what wccc_matches() evaluates.
			update_post_meta( $post_id, 'wccc_rule', WCCC_Condition_Sets::default_rules() );
		} else {
			delete_post_meta( $post_id, 'wccc_rule' );
		}

		return null;
	}

	/**
	 * Whether a rule type is offered by the store as it runs now. A type whose
	 * add-on is deactivated, or product_brand on a store with no brand
	 * taxonomy, is not.
	 *
	 * @param mixed $rule_type Rule type slug.
	 * @return bool
	 */
	public static function rule_type_is_available( $rule_type ): bool {
		if ( ! is_string( $rule_type ) || '' === $rule_type ) {
			return false;
		}

		foreach ( (array) apply_filters( 'wc_conditional_content_get_rule_types', array() ) as $group ) {
			if ( is_array( $group ) && array_key_exists( $rule_type, $group ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Put back, as stored, every posted rule whose type is not available and
	 * is the type stored under the same group and rule. The builder shows such
	 * a row with no operator or value inputs, so nothing posted describes it.
	 *
	 * @param array $rules  The sanitised posted rules.
	 * @param mixed $stored The wccc_rule value stored before this save.
	 * @return array
	 */
	private function keep_unavailable_rules( array $rules, $stored ): array {
		if ( ! is_array( $stored ) ) {
			return $rules;
		}

		foreach ( $rules as $group_id => $group ) {
			foreach ( $group as $rule_id => $rule ) {
				$was = $stored[ $group_id ][ $rule_id ] ?? null;

				if ( is_array( $was ) && isset( $was['rule_type'] ) && $was['rule_type'] === $rule['rule_type'] && ! self::rule_type_is_available( $rule['rule_type'] ) ) {
					$rules[ $group_id ][ $rule_id ] = $was;
				}
			}
		}

		return $rules;
	}

	/**
	 * Rebuild a posted rule structure with every key and value shape-checked.
	 *
	 * Group and rule keys go through sanitize_key(), since they are echoed into
	 * name attributes on the next edit screen. A rule keeps only rule_type,
	 * operator and condition. Operators are checked by character set and never
	 * text-sanitised: sanitize_text_field( '<' ) is '&lt;', which would turn
	 * every "is less than" rule into a never-match. Condition text is stored as
	 * posted, apart from encoding checks; every input class escapes it on output.
	 *
	 * @param mixed $groups The unslashed posted wccc_rule value.
	 *
	 * @return array The rebuilt groups.
	 */
	private function sanitize_rules( $groups ) {
		if ( ! is_array( $groups ) ) {
			return array();
		}

		$clean = array();

		foreach ( $groups as $group_id => $rules ) {
			$group_key = sanitize_key( (string) $group_id );

			if ( '' === $group_key || ! is_array( $rules ) ) {
				continue;
			}

			$clean[ $group_key ] = array();

			foreach ( $rules as $rule_id => $rule ) {
				$rule_key = sanitize_key( (string) $rule_id );

				if ( '' === $rule_key || ! is_array( $rule ) ) {
					continue;
				}

				// Case is kept: third-party rule types name class suffixes.
				if ( ! isset( $rule['rule_type'] ) || ! is_string( $rule['rule_type'] ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $rule['rule_type'] ) ) {
					continue;
				}

				$operator = $rule['operator'] ?? '';

				$clean[ $group_key ][ $rule_key ] = array(
					'rule_type' => $rule['rule_type'],
					// The engine fails closed on an empty operator.
					'operator'  => is_string( $operator ) && preg_match( '/^[A-Za-z0-9_<>=!]{1,32}$/', $operator ) ? $operator : '',
					'condition' => $this->sanitize_condition( $rule['condition'] ?? '', 0 ),
				);
			}
		}

		return $clean;
	}

	/**
	 * Rebuild a rule condition: a scalar, or arrays of scalars two levels deep.
	 *
	 * An array nested deeper is dropped where it gets too deep. Array keys are
	 * kept when they are integers or match [A-Za-z0-9_-]. Scalar leaves are cast
	 * to string, emptied when they are invalid UTF-8, and lose NUL bytes.
	 *
	 * @param mixed $value The condition, or a value inside it.
	 * @param int   $depth How many arrays enclose $value.
	 *
	 * @return string|array|null The rebuilt value, or null to drop it.
	 */
	private function sanitize_condition( $value, $depth ) {
		if ( is_array( $value ) ) {
			if ( $depth >= 2 ) {
				return null;
			}

			$clean = array();

			foreach ( $value as $key => $item ) {
				if ( ! is_int( $key ) && ! preg_match( '/^[A-Za-z0-9_-]+$/', $key ) ) {
					continue;
				}

				$item = $this->sanitize_condition( $item, $depth + 1 );

				if ( null !== $item ) {
					$clean[ $key ] = $item;
				}
			}

			return $clean;
		}

		if ( ! is_scalar( $value ) && null !== $value ) {
			return null;
		}

		return str_replace( "\0", '', wp_check_invalid_utf8( (string) $value ) );
	}

	/**
	 * Ajax and PHP Rendering Functions for Options. Renders the correct Operator and Values controls.
	 *
	 * @param array $options The group config options to render the template with.
	 */
	public function ajax_render_rule_choice( $options ) {
		// defaults.
		$defaults = array(
			'group_id'  => 0,
			'rule_id'   => 0,
			'rule_type' => null,
			'condition' => null,
			'operator'  => null,
		);

		$is_ajax = false;
		if ( isset( $_POST['action'] ) && 'wccc_change_rule_type' === $_POST['action'] ) {
			$is_ajax = true;
		}

		if ( $is_ajax ) {

			if ( ! check_ajax_referer( 'wcccaction-admin', 'security' ) ) {
				die();
			}

			$options = array_merge( $defaults, $_POST );
		} else {
			$options = array_merge( $defaults, $options );
		}

		if ( ! isset( $options['rule_type'] ) ) {
			// phpcs:ignore QITStandard.PHP.DebugCode.DebugFunctionFound -- intentional diagnostic for unexpected admin state
			error_log( sprintf( 'Rule type not set in options: %s', print_r( $options, true ) ) );
		}

		// A type that is not available gets no inputs: its stored operator and condition stay as they are.
		$unavailable = is_string( $options['rule_type'] ) && '' !== $options['rule_type'] && ! self::rule_type_is_available( $options['rule_type'] );

		if ( $unavailable ) {
			echo '<td class="operator"></td><td class="condition"></td>';
		}

		$rule_object = $unavailable ? null : woocommerce_conditional_content_get_rule_object( $options['rule_type'] );
		if ( ! empty( $rule_object ) ) {
			$values               = $rule_object->get_possible_rule_values();
			$operators            = $rule_object->get_possible_rule_operators();
			$condition_input_type = $rule_object->get_condition_input_type();

			// create operators field.
			$operator_args = array(
				'input'   => 'select',
				'name'    => 'wccc_rule[' . $options['group_id'] . '][' . $options['rule_id'] . '][operator]',
				'choices' => $operators,
			);

			echo '<td class="operator">';
			if ( ! empty( $operators ) ) {
				WC_Conditional_Content_Input_Builder::create_input_field( $operator_args, $options['operator'] );
			} else {
				echo '<input type="hidden" name="' . esc_attr( $operator_args['name'] ) . '" value="==" />';
			}
			echo '</td>';

			// create values field.
			$value_args = array(
				'input'   => $condition_input_type,
				'name'    => 'wccc_rule[' . $options['group_id'] . '][' . $options['rule_id'] . '][condition]',
				'choices' => $values,
			);

			echo '<td class="condition">';
			WC_Conditional_Content_Input_Builder::create_input_field( $value_args, $options['condition'] );
			echo '</td>';
		}

		// ajax?
		if ( $is_ajax ) {
			die();
		}
	}

	/**
	 * Called from the metabox_settings.php screen.  Renders the template for a rule group that has already been saved.
	 *
	 * @param array $options The group config options to render the template with.
	 */
	public function render_rule_choice_template( $options ) {
		// defaults.
		$defaults = array(
			'group_id'  => 0,
			'rule_id'   => 0,
			'rule_type' => null,
			'condition' => null,
			'operator'  => null,
		);

		$options     = array_merge( $defaults, $options );
		$rule_object = woocommerce_conditional_content_get_rule_object( $options['rule_type'] );

		$values               = $rule_object->get_possible_rule_values();
		$operators            = $rule_object->get_possible_rule_operators();
		$condition_input_type = $rule_object->get_condition_input_type();

		// create operators field.
		$operator_args = array(
			'input'    => 'select',
			'name'     => 'wccc_rule[<%= groupId %>][<%= ruleId %>][operator]',
			'choices'  => $operators,
			'template' => true,
		);

		echo '<td class="operator">';
		if ( ! empty( $operators ) ) {
			WC_Conditional_Content_Input_Builder::create_input_field( $operator_args, $options['operator'] );
		} else {
			// The name is the literal template string above; escaping it would hide the sentinels from the Backbone template.
			echo '<input type="hidden" name="' . $operator_args['name'] . '" value="==" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</td>';

		// create values field.
		$value_args = array(
			'input'    => $condition_input_type,
			'name'     => 'wccc_rule[<%= groupId %>][<%= ruleId %>][condition]',
			'choices'  => $values,
			'template' => true,
		);

		echo '<td class="condition">';
		WC_Conditional_Content_Input_Builder::create_input_field( $value_args, $options['condition'] );
		echo '</td>';
	}
}
