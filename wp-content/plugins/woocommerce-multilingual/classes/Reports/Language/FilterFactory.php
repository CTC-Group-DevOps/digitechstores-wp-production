<?php

namespace WCML\Reports\Language;

class FilterFactory implements \IWPML_Backend_Action_Loader, \IWPML_Frontend_Action_Loader, \IWPML_Deferred_Action_Loader {

	public function get_load_action() {
		return 'init';
	}

	public function create() {
		global $wpdb;

		return [ new Filter( $wpdb ) ];
	}
}
