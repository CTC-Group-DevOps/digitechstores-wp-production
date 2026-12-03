<?php

use WCML\Templates\PhpTemplate;

abstract class WCML_Templates_Factory {

	protected $template_paths;

	public function __construct() {
		$this->init_template_base_dir();
	}

	abstract protected function init_template_base_dir();

	abstract public function get_template();

	abstract public function get_model();

	public function get_view( $template = null, $model = null ) {
		if ( null === $template ) {
			$template = $this->get_template();
		}

		if ( null === $model ) {
			$model = $this->get_model();
		}

		$this->before_render();

		return PhpTemplate::render( $template, $model, (array) $this->template_paths );
	}

	public function show( $template = null, $model = null ) {
		echo $this->get_view( $template, $model );
	}

	protected function before_render() {
	}
}
