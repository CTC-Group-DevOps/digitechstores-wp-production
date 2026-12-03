<?php

class WCML_Admin_Cookie {

	private $name;

	public function __construct( $name ) {
		$this->name = $name;
	}

	public function set_value( $value, $expiration = null ) {
		if ( null === $expiration ) {
			$expiration = time() + DAY_IN_SECONDS;
		}
		add_filter( 'woocommerce_set_cookie_options', [ $this, 'add_samesite' ], 10, 2 );
		wc_setcookie( $this->name, $value, $expiration, is_ssl() );
		remove_filter( 'woocommerce_set_cookie_options', [ $this, 'add_samesite' ], 10 );
	}

	public function add_samesite( $options, $name ) {
		if ( $this->name === $name ) {
			$options['samesite'] = 'Lax';
		}
		return $options;
	}

	public function get_value() {
		$value = null;
		if ( isset( $_COOKIE [ $this->name ] ) ) {
			$value = $_COOKIE[ $this->name ];
		}
		return $value;
	}
}
