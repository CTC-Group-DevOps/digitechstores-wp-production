<?php

namespace WCML\Synchronization\Component;

use WCML\Synchronization\Hooks;
use WCML\Synchronization\TranslationPriceData;
use WCML\Utilities\DB;
use WCML\Utilities\SyncHash;
use WPML\FP\Obj;
use WPML\TM\Editor\OpenLock;

class Variations extends SynchronizerForMeta {

	use VariationSource;

	public function run( $product, $translationsIds, $translationsLanguages ) {
		$isVariableProduct = $this->woocommerceWpml->products->is_variable_product( $product->ID );
		if ( ! $isVariableProduct ) {
			return;
		}

		$productsIds         = array_merge( [ $product->ID ], $translationsIds );
		$storedVariations    = [];
		$storedRawVariations = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"
				SELECT * FROM {$this->wpdb->posts}
					WHERE post_status IN ('publish','private')
					AND post_type = %s
					AND post_parent IN (" . DB::prepareIn( $productsIds ) . ")
				",
					'product_variation'
			)
		);
		foreach ( $storedRawVariations as $rawVariation ) {
			$storedVariations[ $rawVariation->post_parent ][ $rawVariation->ID ] = $rawVariation;
		}

		$productVariations = $storedVariations[ $product->ID ] ?? null;
		if ( ! $productVariations ) {
			return;
		}

		$editorScopedIds = apply_filters( 'wcml_editor_scoped_variation_ids', null, $product->ID );
		if ( is_array( $editorScopedIds ) ) {
			if ( empty( $editorScopedIds ) ) {
				return;
			}

			$productVariations = array_intersect_key( $productVariations, array_flip( $editorScopedIds ) );
		}

		$locks = $this->lockTranslationLanguages( $product->ID, $translationsLanguages );
		try {
			$this->synchronizeVariations( $product, $translationsIds, $translationsLanguages, $productVariations, $storedVariations, $editorScopedIds );
		} finally {
			foreach ( $locks as $lock ) {
				$lock->release();
			}
		}
	}

	private function synchronizeVariations( $product, $translationsIds, $translationsLanguages, $productVariations, $storedVariations, $editorScopedIds ) {
		$this->primeCaches( $productVariations, $storedVariations, $translationsLanguages );

		$variationsTranslations               = [];
		$preparedVariationsToSetAsDuplication = [];
		$unreadableVariations                 = [];
		$changedTranslations                  = [];

		remove_action( 'save_post', [ $this->elementTranslations, 'save_post_actions' ], 100 );

		foreach ( $productVariations as $productVariation ) {
			$isSourceReadable = $this->isVariationSourceReadable( $productVariation->ID, $product->ID );
			if ( ! $isSourceReadable ) {
				$unreadableVariations[] = $productVariation->ID;
			}

			foreach ( $translationsLanguages as $translationId => $language ) {
				$variationTranslationId = $this->elementTranslations->element_id_in( $productVariation->ID, $language, false );
				if ( ! $variationTranslationId ) {
					$variationTranslationId = $this->readTranslationFromDatabase( $productVariation->ID, $language );
				}

				if ( ! $isSourceReadable ) {
					if ( $variationTranslationId ) {
						unset( $storedVariations[ $translationId ][ $variationTranslationId ] );
					}
					continue;
				}

				if ( $variationTranslationId ) {
					$translationFields = [
						'post_status'       => $productVariation->post_status,
						'post_modified'     => $productVariation->post_modified,
						'post_modified_gmt' => $productVariation->post_modified_gmt,
						'post_parent'       => $translationId,
						'menu_order'        => $productVariation->menu_order,
					];
					$storedTranslationVariation = $storedVariations[ $translationId ][ $variationTranslationId ] ?? null;
					if ( ! $storedTranslationVariation || ! $this->areFieldsInSync( $storedTranslationVariation, $translationFields ) ) {
						$this->wpdb->update(
							$this->wpdb->posts,
							$translationFields,
							[ 'ID' => $variationTranslationId ]
						);
						$changedTranslations[ $translationId ] = true;
					}
					unset( $storedVariations[ $translationId ][ $variationTranslationId ] );
					$this->syncHashManager->initialize( $variationTranslationId, SyncHash::SOURCE_META );
				} else {
					$translationGui         = str_replace( (string) $product->ID, (string) $translationId, $productVariation->guid );
					$translationSlug        = str_replace( (string) $product->ID, (string) $translationId, $productVariation->post_name );
					$variationTranslationId = wp_insert_post(
						[
							'post_author'           => $productVariation->post_author,
							'post_date_gmt'         => $productVariation->post_date_gmt,
							'post_content'          => $productVariation->post_content,
							'post_title'            => $productVariation->post_title,
							'post_excerpt'          => $productVariation->post_excerpt,
							'post_status'           => $productVariation->post_status,
							'comment_status'        => $productVariation->comment_status,
							'ping_status'           => $productVariation->ping_status,
							'post_password'         => $productVariation->post_password,
							'post_name'             => $translationSlug,
							'to_ping'               => $productVariation->to_ping,
							'pinged'                => $productVariation->pinged,
							'post_modified'         => $productVariation->post_modified,
							'post_modified_gmt'     => $productVariation->post_modified_gmt,
							'post_content_filtered' => $productVariation->post_content_filtered,
							'post_parent'           => $translationId,
							'guid'                  => $translationGui,
							'menu_order'            => $productVariation->menu_order,
							'post_type'             => $productVariation->post_type,
							'post_mime_type'        => $productVariation->post_mime_type,
							'comment_count'         => $productVariation->comment_count,
						]
					);
					$trid = $this->sitepress->get_element_trid( $productVariation->ID, 'post_product_variation' );
					$this->sitepress->set_element_language_details( $variationTranslationId, 'post_product_variation', $trid, $language );
					$preparedVariationsToSetAsDuplication[] = $this->wpdb->prepare( "(%d,%s,%s)", $variationTranslationId, '_wcml_duplicate_of_variation', $productVariation->ID );
					$this->syncHashManager->initialize( $variationTranslationId, SyncHash::SOURCE_EMPTY, true );
				}
				$variationsTranslations[ $productVariation->ID ][ $variationTranslationId ] = $language;
			}
		}

		$this->reportUnreadableVariationSources( $product->ID, $unreadableVariations );

		if ( ! empty( $preparedVariationsToSetAsDuplication ) ) {
			$this->wpdb->query(
				"INSERT INTO {$this->wpdb->postmeta}
				(`post_id`,`meta_key`,`meta_value`)
				VALUES " . implode( ',', $preparedVariationsToSetAsDuplication )
			);
		}

		foreach ( $translationsIds as $translationId ) {
			$orphanedTranslationVariations = $storedVariations[ $translationId ] ?? [];
			$language                      = $translationsLanguages[ $translationId ] ?? null;
			foreach ( $orphanedTranslationVariations as $orphanedTranslationVariationId => $orphanedTranslationVariation ) {
				if ( ! $editorScopedIds || $this->duplicatesATranslatedVariation( $orphanedTranslationVariationId, $language, $variationsTranslations ) ) {
					wp_delete_post( $orphanedTranslationVariationId, true );
					$changedTranslations[ $translationId ] = true;
				}
			}
		}

		$this->removeOrphanedVariationAttributes( $product->ID, array_keys( $productVariations ) );
		$this->synchronizeMinMaxPrices( $product->ID, $translationsLanguages, $variationsTranslations );

		$translationsByLanguage = array_flip( $translationsLanguages );

		Stock::deferCacheDeletes();
		try {
			foreach ( $variationsTranslations as $variationId => $variationTranslationsLanguages ) {
				$variationTranslations = array_keys( $variationTranslationsLanguages );
				do_action( Hooks::HOOK_SYNCHRONIZE_PRODUCT_VARIATION_TRANSLATIONS, $productVariations[ $variationId ], $variationTranslations, $variationTranslationsLanguages );
				foreach ( $variationTranslationsLanguages as $variationTranslationId => $language ) {
					if ( $this->syncHashManager->hasChanges( $variationTranslationId ) && isset( $translationsByLanguage[ $language ] ) ) {
						$changedTranslations[ $translationsByLanguage[ $language ] ] = true;
					}
					$this->syncHashManager->saveHash( $variationTranslationId, true );
				}
			}
		} finally {
			Stock::flushCacheDeletes();
		}

		TranslationPriceData::clearAndRefresh( array_keys( $changedTranslations ) );

		add_action( 'save_post', [ $this->elementTranslations, 'save_post_actions' ], 100, 2 );
	}

	private function lockTranslationLanguages( $productId, $translationsLanguages ) {
		if ( ! class_exists( OpenLock::class ) ) {
			return [];
		}

		$trid = $this->sitepress->get_element_trid( $productId, 'post_product' );
		if ( ! $trid ) {
			return [];
		}

		$languages = array_unique( array_values( $translationsLanguages ) );
		sort( $languages );

		$locks = [];
		foreach ( $languages as $language ) {
			$lock = ( new OpenLock() )->acquire( [ 'trid' => $trid, 'language_code' => $language ] );
			if ( $lock ) {
				$locks[] = $lock;
			}
		}

		return $locks;
	}

	private function readTranslationFromDatabase( $variationId, $language ) {
		$wpdb = $this->wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"
				SELECT translation.element_id
				FROM {$wpdb->prefix}icl_translations original
				JOIN {$wpdb->prefix}icl_translations translation
					ON translation.trid = original.trid AND translation.element_type = original.element_type
				WHERE original.element_id = %d AND original.element_type = %s
					AND translation.language_code = %s AND translation.element_id IS NOT NULL
				",
				$variationId,
				'post_product_variation',
				$language
			)
		);
	}

	private function duplicatesATranslatedVariation( $variationId, $language, $variationsTranslations ) {
		$originalId = (int) get_post_meta( $variationId, '_wcml_duplicate_of_variation', true );
		if ( ! $originalId || ! $language ) {
			return false;
		}

		foreach ( $variationsTranslations[ $originalId ] ?? [] as $translatedId => $translatedLanguage ) {
			if ( $translatedLanguage === $language && (int) $translatedId !== (int) $variationId ) {
				return true;
			}
		}

		return false;
	}

	private function primeCaches( $productVariations, $storedVariations, $translationsLanguages ) {
		$this->elementTranslations->prefetch_ids( array_keys( $productVariations ) );

		$variationsIds = array_keys( $productVariations );
		foreach ( $translationsLanguages as $translationId => $language ) {
			$variationsIds = array_merge( $variationsIds, array_keys( $storedVariations[ $translationId ] ?? [] ) );
		}
		update_meta_cache( 'post', $variationsIds );
	}

	private function areFieldsInSync( $storedTranslationVariation, $fields ) {
		foreach ( $fields as $field => $value ) {
			if ( (string) $storedTranslationVariation->$field !== (string) $value ) {
				return false;
			}
		}
		return true;
	}

	private function removeOrphanedVariationAttributes( $productId, $productVariations ) {
		$productAttributes    = get_post_meta( $productId, '_product_attributes', true );
		$variationsAttributes = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"
				SELECT meta_id, meta_key
				FROM {$this->wpdb->postmeta}
				WHERE meta_key LIKE %s
				AND post_id IN (" . DB::prepareIn( $productVariations ) . ")
				",
				'attribute_%%'
			),
			OBJECT_K
		);

		$metaIdsToDelete = [];
		foreach ( $variationsAttributes as $variationsAttribute ) {
			$attributeName = substr( $variationsAttribute->meta_key, 10 );
			if ( ! isset( $productAttributes[ $attributeName ] ) ) {
				$metaIdsToDelete[] = $variationsAttribute->meta_id;
			}
		}

		if ( empty( $metaIdsToDelete ) ) {
			return;
		}

		$this->deleteMetaByIds( $metaIdsToDelete );
	}

	private function synchronizeMinMaxPrices( $productId, $translationsLanguages, $variationsTranslations ) {
		$productsIds = array_merge( [ $productId ], array_keys( $translationsLanguages ) );
		
		$storedRawData = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"
				SELECT post_id, meta_key, meta_value
				FROM {$this->wpdb->postmeta}
				WHERE meta_key IN (
					'_min_price_variation_id',
					'_max_price_variation_id',
					'_min_regular_price_variation_id',
					'_max_regular_price_variation_id',
					'_min_sale_price_variation_id',
					'_max_sale_price_variation_id'
				)
				AND post_id IN (" . DB::prepareIn( $productsIds ) . ")
				LIMIT %d
				",
				count( $productsIds ) * 6
			)
		);

		$storedData = [];
		foreach ( $storedRawData as $rawData ) {
			$storedData[ $rawData->post_id ][ $rawData->meta_key ] = $rawData->meta_value;
		}

		$productMinMaxVariationsData = $storedData[ $productId ] ?? null;

		if ( null === $productMinMaxVariationsData ) {
			return;
		}

		$metaToInsert = [];
		$metaToUpdate = [];
		foreach ( $translationsLanguages as $translationId => $language ) {
			$translationMinMaxVariationsData = $storedData[ $translationId ] ?? [];
			foreach ( $productMinMaxVariationsData as $minMaxKey => $minMaxVariationId ) {
				$minMaxVariationTranslations           = $variationsTranslations[ $minMaxVariationId ] ?? [];
				$minMaxVariationTranslationsByLanguage = array_flip( $minMaxVariationTranslations );
				if ( ! Obj::prop( $language, $minMaxVariationTranslationsByLanguage ) ) {
					continue;
				}
				$translationMinMaxVariationId          = $translationMinMaxVariationsData[ $minMaxKey ] ?? null;
				if ( null === $translationMinMaxVariationId ) {
					$metaToInsert[ $minMaxKey ][ $translationId ] = Obj::prop( $language, $minMaxVariationTranslationsByLanguage );
					continue;
				}
				
				if ( $language === Obj::prop( $translationMinMaxVariationId, $minMaxVariationTranslations ) ) {
					continue;
				}
				$metaToUpdate[ $minMaxKey ][ $translationId ] = Obj::prop( $language, $minMaxVariationTranslationsByLanguage );
			}
		}

		foreach ( $metaToInsert as $metaKey => $metaData ) {
			$this->insertMeta( $metaKey, $metaData );
		}

		foreach ( $metaToUpdate as $metaKey => $metaData ) {
			$this->updateMeta( $metaKey, $metaData );
		}
	}

}
