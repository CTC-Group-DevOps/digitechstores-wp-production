<?php

namespace WCML\Synchronization\Component;

use WCML\Utilities\CustomFieldPreferences;
use WCML\Utilities\DB;
use WCML\Utilities\SerializedMeta;
use WCML\Utilities\SyncHash;
use WPML\FP\Obj;
use WPML_Post_Custom_Field_Setting_Keys;

class VariationMeta extends SynchronizerForMeta {

	use VariationSource;

	private $modesByVariation = [];

	public function run( $variation, $translationsIds, $translationsLanguages ) {
		if ( ! $this->isVariationSourceReadable( $variation->ID, $variation->post_parent ) ) {
			$this->reportUnreadableVariationSources( (int) $variation->post_parent, [ $variation->ID ] );
			return;
		}

		unset( $this->modesByVariation[ $variation->ID ] );
		$delayedFields = [];
		foreach ( $translationsLanguages as $translationId => $language ) {
			$delayedFields = $this->synchronizeVariationMeta( $variation->ID, $translationId, $language, $delayedFields );
		}
		$this->processDelayedFields( $delayedFields, $translationsIds );
		$this->deleteOrphanedFields( $variation->ID, $translationsIds );
	}

	protected function synchronizeVariationMeta( $variationId, $translationId, $language, $delayedFields ) {
		$excludedKeys = WPML_Post_Custom_Field_Setting_Keys::get_excluded_keys();
		$variationMeta = array_diff_key( (array) get_post_custom( $variationId ), array_flip( $excludedKeys ) );
		unset( $variationMeta[ SyncHash::META_KEY ] );
		$modes        = $this->modesOf( $variationId, array_keys( $variationMeta ) );
		$currentHash  = $this->getCurrentHash( $variationMeta, $variationId, $translationId, $language, $this->hashedModes( $modes, $excludedKeys ) );
		$isSyncNeeded = $this->syncHashManager->isNewGroupValue( $translationId, SyncHash::GROUP_FIELDS, $currentHash );

		if ( ! $isSyncNeeded ) {
			return [];
		}

		foreach ( $variationMeta as $metaKey => $meta ) {
			if ( in_array( $metaKey, $excludedKeys, true ) ) {
				continue;
			}

			$metaValue = reset( $meta );
			if ( false === $metaValue ) {
				$metaValue = '';
			}

			if ( substr( $metaKey, 0, 10 ) === 'attribute_' ) {
				if ( '' !== $metaValue ) {
					$trn_post_meta = $this->woocommerceWpml->attributes->get_translated_variation_attribute_post_meta( $metaValue, $metaKey, $variationId, $translationId, $language );
					$metaValue     = $trn_post_meta['meta_value'];
					$metaKey       = $trn_post_meta['meta_key'];
				} else {
					$metaValue = '';
				}
				$delayedFields[] = [
					'post_id'    => $translationId,
					'meta_key'   => $metaKey,
					'meta_value' => $metaValue,
				];
				continue;
			}

			if ( WPML_IGNORE_CUSTOM_FIELD === $modes[ $metaKey ] ) {
				continue;
			}

			if (
				in_array( $metaKey, [ '_sale_price', '_regular_price', '_price' ] ) &&
				(int) $this->woocommerceWpml->settings['enable_multi_currency'] === WCML_MULTI_CURRENCIES_INDEPENDENT
			) {
				$delayedFields[] = [
					'post_id'    => $translationId,
					'meta_key'   => $metaKey,
					'meta_value' => $metaValue,
				];
				continue;
			}

			$preference = $modes[ $metaKey ];

			if (
				WPML_COPY_CUSTOM_FIELD === $preference
				|| ( WPML_TRANSLATE_CUSTOM_FIELD === $preference && is_numeric( $metaValue ) )
			) {
				$metaValue = SerializedMeta::decode( $metaValue );
				if ( is_object( $metaValue ) ) {
					continue;
				}
				$delayedFields[] = [
					'post_id'    => $translationId,
					'meta_key'   => $metaKey,
					'meta_value' => SerializedMeta::withoutObjects( $metaValue ),
				];
				continue;
			}
		}

		$this->syncHashManager->updateGroupValue( $translationId, SyncHash::GROUP_FIELDS, $currentHash );

		return $delayedFields;
	}

