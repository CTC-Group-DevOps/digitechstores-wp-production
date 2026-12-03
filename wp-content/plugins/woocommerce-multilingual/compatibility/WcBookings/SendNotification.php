<?php

namespace WCML\Compatibility\WcBookings;

use WC_Booking;
use WC_Email;
use WCML_Bookings;

class SendNotification implements \IWPML_Action {

	const EMAIL_ID = 'booking_notification';

	private $notifiedBookingIds = [];

	private $approvedBooking;

	public function add_hooks() {
		add_filter( 'woocommerce_email_recipient_' . self::EMAIL_ID, [ $this, 'filterRecipient' ], 10, 3 );
	}

	public function filterRecipient( $recipient, $booking, $email = null ) {
		if ( ! $booking instanceof WC_Booking || ! $email instanceof WC_Email ) {
			return $recipient;
		}

		if ( $booking === $this->approvedBooking ) {
			return $recipient;
		}

		$originalId = WCML_Bookings::getOriginalBookingId( (int) $booking->get_id() );
		if ( $originalId ) {
			$booking = get_wc_booking( $originalId );
			if ( ! $booking instanceof WC_Booking ) {
				return '';
			}
		}

		if ( in_array( $booking->get_id(), $this->notifiedBookingIds, true ) ) {
			return '';
		}

		if ( $originalId ) {
			$recipient = $this->useBooking( $email, $booking, (string) $recipient );
		}

		$this->replaceTag( $email, '{booking_id}', $booking->get_id() );

		$email->settings['subject'] = '';
		$email->settings['heading'] = '';

		$this->notifiedBookingIds[] = $booking->get_id();
		$this->approvedBooking      = $booking;

		return $recipient;
	}

	private function useBooking( WC_Email $email, WC_Booking $booking, string $recipient ): string {
		$email->object = $booking;

		$product = $booking->get_product();
		if ( $product ) {
			$this->replaceTag( $email, '{product_title}', $product->get_title() );
		}

		$order = $booking->get_order();

		return $order ? $order->get_billing_email() : $recipient;
	}

	private function replaceTag( WC_Email $email, string $tag, $value ) {
		foreach ( array_keys( $email->find, $tag, true ) as $key ) {
			$email->replace[ $key ] = $value;
		}
	}
}
