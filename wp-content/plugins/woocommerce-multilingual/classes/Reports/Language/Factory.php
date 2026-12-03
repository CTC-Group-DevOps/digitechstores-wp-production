<?php

namespace WCML\Reports\Language;

class Factory implements \IWPML_Backend_Action_Loader, \IWPML_REST_Action_Loader, \IWPML_Frontend_Action_Loader {

	public function create() {
		global $wpdb;

		return [ new Hooks( $wpdb ) ];
	}
}
