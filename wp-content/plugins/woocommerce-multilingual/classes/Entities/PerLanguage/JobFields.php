<?php

namespace WCML\Entities\PerLanguage;

use WCML\TranslationJob\Hooks as TranslationJobHooks;
use WPML\FP\Obj;
use WPML\FP\Str;

class JobFields implements \IWPML_Action {

	const GROUP_LINKED_PRODUCTS = 'linked_products';

	private $engine;

	private $encode;

	public function __construct( SyncEngine $engine, ?callable $encode = null ) {
		$this->engine = $engine;
		$this->encode = $encode;
	}

	public function add_hooks() {
		add_filter( 'wpml_tm_translation_job_data', [ $this, 'addJobFields' ], 10, 2 );
		add_filter( 'wpml_tm_adjust_translation_fields', [ $this, 'adjustFields' ], 10, 2 );
		add_action( 'wpml_pro_translation_completed', [ $this, 'completed' ], 20, 3 );
	}

	public function addJobFields( $package, $post ) {
		if ( ! is_object( $post ) || ! isset( $post->ID, $post->post_type ) || 'product' !== $post->post_type ) {
			return $package;
		}

		$postId = (int) $post->ID;

		foreach ( $this->engine->declarationsFor( $postId ) as $row ) {
			if ( isset( $row['rows'] ) ) {
				foreach ( $this->engine->adapterFor( $row )->rows( $postId ) as $rowId => $fields ) {
					foreach ( self::enabledFields( $row, $fields ) as $field => $spec ) {
						$value = isset( $fields[ $field ] ) && is_scalar( $fields[ $field ] ) ? (string) $fields[ $field ] : '';
						if ( '' !== $value ) {
							$package['contents'][ self::jobFieldName( $row, (int) $rowId, $fields, $field ) ] = $this->jobField( $value );
						}
					}
				}
			}

			foreach ( self::metaTranslate( $row ) as $key => $spec ) {
				$value = get_post_meta( $postId, $key, true );
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$package['contents'][ $key ] = $this->jobField( (string) $value );
				}
			}
		}

