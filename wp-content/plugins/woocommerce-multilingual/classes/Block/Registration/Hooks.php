<?php

namespace WCML\Block\Registration;

use IWPML_Backend_Action;
use IWPML_Frontend_Action;
use WCML\Rest\Functions;

class Hooks implements IWPML_Backend_Action, IWPML_Frontend_Action {

	public function add_hooks() {
		add_filter( 'woocommerce_should_register_blocks', [ $this, 'shouldRegister' ] );
	}

	public function shouldRegister( $shouldRegister ) {
		return (bool) $shouldRegister || $this->isRequestWhereWpmlReadsBlocks();
	}

	private function isRequestWhereWpmlReadsBlocks() {
		return wp_doing_cron() || wp_doing_ajax() || Functions::isRestApiRequest();
	}
}
