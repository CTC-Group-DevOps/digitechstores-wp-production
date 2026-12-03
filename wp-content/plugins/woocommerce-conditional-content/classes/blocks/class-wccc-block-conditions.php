<?php
/**
 * Block conditions: any block can carry a condition set in its wcccConditions
 * attribute, and renders only when that set allows it.
 *
 * The attribute is { setId, negate }. negate shows the block when the set does
 * not match. A block whose conditions cannot be read, or whose set cannot be
 * resolved, renders nothing.
 */
class WCCC_Block_Conditions {

	const ATTRIBUTE = 'wcccConditions';

	/**
	 * Key set on the parsed block the editor's block renderer previews.
	 */
	const PREVIEW_ROOT = 'wcccPreviewRoot';

	/**
	 * Blocks WooCommerce mounts or hydrates in the browser once, when the page
	 * loads, and whose inner blocks it builds or hydrates there.
	 */
	const MOUNTED_AT_LOAD = array( 'woocommerce/cart', 'woocommerce/checkout', 'woocommerce/mini-cart', 'woocommerce/mini-cart-contents' );

	/**
	 * The single instance, once registered.
	 *
	 * @var WCCC_Block_Conditions|null
	 */
	private static $instance;

	/**
	 * The block name the block renderer dispatch is about to preview, until its
	 * root block is marked; null otherwise.
	 *
	 * @var string|null
	 */
	private static $preview_root = null;

	/**
	 * Preview states saved by enclosing REST dispatches.
	 *
	 * @var array<string|null>
	 */
	private static $preview_stack = array();

	/**
	 * Hook the attribute, the render gate, the preview flag, the excerpt guard and the editor script and style once.
	 */
	public static function register(): void {
		if ( null === self::$instance ) {
			self::$instance = new WCCC_Block_Conditions();
		}
	}

