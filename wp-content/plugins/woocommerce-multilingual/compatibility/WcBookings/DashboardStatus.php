<?php

namespace WCML\Compatibility\WcBookings;

use WCML_Bookings;
use wpdb;

class DashboardStatus implements \IWPML_Action {

	const STATUS_WIDGET_ACTION = 'woocommerce_after_dashboard_status_widget';

	private $wpdb;

	public function __construct( wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function add_hooks() {
		add_action( self::STATUS_WIDGET_ACTION, [ $this, 'startCountingOriginalBookingsOnly' ], PHP_INT_MIN );
		add_action( self::STATUS_WIDGET_ACTION, [ $this, 'stopCountingOriginalBookingsOnly' ], PHP_INT_MAX );
	}

	public function startCountingOriginalBookingsOnly() {
		add_filter( 'query', [ $this, 'excludeBookingCopiesFromCount' ] );
	}

	public function stopCountingOriginalBookingsOnly() {
		remove_filter( 'query', [ $this, 'excludeBookingCopiesFromCount' ] );
	}

	public function excludeBookingCopiesFromCount( $query ) {
		if ( ! is_string( $query ) || ! $this->isBookingsCountQuery( $query ) ) {
			return $query;
		}

		return $query
			. ' AND NOT EXISTS ( SELECT 1 FROM ' . $this->wpdb->postmeta . ' AS booking_copy'
			. ' WHERE booking_copy.post_id = wcbookings.ID'
			. ' AND booking_copy.meta_key = ' . $this->wpdb->prepare( '%s', WCML_Bookings::BOOKING_DUPLICATE_OF_META ) . ' )';
	}

	private function isBookingsCountQuery( string $query ): bool {
		return false !== strpos( $query, 'COUNT(DISTINCT wcbookings.ID)' )
			&& false !== strpos( $query, "FROM {$this->wpdb->posts} AS wcbookings" );
	}
}
