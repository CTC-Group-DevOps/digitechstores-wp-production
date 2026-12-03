<?php

namespace WCML\TranslationPolicy;

class LegacyEditorHooks implements \IWPML_Action {

	const PRIORITY = 100;

	private $answer;

	public function __construct( callable $answer ) {
		$this->answer = $answer;
	}

	public function add_hooks() {
		add_filter( 'wpml_use_tm_editor', $this->answer, self::PRIORITY, 2 );
	}
}
