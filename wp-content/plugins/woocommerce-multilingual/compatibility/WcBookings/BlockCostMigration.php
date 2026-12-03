<?php

namespace WCML\Compatibility\WcBookings;

class BlockCostMigration {

	const BASE_COST_PREFIX  = '_wc_booking_base_cost_';
	const BLOCK_COST_PREFIX = '_wc_booking_block_cost_';
	const PRODUCT_TYPE      = 'booking';
	const ACCOMMODATION_PRODUCT_TYPE = 'accommodation-booking';

	private $wpdb;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function run(): int {
		$added = 0;

		foreach ( $this->getCostsToMove() as $row ) {
			$blockCostKey = self::BLOCK_COST_PREFIX . substr( $row->meta_key, strlen( self::BASE_COST_PREFIX ) );

			if ( add_post_meta( (int) $row->post_id, $blockCostKey, $row->meta_value, true ) ) {
				$added++;
			}
		}

		return $added;
	}

	private function getCostsToMove(): array {
		$wpdb = $this->wpdb;

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"
				SELECT base.post_id, base.meta_key, base.meta_value
				FROM {$wpdb->postmeta} base
				INNER JOIN {$wpdb->term_relationships} relationship
					ON relationship.object_id = base.post_id
				INNER JOIN {$wpdb->term_taxonomy} taxonomy
					ON taxonomy.term_taxonomy_id = relationship.term_taxonomy_id
					AND taxonomy.taxonomy = 'product_type'
				INNER JOIN {$wpdb->terms} term
					ON term.term_id = taxonomy.term_id
					AND term.slug IN ( %s, %s )
				LEFT JOIN {$wpdb->postmeta} block
					ON block.post_id = base.post_id
					AND block.meta_key = CONCAT( %s, SUBSTRING( base.meta_key, %d ) )
				WHERE base.meta_key LIKE %s
					AND base.meta_value <> ''
					AND block.meta_id IS NULL
				",
				self::PRODUCT_TYPE,
				self::ACCOMMODATION_PRODUCT_TYPE,
				self::BLOCK_COST_PREFIX,
				strlen( self::BASE_COST_PREFIX ) + 1,
				addcslashes( self::BASE_COST_PREFIX, '_%\\' ) . '%'
			)
		);
	}
}
