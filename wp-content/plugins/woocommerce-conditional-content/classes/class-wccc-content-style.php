<?php
/**
 * Style presets: the Style, Tone and Color a merchant picks for a content block
 * on its edit screen, stored in the block's _wccc_settings meta, and applied to
 * the wrapper every placement renders.
 *
 * The classes are added to the rendered wrapper rather than written by the
 * template, so a theme's copy of contentblock.php that still outputs the
 * standard wrapper is styled too.
 */
class WCCC_Content_Style {

	const HANDLE = 'wccc-content-styles';

	const STYLES = array( 'notice', 'outline', 'callout', 'banner' );

	const TONES = array( 'info', 'success', 'warning', 'custom' );

	/**
	 * Hook the editor stylesheet, for the block editor and the Elementor editor's preview frame.
	 */
	public static function register(): void {
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue_editor_style' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Allow-list a style, a tone and a colour.
	 *
	 * Anything that is not an allowed value is the default: '' for the style
	 * and the tone, '' for a colour that is not a hex colour.
	 *
	 * @param mixed $style Style.
	 * @param mixed $tone  Tone.
	 * @param mixed $color Colour.
	 * @return array style, tone and color.
	 */
	public static function sanitize( $style, $tone, $color ): array {
		$color = is_string( $color ) ? sanitize_hex_color( $color ) : '';

		return array(
			'style' => is_string( $style ) && in_array( $style, self::STYLES, true ) ? $style : '',
			'tone'  => is_string( $tone ) && in_array( $tone, self::TONES, true ) ? $tone : '',
			'color' => is_string( $color ) ? $color : '',
		);
	}

	/**
	 * The style a content block renders with.
	 *
	 * @param int $post_id Content block ID.
	 * @return array|null style, tone and color; null when the block has no style.
	 *                    A tone of custom with no valid colour reads as no tone.
	 */
	public static function for_post( int $post_id ): ?array {
		$settings = maybe_unserialize( get_post_meta( $post_id, '_wccc_settings', true ) );

		if ( ! is_array( $settings ) ) {
			return null;
		}

		$clean = self::sanitize( $settings['style'] ?? '', $settings['tone'] ?? '', $settings['color'] ?? '' );

		if ( '' === $clean['style'] ) {
			return null;
		}

		if ( 'custom' === $clean['tone'] && '' === $clean['color'] ) {
			$clean['tone'] = '';
		}

		return $clean;
	}

	/**
	 * Render a content block through its template, styled when it has a style.
	 *
	 * @param WP_Post $content The content block.
	 * @return string
	 */
	public static function render( WP_Post $content ): string {
		$elementor = self::unbind_elementor();

		$html = wc_get_template_html( 'contentblock.php', array( 'content' => $content ), 'woocommerce-conditional-content', WC_Conditional_Content::plugin_path() . '/templates/' );

		self::rebind_elementor( $elementor );

		$style = self::for_post( $content->ID );

		return null === $style ? $html : self::apply( $html, $style, $content->ID );
	}

	/**
	 * Unbind Elementor's the_content filters while a content block renders.
	 *
	 * On a page built with Elementor, one swaps any content passed through
	 * the_content for that page's content. In the Elementor editor, two more
	 * swap it for the editor's canvas or a Theme Builder placeholder.
	 *
	 * @return array The filters unbound, for rebind_elementor(); empty when
	 *               Elementor is not active or none is bound.
	 */
	public static function unbind_elementor(): array {
		global $wp_filter;

		if ( ! did_action( 'elementor/loaded' ) || empty( $wp_filter['the_content']->callbacks ) ) {
			return array();
		}

		$unbound = array();

		foreach ( $wp_filter['the_content']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];

				if ( ! is_array( $function ) || ! is_object( $function[0] ) || ! in_array( $function[1], array( 'apply_builder_in_content', 'builder_wrapper' ), true ) ) {
					continue;
				}

				$class = get_class( $function[0] );
				if ( 0 === strpos( $class, 'Elementor\\' ) || 0 === strpos( $class, 'ElementorPro\\' ) ) {
					$unbound[] = array( $function, $priority );
				}
			}
		}

