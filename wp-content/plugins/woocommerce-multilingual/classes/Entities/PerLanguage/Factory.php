<?php

namespace WCML\Entities\PerLanguage;

class Factory implements \IWPML_Backend_Action_Loader, \IWPML_Frontend_Action_Loader {

	public function create() {
		$engine    = new SyncEngine();
		$jobFields = new JobFields( $engine );

		return [
			$engine,
			$jobFields,
			new ClassicEditorFields( $engine, $jobFields ),
		];
	}
}
