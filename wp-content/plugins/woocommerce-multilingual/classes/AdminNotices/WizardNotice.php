<?php

namespace WCML\AdminNotices;

class WizardNotice extends \WCML_Menu_Wrap_Base {

	protected function get_child_model() {
		return [
			'strings'       => [
				'title' => \WCML_Admin_Menus::getWcmlLabel(),
			],
			'is_standalone' => false,
			'show_content'  => [ new \WCML_Setup_Notice_UI(), 'show' ],
		];
	}

}
