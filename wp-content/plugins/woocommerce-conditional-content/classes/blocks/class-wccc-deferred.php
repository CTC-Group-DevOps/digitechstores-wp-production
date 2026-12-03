<?php
/**
 * Deferred evaluation: a block whose answer depends on the cart renders as an
 * empty template element carrying a sealed token. The token holds the
 * block's rendered HTML and what to evaluate, encrypted and authenticated
 * with sodium secretbox, so the page never carries the HTML in readable form.
 */
class WCCC_Deferred {

	const HANDLE = 'wccc-deferred';

	/**
	 * Whether a source with this volatility is evaluated after the page loads.
	 *
	 * Cart rules defer; visitor and page rules render now. The wccc_should_defer
	 * filter can opt a visitor source in, or a cart source out.
	 *
	 * @param string  $volatility One of WCCC_Facts::PAGE, VISITOR, CART.
	 * @param WP_Post $source     The condition set or the content block.
	 * @return bool
	 */
	public static function should_defer( string $volatility, WP_Post $source ): bool {
		return (bool) apply_filters( 'wccc_should_defer', WCCC_Facts::CART === $volatility, $volatility, $source );
	}

	/**
	 * The placeholder for a deferred block, with its script enqueued.
	 *
	 * Seals the blog ID and the rendering user ID with the payload. Inside
	 * the_content, the HTML gets the shortcodes and content tags that run
	 * after blocks render.
	 *
	 * A token over the evaluate endpoint's per-token cap would never open,
	 * so the block renders nothing and a doing-it-wrong notice names it.
	 *
	 * @param array $payload k, id, n, p, known and h.
	 * @return string The template element, or '' when the payload cannot be sealed.
	 */
	public static function placeholder( array $payload ): string {
		if ( doing_filter( 'the_content' ) ) {
			$payload['h'] = wp_filter_content_tags( do_shortcode( (string) $payload['h'] ) );
		}

		$payload['v'] = 1;
		$payload['b'] = get_current_blog_id();
		$payload['u'] = get_current_user_id();

		$token = self::seal( $payload );

		if ( '' === $token ) {
			return '';
		}

		if ( strlen( $token ) > WCCC_Evaluate_Endpoint::MAX_TOKEN ) {
			_doing_it_wrong(
				__METHOD__,
				esc_html( sprintf( 'The deferred block for %1$s %2$d is too large to evaluate and is not shown.', 'content' === ( $payload['k'] ?? '' ) ? 'content block' : 'condition set', (int) ( $payload['id'] ?? 0 ) ) ),
				'3.0.0'
			);

			return '';
		}

		self::enqueue();

		return '<template data-wccc-deferred="' . esc_attr( $token ) . '"></template>';
	}

	/**
	 * Register and enqueue the front-end script once, with its settings.
	 * Every render of a source that defers calls this, whether it prints a
	 * placeholder or settles. A REST response or a feed carries the
	 * placeholder only: neither prints scripts.
	 *
	 * WordPress 6.9 dequeues what a block enqueued when the block renders
	 * empty, as one that settles hidden does, so the script is enqueued
	 * again on wp_footer, before the footer scripts print.
	 */
	public static function enqueue(): void {
		if ( wp_is_rest_endpoint() || is_feed() ) {
			return;
		}

		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			wp_register_script(
				self::HANDLE,
				WC_Conditional_Content::plugin_url() . '/assets/js/deferred.js',
				array(),
				WC_Conditional_Content::plugin_version(),
				true
			);

			$settings = array(
				'url'      => rest_url( 'wc-conditional-content/v1/evaluate' ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'nonceUrl' => admin_url( 'admin-ajax.php?action=rest-nonce' ),
			);

			wp_add_inline_script( self::HANDLE, 'window.wcccDeferred = ' . wp_json_encode( $settings, JSON_UNESCAPED_SLASHES ) . ';', 'before' );
		}

		wp_enqueue_script( self::HANDLE );

		if ( ! has_action( 'wp_footer', array( __CLASS__, 'enqueue' ) ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'enqueue' ), 1 );
		}
	}

	/**
	 * Seal a payload: JSON, encrypted and authenticated, base64url.
	 *
	 * wp_json_encode() replaces invalid UTF-8 bytes, so HTML with a stray
	 * byte is sealed with that byte substituted.
	 *
	 * @param array $payload The payload.
	 * @return string The token; '' when the payload cannot be encoded.
	 */
	public static function seal( array $payload ): string {
		$json = wp_json_encode( $payload );

		if ( false === $json ) {
			return '';
		}

		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$raw   = $nonce . sodium_crypto_secretbox( $json, $nonce, self::key() );
		} catch ( Throwable $e ) {
			return '';
		}

		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Open a token sealed on this blog with the current key.
	 *
	 * @param mixed $token The token.
	 * @return array|null The payload; null for anything that is not a token
	 *                    this site sealed.
	 */
	public static function open( $token ): ?array {
		if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9_-]+\z/', $token ) ) {
			return null;
		}

		$raw = base64_decode( strtr( $token, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}

		try {
			$json = sodium_crypto_secretbox_open(
				substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				self::key()
			);
		} catch ( Throwable $e ) {
			return null;
		}

		if ( ! is_string( $json ) ) {
			return null;
		}

		$payload = json_decode( $json, true );

		if ( ! is_array( $payload ) || 1 !== ( $payload['v'] ?? null ) || get_current_blog_id() !== ( $payload['b'] ?? null ) ) {
			return null;
		}

		return $payload;
	}

	/**
	 * The 32-byte secretbox key, derived from the auth salt.
	 *
	 * @return string
	 */
	public static function key(): string {
		return hash_hmac( 'sha256', 'wccc-deferred-1', wp_salt( 'auth' ), true );
	}
}
