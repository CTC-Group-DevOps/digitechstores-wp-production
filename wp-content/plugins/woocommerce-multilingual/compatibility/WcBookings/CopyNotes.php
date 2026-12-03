<?php

namespace WCML\Compatibility\WcBookings;

use WC_Bookings_Notes_Meta_Box;
use WCML_Bookings;
use WP_Post;

class CopyNotes implements \IWPML_Action {

	public function add_hooks() {
		if ( class_exists( WC_Bookings_Notes_Meta_Box::class ) ) {
			add_action( 'add_meta_boxes_' . WCML_Bookings::POST_TYPE, [ $this, 'showOriginalNotesOnCopy' ] );
		}
	}

	public function showOriginalNotesOnCopy( $post ): void {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$originalId = WCML_Bookings::getOriginalBookingId( (int) $post->ID );
		$original   = $originalId ? get_post( $originalId ) : null;
		if ( ! $original instanceof WP_Post ) {
			return;
		}

		$notesBox = new WC_Bookings_Notes_Meta_Box();
		add_meta_box(
			$notesBox->id,
			$notesBox->title,
			function () use ( $notesBox, $original ) {
				$this->renderNotes( $notesBox, $original );
			},
			WCML_Bookings::POST_TYPE,
			$notesBox->context,
			$notesBox->priority
		);
	}

	private function renderNotes( WC_Bookings_Notes_Meta_Box $notesBox, WP_Post $original ): void {
		global $booking;

		$copyBooking = $booking;
		$notesBox->meta_box_inner( $original );
		$booking = $copyBooking;
	}
}