		return $package;
	}

	public function adjustFields( $fields, $job = null ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		$declarations = $this->engine->activeDeclarations();

		foreach ( $fields as $index => $field ) {
			$type = (string) Obj::prop( 'field_type', $field );

			foreach ( $declarations as $row ) {
				$adjusted = $this->adjustRowField( $row, $field, $type );
				if ( null === $adjusted ) {
					$adjusted = $this->adjustMetaField( $row, $field, $type );
				}
				if ( null !== $adjusted ) {
					$fields[ $index ] = $adjusted;
					break;
				}
			}
		}

		return $fields;
	}

	public function completed( $translatedId, $fields, $job ) {
		if ( ! is_object( $job ) || ! isset( $job->original_doc_id, $job->language_code ) ) {
			return;
		}

		if ( ! Str::startsWith( 'post_', (string) Obj::prop( 'original_post_type', $job ) ) ) {
			return;
		}

		$originalId = (int) $job->original_doc_id;
		if ( 'product' !== get_post_type( $originalId ) ) {
			return;
		}

		$fields = (array) $fields;

		foreach ( $this->engine->declarationsFor( $originalId ) as $row ) {
			$rowValues = [];
			if ( isset( $row['rows'] ) ) {
				foreach ( $this->engine->adapterFor( $row )->rows( $originalId ) as $rowId => $rowFields ) {
					foreach ( SyncEngine::rowFields( $row, 'translate' ) as $field => $spec ) {
						$value = Obj::path( [ self::jobFieldName( $row, (int) $rowId, $rowFields, (string) $field ), 'data' ], $fields );
						if ( is_scalar( $value ) && '' !== (string) $value ) {
							$rowValues[ $rowId ][ $field ] = (string) $value;
						}
					}
				}
			}

			$metaValues = [];
			foreach ( self::metaTranslate( $row ) as $key => $spec ) {
				$value = Obj::path( [ $key, 'data' ], $fields );
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$metaValues[ $key ] = (string) $value;
				}
			}

			$this->write( $row, $originalId, (int) $translatedId, (string) $job->language_code, $rowValues, $metaValues );
		}
	}

	public function write( array $row, int $originalId, int $copyId, string $language, array $rowValues, array $metaValues ) {
		if ( $copyId < 1 || $copyId === $originalId ) {
			return;
		}

		$this->engine->syncOne( $row, $originalId, $copyId, $language );

		if ( $rowValues && isset( $row['rows'] ) ) {
			$adapter      = $this->engine->adapterFor( $row );
			$originalRows = $adapter->rows( $originalId );
			$translate    = SyncEngine::rowFields( $row, 'translate' );

			foreach ( $rowValues as $rowId => $values ) {
				$copyRowId = $adapter->copyRowIdOf( (int) $rowId, $language );
				if ( ! $copyRowId ) {
					continue;
				}

				$changes = [];
				foreach ( $values as $field => $value ) {
					$changes[ $field ] = $value;

					$when = isset( $translate[ $field ]['when'] ) ? $translate[ $field ]['when'] : null;
					if ( $when && isset( $originalRows[ $rowId ][ $when ] ) ) {
						$changes[ $when ] = $originalRows[ $rowId ][ $when ];
					}
				}

				$adapter->updateRow( $copyRowId, $changes );
			}

			$adapter->flush( $copyId );
		}

		foreach ( $metaValues as $key => $value ) {
			update_post_meta( $copyId, $key, $value );
		}
	}

	public static function enabledFields( array $row, array $fields ) {
		$enabled = [];

		foreach ( SyncEngine::rowFields( $row, 'translate' ) as $field => $spec ) {
			$when = isset( $spec['when'] ) ? $spec['when'] : null;
			if ( null === $when || ( isset( $fields[ $when ] ) && 'yes' === $fields[ $when ] ) ) {
				$enabled[ $field ] = $spec;
			}
		}

		return $enabled;
	}

	public static function groupId( array $row, int $rowId, array $fields ) {
		$groupField = SyncEngine::groupField( $row );

		return null !== $groupField && isset( $fields[ $groupField ] ) ? (string) $fields[ $groupField ] : (string) $rowId;
	}

	private static function jobFieldName( array $row, int $rowId, array $fields, $field ) {
		return $row['rows']['job_prefix'] . self::groupId( $row, $rowId, $fields ) . ':' . $rowId . ':' . $field;
	}

	private static function metaTranslate( array $row ) {
		return isset( $row['meta']['translate'] ) ? (array) $row['meta']['translate'] : [];
	}

	private function adjustRowField( array $row, $field, $type ) {
		if ( ! isset( $row['rows'] ) || ! Str::startsWith( $row['rows']['job_prefix'], $type ) ) {
			return null;
		}

		$parts = explode( ':', (string) substr( $type, strlen( $row['rows']['job_prefix'] ) ) );
		if ( 3 !== count( $parts ) ) {
			return null;
		}

		list( $groupId, $rowId, $name ) = $parts;
		$translate                      = SyncEngine::rowFields( $row, 'translate' );
		if ( ! isset( $translate[ $name ]['label'] ) ) {
			return null;
		}

		$label = $row['rows']['label'];
		$group = $groupId . ':' . $rowId . '/' . strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', $label ) );

		$field['title']           = $translate[ $name ]['label'];
		$field['group']           = TranslationJobHooks::getTopLevelGroup();
		$field['group'][ $group ] = $label;

		return $field;
	}

	private function adjustMetaField( array $row, $field, $type ) {
		$translate = self::metaTranslate( $row );
		if ( ! isset( $translate[ $type ]['label'] ) ) {
			return null;
		}

		$field['title'] = $translate[ $type ]['label'];
		$field['group'] = TranslationJobHooks::getTopLevelGroup();
		if ( isset( $translate[ $type ]['group'] ) && self::GROUP_LINKED_PRODUCTS === $translate[ $type ]['group'] ) {
			$field['group'][ TranslationJobHooks::LINKED_PRODUCTS_GROUP ] = TranslationJobHooks::LINKED_PRODUCTS_GROUP_LABEL;
		}

		return $field;
	}

	private function jobField( $value ) {
		if ( null === $this->encode ) {
			$this->encode = [ new \WPML_Element_Translation_Package(), 'encode_field_data' ];
		}

		return [
			'translate' => 1,
			'data'      => call_user_func( $this->encode, $value ),
			'format'    => 'base64',
		];
	}
}
