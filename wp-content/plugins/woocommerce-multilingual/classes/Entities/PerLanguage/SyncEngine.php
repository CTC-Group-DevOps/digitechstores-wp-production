<?php

namespace WCML\Entities\PerLanguage;

use WCML\TranslationGroup\Equivalence;
use function WCML\functions\getWooCommerceWpml;

class SyncEngine implements \IWPML_Action {

	private $declarations;

	private $productTypeOf;

	private $adapters;

	private $woocommerceWpml;

	public function __construct( ?array $declarations = null, ?callable $productTypeOf = null, array $adapters = [], $woocommerceWpml = null ) {
		$this->declarations    = $declarations;
		$this->productTypeOf   = null !== $productTypeOf ? $productTypeOf : [ \WC_Product_Factory::class, 'get_product_type' ];
		$this->adapters        = $adapters;
		$this->woocommerceWpml = $woocommerceWpml;
	}

	public function add_hooks() {
		add_action( 'wcml_after_sync_product_data', [ $this, 'sync' ], 10, 3 );
		add_filter( 'wcml_js_lock_fields_selectors', [ $this, 'lockSelectors' ] );
	}

	public function sync( $originalId, $copyId, $language ) {
		foreach ( $this->declarationsFor( (int) $originalId ) as $row ) {
			$this->syncOne( $row, (int) $originalId, (int) $copyId, (string) $language );
		}
	}

	public function declarationsFor( int $postId ): array {
		$matching    = [];
		$postType    = null;
		$productType = null;

		foreach ( $this->declarations() as $row ) {
			if ( ! call_user_func( $row['active'] ) ) {
				continue;
			}

			if ( null === $postType ) {
				$postType = (string) get_post_type( $postId );
			}
			if ( $row['post_type'] !== $postType ) {
				continue;
			}

			if ( null !== $row['product_type'] ) {
				if ( null === $productType ) {
					$productType = (string) call_user_func( $this->productTypeOf, $postId );
				}
				if ( $row['product_type'] !== $productType ) {
					continue;
				}
			}

			$matching[] = $row;
		}

		return $matching;
	}

	public function activeDeclarations(): array {
		return array_values(
			array_filter(
				$this->declarations(),
				function ( $row ) {
					return (bool) call_user_func( $row['active'] );
				}
			)
		);
	}

	public function syncOne( array $row, int $originalId, int $copyId, string $language ) {
		if ( $copyId < 1 || $copyId === $originalId || '' === $language ) {
			return;
		}

		if ( isset( $row['rows'] ) ) {
			$this->syncRows( $row, $originalId, $copyId, $language );
		}

		if ( isset( $row['meta'] ) ) {
			$this->syncMeta( $row['meta'], $originalId, $copyId, $language );
		}
	}

	public function adapterFor( array $row ): RowAdapter {
		$class = $row['rows']['adapter'];

		if ( ! isset( $this->adapters[ $class ] ) ) {
			$this->adapters[ $class ] = new $class();
		}

		return $this->adapters[ $class ];
	}

	public static function groupField( array $row ) {
		foreach ( self::rowFields( $row, 'relationship' ) as $field => $kind ) {
			if ( 'post' === $kind ) {
				return (string) $field;
			}
		}

		return null;
	}

	public static function rowFields( array $row, $mode ) {
		return isset( $row['rows']['fields'][ $mode ] ) ? (array) $row['rows']['fields'][ $mode ] : [];
	}

	public function lockSelectors( $selectors ) {
		$selectors = (array) $selectors;

		foreach ( $this->declarations() as $row ) {
			if ( isset( $row['rows']['lock_selectors'] ) && call_user_func( $row['active'] ) ) {
				$selectors = array_merge( $selectors, $row['rows']['lock_selectors'] );
			}
		}

		return array_values( $selectors );
	}

