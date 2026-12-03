<?php
/**
 * The wccc/content-block block: a saved content block placed in the site
 * editor, rendered exactly where the merchant put it when its rules match.
 *
 * Location settings are not consulted: placing the block chose its position.
 */
class WCCC_Content_Block {

	const BLOCK_NAME = 'wccc/content-block';

	const SHORTCODE = 'woocommerce_conditional_content';

	/**
	 * The stored location and hook of a content block placed only in the editor.
	 */
	const MANUAL = 'manual';

	/**
	 * The single instance, once registered.
	 *
	 * @var WCCC_Content_Block|null
	 */
	private static $instance;

	/**
	 * Content block IDs currently mid-render, so a block that contains itself,
	 * directly or through others, renders once instead of forever.
	 *
	 * @var int[]
	 */
	private static $rendering = array();

	/**
	 * Whether the REST request being dispatched is the editor's block renderer
	 * for this block.
	 *
	 * @var bool
	 */
	private static $preview = false;

	/**
	 * Hook the block registration once.
	 */
	public static function register(): void {
		if ( null === self::$instance ) {
			self::$instance = new WCCC_Content_Block();
		}
	}

	/**
	 * Hook the block registration onto init, the shortcode, the REST placement field, Manual
	 * default and preview flag onto REST, and the editor settings onto the
	 * block editor.
	 */
	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_field' ) );
		add_action( 'rest_after_insert_wccc', array( __CLASS__, 'default_to_manual' ), 10, 3 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'start_preview' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'end_preview' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_settings' ) );
	}

	/**
	 * Record whether the REST request about to run is the block renderer for
	 * this block. Assigned on every dispatch.
	 *
	 * @param mixed           $response The response so far; returned untouched.
	 * @param array           $handler  The route handler; unused.
	 * @param WP_REST_Request $request  The request being dispatched.
	 * @return mixed
	 */
	public static function start_preview( $response, $handler, $request ) {
		self::$preview = ( '/wp/v2/block-renderer/' . self::BLOCK_NAME === $request->get_route() );

		return $response;
	}

	/**
	 * Clear the preview flag once the REST callback has run.
	 *
	 * @param mixed $response The response; returned untouched.
	 * @return mixed
	 */
	public static function end_preview( $response ) {
		self::$preview = false;

		return $response;
	}

	/**
	 * Whether the editor's block renderer for this block is being dispatched.
	 *
	 * @return bool True only while /wp/v2/block-renderer/wccc/content-block runs.
	 */
	public static function is_preview_request(): bool {
		return self::$preview;
	}

	/**
	 * Whether Elementor is rendering for its editor: a widget inside the editor,
	 * or the editor's preview frame. Elementor answers true only for a user who
	 * can edit the page being built.
	 *
	 * @return bool False when Elementor is not active.
	 */
	private static function is_elementor_editor(): bool {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}

		// Elementor 1.0 to 1.2 has no public instance.
		$elementor = isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;

