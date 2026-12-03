<?php

namespace WCML\User;

use IWPML_Frontend_Action;
use IWPML_REST_Action;
use WPML\LIB\WP\Hooks as WpHooks;
use function WCML\functions\getSitePress;
use function WPML\FP\spreadArgs;

class Hooks implements IWPML_Frontend_Action, IWPML_REST_Action {

	const PRIORITY_BEFORE_NEW_ACCOUNT_EMAIL = 1;

	public function add_hooks() {
		WpHooks::onAction( 'woocommerce_created_customer', self::PRIORITY_BEFORE_NEW_ACCOUNT_EMAIL, 1 )
			->then( spreadArgs( [ $this, 'setCustomerProfileLanguage' ] ) );

		WpHooks::onAction( 'woocommerce_save_account_details', 10, 1 )
			->then( spreadArgs( [ $this, 'setCustomerProfileLanguage' ] ) );
	}

	public function setCustomerProfileLanguage( $userId ) {
		$sitepress = getSitePress();
		$locale    = (string) $sitepress->get_locale( $sitepress->get_current_language() );

		if ( '' === $locale ) {
			return null;
		}

		return wp_update_user(
			[
				'ID'     => $userId,
				'locale' => $locale,
			]
		);
	}
}
