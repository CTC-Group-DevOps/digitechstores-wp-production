<?php

namespace WCML\Compatibility\WcBookings;

class AccommodationRateCosts {

	const RATE_PRICE_PREFIX = 'override_block_';
	const RATE_COST_PREFIX  = 'cost_';
	const MODIFIER_MINUS    = 'minus';

	public static function withCurrencyCosts( array $pricing, array $baseCosts ): array {
		foreach ( $pricing as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			foreach ( $baseCosts as $code => $baseCost ) {
				$costKey = self::RATE_COST_PREFIX . $code;
				unset( $pricing[ $key ][ $costKey ] );

				$ratePrice = $row[ self::RATE_PRICE_PREFIX . $code ] ?? '';
				if ( ! self::isAmount( $ratePrice ) || ! self::isAmount( $baseCost ) ) {
					continue;
				}

				$difference = (float) $ratePrice - (float) $baseCost;
				$isMinus    = self::MODIFIER_MINUS === ( $row['modifier'] ?? '' );

				$pricing[ $key ][ $costKey ] = (string) ( $isMinus ? -$difference : $difference );
			}
		}

		return $pricing;
	}

	public static function repairStoredRates( \wpdb $wpdb ): int {
		$repaired = 0;

		foreach ( self::getProductsWithManualCosts( $wpdb ) as $productId ) {
			$pricing = maybe_unserialize( get_post_meta( $productId, '_wc_booking_pricing', true ) );
			if ( ! is_array( $pricing ) ) {
				continue;
			}

			$baseCosts = [];
			foreach ( self::currenciesOf( $pricing ) as $code ) {
				$baseCosts[ $code ] = get_post_meta( $productId, BlockCostMigration::BASE_COST_PREFIX . $code, true );
			}

			$updated = self::withCurrencyCosts( $pricing, $baseCosts );
			if ( $updated !== $pricing ) {
				update_post_meta( $productId, '_wc_booking_pricing', $updated );
				$repaired++;
			}
		}

		return $repaired;
	}

	private static function getProductsWithManualCosts( \wpdb $wpdb ): array {
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"
				SELECT DISTINCT relationship.object_id
				FROM {$wpdb->term_relationships} relationship
				INNER JOIN {$wpdb->term_taxonomy} taxonomy
					ON taxonomy.term_taxonomy_id = relationship.term_taxonomy_id
					AND taxonomy.taxonomy = 'product_type'
				INNER JOIN {$wpdb->terms} term
					ON term.term_id = taxonomy.term_id
					AND term.slug = %s
				INNER JOIN {$wpdb->postmeta} status
					ON status.post_id = relationship.object_id
					AND status.meta_key = %s
					AND status.meta_value = '1'
				",
				BlockCostMigration::ACCOMMODATION_PRODUCT_TYPE,
				Prices::CUSTOM_COSTS_STATUS_KEY
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	private static function currenciesOf( array $pricing ): array {
		$codes = [];
		foreach ( $pricing as $row ) {
			foreach ( is_array( $row ) ? array_keys( $row ) : [] as $field ) {
				if ( 0 === strpos( (string) $field, self::RATE_PRICE_PREFIX ) ) {
					$codes[ substr( (string) $field, strlen( self::RATE_PRICE_PREFIX ) ) ] = true;
				}
			}
		}

		return array_keys( $codes );
	}

	private static function isAmount( $value ): bool {
		return is_scalar( $value ) && '' !== trim( (string) $value ) && is_numeric( $value );
	}
}
