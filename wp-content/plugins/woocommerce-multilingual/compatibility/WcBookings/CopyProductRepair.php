<?php

namespace WCML\Compatibility\WcBookings;

use WCML_Bookings;

class CopyProductRepair {

	const ELEMENT_TYPES = [
		WCML_Bookings::BOOKING_PRODUCT_ID_META  => 'post_product',
		WCML_Bookings::BOOKING_RESOURCE_ID_META => 'post_bookable_resource',
	];

	private $wpdb;

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function run(): int {
		$changed = 0;

		foreach ( self::ELEMENT_TYPES as $metaKey => $elementType ) {
			foreach ( $this->getCopiesWithOriginalValue( $metaKey, $elementType ) as $copy ) {
				if ( update_post_meta( (int) $copy->post_id, $metaKey, $copy->translated_id ?: '' ) ) {
					$changed++;
				}
			}
		}

		if ( $changed ) {
			$this->clearAvailabilityCache();
		}

		return $changed;
	}

	private function clearAvailabilityCache() {
		if ( class_exists( \WC_Bookings_Cache::class ) ) {
			\WC_Bookings_Cache::clear_cache();
		} elseif ( class_exists( \WC_Cache_Helper::class ) ) {
			\WC_Cache_Helper::get_transient_version( 'bookings', true );
		}
	}

	private function getCopiesWithOriginalValue( string $metaKey, string $elementType ): array {
		$wpdb = $this->wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT copy_value.post_id, translated.element_id AS translated_id
				FROM {$wpdb->postmeta} copy_value
				INNER JOIN {$wpdb->postmeta} copy_of
					ON copy_of.post_id = copy_value.post_id AND copy_of.meta_key = %s
				INNER JOIN {$wpdb->postmeta} original_value
					ON original_value.post_id = copy_of.meta_value AND original_value.meta_key = %s
				INNER JOIN {$wpdb->prefix}icl_translations copy_language
					ON copy_language.element_id = copy_value.post_id AND copy_language.element_type = %s
				LEFT JOIN {$wpdb->prefix}icl_translations value_group
					ON value_group.element_id = copy_value.meta_value AND value_group.element_type = %s
				LEFT JOIN {$wpdb->prefix}icl_translations translated
					ON translated.trid = value_group.trid
					AND translated.language_code = copy_language.language_code
					AND translated.element_type = %s
				WHERE copy_value.meta_key = %s
					AND copy_value.meta_value <> ''
					AND copy_value.meta_value = original_value.meta_value",
				WCML_Bookings::BOOKING_DUPLICATE_OF_META,
				$metaKey,
				'post_' . WCML_Bookings::POST_TYPE,
				$elementType,
				$elementType,
				$metaKey
			)
		) ?: [];
	}
}
