<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use WC_Product;
use WCS_ATT_Display_Product;

class SignUpFeeDisplayStopgap implements \IWPML_Action {

	private const WCS_CALLBACK = [ 'WCS_ATT_Display_Product', 'show_single_plan_price_details' ];
	private const WCS_HOOK     = 'woocommerce_single_product_summary';
	private const WCS_PRIORITY = 11;

	private $converter;

	private $wcsAtt;

	private $active;

	public function __construct( SchemeFieldConverter $converter, WcsAtt $wcsAtt ) {
		$this->converter = $converter;
		$this->wcsAtt    = $wcsAtt;
	}

	public function add_hooks() {
		add_action( 'wp', [ $this, 'wrapForcedSingleDetails' ] );
		add_action( self::WCS_HOOK, [ $this, 'dropReRegisteredNative' ], self::WCS_PRIORITY - 1 );
	}

	public function wrapForcedSingleDetails() {
		if ( remove_action( self::WCS_HOOK, self::WCS_CALLBACK, self::WCS_PRIORITY ) ) {
			add_action( self::WCS_HOOK, [ $this, 'renderConvertedDetails' ], self::WCS_PRIORITY );
		}
	}

	public function dropReRegisteredNative() {
		remove_action( self::WCS_HOOK, self::WCS_CALLBACK, self::WCS_PRIORITY );
	}

	public function renderConvertedDetails() {
		$this->swap();

		try {
			$this->renderNative();
		} finally {
			$this->restore();
		}
	}

	protected function renderNative() {
		WCS_ATT_Display_Product::show_single_plan_price_details();
	}

	private function swap() {
		if ( ! is_product() || ! $this->converter->isSecondaryCurrency() ) {
			return;
		}

		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$scheme = $this->wcsAtt->getForcedSingleScheme( $product );

		if ( null === $scheme ) {
			return;
		}

		$converted = $this->converter->resolveSignUpFee( $scheme, $product );

		if ( null === $converted ) {
			return;
		}

		$this->active = [
			'scheme'   => $scheme,
			'original' => $scheme->get_signup_fee(),
		];

		$scheme->set_signup_fee( $converted );
	}

	private function restore() {
		if ( null === $this->active ) {
			return;
		}

		$this->active['scheme']->set_signup_fee( $this->active['original'] );
		$this->active = null;
	}
}
