<?php

namespace WCML\Compatibility\WcProductAddons;

class ExistingGlobalAddonsHooks implements \IWPML_Action {

	const OPTION = 'wcml_product_addons_existing_global_strings_registered';

	private $productAddons;

	public function __construct( \WCML_Product_Addons $productAddons ) {
		$this->productAddons = $productAddons;
	}

	public function add_hooks() {
		if ( false === get_option( self::OPTION ) ) {
			add_action( 'admin_init', [ $this, 'registerOnce' ] );
		}
		add_action( 'deactivated_plugin', [ $this, 'forgetRegistration' ] );
	}

	public function registerOnce() {
		foreach ( $this->getGlobalAddonIds() as $globalAddonId ) {
			$this->productAddons->register_addons_strings(
				0,
				$globalAddonId,
				SharedHooks::ADDONS_OPTION_KEY,
				SharedHooks::getProductAddons( $globalAddonId )
			);
		}

		add_option( self::OPTION, 1 );
	}

	public function forgetRegistration() {
		delete_option( self::OPTION );
	}

	private function getGlobalAddonIds() {
		return array_map(
			'intval',
			get_posts(
				[
					'post_type'        => 'global_product_addon',
					'post_status'      => 'any',
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => true,
				]
			)
		);
	}
}
