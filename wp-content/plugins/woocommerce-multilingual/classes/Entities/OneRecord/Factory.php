<?php

namespace WCML\Entities\OneRecord;

use WCML\Compatibility\ComponentFactory;

class Factory extends ComponentFactory {

	public function create() {
		if ( ! defined( 'WPML_ST_VERSION' ) ) {
			return [];
		}

		$rows      = Declarations::all();
		$registrar = new Registrar( $rows );
		$handlers  = [
			$registrar,
			new Display( $rows ),
			new TranslateEverythingKinds( $rows ),
		];

		if ( is_admin() ) {
			global $sitepress;

			$handlers[] = new Migration\TranslatedPlans(
				$rows,
				$registrar,
				self::getWpdb(),
				$sitepress,
				function_exists( 'wpml_get_admin_notices' ) ? wpml_get_admin_notices() : null,
				function () {
					return function_exists( 'wc_memberships' ) ? wc_memberships()->get_rules_instance() : null;
				}
			);
		}

		return $handlers;
	}
}
