<?php

use WCML\Templates\PhpTemplate;

class WCML_Currencies_Dropdown_UI {

	const TEMPLATE = 'currencies-dropdown.php';

	private $template_paths;

	public function __construct( array $template_paths ) {
		$this->template_paths = $template_paths;
	}

	public function get( $active_currencies, $selected_currency ) {
		$model = [
			'active_currencies' => $active_currencies,
			'selected_currency' => $selected_currency,
		];

		return PhpTemplate::render( self::TEMPLATE, $model, $this->template_paths );
	}

}
