<?php

namespace WCML\Compatibility\WcDeposits;

use WCML\MultiCurrency\ConfiguredAmount;

class MulticurrencyHooks implements \IWPML_Action {

	const CONTEXT_FIXED_DEPOSIT = 'woocommerce-deposits/fixed-amount';

	private $multiCurrency;

	public function __construct( \WCML_Multi_Currency $multiCurrency ) {
		$this->multiCurrency = $multiCurrency;
	}

	public function add_hooks() {
		if ( $this->multiCurrency->load_filters ) {
			add_filter( 'woocommerce_deposits_fixed_deposit_amount', [ $this, 'convertFixedDepositAmount' ] );
		}
	}

	public function convertFixedDepositAmount( $amount ) {
		return ConfiguredAmount::convert( $amount, self::CONTEXT_FIXED_DEPOSIT );
	}

}
