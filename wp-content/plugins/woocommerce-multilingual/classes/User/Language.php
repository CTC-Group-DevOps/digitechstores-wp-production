<?php

namespace WCML\User;

use function WCML\functions\getSitePress;

class Language {

	const META_KEY = 'locale';

	public static function of( int $userId ): ?string {
		$sitepress = getSitePress();
		$stored    = (string) get_user_meta( $userId, self::META_KEY, true );

		if ( '' !== $stored ) {
			$language = $sitepress->get_language_code_from_locale( $stored );
			if ( $language ) {
				return (string) $language;
			}

			if ( $sitepress->is_active_language( $stored ) ) {
				return $stored;
			}
		}

		$language = self::ofLatestOrder( $userId );
		if ( ! $language ) {
			$language = $sitepress->get_default_language();
		}

		return $language ? (string) $language : null;
	}

	private static function ofLatestOrder( int $userId ) {
		$orderIds = wc_get_orders(
			[
				'customer_id' => $userId,
				'type'        => 'shop_order',
				'limit'       => 1,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'return'      => 'ids',
			]
		);

		if ( ! is_array( $orderIds ) || ! $orderIds ) {
			return false;
		}

		$language = \WCML_Orders::getLanguage( (int) reset( $orderIds ) );

		return $language ? (string) $language : false;
	}
}