	private function syncRows( array $row, $originalId, $copyId, $language ) {
		$adapter  = $this->adapterFor( $row );
		$copyRows = $adapter->rows( $copyId );
		$linked   = [];

		foreach ( $adapter->rows( $originalId ) as $originalRowId => $originalFields ) {
			$target    = $this->copyFields( $row, $originalFields, $language );
			$copyRowId = $adapter->copyRowIdOf( (int) $originalRowId, $language );

			if ( ! $copyRowId || ! array_key_exists( $copyRowId, $copyRows ) ) {
				$copyRowId = $adapter->createRow( $copyId, $this->newRowFields( $row, $originalFields, $target ) );
				if ( $copyRowId ) {
					$adapter->linkCopyRow( (int) $originalRowId, $copyRowId, $language );
					$linked[ $copyRowId ] = true;
				}
				continue;
			}

			$linked[ $copyRowId ] = true;

			$changes = $this->changes( $row, $target, $copyRows[ $copyRowId ] );
			if ( $changes ) {
				$adapter->updateRow( $copyRowId, $changes );
			}
		}

		foreach ( array_keys( $copyRows ) as $copyRowId ) {
			if ( ! isset( $linked[ $copyRowId ] ) ) {
				$adapter->deleteRow( (int) $copyRowId );
			}
		}

		$adapter->flush( $copyId );
	}

	private function copyFields( array $row, array $originalFields, $language ) {
		$translate    = self::rowFields( $row, 'translate' );
		$relationship = self::rowFields( $row, 'relationship' );
		$own          = self::rowFields( $row, 'own' );

		$groupField   = self::groupField( $row );
		$originalPost = null !== $groupField && isset( $originalFields[ $groupField ] ) ? (int) $originalFields[ $groupField ] : 0;
		$copyPost     = $originalPost > 0 ? Equivalence::postInLanguage( $originalPost, $language ) : 0;

		$fields = [];
		foreach ( $originalFields as $field => $value ) {
			if ( array_key_exists( $field, $translate ) || in_array( $field, $own, true ) ) {
				continue;
			}

			$fields[ $field ] = array_key_exists( $field, $relationship )
				? $this->mapRelationship( $relationship[ $field ], $value, $language, $originalPost, $copyPost )
				: $value;
		}

		return $fields;
	}

	private function newRowFields( array $row, array $originalFields, array $target ) {
		$translate = self::rowFields( $row, 'translate' );
		$fields    = [];

		foreach ( $originalFields as $field => $value ) {
			if ( array_key_exists( $field, $target ) ) {
				$fields[ $field ] = $target[ $field ];
			} elseif ( array_key_exists( $field, $translate ) ) {
				$fields[ $field ] = $value;
			}
		}

		return $fields;
	}

	private function changes( array $row, array $target, array $current ) {
		$translate = self::rowFields( $row, 'translate' );
		$own       = self::rowFields( $row, 'own' );
		$changes   = [];

		foreach ( $target as $field => $value ) {
			if ( ! array_key_exists( $field, $current ) || ! self::same( $value, $current[ $field ] ) ) {
				$changes[ $field ] = $value;
			}
		}

		foreach ( $current as $field => $value ) {
			if (
				null !== $value
				&& ! array_key_exists( $field, $target )
				&& ! array_key_exists( $field, $translate )
				&& ! in_array( $field, $own, true )
			) {
				$changes[ $field ] = null;
			}
		}

		return $changes;
	}

	private function syncMeta( array $meta, $originalId, $copyId, $language ) {
		$asIs = function ( $value ) {
			return $value;
		};

		foreach ( isset( $meta['copy'] ) ? $meta['copy'] : [] as $key ) {
			$this->syncMetaKey( $key, $originalId, $copyId, $asIs );
		}

		foreach ( isset( $meta['relationship'] ) ? $meta['relationship'] : [] as $key => $kind ) {
			$this->syncMetaKey(
				$key,
				$originalId,
				$copyId,
				function ( $value ) use ( $kind, $language ) {
					return $this->mapRelationship( $kind, $value, $language, 0, 0 );
				}
			);
		}
	}

