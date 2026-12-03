<?php

namespace WCML\Email;

use WCML\User\Language;

class LanguageResolver {

	const FILTER_OBJECT_LANGUAGE = 'wcml_email_object_language';

	public static function resolve( \WC_Email $email ): ?string {
		$object = $email->object;

		if ( $object instanceof \WC_Abstract_Order ) {
			return self::ofOrder( $object );
		}

		if ( $object instanceof \WP_User ) {
			return Language::of( (int) $object->ID );
		}

		if ( is_array( $object ) && isset( $object['ID'] ) ) {
			return self::code( \WCML_Orders::getLanguage( $object['ID'] ) );
		}

		if ( $object instanceof \Automattic\WooCommerce\Internal\StockNotifications\Notification ) {
			return self::ofPost( (int) $object->get_product_id() );
		}

		return self::code( apply_filters( self::FILTER_OBJECT_LANGUAGE, null, $object, $email ) );
	}

	private static function ofOrder( \WC_Abstract_Order $order ): ?string {
		$language = \WCML_Orders::getLanguage( $order->get_id() );

		if ( ! $language && $order instanceof \WC_Subscription && $order->get_parent_id() ) {
			$language = \WCML_Orders::getLanguage( $order->get_parent_id() );
		}

		return self::code( $language );
	}

	private static function ofPost( int $postId ): ?string {
		if ( ! $postId ) {
			return null;
		}

		return self::code(
			apply_filters( 'wpml_element_language_code', null, [ 'element_id' => $postId, 'element_type' => get_post_type( $postId ) ] )
		);
	}

	private static function code( $language ): ?string {
		return is_string( $language ) && '' !== $language ? $language : null;
	}
}
