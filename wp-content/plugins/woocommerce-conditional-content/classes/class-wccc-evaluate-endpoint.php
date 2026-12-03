<?php
/**
 * The evaluate endpoint: one batched request for every deferred block on a
 * page. Each sealed token is opened, its visitor and cart rules are decided
 * against the real session, and its sealed HTML comes back only for a match.
 */
class WCCC_Evaluate_Endpoint {

	const NAMESPACE = 'wc-conditional-content/v1';

	/**
	 * Largest request body read, in bytes.
	 */
	const MAX_BODY = 8 * MB_IN_BYTES;

	/**
	 * Largest token opened, in bytes.
	 */
	const MAX_TOKEN = 512 * KB_IN_BYTES;

	/**
	 * Hook the route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * Register POST /wc-conditional-content/v1/evaluate.
	 */
	public static function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/evaluate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'evaluate' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'tokens' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'minItems' => 1,
						'maxItems' => 100,
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Decide every token in the request, in request order.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error { results: [ { match, html? } ] }, index-aligned with tokens.
	 */
	public static function evaluate( WP_REST_Request $request ) {
		if ( self::rate_limited() ) {
			return new WP_Error( 'wccc_rate_limited', __( 'Too many requests.', 'wc_conditional_content' ), array( 'status' => 429 ) );
		}

		if ( self::request_size( $request ) > self::MAX_BODY ) {
			return new WP_Error( 'wccc_body_too_large', __( 'The request is too large.', 'wc_conditional_content' ), array( 'status' => 413 ) );
		}

		// WooCommerce loads the cart only for front-end and Store API requests,
		// and after wp_loaded the session's items load only inside get_cart().
		if ( function_exists( 'WC' ) ) {
			if ( null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			}

			if ( WC()->cart ) {
				WC()->cart->get_cart();
			}
		}

		$results = array();

		foreach ( (array) $request['tokens'] as $token ) {
			$results[] = self::evaluate_token( $token );
		}

		$response = rest_ensure_response( array( 'results' => $results ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Decide one token for the current session.
	 *
	 * @param mixed $token The sealed token.
	 * @return array array( 'match' => true, 'html' => string ), or array( 'match' => false ).
	 */
	public static function evaluate_token( $token ): array {
		$no_match = array( 'match' => false );

		if ( ! is_string( $token ) || strlen( $token ) > self::MAX_TOKEN ) {
			return $no_match;
		}

		$payload = WCCC_Deferred::open( $token );

		if ( null === $payload ) {
			return $no_match;
		}

		// A token rendered for a logged-in user holds what that user may see.
		$user = (int) ( $payload['u'] ?? 0 );
		if ( 0 !== $user && get_current_user_id() !== $user ) {
			return $no_match;
		}

		$known = is_array( $payload['known'] ?? null ) ? $payload['known'] : array();
		$p     = (int) ( $payload['p'] ?? 0 );

		$product = $p > 0 ? wc_get_product( $p ) : null;
		$product = $product instanceof WC_Product ? $product : null;
		$subject = new WCCC_Subject( $product );

		$had_post      = array_key_exists( 'post', $GLOBALS );
		$had_product   = array_key_exists( 'product', $GLOBALS );
		$saved_post    = $had_post ? $GLOBALS['post'] : null;
		$saved_product = $had_product ? $GLOBALS['product'] : null;

		// Third-party rules read the product globals.
		$GLOBALS['post']    = $product ? get_post( $product->get_id() ) : null;
		$GLOBALS['product'] = $product;

		try {
			$show = self::decide( $payload, $subject, $known );
		} finally {
			if ( $had_post ) {
				$GLOBALS['post'] = $saved_post;
			} else {
				unset( $GLOBALS['post'] );
			}

			if ( $had_product ) {
				$GLOBALS['product'] = $saved_product;
			} else {
				unset( $GLOBALS['product'] );
			}
		}

		if ( ! $show ) {
			return $no_match;
		}

		return array(
			'match' => true,
			'html'  => (string) ( $payload['h'] ?? '' ),
		);
	}

	/**
	 * Whether the token's source shows for this session.
	 *
	 * @param array        $payload The opened token.
	 * @param WCCC_Subject $subject The sealed product.
	 * @param array        $known   Page verdicts decided at render.
	 * @return bool
	 */
	private static function decide( array $payload, WCCC_Subject $subject, array $known ): bool {
		$id = $payload['id'] ?? 0;

		switch ( $payload['k'] ?? '' ) {
			case 'set':
				$set   = WCCC_Condition_Sets::resolve( is_int( $id ) ? $id : 0 );
				$rules = $set ? WCCC_Condition_Sets::rules( $set ) : null;

				if ( empty( $rules ) ) {
					return false;
				}

				$matches = WCCC_Evaluator::evaluate( $rules, $subject, $known );

				return ! empty( $payload['n'] ) ? ! $matches : $matches;

			case 'content':
				$post = WCCC_Content_Block::content_post( $id );

				if ( null === $post ) {
					return false;
				}

				return (bool) apply_filters(
					'woocommerce_conditional_content_get_should_display',
					WCCC_Evaluator::evaluate( get_post_meta( $post->ID, 'wccc_rule', true ), $subject, $known ),
					$post
				);
		}

		return false;
	}

	/**
	 * The size of the request: the raw body, or the tokens themselves when
	 * they arrived another way (form fields, the query string), whichever
	 * is larger.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return int Bytes.
	 */
	private static function request_size( WP_REST_Request $request ): int {
		$tokens = 0;

		foreach ( (array) $request['tokens'] as $token ) {
			if ( is_string( $token ) ) {
				$tokens += strlen( $token );
			}
		}

		return max( strlen( (string) $request->get_body() ), $tokens );
	}

	/**
	 * Count this request against the client's window. A request over the
	 * limit is refused without being counted.
	 *
	 * The client is the user when logged in, else the address from
	 * client_ip() as the wccc_evaluate_client_ip filter gives it.
	 *
	 * @return bool True when the client is over its limit.
	 */
	private static function rate_limited(): bool {
		$limit    = (array) apply_filters(
			'wccc_evaluate_rate_limit',
			array(
				'requests' => 60,
				'window'   => 60,
			)
		);
		$requests = (int) ( $limit['requests'] ?? 60 );
		$window   = max( 1, (int) ( $limit['window'] ?? 60 ) );

		if ( $requests <= 0 ) {
			return false;
		}

		$user   = get_current_user_id();
		$client = $user ? 'user:' . $user : 'ip:' . (string) apply_filters( 'wccc_evaluate_client_ip', self::client_ip() );
		$key    = 'wccc_rl_' . wp_hash( $client );

		if ( wp_using_ext_object_cache() ) {
			$count = wp_cache_get( $key, 'wccc_rate_limit' );

			if ( false !== $count && (int) $count >= $requests ) {
				return true;
			}

			wp_cache_add( $key, 0, 'wccc_rate_limit', $window );
			$count = wp_cache_incr( $key, 1, 'wccc_rate_limit' );

			// Evicted between add and incr: this request starts a new window.
			if ( false === $count ) {
				wp_cache_set( $key, 1, 'wccc_rate_limit', $window );
				$count = 1;
			}

			return (int) $count > $requests;
		}

		$now   = time();
		$entry = get_transient( $key );

		if ( ! is_array( $entry ) || ! isset( $entry['start'], $entry['count'] ) || (int) $entry['start'] + $window <= $now ) {
			$entry = array(
				'start' => $now,
				'count' => 0,
			);
		}

		if ( (int) $entry['count'] >= $requests ) {
			return true;
		}

		++$entry['count'];
		set_transient( $key, $entry, max( 1, (int) $entry['start'] + $window - $now ) );

		return $entry['count'] > $requests;
	}

	/**
	 * The guest's address. When WooCommerce's Store API rate-limit options
	 * turn on proxy support, the proxy-aware address WooCommerce reads from
	 * the forwarding headers; otherwise REMOTE_ADDR, which a client cannot set.
	 *
	 * @return string
	 */
	private static function client_ip(): string {
		/** This filter is documented in woocommerce/src/StoreApi/Utilities/RateLimits.php */
		$options = (array) apply_filters(
			'woocommerce_store_api_rate_limit_options',
			array(
				'enabled'       => false,
				'proxy_support' => false,
				'limit'         => 25,
				'seconds'       => 10,
			)
		);

		if ( ! empty( $options['proxy_support'] ) && class_exists( 'WC_Geolocation' ) ) {
			return (string) WC_Geolocation::get_ip_address();
		}

		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
