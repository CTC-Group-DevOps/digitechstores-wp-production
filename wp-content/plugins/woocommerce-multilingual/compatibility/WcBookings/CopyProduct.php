<?php

namespace WCML\Compatibility\WcBookings;

use WC_Booking;
use WCML_Bookings;

class CopyProduct implements \IWPML_Action {

	const BOOKING_SCREEN_PRODUCT_FIELD = 'product_or_resource_id';
	const BOOKING_SCREEN_NONCE_FIELD   = 'wc_bookings_details_meta_box_nonce';

	private $originalIds = [];

	public function add_hooks() {
		add_filter( 'woocommerce_booking_get_product_id', [ $this, 'useOriginalProduct' ], 10, 2 );
		add_filter( 'woocommerce_booking_get_resource_id', [ $this, 'useOriginalResource' ], 10, 2 );
		add_action( 'woocommerce_before_booking_object_save', [ $this, 'keepCopyUncounted' ] );
		add_action( 'save_post_' . WCML_Bookings::POST_TYPE, [ $this, 'sendProductOfCopyFromBookingScreen' ] );
	}

	public function sendProductOfCopyFromBookingScreen( $postId ): void {
		if (
			! isset( $_POST[ self::BOOKING_SCREEN_PRODUCT_FIELD ], $_POST[ self::BOOKING_SCREEN_NONCE_FIELD ] )
			|| '' !== $_POST[ self::BOOKING_SCREEN_PRODUCT_FIELD ]
		) {
			return;
		}

		$booking = get_wc_booking( (int) $postId );
		if ( ! $booking instanceof WC_Booking || ! $this->getOriginalId( $booking ) ) {
			return;
		}

		$productId = (int) $booking->get_product_id();
		if ( $productId ) {
			$resourceId = (int) $booking->get_resource_id();

			$_POST[ self::BOOKING_SCREEN_PRODUCT_FIELD ] = $resourceId ? $productId . '=>' . $resourceId : (string) $productId;
		}
	}

	public function useOriginalProduct( $productId, $booking = null ) {
		return $productId ?: $this->getOriginalValue( $booking, WCML_Bookings::BOOKING_PRODUCT_ID_META, 'post_product', $productId );
	}

	public function useOriginalResource( $resourceId, $booking = null ) {
		return $resourceId ?: $this->getOriginalValue( $booking, WCML_Bookings::BOOKING_RESOURCE_ID_META, 'post_bookable_resource', $resourceId );
	}

	public function keepCopyUncounted( $booking ): void {
		if ( ! $booking instanceof WC_Booking ) {
			return;
		}

		$originalId = $this->getOriginalId( $booking );
		if ( ! $originalId ) {
			return;
		}

		$copyLanguage = (string) apply_filters( 'wpml_element_language_code', null, [ 'element_id' => $booking->get_id(), 'element_type' => WCML_Bookings::POST_TYPE ] );

		if ( $this->isOriginalsValue( $originalId, WCML_Bookings::BOOKING_PRODUCT_ID_META, 'post_product', (int) $booking->get_product_id( 'edit' ), $copyLanguage ) ) {
			$booking->set_product_id( 0 );
		}

		if ( $this->isOriginalsValue( $originalId, WCML_Bookings::BOOKING_RESOURCE_ID_META, 'post_bookable_resource', (int) $booking->get_resource_id( 'edit' ), $copyLanguage ) ) {
			$booking->set_resource_id( 0 );
		}
	}

	private function isOriginalsValue( int $originalId, string $metaKey, string $elementType, int $value, string $copyLanguage ): bool {
		$originalValue = (int) get_post_meta( $originalId, $metaKey, true );

		return $value
			&& $originalValue
			&& in_array( $value, [ $originalValue, $this->getSourceId( $originalValue, $elementType ) ], true )
			&& $copyLanguage !== apply_filters( 'wpml_element_language_code', null, [ 'element_id' => $value, 'element_type' => substr( $elementType, strlen( 'post_' ) ) ] );
	}

	private function getOriginalValue( $booking, string $metaKey, string $elementType, $default ) {
		$originalId = $booking instanceof WC_Booking ? $this->getOriginalId( $booking ) : 0;
		if ( ! $originalId ) {
			return $default;
		}

		$value = (int) get_post_meta( $originalId, $metaKey, true );

		return $value ? $this->getSourceId( $value, $elementType ) : 0;
	}

	private function getSourceId( int $elementId, string $elementType ): int {
		return (int) ( apply_filters( 'wpml_original_element_id', null, $elementId, $elementType ) ?: $elementId );
	}

	private function getOriginalId( WC_Booking $booking ): int {
		$bookingId = (int) $booking->get_id();
		if ( ! $bookingId ) {
			return 0;
		}

		if ( ! isset( $this->originalIds[ $bookingId ] ) ) {
			$this->originalIds[ $bookingId ] = WCML_Bookings::getOriginalBookingId( $bookingId );
		}

		return $this->originalIds[ $bookingId ];
	}
}
