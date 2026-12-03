<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

interface PlanPricesContext {

	const FIELDS = [ 'regular_price', 'sale_price', 'sign_up_fee' ];

	const MODE_INHERIT = 'inherit';

	public function id();

	public function capability();

	public function currencies();

	public function plans();

	public function usesStorewide();

	public function isManual( $planId );

	public function value( $planId, $field, $currency );

	public function save( array $plans );
}
