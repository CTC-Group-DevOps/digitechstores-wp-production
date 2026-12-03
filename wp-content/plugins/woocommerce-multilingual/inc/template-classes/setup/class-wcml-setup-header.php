<?php

class WCML_Setup_Header_UI extends WCML_Templates_Factory {

	private $steps;
	private $step;

	public function __construct( $steps, $step ) {
		parent::__construct();

		$this->steps = $steps;
		$this->step  = $step;
	}

	public function get_model() {

		$model = [
			/* translators: Title at the top of the setup wizard; the arrow separates the plugin name from the screen. Both are names and stay in English. */
			'title'           => __( 'WPML Multilingual & Multicurrency for WooCommerce › Setup Wizard', 'woocommerce-multilingual' ),
			'plugin_url'      => WCML_PLUGIN_URL,
			'step'            => $this->step,
			'has_handler'     => ! empty( $this->steps[ $this->step ]['handler'] ),
			'nonce'           => wp_create_nonce( $this->step ),
		];

		return $model;

	}

	protected function init_template_base_dir() {
		$this->template_paths = [
			WCML_PLUGIN_PATH . '/templates/',
		];
	}

	public function get_template() {
		return '/setup/header.php';
	}


}