	private function syncMetaKey( $key, $originalId, $copyId, callable $map ) {
		if ( metadata_exists( 'post', $originalId, $key ) ) {
			$value = $map( get_post_meta( $originalId, $key, true ) );

			if ( ! metadata_exists( 'post', $copyId, $key ) || ! self::same( $value, get_post_meta( $copyId, $key, true ) ) ) {
				update_post_meta( $copyId, $key, $value );
			}
		} elseif ( metadata_exists( 'post', $copyId, $key ) ) {
			delete_post_meta( $copyId, $key );
		}
	}

	private function mapRelationship( $kind, $value, $language, $originalPost, $copyPost ) {
		if ( 'post' === $kind ) {
			return is_numeric( $value ) ? Equivalence::postInLanguage( (int) $value, $language ) : $value;
		}

		if ( 'post_list' === $kind ) {
			return is_array( $value )
				? array_map(
					function ( $id ) use ( $language ) {
						return is_numeric( $id ) ? Equivalence::postInLanguage( (int) $id, $language ) : $id;
					},
					$value
				)
				: $value;
		}

		if ( 'attribute_terms' === $kind ) {
			return is_array( $value ) ? $this->translateDefaultVariationAttributes( $value, $language, $originalPost, $copyPost ) : $value;
		}

		$taxonomy = (string) substr( $kind, strlen( Declarations::TERM_LIST_KIND ) );

		return is_array( $value )
			? array_map(
				function ( $termId ) use ( $taxonomy, $language ) {
					return is_numeric( $termId ) ? Equivalence::termInLanguage( (int) $termId, $taxonomy, $language ) : $termId;
				},
				$value
			)
			: $value;
	}

	private function translateDefaultVariationAttributes( array $attributes, $language, $originalPost, $copyPost ) {
		$woocommerceWpml = null !== $this->woocommerceWpml ? $this->woocommerceWpml : getWooCommerceWpml();
		$translated      = [];

		foreach ( $attributes as $taxonomy => $slug ) {
			$translated[ $taxonomy ] = $slug;

			if ( taxonomy_exists( (string) $taxonomy ) ) {
				$termId = (int) $woocommerceWpml->terms->wcml_get_term_id_by_slug( $taxonomy, $slug );
				if ( $termId < 1 ) {
					continue;
				}

				$copyTermId = Equivalence::termInLanguage( $termId, (string) $taxonomy, $language );
				if ( $copyTermId === $termId ) {
					continue;
				}

				$term = $woocommerceWpml->terms->wcml_get_term_by_id( $copyTermId, $taxonomy );
				if ( is_object( $term ) && isset( $term->slug ) ) {
					$translated[ $taxonomy ] = $term->slug;
				}
			} elseif ( $originalPost > 0 && $copyPost > 0 && $copyPost !== $originalPost ) {
				$translated[ $taxonomy ] = $woocommerceWpml->attributes->get_custom_attr_translation( $originalPost, $copyPost, $taxonomy, $slug );
			}
		}

		return $translated;
	}

	private static function same( $a, $b ) {
		if ( is_array( $a ) || is_array( $b ) ) {
			if ( ! is_array( $a ) || ! is_array( $b ) || count( $a ) !== count( $b ) ) {
				return false;
			}
			foreach ( $a as $key => $value ) {
				if ( ! array_key_exists( $key, $b ) || ! self::same( $value, $b[ $key ] ) ) {
					return false;
				}
			}

			return true;
		}

		if ( null === $a || null === $b ) {
			return $a === $b;
		}

		if ( is_object( $a ) || is_object( $b ) ) {
			return $a == $b;
		}

		return (string) $a === (string) $b;
	}

	private function declarations() {
		if ( null === $this->declarations ) {
			$this->declarations = Declarations::all();
		}

		return $this->declarations;
	}
}