		foreach ( array( 'editor' => 'is_edit_mode', 'preview' => 'is_preview_mode' ) as $component => $method ) {
			if ( isset( $elementor->$component ) && is_callable( array( $elementor->$component, $method ) ) && $elementor->$component->$method() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Hand the editor script the admin URL for the content block edit link.
	 */
	public static function enqueue_editor_settings(): void {
		wp_add_inline_script(
			generate_block_asset_handle( self::BLOCK_NAME, 'editorScript' ),
			'window.wcccContentBlock = ' . wp_json_encode( array( 'adminUrl' => admin_url() ) ) . ';',
			'before'
		);
	}

	/**
	 * Register the block from its built block.json, with the PHP render callback.
	 */
	public static function register_block(): void {
		register_block_type(
			WC_Conditional_Content::plugin_path() . '/assets/js/blocks/content-block',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Register the wccc_placement REST field on content blocks.
	 */
	public static function register_rest_field(): void {
		register_rest_field(
			'wccc',
			'wccc_placement',
			array(
				'get_callback'    => array( __CLASS__, 'get_rest_placement' ),
				'update_callback' => array( __CLASS__, 'update_rest_placement' ),
				'schema'          => array(
					'type'       => 'object',
					'context'    => array( 'edit' ),
					'properties' => array(
						'manual' => array(
							'type'     => 'boolean',
							'enum'     => array( true ),
							'required' => true,
						),
						'label'  => array(
							'type'     => 'string',
							'readonly' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * The wccc_placement field of a content block, read from _wccc_settings.
	 *
	 * @param array           $data       Prepared post data; its id, when present, names the content block.
	 * @param string          $field_name The field name; unused.
	 * @param WP_REST_Request $request    The request; its id URL param names the content block when the data has none.
	 * @return array Whether placement is manual, and its label; not manual and no label when no content block is named.
	 */
	public static function get_rest_placement( $data, $field_name = '', $request = null ): array {
		$url_params = $request instanceof WP_REST_Request ? $request->get_url_params() : array();
		$post_id    = isset( $data['id'] ) ? (int) $data['id'] : (int) ( $url_params['id'] ?? 0 );

		if ( ! $post_id ) {
			return array(
				'manual' => false,
				'label'  => '',
			);
		}

		$settings = get_post_meta( $post_id, '_wccc_settings', true );

		return array(
			'manual' => self::is_manual( $settings ),
			'label'  => self::placement_label( $settings ),
		);
	}

	/**
	 * Switch a content block to Manual placement through REST.
	 *
	 * Only { "manual": true } is accepted; the posts controller has already
	 * checked edit_post. The display type is kept.
	 *
	 * @param mixed   $value The submitted wccc_placement value.
	 * @param WP_Post $post  The content block.
	 * @return true|WP_Error True once stored; an error, with nothing written, for any other value.
	 */
	public static function update_rest_placement( $value, $post ) {
		if ( ! is_array( $value ) || true !== ( $value['manual'] ?? null ) ) {
			return new WP_Error(
				'wccc_placement_manual_only',
				__( 'Placement can only be set to manual.', 'wc_conditional_content' ),
				array( 'status' => 400 )
			);
		}

		$settings = get_post_meta( $post->ID, '_wccc_settings', true );
		$type     = is_array( $settings ) && isset( $settings['type'] ) ? $settings['type'] : 'single';

		$style = is_array( $settings ) ? array_intersect_key( $settings, array_flip( array( 'style', 'tone', 'color' ) ) ) : array();

		update_post_meta( $post->ID, '_wccc_settings', array_merge( self::manual_settings( $type ), $style ) );

		return true;
	}

	/**
	 * Store Manual placement on a content block created through REST with no settings.
	 *
	 * @param WP_Post         $post     The inserted content block.
	 * @param WP_REST_Request $request  The request; unused.
	 * @param bool            $creating True when the post was just created.
	 */
	public static function default_to_manual( $post, $request, $creating ): void {
		if ( ! $creating || metadata_exists( 'post', $post->ID, '_wccc_settings' ) ) {
			return;
		}

		update_post_meta( $post->ID, '_wccc_settings', self::manual_settings( 'single' ) );
	}

	/**
	 * Where a content block created on the classic edit screen starts out.
	 *
	 * A block theme has a site editor to place it in, so it starts on Manual
	 * placement. A classic theme has none, so it starts after the product description.
	 *
	 * @param bool|null $block_theme Whether the active theme is a block theme; null reads it.
	 * @return array Settings in the _wccc_settings shape.
	 */
	public static function new_block_settings( ?bool $block_theme = null ): array {
		if ( null === $block_theme ) {
			$block_theme = wp_is_block_theme();
		}

		if ( $block_theme ) {
			return self::manual_settings( 'single' );
		}

		return array(
			'location' => 'single-product',
			'hook'     => 'woocommerce_template_single_excerpt',
		);
	}

	/**
	 * The stored settings of a manually placed content block.
	 *
	 * @param string $type The display type to keep.
	 * @return array
	 */
	private static function manual_settings( $type ): array {
		return array(
			'location'             => self::MANUAL,
			'hook'                 => self::MANUAL,
			'custom_hook'          => '',
			'custom_priority'      => '',
			'custom_accepted_args' => 0,
			'type'                 => $type,
		);
	}

	/**
	 * Whether stored settings place the content block in the editor only.
	 *
	 * @param mixed $settings Stored _wccc_settings value.
	 * @return bool True when $settings is an array whose location is manual.
	 */
	public static function is_manual( $settings ): bool {
		return is_array( $settings ) && self::MANUAL === ( $settings['location'] ?? '' );
	}

	/**
	 * The label for where stored settings place a content block.
	 *
	 * @param mixed $settings Stored _wccc_settings value.
	 * @return string Manual placement, the custom action, the known hook's title, or Unknown location.
	 */
	public static function placement_label( $settings ): string {
		if ( self::is_manual( $settings ) ) {
			return __( 'Manual placement only', 'wc_conditional_content' );
		}

		$location = is_array( $settings ) ? (string) ( $settings['location'] ?? '' ) : '';
		$hook     = is_array( $settings ) ? (string) ( $settings['hook'] ?? '' ) : '';

		if ( 'custom' === $hook ) {
			/* translators: %s: action hook name */
			return sprintf( __( 'Custom action: %s', 'wc_conditional_content' ), (string) ( $settings['custom_hook'] ?? '' ) );
		}

		$locations = apply_filters( 'wc_conditional_content_get_locations', array() );

		if ( isset( $locations[ $location ]['hooks'][ $hook ]['title'] ) ) {
			return (string) $locations[ $location ]['hooks'][ $hook ]['title'];
		}

		return __( 'Unknown location', 'wc_conditional_content' );
	}

	/**
	 * The content block ID a stored reference names, or 0.
	 *
	 * Integers above zero and digit-only strings are IDs; anything else is not.
	 *
	 * @param mixed $content_id Stored contentId attribute.
	 * @return int
	 */
	public static function content_id( $content_id ): int {
		if ( is_string( $content_id ) ) {
			$content_id = trim( $content_id );
			if ( 1 !== preg_match( '/^\d+$/', $content_id ) ) {
				return 0;
			}
			$content_id = (int) $content_id;
		}

		return is_int( $content_id ) && $content_id > 0 ? $content_id : 0;
	}

	/**
	 * The published content block a stored reference points at.
	 *
	 * @param mixed $content_id Stored contentId attribute.
	 * @return WP_Post|null
	 */
	public static function content_post( $content_id ): ?WP_Post {
		$content_id = self::content_id( $content_id );

		if ( 0 === $content_id ) {
			return null;
		}

		$post = get_post( $content_id );

		if ( ! $post instanceof WP_Post || 'wccc' !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		return $post;
	}

	/**
	 * Render the referenced content block when its rules match.
	 *
	 * @param array         $attributes Block attributes.
	 * @param string        $content    Inner content; unused, the block is dynamic.
	 * @param WP_Block|null $block      The block instance, for its context.
	 * @return string
	 */
	public static function render( $attributes, $content = '', $block = null ): string {
		$post = self::content_post( absint( self::content_id( $attributes['contentId'] ?? 0 ) ) );

		if ( null === $post || in_array( $post->ID, self::$rendering, true ) ) {
			return '';
		}

		self::$rendering[] = $post->ID;

		try {
			return self::render_post( $post, $block );
		} finally {
			array_pop( self::$rendering );
		}
	}

	/**
	 * The [woocommerce_conditional_content id="123"] shortcode: the block's
	 * render, for editors and page builders that place shortcodes.
	 *
	 * @param mixed $atts Shortcode attributes; id names the content block.
	 * @return string
	 */
	public static function shortcode( $atts ): string {
		$id = is_array( $atts ) ? ( $atts['id'] ?? 0 ) : 0;

		return self::render( array( 'contentId' => absint( self::content_id( is_string( $id ) ? $id : 0 ) ) ) );
	}

	/**
	 * The shortcode that places a content block.
	 *
	 * @param int $post_id Content block ID.
	 * @return string
	 */
	public static function shortcode_for( int $post_id ): string {
		return sprintf( '[%s id="%d"]', self::SHORTCODE, $post_id );
	}

	/**
	 * Render the content block through the template when its rules allow it.
	 *
	 * In the editor's block renderer and in the Elementor editor, a user who
	 * can edit the content block sees it without its rules. A content block
	 * whose rules still depend on the cart once its page rules are decided
	 * renders as a sealed placeholder.
	 *
	 * @param WP_Post       $post  The content block.
	 * @param WP_Block|null $block The block instance.
	 * @return string
	 */
	private static function render_post( WP_Post $post, $block ): string {
		$preview  = ( self::is_preview_request() || self::is_elementor_editor() ) && current_user_can( 'edit_post', $post->ID );
		$deferred = null;

		if ( ! $preview && ! self::rules_allow( $post, $block, $deferred ) ) {
			return '';
		}

		$rebind_filter = false;
		if ( has_filter( 'the_content', 'sharing_display' ) ) {
			$rebind_filter = true;
			remove_filter( 'the_content', 'sharing_display', 19 );
		}

		$html = WCCC_Content_Style::render( $post );

		if ( $rebind_filter ) {
			add_filter( 'the_content', 'sharing_display', 19 );
		}

		if ( null !== $deferred ) {
			return WCCC_Deferred::placeholder(
				array(
					'k'     => 'content',
					'id'    => $post->ID,
					'n'     => false,
					'p'     => $deferred['p'],
					'known' => $deferred['known'],
					'h'     => $html,
				)
			);
		}

		return $html;
	}

	/**
	 * Evaluate the content block's rules, then the should-display filter.
	 *
	 * The subject is the block's postId context product, then the global post
	 * when it is a product, then the current request. When the rules defer and
	 * their page verdicts settle them, the settled verdict goes through the
	 * filter; when they stay open, the filter runs at evaluate time instead.
	 *
	 * @param WP_Post       $post     The content block.
	 * @param WP_Block|null $block    The block instance, for its context.
	 * @param array|null    $deferred Set to the product ID (p) and page
	 *                                verdicts (known) when the rules stay open.
	 * @return bool True to render the content block, or its placeholder when
	 *              $deferred is set.
	 */
	private static function rules_allow( WP_Post $post, $block, ?array &$deferred = null ): bool {
		$rules   = get_post_meta( $post->ID, 'wccc_rule', true );
		$subject = WCCC_Block_Conditions::subject( $block );

		if ( is_array( $rules ) && ! empty( $rules ) && WCCC_Deferred::should_defer( WCCC_Evaluator::volatility( $rules ), $post ) ) {
			// The script loads even when this render settles: the block can arrive again as a placeholder without a page load.
			WCCC_Deferred::enqueue();
			WCCC_Content_Style::enqueue_for_post( $post->ID );

			$known   = WCCC_Evaluator::page_verdicts( $rules, $subject );
			$display = WCCC_Evaluator::settle( $rules, $known );

			if ( null === $display ) {
				$deferred = array(
					'p'     => $subject->product ? $subject->product->get_id() : 0,
					'known' => $known,
				);

				return true;
			}
		} else {
			$display = WCCC_Evaluator::evaluate( $rules, $subject );
		}

		return (bool) apply_filters( 'woocommerce_conditional_content_get_should_display', $display, $post );
	}
}
