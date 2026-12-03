<?php

namespace WCML\Entities\PerLanguage;

use WCML\Options\WPML;

class ClassicEditorFields implements \IWPML_Action {

	private $engine;

	private $jobFields;

	public function __construct( SyncEngine $engine, JobFields $jobFields ) {
		$this->engine    = $engine;
		$this->jobFields = $jobFields;
	}

	public function add_hooks() {
		if ( is_admin() && ! WPML::useAte() ) {
			add_action( 'wcml_gui_additional_box_html', [ $this, 'boxHtml' ], 10, 3 );
			add_filter( 'wcml_gui_additional_box_data', [ $this, 'boxData' ], 10, 4 );
			add_action( 'wcml_update_extra_fields', [ $this, 'update' ], 10, 4 );
		}
	}

	public function boxHtml( $obj, $productId, $data ): void {
		$productId = (int) $productId;

		foreach ( $this->editorRows( $productId ) as $row ) {
			if ( isset( $row['rows']['classic_editor'] ) ) {
				$this->rowsHtml( $obj, $row, $productId, $data );
			}

			$this->metaHtml( $obj, $row, $productId, $data );
		}
	}

	private function rowsHtml( $obj, array $row, int $productId, $data ): void {
		$rows    = $this->engine->adapterFor( $row )->rows( $productId );
		$last    = count( $rows );
		$index   = 0;
		$section = null;

		foreach ( $rows as $rowId => $fields ) {
			++$index;
			$group = null;

			foreach ( JobFields::enabledFields( $row, $fields ) as $field => $spec ) {
				if ( null === $group ) {
					$group = new \WPML_Editor_UI_Field_Group( get_the_title( (int) JobFields::groupId( $row, (int) $rowId, $fields ) ), $index < $last );
				}
				$group->add_field(
					new \WPML_Editor_UI_Single_Line_Field( self::editorName( $row, (int) $rowId, $fields, (string) $field ), $spec['label'], $data, false )
				);
			}

			if ( null !== $group ) {
				if ( null === $section ) {
					$section = new \WPML_Editor_UI_Field_Section( $row['rows']['classic_editor']['section'] );
				}
				$section->add_field( $group );
			}
		}

		if ( null !== $section ) {
			$obj->add_field( $section );
		}
	}

	private function metaHtml( $obj, array $row, int $productId, $data ): void {
		if ( ! isset( $row['meta'][ Declarations::META_CLASSIC_EDITOR ] ) ) {
			return;
		}

		$section = null;

		foreach ( self::metaTranslate( $row ) as $key => $spec ) {
			$value = get_post_meta( $productId, $key, true );
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				if ( null === $section ) {
					$section = new \WPML_Editor_UI_Field_Section( $row['meta'][ Declarations::META_CLASSIC_EDITOR ]['section'] );
				}
				$section->add_field( new \WPML_Editor_UI_Single_Line_Field( $key, $spec['label'], $data, false ) );
			}
		}

		if ( null !== $section ) {
			$obj->add_field( $section );
		}
	}

	public function boxData( $data, $productId, $translation, $language ) {
		$productId = (int) $productId;
		$copyId    = is_object( $translation ) && isset( $translation->ID ) ? (int) $translation->ID : 0;

		foreach ( $this->editorRows( $productId ) as $row ) {
			if ( isset( $row['rows']['classic_editor'] ) ) {
				$adapter  = $this->engine->adapterFor( $row );
				$copyRows = $copyId ? $adapter->rows( $copyId ) : [];

				foreach ( $adapter->rows( $productId ) as $rowId => $fields ) {
					$copyRowId = $copyRows ? $adapter->copyRowIdOf( (int) $rowId, (string) $language ) : null;

					foreach ( JobFields::enabledFields( $row, $fields ) as $field => $spec ) {
						$data[ self::editorName( $row, (int) $rowId, $fields, (string) $field ) ] = [
							'original'    => isset( $fields[ $field ] ) ? $fields[ $field ] : '',
							'translation' => $copyRowId && isset( $copyRows[ $copyRowId ][ $field ] ) ? $copyRows[ $copyRowId ][ $field ] : '',
						];
					}
				}
			}

			foreach ( self::metaTranslate( $row ) as $key => $spec ) {
				$data[ $key ] = [
					'original'    => self::metaValue( $productId, $key ),
					'translation' => $copyId ? self::metaValue( $copyId, $key ) : '',
				];
			}
		}

		return $data;
	}

	public function update( $productId, $translatedId, $data, $language ): void {
		$productId = (int) $productId;
		$data      = (array) $data;

		foreach ( $this->editorRows( $productId ) as $row ) {
			$rowValues = [];

			if ( isset( $row['rows']['classic_editor'] ) ) {
				foreach ( $this->engine->adapterFor( $row )->rows( $productId ) as $rowId => $fields ) {
					foreach ( SyncEngine::rowFields( $row, 'translate' ) as $field => $spec ) {
						$key = md5( self::editorName( $row, (int) $rowId, $fields, (string) $field ) );
						if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) && '' !== (string) $data[ $key ] ) {
							$rowValues[ $rowId ][ $field ] = (string) $data[ $key ];
						}
					}
				}
			}

			$metaValues = [];
			foreach ( self::metaTranslate( $row ) as $key => $spec ) {
				$dataKey = md5( $key );
				if ( isset( $data[ $dataKey ] ) && is_scalar( $data[ $dataKey ] ) && '' !== (string) $data[ $dataKey ] ) {
					$metaValues[ $key ] = (string) $data[ $dataKey ];
				}
			}

			$this->jobFields->write( $row, $productId, (int) $translatedId, (string) $language, $rowValues, $metaValues );
		}
	}

	private function editorRows( $productId ) {
		return array_values(
			array_filter(
				$this->engine->declarationsFor( $productId ),
				function ( $row ) {
					return isset( $row['rows']['classic_editor'] )
						|| isset( $row['meta'][ Declarations::META_CLASSIC_EDITOR ] );
				}
			)
		);
	}

	private static function metaTranslate( array $row ) {
		return isset( $row['meta']['translate'] ) ? (array) $row['meta']['translate'] : [];
	}

	private static function metaValue( int $postId, string $key ): string {
		$value = get_post_meta( $postId, $key, true );

		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function editorName( array $row, int $rowId, array $fields, $field ) {
		$editor = $row['rows']['classic_editor'];
		$alias  = isset( $editor['aliases'][ $field ] ) ? $editor['aliases'][ $field ] : $field;

		return $editor['prefix'] . JobFields::groupId( $row, $rowId, $fields ) . '_' . $alias;
	}
}