	/**
	 * Hook everything at include time, so the attribute is added to every block
	 * type core registers on init.
	 */
	public function __construct() {
		add_filter( 'register_block_type_args', array( __CLASS__, 'add_attribute' ) );
		add_filter( 'register_block_type_args', array( __CLASS__, 'add_context' ) );
		add_filter( 'render_block_data', array( __CLASS__, 'mark_preview_root' ), 10, 3 );
		add_filter( 'render_block', array( __CLASS__, 'render' ), 10, 3 );
		add_filter( 'render_block_core/latest-posts', array( __CLASS__, 'strip_stored_conditioned_blocks' ) );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'start_block_renderer' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'end_block_renderer' ) );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'limit_excerpt_wrappers' ), 9, 2 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'restore_excerpt_wrappers' ), 11 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_script' ), 1 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue_editor_style' ) );
	}

	/**
	 * Enqueue the stylesheet that marks conditioned blocks in the editor
	 * canvas. enqueue_block_assets reaches the iframed canvas; the front end
	 * gets nothing.
	 */
	public static function enqueue_editor_style(): void {
		if ( ! is_admin() ) {
			return;
		}

		wp_enqueue_style(
			'wccc-block-conditions-editor',
			WC_Conditional_Content::plugin_url() . '/assets/css/block-conditions-editor.css',
			array(),
			WC_Conditional_Content::plugin_version()
		);
	}

	/**
	 * Whether a server-registered block type shows the Display conditions
	 * panel. Every block type keeps the attribute, and a block that already
	 * carries conditions shows the panel either way. The inner blocks of the
	 * Cart, Checkout and Mini-Cart blocks start without it.
	 *
	 * @param string $block_name Block name.
	 * @return bool
	 */
	public static function supports( string $block_name ): bool {
		return (bool) apply_filters( 'wccc_block_supports_conditions', ! self::is_cart_checkout_inner_block( $block_name ), $block_name );
	}

	/**
	 * Whether a block type is an inner block of the Cart, Checkout or
	 * Mini-Cart Contents block: every parent or ancestor it registers is one
	 * of the blocks mounted at load, or such an inner block itself.
	 *
	 * WooCommerce builds these in the browser from its own components, or
	 * hydrates them there once, so one the server hid or put in later is
	 * missing or lifeless. Blocks placed among them (a paragraph, a group)
	 * stay as rendered.
	 *
	 * @param string $block_name Block name.
	 * @param array  $seen       Block names already on the path, as keys.
	 * @return bool
	 */
	public static function is_cart_checkout_inner_block( string $block_name, array $seen = array() ): bool {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $block_name );

		if ( null === $type || isset( $seen[ $block_name ] ) ) {
			return false;
		}

		$homes = array_merge( (array) $type->parent, (array) $type->ancestor );

		if ( empty( $homes ) ) {
			return false;
		}

		$seen[ $block_name ] = true;

		foreach ( $homes as $home ) {
			if ( ! in_array( $home, self::MOUNTED_AT_LOAD, true ) && ! self::is_cart_checkout_inner_block( $home, $seen ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Enqueue the editor script in the head, before any block script registers
	 * a block type, with the admin URL and the block types whose panel is off.
	 */
	public static function enqueue_editor_script(): void {
		$asset = require WC_Conditional_Content::plugin_path() . '/assets/js/block-conditions/index.asset.php';

		wp_enqueue_script(
			'wccc-block-conditions',
			WC_Conditional_Content::plugin_url() . '/assets/js/block-conditions/index.js',
			$asset['dependencies'],
			$asset['version'],
			false
		);
		wp_set_script_translations( 'wccc-block-conditions', 'wc_conditional_content' );

		$unsupported = array();
		foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $block_name ) {
			if ( ! self::supports( $block_name ) ) {
				$unsupported[] = $block_name;
			}
		}

		$settings = array(
			'adminUrl'    => admin_url(),
			'unsupported' => $unsupported,
		);

		wp_add_inline_script(
			'wccc-block-conditions',
			'window.wcccBlockConditions = ' . wp_json_encode( $settings, JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}

	/**
	 * Add the conditions attribute to every block type as it registers.
	 *
	 * @param array $args Block type args.
	 * @return array
	 */
	public static function add_attribute( array $args ): array {
		if ( ! isset( $args['attributes'][ self::ATTRIBUTE ] ) ) {
			$args['attributes'][ self::ATTRIBUTE ] = array( 'type' => 'object' );
		}

		return $args;
	}

	/**
	 * Give every block type the postId context, so subject() sees the product
	 * of the Single Product block or loop tile the block sits in. WP_Block
	 * copies only the context keys a block type lists.
	 *
	 * postType stays as each block type declares it; subject() judges by the
	 * post postId names.
	 *
	 * @param array $args Block type args.
	 * @return array
	 */
	public static function add_context( array $args ): array {
		$uses = isset( $args['uses_context'] ) && is_array( $args['uses_context'] ) ? $args['uses_context'] : array();

		if ( ! in_array( 'postId', $uses, true ) ) {
			$uses[]               = 'postId';
			$args['uses_context'] = $uses;
		}

		return $args;
	}

	/**
	 * Render a block only when its conditions allow it.
	 *
	 * A set whose answer still depends on the cart once its page rules are
	 * decided renders as a sealed placeholder instead. The Cart, Checkout,
	 * Mini-Cart and Mini-Cart Contents blocks are always decided here, because
	 * a block inserted after the page loaded is never mounted; their inner
	 * blocks are returned untouched.
	 *
	 * @param string        $block_content The rendered block.
	 * @param array         $parsed_block  The parsed block.
	 * @param WP_Block|null $instance      The block instance, for its context.
	 * @return string The block, its placeholder, or '' when its conditions hide it.
	 */
	public static function render( $block_content, $parsed_block, $instance = null ): string {
		if ( ! isset( $parsed_block['attrs'][ self::ATTRIBUTE ] ) ) {
			return (string) $block_content;
		}

		$block_name = (string) ( $parsed_block['blockName'] ?? '' );

		// A template tile copy carries its template's attributes; the template itself was already evaluated.
		if ( 'core/null' === $block_name ) {
			return (string) $block_content;
		}

		// WooCommerce builds this block in the browser whatever is returned here.
		if ( self::is_cart_checkout_inner_block( $block_name ) ) {
			return (string) $block_content;
		}

		// The editor previews what the block it renders looks like; its inner and nested blocks keep their conditions.
		if ( ! empty( $parsed_block[ self::PREVIEW_ROOT ] ) ) {
			return (string) $block_content;
		}

		$conditions = $parsed_block['attrs'][ self::ATTRIBUTE ];

		if ( ! is_array( $conditions ) || ! isset( $conditions['setId'] ) ) {
			return '';
		}

		$set_id = $conditions['setId'];

		if ( is_string( $set_id ) && 1 === preg_match( '/^\d+$/', $set_id ) ) {
			$set_id = (int) $set_id;
		}

		if ( ! is_int( $set_id ) || $set_id <= 0 ) {
			return '';
		}

		$negate = $conditions['negate'] ?? false;

		if ( ! is_bool( $negate ) ) {
			return '';
		}

		$set = WCCC_Condition_Sets::resolve( $set_id );

		if ( null === $set ) {
			return '';
		}

		$rules = WCCC_Condition_Sets::rules( $set );

		if ( ! empty( $rules ) && ! in_array( $block_name, self::MOUNTED_AT_LOAD, true ) && WCCC_Deferred::should_defer( WCCC_Evaluator::volatility( $rules ), $set ) ) {
			// The script loads even when this render settles: the block can arrive again as a placeholder without a page load.
			WCCC_Deferred::enqueue();

			$subject = self::subject( $instance );
			$known   = WCCC_Evaluator::page_verdicts( $rules, $subject );
			$settled = WCCC_Evaluator::settle( $rules, $known );

			if ( null !== $settled ) {
				return ( $negate ? ! $settled : $settled ) ? (string) $block_content : '';
			}

			return WCCC_Deferred::placeholder(
				array(
					'k'     => 'set',
					'id'    => $set->ID,
					'n'     => $negate,
					'p'     => $subject->product ? $subject->product->get_id() : 0,
					'known' => $known,
					'h'     => (string) $block_content,
				)
			);
		}

		$matches = wccc_matches( $set, self::subject( $instance ) );

		return ( $negate ? ! $matches : $matches ) ? (string) $block_content : '';
	}

	/**
	 * Remove every conditioned block from Latest Posts output that still holds
	 * stored block markup.
	 *
	 * WordPress 6.5 prints each post's stored content there without rendering
	 * its blocks, so the render gate never sees them. The post each block
	 * belongs to is not known here, so a conditioned block is removed whether
	 * its set matches or not, with everything inside it.
	 *
	 * Each post's content is parsed on its own, so markup left open in one
	 * post ends with that post. The list markup around the posts, and a post
	 * that loses no block, are returned as they came.
	 *
	 * @param string $block_content The rendered Latest Posts block.
	 * @return string
	 */
	public static function strip_stored_conditioned_blocks( $block_content ): string {
		$block_content = (string) $block_content;

		if ( false === strpos( $block_content, '<!--' ) ) {
			return $block_content;
		}

		// A post's content sits between this wrapper and the end of its list item.
		$open  = '<div class="wp-block-latest-posts__post-full-content">';
		$close = '</div></li>';

		$segments = explode( $open, $block_content );
		$output   = array_shift( $segments );
		$piece    = null;

		foreach ( $segments as $segment ) {
			// A segment with no item end stopped at wrapper markup inside a post's own content.
			$piece = null === $piece ? $segment : $piece . $open . $segment;
			$end   = strrpos( $piece, $close );

			if ( false !== $end ) {
				$output .= $open . self::without_stored_conditions( substr( $piece, 0, $end ) ) . substr( $piece, $end );
				$piece   = null;
			}
		}

		if ( null !== $piece ) {
			$output .= $open . self::without_stored_conditions( $piece );
		}

		return $output;
	}

	/**
	 * Stored block markup with its conditioned blocks removed.
	 *
	 * @param string $content Block markup.
	 * @return string The markup as it came when no block is removed.
	 */
	private static function without_stored_conditions( string $content ): string {
		if ( false === strpos( $content, '<!--' ) ) {
			return $content;
		}

		$output  = '';
		$removed = false;

		foreach ( parse_blocks( $content ) as $block ) {
			$block = self::without_conditioned_blocks( $block, $removed );

			if ( null !== $block ) {
				$output .= serialize_block( $block );
			}
		}

		return $removed ? $output : $content;
	}

	/**
	 * A parsed block with its conditioned inner blocks removed, at any depth.
	 *
	 * A block whose attributes the parser could not decode is removed too:
	 * the parser gives null for invalid JSON, and what it carried is unknown.
	 *
	 * @param array $block   A parsed block.
	 * @param bool  $removed Set to true when a block is removed.
	 * @return array|null The block, or null when it is removed itself.
	 */
	private static function without_conditioned_blocks( array $block, bool &$removed ): ?array {
		if ( ! is_array( $block['attrs'] ?? null ) || isset( $block['attrs'][ self::ATTRIBUTE ] ) ) {
			$removed = true;

			return null;
		}

		$inner_blocks = array();
		$next         = 0;

		foreach ( $block['innerContent'] as $index => $chunk ) {
			if ( is_string( $chunk ) ) {
				continue;
			}

			$inner = isset( $block['innerBlocks'][ $next ] ) ? self::without_conditioned_blocks( $block['innerBlocks'][ $next ], $removed ) : null;
			++$next;

			if ( null === $inner ) {
				$block['innerContent'][ $index ] = '';
			} else {
				$inner_blocks[] = $inner;
			}
		}

		$block['innerBlocks'] = $inner_blocks;

		return $block;
	}

	/**
	 * The product a block's conditions are judged against.
	 *
	 * The block's postId context when that post is a product, then the global
	 * post when it is a product, then the current request.
	 *
	 * The post postId names decides, not the postType context: WooCommerce
	 * 9.0–11.1 writes the Single Product block's product into postId only, so
	 * postType is the page's.
	 *
	 * @param WP_Block|null $instance The block instance.
	 * @return WCCC_Subject
	 */
	public static function subject( $instance = null ): WCCC_Subject {
		if ( $instance instanceof WP_Block ) {
			$post_id = (int) ( $instance->context['postId'] ?? 0 );
			$product = $post_id > 0 && in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true ) ? wc_get_product( $post_id ) : null;
			if ( $product instanceof WC_Product ) {
				return new WCCC_Subject( $product );
			}
		}

		$post = get_post();

		if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
			$product = wc_get_product( $post );
			if ( $product instanceof WC_Product ) {
				return new WCCC_Subject( $product );
			}
		}

		return WCCC_Subject::from_globals();
	}

	/**
	 * Save the enclosing dispatch's preview state, and record the block name
	 * when the REST request about to run is the editor's block renderer.
	 *
	 * @param mixed           $response The response so far; returned untouched.
	 * @param array           $handler  The route handler; unused.
	 * @param WP_REST_Request $request  The request being dispatched.
	 * @return mixed
	 */
	public static function start_block_renderer( $response, $handler, $request ) {
		self::$preview_stack[] = self::$preview_root;
		self::$preview_root    = 0 === strpos( $request->get_route(), '/wp/v2/block-renderer/' ) ? (string) $request['name'] : null;

		return $response;
	}

	/**
	 * Restore the enclosing dispatch's preview state once the REST callback has run.
	 *
	 * @param mixed $response The response; returned untouched.
	 * @return mixed
	 */
	public static function end_block_renderer( $response ) {
		self::$preview_root = array_pop( self::$preview_stack );

		return $response;
	}

	/**
	 * Mark the block renderer's root block: the first top-level block of the
	 * dispatch with the route's block name. Marked once per dispatch.
	 *
	 * @param array         $parsed_block The parsed block.
	 * @param array         $source_block The unmodified parsed block; unused.
	 * @param WP_Block|null $parent_block The parent block, null at the top level.
	 * @return array The parsed block, marked when it is the root.
	 */
	public static function mark_preview_root( $parsed_block, $source_block = array(), $parent_block = null ) {
		if ( null !== self::$preview_root && null === $parent_block && is_array( $parsed_block ) && self::$preview_root === ( $parsed_block['blockName'] ?? null ) ) {
			$parsed_block[ self::PREVIEW_ROOT ] = true;
			self::$preview_root                 = null;
		}

		return $parsed_block;
	}

	/**
	 * Drop wrapper blocks from a generated excerpt of a post that carries
	 * conditions, so a hidden wrapper's inner blocks never reach it.
	 *
	 * @param string           $text The excerpt so far; blank when it will be generated.
	 * @param WP_Post|int|null $post The post.
	 * @return string The excerpt, untouched.
	 */
	public static function limit_excerpt_wrappers( $text, $post = null ) {
		$post = get_post( $post );

		if ( '' === trim( (string) $text ) && $post instanceof WP_Post && false !== strpos( $post->post_content, self::ATTRIBUTE ) ) {
			add_filter( 'excerpt_allowed_wrapper_blocks', array( __CLASS__, 'no_wrapper_blocks' ) );
		}

		return $text;
	}

	/**
	 * Restore wrapper blocks once the excerpt has been generated.
	 *
	 * @param string $text The excerpt.
	 * @return string The excerpt, untouched.
	 */
	public static function restore_excerpt_wrappers( $text ) {
		remove_filter( 'excerpt_allowed_wrapper_blocks', array( __CLASS__, 'no_wrapper_blocks' ) );

		return $text;
	}

	/**
	 * No wrapper blocks in the excerpt being generated.
	 *
	 * @return array
	 */
	public static function no_wrapper_blocks(): array {
		return array();
	}
}
