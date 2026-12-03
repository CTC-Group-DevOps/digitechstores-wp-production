<?php

use WCML\Utilities\RequestFingerprint;
use WPML\API\Sanitize;

class WCML_xDomain_Data implements \IWPML_Backend_Action, \IWPML_Frontend_Action, \IWPML_DIC_Action {

	const HANDOFF_TTL = 60;

	const LANG_FROM = 'wcml_lang_from';

	private $cookie_handler;

	public function __construct( WPML_Cookie $cookie_handler ) {
		$this->cookie_handler = $cookie_handler;
	}

	public function add_hooks() {
		add_filter( 'wpml_cross_domain_language_data', [ $this, 'pass_data_to_domain' ] );
		add_action( 'before_woocommerce_init', [ $this, 'check_request' ] );
	}

	public function pass_data_to_domain( $data ) {

		$wcml_session_id = wp_generate_password( 32, false );
		$data['wcsid']   = $wcml_session_id;
		$session_data    = [];

		$lang_from = Sanitize::stringProp( 'from_language', $_POST );
		if ( $lang_from && apply_filters( 'wpml_language_is_active', false, $lang_from ) ) {
			$data[ self::LANG_FROM ] = [
				'lang'    => $lang_from,
				'expires' => time() + self::HANDOFF_TTL,
			];
		}

		if ( isset( $_COOKIE[ 'wp_woocommerce_session_' . COOKIEHASH ] ) ) {
			$session_data['session'] = $_COOKIE[ 'wp_woocommerce_session_' . COOKIEHASH ];
		}

		if ( isset( $_COOKIE['woocommerce_cart_hash'] ) ) {
			$session_data['hash']  = $_COOKIE['woocommerce_cart_hash'];
			$session_data['items'] = $_COOKIE['woocommerce_items_in_cart'];
		}

		if ( ! empty( $session_data ) ) {
			$session_data['expires'] = time() + self::HANDOFF_TTL;
			$session_data            = ( new RequestFingerprint( false ) )->sign( $session_data );
			update_option( 'wcml_session_data_' . $wcml_session_id, $session_data );
		}

		return $data;
	}

	public static function get_lang_from( $xdomain_data ) {
		$lang_from = $xdomain_data[ self::LANG_FROM ] ?? null;

		if (
			! is_array( $lang_from )
			|| ! isset( $lang_from['lang'], $lang_from['expires'] )
			|| ! is_string( $lang_from['lang'] )
			|| time() > (int) $lang_from['expires']
			|| ! apply_filters( 'wpml_language_is_active', false, $lang_from['lang'] )
		) {
			return null;
		}

		return $lang_from['lang'];
	}

	public function check_request() {

		$xdomain_data = apply_filters( 'wpml_get_cross_domain_language_data', [] );

		if ( isset( $xdomain_data['wcsid'] ) ) {
			$this->set_session_data( $xdomain_data['wcsid'] );
		}

	}

	private function set_session_data( $wcml_session_id ) {

		$data = maybe_unserialize( get_option( 'wcml_session_data_' . $wcml_session_id ) );

		delete_option( 'wcml_session_data_' . $wcml_session_id );

		if ( empty( $data ) ) {
			return;
		}

		if ( empty( $data['expires'] ) || time() > $data['expires'] ) {
			return;
		}

		$data = ( new RequestFingerprint( false ) )->verify( $data );

		if ( null === $data ) {
			return;
		}

		$session_expiration = time() + (int) apply_filters( 'wc_session_expiration', 60 * 60 * 48 );
		$secure             = apply_filters( 'wc_session_use_secure_cookie', false );

		if ( isset( $data['session'] ) ) {
			$this->cookie_handler->set_cookie( 'wp_woocommerce_session_' . COOKIEHASH, $data['session'], $session_expiration, COOKIEPATH, COOKIE_DOMAIN, $secure );
			$_COOKIE[ 'wp_woocommerce_session_' . COOKIEHASH ] = $data['session'];
		}

		if ( isset( $data['hash'] ) ) {
			$this->cookie_handler->set_cookie( 'woocommerce_cart_hash', $data['hash'], $session_expiration, COOKIEPATH, COOKIE_DOMAIN, $secure );
			$this->cookie_handler->set_cookie( 'woocommerce_items_in_cart', $data['items'], $session_expiration, COOKIEPATH, COOKIE_DOMAIN, $secure );
			$_COOKIE['woocommerce_cart_hash']     = $data['hash'];
			$_COOKIE['woocommerce_items_in_cart'] = $data['items'];
		}

	}

}
