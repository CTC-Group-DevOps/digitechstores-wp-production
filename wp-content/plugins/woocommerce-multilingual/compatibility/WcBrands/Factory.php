<?php

namespace WCML\Compatibility\WcBrands;

use WCML\Compatibility\ComponentFactory;

class Factory extends ComponentFactory {

	public function create() {
		return new CouponRestrictions();
	}
}
