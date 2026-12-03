<?php
/**
 * Condition sets: named, saved groups of rules with no content of their own.
 *
 * A set is a wccc_condition_set post whose wccc_rule meta has exactly the
 * shape a content block's has, edited with the same metabox and saved by
 * the same handler, so the engine reads both without knowing which it got.
 * wccc_matches() is the public way to ask one a question (spec §4.2).
 */
class WCCC_Condition_Sets {

	const POST_TYPE = 'wccc_condition_set';

	/**
	 * Rule types that judge one cart line. wccc_matches() passes no line, so on a
	 * set they never match; the content-block screen keeps them.
	 */
	const LINE_ITEM_TYPES = array( 'cart_line_item_product', 'cart_line_item_quantity' );

	private static $instance;

	/**
	 * Slug lookups made by resolve() for this request, keyed "<blog id>:<slug>",
	 * each the post ID found or 0 for none. An ID needs no entry: get_post()
	 * is already served from the object cache.
	 *
	 * A page that references one set by slug several times used to build one
	 * WP_Query per reference. Emptied whenever a set's post cache is cleaned,
	 * so a set published, renamed or trashed is looked up again.
	 *
	 * @var array<string,int>
	 */
	private static $resolved = array();

	/**
	 * Hook the post type registration once.
	 */
	public static function register() {
		if ( null === self::$instance ) {
			self::$instance = new WCCC_Condition_Sets();
		}
	}

