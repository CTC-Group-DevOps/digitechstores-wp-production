<?php

/**
 * Helper class to register and manage the conditional content post type, wccc
 */
class WC_Conditional_Content_Taxonomy {

	private static $instance;

	/**
	 * Registers a single instance of the WC_Conditional_Content_Taxonomy class
	 */
	public static function register() {
		if ( self::$instance == null ) {
			self::$instance = new WC_Conditional_Content_Taxonomy();
		}
	}

	/**
	 * Creates a new instnace of the WC_Conditional_Content_Taxonomy class
	 */
	public function __construct() {
		add_action( 'init', array(&$this, 'on_woocommerce_init'), 99 );
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'bulk_post_updated_messages', array( __CLASS__, 'bulk_updated_messages' ), 10, 2 );
	}

	/**
	 * The edit screen notices for a content block.
	 *
	 * @param array $messages Messages by post type, then by message number.
	 * @return array
	 */
	public static function updated_messages( $messages ) {
		$post      = get_post();
		$scheduled = $post instanceof WP_Post ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $post->post_date ) ) : '';

		$messages['wccc'] = array(
			0  => '',
			1  => __( 'Content block updated.', 'wc_conditional_content' ),
			2  => __( 'Custom field updated.', 'wc_conditional_content' ),
			3  => __( 'Custom field deleted.', 'wc_conditional_content' ),
			4  => __( 'Content block updated.', 'wc_conditional_content' ),
			5  => false,
			6  => __( 'Content block published.', 'wc_conditional_content' ),
			7  => __( 'Content block saved.', 'wc_conditional_content' ),
			8  => __( 'Content block submitted.', 'wc_conditional_content' ),
			/* translators: %s: the date and time the content block is scheduled for. */
			9  => sprintf( __( 'Content block scheduled for: %s.', 'wc_conditional_content' ), '<strong>' . $scheduled . '</strong>' ),
			10 => __( 'Content block draft updated.', 'wc_conditional_content' ),
		);

		return $messages;
	}

	/**
	 * The list table notices after a bulk action on content blocks.
	 *
	 * @param array $messages Messages by post type, then by action.
	 * @param array $counts   Number of content blocks per action.
	 * @return array
	 */
	public static function bulk_updated_messages( $messages, $counts ) {
		$messages['wccc'] = array(
			/* translators: %s: number of content blocks. */
			'updated'   => _n( '%s content block updated.', '%s content blocks updated.', $counts['updated'], 'wc_conditional_content' ),
			/* translators: %s: number of content blocks. */
			'locked'    => _n( '%s content block not updated, somebody is editing it.', '%s content blocks not updated, somebody is editing them.', $counts['locked'], 'wc_conditional_content' ),
			/* translators: %s: number of content blocks. */
			'deleted'   => _n( '%s content block permanently deleted.', '%s content blocks permanently deleted.', $counts['deleted'], 'wc_conditional_content' ),
			/* translators: %s: number of content blocks. */
			'trashed'   => _n( '%s content block moved to the Trash.', '%s content blocks moved to the Trash.', $counts['trashed'], 'wc_conditional_content' ),
			/* translators: %s: number of content blocks. */
			'untrashed' => _n( '%s content block restored from the Trash.', '%s content blocks restored from the Trash.', $counts['untrashed'], 'wc_conditional_content' ),
		);

		return $messages;
	}

	/**
	 * Registers the wccc post type after woocommerce_init.
	 */
	public function on_woocommerce_init(): void {
		$menu_name = _x( 'Content Blocks', 'Admin menu name', 'wc_conditional_content' );
		$show_in_menu = current_user_can( 'manage_woocommerce' ) ? 'woocommerce' : true;
		register_post_type( "wccc", apply_filters( 'woocommerce_conditional_content_post_type', array(
		    'labels' => array(
			'name' => __( 'Content Blocks', 'wc_conditional_content' ),
			'singular_name' => __( 'Content Block', 'wc_conditional_content' ),
			'add_new' => __( 'Add Content Block', 'wc_conditional_content' ),
			'add_new_item' => __( 'Add New Content Block', 'wc_conditional_content' ),
			'edit' => __( 'Edit', 'wc_conditional_content' ),
			'edit_item' => __( 'Edit Content Block', 'wc_conditional_content' ),
			'new_item' => __( 'New Content Blocks', 'wc_conditional_content' ),
			'view' => __( 'View Content Block', 'wc_conditional_content' ),
			'view_item' => __( 'View Content Block', 'wc_conditional_content' ),
			'search_items' => __( 'Search Content Blocks', 'wc_conditional_content' ),
			'not_found' => __( 'No Content Blocks found', 'wc_conditional_content' ),
			'not_found_in_trash' => __( 'No Content Blocks found in trash', 'wc_conditional_content' ),
			'parent' => __( 'Parent Content Blocks', 'wc_conditional_content' ),
			'menu_name' => $menu_name
		    ),
		    'description' => __( 'This is where conditional content blocks and their assoicated rules are stored.', 'wc_conditional_content' ),
		    'public' => false,
		    'show_ui' => true,
		    'capability_type' => 'product',
		    'map_meta_cap' => true,
		    'publicly_queryable' => false,
		    'exclude_from_search' => true,
		    'show_in_menu' => $show_in_menu,
		    'hierarchical' => false,
		    'show_in_nav_menus' => false,
		    'rewrite' => false,
		    'query_var' => true,
		    'supports' => array('title', 'editor'),
		    'has_archive' => false,
		    'register_meta_box_cb' => array('WC_Conditional_Content_Admin_Controller', 'add_metaboxes'),
		    'show_in_rest' => true,
		    'rest_controller_class' => 'WCCC_REST_Private_Posts_Controller',
				)
			)
		);
	}
}
