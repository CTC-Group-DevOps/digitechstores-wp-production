<?php

namespace WCML\Synchronization\Component;

use WCML\Utilities\CustomFieldPreferences;
use WCML\Utilities\DB;
use WCML\Utilities\SerializedMeta;

abstract class SynchronizerForMeta extends Synchronizer {

	private const DEADLOCK_ATTEMPTS = 3;

	private const DEADLOCK_RETRY_DELAY = 20000;

	protected function retryOnDeadlock( callable $write ) {
		for ( $attempt = 1; $attempt <= self::DEADLOCK_ATTEMPTS; $attempt++ ) {
			$write();

			if ( ! $this->isDeadlockError( $this->wpdb->last_error ) ) {
				return;
			}

			if ( $attempt < self::DEADLOCK_ATTEMPTS ) {
				usleep( self::DEADLOCK_RETRY_DELAY * $attempt );
			}
		}
	}

	private function isDeadlockError( $error ) {
		$error = (string) $error;

		return false !== stripos( $error, 'deadlock' )
			|| false !== stripos( $error, 'lock wait timeout' );
	}

	protected function getMeta( $metaKey, $itemIds ) {
		$wpdb          = $this->wpdb;
		$storedRawData = $wpdb->get_results(
			$wpdb->prepare(
				"
				SELECT post_id, meta_value
				FROM {$wpdb->postmeta}
				WHERE meta_key = %s
				AND post_id IN (" . implode( ',', array_fill( 0, count( $itemIds ), '%d' ) ) . ')
				ORDER BY post_id ASC, meta_id ASC
				',
				...array_merge( [ $metaKey ], array_values( $itemIds ) )
			),
			OBJECT_K
		);

		if ( empty( $storedRawData ) ) {
			return [];
		}

		$storedData = array_map( function( $data ) {
			return SerializedMeta::decodeWithoutObjects( $data->meta_value );
		}, $storedRawData );

		return $storedData;
	}

	protected function insertMeta( $metaKey, $metaValues ) {
		if ( empty( $metaValues ) ) {
			return;
		}

		$insertValues = [];
		foreach ( $metaValues as $idToInsert => $valueToInsert ) {
			$insertValues[] = $this->wpdb->prepare( "(%d,%s,%s)", $idToInsert, $metaKey, maybe_serialize( $valueToInsert ) );
		}
		$this->wpdb->query(
				"INSERT INTO {$this->wpdb->postmeta}
				(`post_id`,`meta_key`,`meta_value`)
				VALUES " . implode( ',', $insertValues )
		);
	}

	protected function updateMeta( $metaKey, $metaValues ) {
		if ( empty( $metaValues ) ) {
			return;
		}
		ksort( $metaValues, SORT_NUMERIC );

		foreach ( $metaValues as $idToUpdate => $valueToUpdate ) {
			$this->wpdb->update(
				$this->wpdb->postmeta,
				[ 'meta_value' => maybe_serialize( $valueToUpdate ) ],
				[ 'post_id' => $idToUpdate, 'meta_key' => $metaKey ]
			);
		}
	}

	protected function deleteMetaByIds( $metaIds ) {
		if ( empty( $metaIds ) ) {
			return;
		}

		sort( $metaIds, SORT_NUMERIC );

		$this->wpdb->query(
			$this->wpdb->prepare(
				"
				DELETE FROM {$this->wpdb->postmeta}
				WHERE meta_id IN (" . DB::prepareIn( $metaIds ) . ")
				LIMIT %d
				",
				count( $metaIds )
			)
		);
	}

	protected function unifyMeta( $metaKey, $metaValue, $idsToUnify ) {
		if ( empty( $idsToUnify ) ) {
			return;
		}

		sort( $idsToUnify, SORT_NUMERIC );

		$this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->wpdb->postmeta}
				SET meta_value = %s
				WHERE meta_key = %s
				AND post_id IN (" . DB::prepareIn( $idsToUnify ) . ")",
				maybe_serialize( $metaValue ),
				$metaKey
			)
		);
	}

	protected function synchronizeMeta( $productId, $translationsIds, $metaKey ) {
		return $this->synchronizeStoredMeta(
			$productId,
			$translationsIds,
			$metaKey,
			$this->getMeta( $metaKey, array_merge( [ $productId ], $translationsIds ) )
		);
	}

	protected function synchronizeStoredMeta( $productId, $translationsIds, $metaKey, $storedMeta ) {
		$productMeta = $storedMeta[ $productId ] ?? null;
		if ( null === $productMeta ) {
			return [];
		}

		$metaToInsert = [];
		$idsToUpdate  = [];
		foreach ( $translationsIds as $translationId ) {
			if ( ! array_key_exists( $translationId, $storedMeta ) ) {
				$metaToInsert[ $translationId ] = $productMeta;
				continue;
			}
			if ( $productMeta === $storedMeta[ $translationId ] ) {
				continue;
			}
			$idsToUpdate[] = $translationId;
		}

		$this->insertMeta( $metaKey, $metaToInsert );
		$this->unifyMeta( $metaKey, $productMeta, $idsToUpdate );

		return array_merge( array_keys( $metaToInsert ), $idsToUpdate );
	}

	protected function spreadEmptyValue( $translationsIds, $storedData, $metaKey ) {
		$metaToInsert = [];
		$metaToUpdate = [];
		foreach ( $translationsIds as $translationId ) {
			if ( ! array_key_exists( $translationId, $storedData ) ) {
				$metaToInsert[ $translationId ] = [];
				continue;
			}
			$translationStoredData = $storedData[ $translationId ];
			if ( ! empty( $translationStoredData ) ) {
				$metaToUpdate[ $translationId ] = [];
			}
		}

		$this->insertMeta( $metaKey, $metaToInsert );
		$this->updateMeta( $metaKey, $metaToUpdate );
	}

	protected function clearTranslationsValue( $translationsIds, $metaKey ) {
		if ( empty( $translationsIds ) ) {
			return;
		}

		sort( $translationsIds, SORT_NUMERIC );

		$wpdb = $this->wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"
				DELETE FROM {$wpdb->postmeta}
				WHERE meta_key = %s
				AND post_id IN (" . implode( ',', array_fill( 0, count( $translationsIds ), '%d' ) ) . ')
				',
				...array_merge( [ $metaKey ], $translationsIds )
			)
		);
	}

	protected function deleteOrphanedFields( $productId, $translationsIds ) {
		$productsIds   = array_merge( [ $productId ], $translationsIds );
		$storedRawData = $this->wpdb->get_results(
			"
			SELECT *
			FROM {$this->wpdb->postmeta}
			WHERE post_id IN (" . DB::prepareIn( $productsIds ) . ")
			"
		);

		$storedData = [];
		foreach ( $storedRawData as $rawData ) {
			$storedData[ $rawData->post_id ][ $rawData->meta_key ] = $rawData->meta_id;
		}
		$productData = $storedData[ $productId ] ?? [];

		$orphanedMetaIds = [];
		foreach ( $translationsIds as $translationId ) {
			$translationData = $storedData[ $translationId ] ?? [];
			$modes = CustomFieldPreferences::modes( array_map( 'strval', array_keys( $translationData ) ) );
			foreach ( $translationData as $metaKey => $metaId ) {
				if ( WPML_COPY_CUSTOM_FIELD !== $modes[ $metaKey ] ) {
					continue;
				}
				if ( ! array_key_exists( $metaKey, $productData ) ) {
					$orphanedMetaIds[] = $metaId;
				}
			}
		}

		$this->deleteMetaByIds( $orphanedMetaIds );
	}

}
