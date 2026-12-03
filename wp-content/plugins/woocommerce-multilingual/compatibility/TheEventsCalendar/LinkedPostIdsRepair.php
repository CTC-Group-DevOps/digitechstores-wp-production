<?php

namespace WCML\Compatibility\TheEventsCalendar;

class LinkedPostIdsRepair {

	private $wpdb;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function run(): int {
		$repaired      = 0;
		$touchedEvents = [];

		foreach ( \WCML_The_Events_Calendar::LINKED_POST_TYPES as $metaKey => $postType ) {
			foreach ( $this->getRowsToRepair( $metaKey, 'post_' . $postType ) as $row ) {
				if ( $this->eventHasValue( (int) $row->post_id, $metaKey, $row->target_id ) ) {
					$this->wpdb->delete( $this->wpdb->postmeta, [ 'meta_id' => $row->meta_id ] );
				} else {
					$this->wpdb->update(
						$this->wpdb->postmeta,
						[ 'meta_value' => $row->target_id ],
						[ 'meta_id' => $row->meta_id ]
					);
				}

				$touchedEvents[ (int) $row->post_id ] = true;
				$repaired++;
			}
		}

		foreach ( array_keys( $touchedEvents ) as $eventId ) {
			wp_cache_delete( $eventId, 'post_meta' );
		}

		return $repaired;
	}

	private function getRowsToRepair( string $metaKey, string $elementType ): array {
		$wpdb = $this->wpdb;

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"
				SELECT meta.meta_id, meta.post_id, target.element_id AS target_id
				FROM {$wpdb->postmeta} meta
				INNER JOIN {$wpdb->prefix}icl_translations event
					ON event.element_id = meta.post_id
					AND event.element_type = 'post_tribe_events'
					AND event.source_language_code IS NOT NULL
				INNER JOIN {$wpdb->prefix}icl_translations linked
					ON linked.element_id = meta.meta_value
					AND linked.element_type = %s
				INNER JOIN {$wpdb->prefix}icl_translations target
					ON target.trid = linked.trid
					AND target.element_type = linked.element_type
					AND target.language_code = event.language_code
				WHERE meta.meta_key = %s
					AND linked.language_code <> event.language_code
				",
				$elementType,
				$metaKey
			)
		);
	}

	private function eventHasValue( int $eventId, string $metaKey, $value ): bool {
		$wpdb = $this->wpdb;

		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s AND meta_value = %s",
				$eventId,
				$metaKey,
				(string) $value
			)
		);
	}
}
