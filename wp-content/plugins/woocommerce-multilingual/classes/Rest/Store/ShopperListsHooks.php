<?php

namespace WCML\Rest\Store;

class ShopperListsHooks implements \IWPML_Frontend_Action {

	const ROUTE_PATTERN = '#^/wc/store(?:/v\d+)?/shopper-lists(?:/|$)#';

	const META_KEY_PREFIX = '_wc_shopper_list_';

	private $readScopes = [];

	private $readingStored = false;

	public function add_hooks() {
		add_filter( 'rest_request_before_callbacks', [ $this, 'openReadScope' ], 10, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'closeReadScope' ] );
		add_filter( 'get_user_metadata', [ $this, 'listInCurrentLanguage' ], 10, 4 );
	}

	public function openReadScope( $response, $handler, $request ) {
		$this->readScopes[] = $request instanceof \WP_REST_Request
			&& in_array( $request->get_method(), [ 'GET', 'HEAD' ], true )
			&& (bool) preg_match( self::ROUTE_PATTERN, (string) $request->get_route() );

		return $response;
	}

	public function closeReadScope( $response ) {
		array_pop( $this->readScopes );

		return $response;
	}

	public function listInCurrentLanguage( $value, $userId, $metaKey, $single ) {
		if (
			null !== $value
			|| $this->readingStored
			|| ! $single
			|| ! end( $this->readScopes )
			|| ! is_string( $metaKey )
			|| 0 !== strpos( $metaKey, self::META_KEY_PREFIX )
		) {
			return $value;
		}

		$this->readingStored = true;
		$stored              = get_user_meta( $userId, $metaKey, true );
		$this->readingStored = false;

		if ( ! is_array( $stored ) || empty( $stored['items'] ) || ! is_array( $stored['items'] ) ) {
			return $value;
		}

		$language = apply_filters( 'wpml_current_language', null );
		foreach ( $stored['items'] as $key => $item ) {
			if ( is_array( $item ) ) {
				$stored['items'][ $key ] = $this->itemInLanguage( $item, $language );
			}
		}

		return [ $stored ];
	}

	private function itemInLanguage( array $item, $language ) {
		$types = [
			'product_id'   => 'product',
			'variation_id' => 'product_variation',
		];

		$translated = [];
		foreach ( $types as $field => $type ) {
			$id = isset( $item[ $field ] ) && is_int( $item[ $field ] ) ? $item[ $field ] : 0;
			if ( $id <= 0 ) {
				continue;
			}

			$translatedId = (int) apply_filters( 'wpml_object_id', $id, $type, false, $language );
			if ( $translatedId <= 0 || 'publish' !== get_post_status( $translatedId ) ) {
				return $item;
			}

			$translated[ $field ] = $translatedId;
		}

		return array_merge( $item, $translated );
	}
}