		foreach ( $unbound as $filter ) {
			remove_filter( 'the_content', $filter[0], $filter[1] );
		}

		return $unbound;
	}

	/**
	 * Bind the filters unbind_elementor() unbound, at the priorities they had.
	 *
	 * @param array $unbound What unbind_elementor() returned.
	 */
	public static function rebind_elementor( array $unbound ): void {
		foreach ( $unbound as $filter ) {
			add_filter( 'the_content', $filter[0], $filter[1] );
		}
	}

	/**
	 * Add the style classes to the wrapper in rendered output, and load the
	 * stylesheet when it is there.
	 *
	 * @param string $html  Rendered content block.
	 * @param array  $style   style, tone and color, as for_post() returns them.
	 * @param int    $post_id The content block the output belongs to.
	 * @return string The HTML; unchanged when it has no wrapper for that content block.
	 */
	public static function apply( string $html, array $style, int $post_id ): string {
		$tags = new WP_HTML_Tag_Processor( $html );

		if ( ! $tags->next_tag( array( 'tag_name' => 'div', 'class_name' => 'wccc-content-block-' . $post_id ) ) ) {
			return $html;
		}

		$tags->add_class( 'wccc-style' );
		$tags->add_class( 'wccc-style-' . $style['style'] );

		if ( 'custom' === $style['tone'] ) {
			$existing = $tags->get_attribute( 'style' );
			$existing = is_string( $existing ) && '' !== trim( $existing ) ? rtrim( trim( $existing ), ';' ) . ';' : '';
			$on_tone  = 'banner' === $style['style'] && '#fff' !== self::on_tone( $style['color'] ) ? ';--wccc-on-tone:' . self::on_tone( $style['color'] ) : '';
			$tags->set_attribute( 'style', $existing . '--wccc-tone:' . $style['color'] . $on_tone );
		} elseif ( '' !== $style['tone'] ) {
			$tags->add_class( 'wccc-tone-' . $style['tone'] );
		}

		self::enqueue();

		return $tags->get_updated_html();
	}

	/**
	 * The text colour for a banner of this colour: white, unless white text
	 * would have a WCAG contrast ratio below 4.5:1 against it.
	 *
	 * @param string $hex A hex colour, 3 or 6 digits, as sanitize_hex_color() returns it.
	 * @return string '#fff' or '#111'.
	 */
	public static function on_tone( string $hex ): string {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$luminance = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$channel    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$luminance += $weight * ( $channel <= 0.04045 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 ) );
		}

		return 1.05 / ( $luminance + 0.05 ) < 4.5 ? '#111' : '#fff';
	}

	/**
	 * Enqueue the stylesheet for a page view.
	 *
	 * WordPress 6.9 dequeues what a block enqueued when the block renders
	 * empty, as a deferred block that settles hidden does, so it is enqueued
	 * again on wp_footer, before the footer styles print.
	 */
	public static function enqueue(): void {
		if ( wp_is_rest_endpoint() || is_feed() ) {
			return;
		}

		wp_enqueue_style( self::HANDLE, self::url(), array(), WC_Conditional_Content::plugin_version() );

		if ( ! has_action( 'wp_footer', array( __CLASS__, 'enqueue' ) ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'enqueue' ), 1 );
		}
	}

	/**
	 * Enqueue the stylesheet for a content block that can arrive on this page
	 * as a placeholder, when the block has a style.
	 *
	 * @param int $post_id Content block ID.
	 */
	public static function enqueue_for_post( int $post_id ): void {
		if ( null !== self::for_post( $post_id ) ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueue the stylesheet in the block editor, so the block's preview is styled.
	 * enqueue_block_assets reaches the iframed canvas; the front end gets nothing here.
	 */
	public static function enqueue_editor_style(): void {
		if ( is_admin() ) {
			wp_enqueue_style( self::HANDLE, self::url(), array(), WC_Conditional_Content::plugin_version() );
		}
	}

	/**
	 * The stylesheet URL.
	 *
	 * @return string
	 */
	public static function url(): string {
		return WC_Conditional_Content::plugin_url() . '/assets/css/content-styles.css';
	}
}
