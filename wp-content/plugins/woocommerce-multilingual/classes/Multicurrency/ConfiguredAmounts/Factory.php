<?php

namespace WCML\MultiCurrency\ConfiguredAmounts;

use WCML\Compatibility\ComponentFactory;
use WCML\StandAlone\IStandAloneAction;

class Factory extends ComponentFactory implements IStandAloneAction {

	public function create() {
		return [
			new OptionAdapter( Declarations::all() ),
		];
	}
}