	private function processDelayedFields( $delayedFields, $translationsIds ) {
		if ( empty( $delayedFields ) ) {
			return;
		}

		$metaRawData = $this->wpdb->get_results(
			"
			SELECT meta_id, post_id, meta_key
			FROM {$this->wpdb->postmeta}
			WHERE post_id IN (" . DB::prepareIn( $translationsIds, '%d' ) . ")
			"
		);

		$metaData = [];
		foreach ( $metaRawData as $metaEntry ) {
			$metaData[ $metaEntry->post_id ][ $metaEntry->meta_id ] = $metaEntry->meta_key;
		}

		$delayedFieldsActions = [];
		foreach ( $delayedFields as $delayedFieldData ) {
			$fieldPostId                                         = $delayedFieldData['post_id'];
			$fieldMetaKey                                        = $delayedFieldData['meta_key'];
			$fieldMetaValue                                      = $delayedFieldData['meta_value'];
			$delayedFieldsActions[ $fieldMetaKey ]['meta_value'] = $fieldMetaValue;
			$metaDataByVariationId                               = Obj::propOr( [], $fieldPostId, $metaData );
			if ( in_array( $fieldMetaKey, $metaDataByVariationId, true ) ) {
				$fieldMetaIds = array_keys( $metaDataByVariationId, $fieldMetaKey, true );
				if ( count( $fieldMetaIds ) > 1 ) {
					$delayedFieldsActions[ $fieldMetaKey ]['delete'][ $fieldPostId ] = $fieldMetaIds;
					$delayedFieldsActions[ $fieldMetaKey ]['insert'][ $fieldPostId ] = $fieldMetaValue;
				} else {
					$fieldMetaValueHash                                                                     = md5( maybe_serialize( $fieldMetaValue ) );
					$delayedFieldsActions[ $fieldMetaKey ]['update'][ $fieldMetaValueHash ][ $fieldPostId ] = $fieldMetaValue;
				}
			} else {
				$delayedFieldsActions[ $fieldMetaKey ]['insert'][ $fieldPostId ] = $fieldMetaValue;
			}
		}

		foreach ( $delayedFieldsActions as $delayedFieldMetaKey => $delayedFieldMetaData ) {
			$dataToDelete = Obj::propOr( [], 'delete', $delayedFieldMetaData );
			if ( ! empty( $dataToDelete ) ) {
				$metaIdsToDelete = [];
				foreach ( $dataToDelete as $itemMetaIdsToDelete ) {
					$metaIdsToDelete = array_merge( $metaIdsToDelete, $itemMetaIdsToDelete );
				}
				$this->retryOnDeadlock( function () use ( $metaIdsToDelete ) {
					$this->deleteMetaByIds( $metaIdsToDelete );
				} );
				$this->wpdb->query(
					"
					DELETE FROM {$this->wpdb->postmeta}
					WHERE meta_id IN (" . DB::prepareIn( $metaIdsToDelete, '%d' ) . ")
					"
				);
			}

			$dataToInsert = Obj::propOr( [], 'insert', $delayedFieldMetaData );
			if ( ! empty( $dataToInsert )) {
				$this->insertMeta( $delayedFieldMetaKey, $dataToInsert );
			}

			$dataToUpdate = Obj::propOr( [], 'update', $delayedFieldMetaData );
			if ( ! empty( $dataToUpdate ) ) {
				foreach ( $dataToUpdate as $itemsPerValue ) {
					$idsToUpdate     = array_values( array_unique( array_map( 'intval', array_keys( $itemsPerValue ) ) ) );
					$updateMetaValue = reset( $itemsPerValue );
					$this->retryOnDeadlock( function () use ( $delayedFieldMetaKey, $updateMetaValue, $idsToUpdate ) {
						$this->unifyMeta( $delayedFieldMetaKey, $updateMetaValue, $idsToUpdate );
					} );
				}
			}
		}
	}

	private function modesOf( $variationId, array $metaKeys ) {
		$signature = md5( implode( "\0", $metaKeys ) );
		if ( ! isset( $this->modesByVariation[ $variationId ][ $signature ] ) ) {
			$this->modesByVariation[ $variationId ] = [ $signature => CustomFieldPreferences::modes( $metaKeys ) ];
		}

		return $this->modesByVariation[ $variationId ][ $signature ];
	}

	private function hashedModes( array $modes, array $excludedKeys ) {
		$hashed = [];
		foreach ( $modes as $metaKey => $mode ) {
			if ( substr( $metaKey, 0, 10 ) === 'attribute_' || in_array( $metaKey, $excludedKeys, true ) ) {
				continue;
			}
			$hashed[ $metaKey ] = (int) $mode;
		}
		ksort( $hashed );

		return $hashed;
	}

	private function getCurrentHash( $variationMeta, $variationId, $translationId, $language, array $modes ) {
		$translationMeta = $variationMeta;
		foreach ( $variationMeta as $metaKey => $meta ) {
			if ( substr( $metaKey, 0, 10 ) !== 'attribute_' ) {
				continue;
			}
			$metaValue = reset( $meta );
			if ( false === $metaValue ) {
				continue;
			}
			$trn_post_meta               = $this->woocommerceWpml->attributes->get_translated_variation_attribute_post_meta( $metaValue, $metaKey, $variationId, $translationId, $language );
			$metaValue                   = $trn_post_meta['meta_value'];
			$metaKey                     = $trn_post_meta['meta_key'];
			$translationMeta[ $metaKey ] = [ $metaValue ];
		}
		return md5( serialize( $translationMeta ) . serialize( $modes ) );
	}

}