	/**
	 * Hook the post type registration onto init, after WooCommerce's own types.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ), 99 );
		add_action( 'clean_post_cache', array( __CLASS__, 'forget_resolved' ), 10, 2 );
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'bulk_post_updated_messages', array( __CLASS__, 'bulk_updated_messages' ), 10, 2 );
	}

	/**
	 * Empty resolve()'s memo when a set's post cache is cleaned.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    The post whose cache was cleaned.
	 */
	public static function forget_resolved( $post_id, $post ) {
		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
			self::$resolved = array();
		}
	}

	/**
	 * The rule types the rules metabox offers for a post type.
	 *
	 * Reads the wc_conditional_content_get_rule_types list. For a set, the
	 * line-item types are removed unless one is $keep, the type a stored rule
	 * already uses, so the browser never swaps that rule for the first option;
	 * a group left empty is removed. Any other post type gets the list unchanged.
	 *
	 * @param string $post_type Post type of the post being edited.
	 * @param string $keep      Rule type to keep offered, if any.
	 * @return array Rule types grouped by label.
	 */
	public static function rule_types_for( string $post_type, string $keep = '' ): array {
		$types = apply_filters( 'wc_conditional_content_get_rule_types', array() );

		if ( self::POST_TYPE !== $post_type ) {
			return $types;
		}

		foreach ( $types as $label => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			foreach ( self::LINE_ITEM_TYPES as $type ) {
				if ( $type !== $keep ) {
					unset( $group[ $type ] );
				}
			}

			if ( empty( $group ) ) {
				unset( $types[ $label ] );
			} else {
				$types[ $label ] = $group;
			}
		}

		return $types;
	}

	/**
	 * Register the post type: admin-only, no front end, product capabilities,
	 * title and rules and nothing else. Same menu placement as content blocks.
	 */
	public function register_post_type() {
		$show_in_menu = current_user_can( 'manage_woocommerce' ) ? 'woocommerce' : true;

		register_post_type(
			self::POST_TYPE,
			apply_filters(
				'woocommerce_conditional_content_condition_set_post_type',
				array(
					'labels'                => array(
						'name'               => __( 'Condition Sets', 'wc_conditional_content' ),
						'singular_name'      => __( 'Condition Set', 'wc_conditional_content' ),
						'add_new'            => __( 'Add Condition Set', 'wc_conditional_content' ),
						'add_new_item'       => __( 'Add New Condition Set', 'wc_conditional_content' ),
						'edit'               => __( 'Edit', 'wc_conditional_content' ),
						'edit_item'          => __( 'Edit Condition Set', 'wc_conditional_content' ),
						'new_item'           => __( 'New Condition Set', 'wc_conditional_content' ),
						'search_items'       => __( 'Search Condition Sets', 'wc_conditional_content' ),
						'not_found'          => __( 'No Condition Sets found', 'wc_conditional_content' ),
						'not_found_in_trash' => __( 'No Condition Sets found in trash', 'wc_conditional_content' ),
						'menu_name'          => _x( 'Condition Sets', 'Admin menu name', 'wc_conditional_content' ),
					),
					'description'           => __( 'Named rule sets that content blocks and code can reference.', 'wc_conditional_content' ),
					'public'                => false,
					'show_ui'               => true,
					'capability_type'       => 'product',
					'map_meta_cap'          => true,
					'publicly_queryable'    => false,
					'exclude_from_search'   => true,
					'show_in_menu'          => $show_in_menu,
					'hierarchical'          => false,
					'show_in_nav_menus'     => false,
					'rewrite'               => false,
					'query_var'             => false,
					'supports'              => array( 'title' ),
					'has_archive'           => false,
					'register_meta_box_cb'  => array( __CLASS__, 'add_metaboxes' ),
					'show_in_rest'          => true,
					'rest_controller_class' => 'WCCC_REST_Private_Posts_Controller',
				)
			)
		);
	}

	/**
	 * The edit screen notices for a condition set.
	 *
	 * @param array $messages Messages by post type, then by message number.
	 * @return array
	 */
	public static function updated_messages( $messages ) {
		$post      = get_post();
		$scheduled = $post instanceof WP_Post ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $post->post_date ) ) : '';

		$messages[ self::POST_TYPE ] = array(
			0  => '',
			1  => __( 'Condition set updated.', 'wc_conditional_content' ),
			2  => __( 'Custom field updated.', 'wc_conditional_content' ),
			3  => __( 'Custom field deleted.', 'wc_conditional_content' ),
			4  => __( 'Condition set updated.', 'wc_conditional_content' ),
			5  => false,
			6  => __( 'Condition set published.', 'wc_conditional_content' ),
			7  => __( 'Condition set saved.', 'wc_conditional_content' ),
			8  => __( 'Condition set submitted.', 'wc_conditional_content' ),
			/* translators: %s: the date and time the condition set is scheduled for. */
			9  => sprintf( __( 'Condition set scheduled for: %s.', 'wc_conditional_content' ), '<strong>' . $scheduled . '</strong>' ),
			10 => __( 'Condition set draft updated.', 'wc_conditional_content' ),
		);

		return $messages;
	}

	/**
	 * The list table notices after a bulk action on condition sets.
	 *
	 * @param array $messages Messages by post type, then by action.
	 * @param array $counts   Number of sets per action.
	 * @return array
	 */
	public static function bulk_updated_messages( $messages, $counts ) {
		$messages[ self::POST_TYPE ] = array(
			/* translators: %s: number of condition sets. */
			'updated'   => _n( '%s condition set updated.', '%s condition sets updated.', $counts['updated'], 'wc_conditional_content' ),
			/* translators: %s: number of condition sets. */
			'locked'    => _n( '%s condition set not updated, somebody is editing it.', '%s condition sets not updated, somebody is editing them.', $counts['locked'], 'wc_conditional_content' ),
			/* translators: %s: number of condition sets. */
			'deleted'   => _n( '%s condition set permanently deleted.', '%s condition sets permanently deleted.', $counts['deleted'], 'wc_conditional_content' ),
			/* translators: %s: number of condition sets. */
			'trashed'   => _n( '%s condition set moved to the Trash.', '%s condition sets moved to the Trash.', $counts['trashed'], 'wc_conditional_content' ),
			/* translators: %s: number of condition sets. */
			'untrashed' => _n( '%s condition set restored from the Trash.', '%s condition sets restored from the Trash.', $counts['untrashed'], 'wc_conditional_content' ),
		);

		return $messages;
	}

	/**
	 * The rules metabox, and only that: a set has no output settings.
	 */
	public static function add_metaboxes() {
		add_meta_box(
			'wccc_rules',
			__( 'Rules', 'wc_conditional_content' ),
			array( WC_Conditional_Content_Admin_Controller::instance(), 'rules_metabox' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Resolve a set reference to its published post.
	 *
	 * Integers, integral floats and digit-only strings (padding trimmed) are
	 * IDs; any other non-empty string is a slug; a WP_Post is taken as given.
	 * Anything that is not a published wccc_condition_set is null, so callers
	 * fail closed. All-digit strings are always treated as IDs, so a set whose
	 * title is only digits must be referenced by ID, never by slug.
	 *
	 * Prefer IDs. A slug is assigned once at first publish, never changes when
	 * the title does, and a second set with the same title gets `-2`.
	 *
	 * Each slug is looked up once per request (see $resolved); the
	 * status and type check below still runs on every call.
	 *
	 * @param int|float|string|WP_Post $set Post ID, numeric string, slug, or the post itself.
	 * @return WP_Post|null
	 */
	public static function resolve( $set ): ?WP_Post {
		if ( $set instanceof WP_Post ) {
			$post = $set;
		} else {
			if ( is_string( $set ) ) {
				$set = trim( $set );
			}

			// A float that is exactly an integer is the ID it looks like; 1.5 is not.
			if ( is_float( $set ) && $set > 0 && (float) (int) $set === $set ) {
				$set = (int) $set;
			}

			// An all-digit string is the ID it looks like even when that ID is
			// unusable: '0' is never a slug lookup, or a set titled "0" answers to it.
			if ( is_string( $set ) && 1 === preg_match( '/^\d+$/', $set ) ) {
				$set = (int) $set;
			}

			if ( is_int( $set ) ) {
				if ( $set <= 0 ) {
					return null;
				}

				$post = get_post( $set );
			} elseif ( is_string( $set ) && '' !== $set ) {
				// Guard the sanitised slug, not the input: WP_Query drops the name
				// clause for an empty name and would return the newest set.
				$slug = sanitize_title( $set );
				if ( '' === $slug ) {
					return null;
				}

				$key = get_current_blog_id() . ':' . $slug;
				if ( ! isset( self::$resolved[ $key ] ) ) {
					$found                  = get_posts(
						array(
							'name'        => $slug,
							'post_type'   => self::POST_TYPE,
							'post_status' => 'publish',
							'numberposts' => 1,
							'fields'      => 'ids',
						)
					);
					self::$resolved[ $key ] = (int) ( $found[0] ?? 0 );
				}

				$post = self::$resolved[ $key ] ? get_post( self::$resolved[ $key ] ) : null;
			} else {
				return null;
			}
		}

		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		return $post;
	}

	/**
	 * The "Always" seed the rules view shows for a set with no rules, shared with
	 * the save handler so what the merchant sees is what gets stored.
	 *
	 * @return array
	 */
	public static function default_rules(): array {
		return array(
			'group0' => array(
				'rule' . uniqid() => array(
					'rule_type' => 'general_always',
					'operator'  => '==',
					'condition' => '',
				),
			),
		);
	}

	/**
	 * The stored rules of a set, exactly as saved; WCCC_Evaluator normalises.
	 *
	 * @param WP_Post $set A resolved set.
	 * @return mixed The wccc_rule meta value ('' when none).
	 */
	public static function rules( WP_Post $set ) {
		return get_post_meta( $set->ID, 'wccc_rule', true );
	}
}
