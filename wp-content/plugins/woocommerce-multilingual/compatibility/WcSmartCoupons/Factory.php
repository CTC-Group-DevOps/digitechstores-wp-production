<?php

namespace WCML\Compatibility\WcSmartCoupons;

use WCML\Compatibility\ComponentFactory;

class Factory extends ComponentFactory {

	public function create() {
		return new CouponTaxonomyRestrictions( self::getWpdb() );
	}
}
