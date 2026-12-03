<?php

namespace WCML\Entities\OneRecord;

use WCML\TranslationGroup\ReadContext;

class Display implements \IWPML_Action {

	private static $suspended = false;

	private static $reading = [];

	private $rows;

	public function __construct( array $rows ) {
		$this->rows = $rows;
	}

	public function add_hooks() {
		$hasMetaSeam = false;

		foreach ( $this->rows as $row ) {
			if ( Declarations::STORAGE_OPTION === $row['storage']['kind'] ) {
				$this->addTextFilters( $row );
				continue;
			}

			if ( Declarations::STORAGE_POST_TYPE !== $row['storage']['kind'] ) {
				continue;
			}

			foreach ( $row['display'] as $seam ) {
				if ( Declarations::DISPLAY_OBJECT_FILTER === $seam['kind'] ) {
					add_filter(
						$seam['hook'],
						function ( $entity ) use ( $row, $seam ) {
							return $this->translateObject( $entity, $row, $seam );
						},
						10,
						isset( $seam['args'] ) ? $seam['args'] : 1
					);
				} elseif ( Declarations::DISPLAY_META_MAP === $seam['kind'] ) {
					$hasMetaSeam = true;
				}
			}
		}

		if ( $hasMetaSeam ) {
			add_filter( 'get_post_metadata', [ $this, 'translateMeta' ], 10, 3 );
		}
	}

	private function addTextFilters( array $row ) {
		foreach ( $row['display'] as $seam ) {
			if ( Declarations::DISPLAY_TEXT_FILTER !== $seam['kind'] ) {
				continue;
			}

			add_filter(
				$seam['hook'],
				function () use ( $row, $seam ) {
					return $this->translateText( $row, $seam, func_get_args() );
				},
				10,
				$seam['key_arg'] + 1
			);
		}
	}

	public function translateText( array $row, array $seam, array $arguments ) {
		$text = isset( $arguments[0] ) ? $arguments[0] : null;
		$key  = isset( $arguments[ $seam['key_arg'] ] ) ? $arguments[ $seam['key_arg'] ] : null;

		if ( ! is_string( $text ) || '' === $text || ! is_string( $key ) || ! Declarations::isActive( $row ) ) {
			return $text;
		}

		$stored = get_option( $row['storage']['name'] );
		if ( ! is_array( $stored ) || ! isset( $stored[ $key ] ) || $stored[ $key ] !== $text ) {
			return $text;
		}

		return apply_filters( 'wpml_translate_string', $text, $key, self::package( $row, $row['storage']['name'] ) );
	}

	public static function applies( array $row ): bool {
		if ( self::$suspended ) {
			return false;
		}

		return ! ReadContext::isEditingScreenFor( $row['storage']['name'] );
	}

	public static function suspend( callable $callback ) {
		$wasSuspended    = self::$suspended;
		self::$suspended = true;

		try {
			return $callback();
		} finally {
			self::$suspended = $wasSuspended;
		}
	}

	public static function suspended(): bool {
		return self::$suspended;
	}

	public function translateObject( $entity, array $row, array $seam ) {
		if ( ! is_object( $entity ) || ! Declarations::isActive( $row ) || ! self::applies( $row ) ) {
			return $entity;
		}

		$property   = $seam['property'];
		$properties = get_object_vars( $entity );
		if ( ! array_key_exists( $property, $properties ) || ! is_string( $properties[ $property ] ) || '' === $properties[ $property ] ) {
			return $entity;
		}

		if ( method_exists( $entity, 'get_id' ) ) {
			$id = (int) $entity->get_id();
		} else {
			$id = isset( $properties['id'] ) ? (int) $properties['id'] : 0;
		}

		if ( $id < 1 ) {
			return $entity;
		}

		$entity->{$property} = apply_filters( 'wpml_translate_string', $properties[ $property ], $seam['text'], self::package( $row, $id ) );

		return $entity;
	}

	public function translateMeta( $check, $objectId, $metaKey ) {
		if ( null !== $check ) {
			return $check;
		}

		$seams = $this->metaSeams( $metaKey );
		if ( ! $seams ) {
			return $check;
		}

		$objectId = (int) $objectId;
		if ( $objectId < 1 ) {
			return $check;
		}

		$postType = get_post_type( $objectId );
		foreach ( $seams as list( $row, $seam ) ) {
			if ( $postType === $row['storage']['name'] && Declarations::isActive( $row ) && self::applies( $row ) ) {
				return $this->translateStoredMap( $check, $objectId, $metaKey, $row, $seam );
			}
		}

		return $check;
	}

	private function translateStoredMap( $check, $objectId, $metaKey, array $row, array $seam ) {
		$readingKey = $objectId . '|' . $metaKey;
		if ( isset( self::$reading[ $readingKey ] ) ) {
			return $check;
		}

		self::$reading[ $readingKey ] = true;
		try {
			$values = get_post_meta( $objectId, $metaKey, false );
		} finally {
			unset( self::$reading[ $readingKey ] );
		}

		if ( ! is_array( $values ) || ! $values ) {
			return $check;
		}

		$package = self::package( $row, $objectId );

		return array_map(
			function ( $value ) use ( $seam, $package ) {
				if ( ! is_array( $value ) ) {
					return $value;
				}

				foreach ( $value as $key => $text ) {
					if ( is_string( $text ) && '' !== $text ) {
						$value[ $key ] = apply_filters( 'wpml_translate_string', $text, $seam['text'] . ':' . $key, $package );
					}
				}

				return $value;
			},
			$values
		);
	}

	private function metaSeams( $metaKey ) {
		$seams = [];
		foreach ( $this->rows as $row ) {
			if ( Declarations::STORAGE_POST_TYPE !== $row['storage']['kind'] ) {
				continue;
			}

			foreach ( $row['display'] as $seam ) {
				if ( Declarations::DISPLAY_META_MAP === $seam['kind'] && $metaKey === $seam['key'] ) {
					$seams[] = [ $row, $seam ];
				}
			}
		}

		return $seams;
	}

	private static function package( array $row, $id ) {
		return [
			'kind_slug' => $row['id'],
			'name'      => (string) $id,
		];
	}
}
