<?php

namespace WCML\Entities\OneRecord;

class TranslateEverythingKinds implements \IWPML_Action {

	private $rows;

	public function __construct( array $rows ) {
		$this->rows = $rows;
	}

	public function add_hooks() {
		add_filter( 'wpml_active_string_package_kinds', [ $this, 'registerKinds' ] );
	}

	public function registerKinds( $kinds ) {
		$kinds = is_array( $kinds ) ? $kinds : [];

		foreach ( $this->rows as $row ) {
			if ( isset( $kinds[ $row['id'] ] ) || ! Declarations::isActive( $row ) ) {
				continue;
			}

			$kinds[ $row['id'] ] = [
				'title'  => $row['label'],
				'plural' => isset( $row['plural'] ) ? $row['plural'] : $row['label'],
				'slug'   => $row['id'],
			];
		}

		return $kinds;
	}
}
