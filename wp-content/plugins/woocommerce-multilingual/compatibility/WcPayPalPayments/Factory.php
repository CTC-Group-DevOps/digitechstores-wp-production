<?php

namespace WCML\Compatibility\WcPayPalPayments;

use WCML\Compatibility\ComponentFactory;

class Factory extends ComponentFactory {

	public function create() {
		return new MultilingualHooks();
	}
}
