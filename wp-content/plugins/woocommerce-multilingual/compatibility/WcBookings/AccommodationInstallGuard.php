<?php

namespace WCML\Compatibility\WcBookings;

class AccommodationInstallGuard implements \IWPML_Action {

	const VERSION_OPTION = 'wc_accommodation_bookings_version';

	const PRIORITY_BEFORE_ACCOMMODATION_INSTALL = 9;

	const PRIORITY_AFTER_ACCOMMODATION_INSTALL = 11;

	const CLIENT_CURRENCY_FILTER = 'wcml_scoped_client_currency';

	const SERIALIZED_PRE_113_RATE_PRICE = 's:14:"override_block";';

	private $wpdb;

	private $accommodationVersion;

	public function __construct( \wpdb $wpdb, $accommodationVersion ) {
		$this->wpdb                 = $wpdb;
		$this->accommodationVersion = $accommodationVersion;
	}

	public function add_hooks() {
		add_action( 'shutdown', [ $this, 'skipUpdateWithoutPre113Rates' ], self::PRIORITY_BEFORE_ACCOMMODATION_INSTALL );
	}

	public function skipUpdateWithoutPre113Rates() {
		if ( get_option( self::VERSION_OPTION ) ) {
			return;
		}

		if ( $this->hasPre113Rates() ) {
			$this->startStoreCurrencyScope();

			return;
		}

		update_option( self::VERSION_OPTION, $this->accommodationVersion );
	}

	public function answerStoreCurrency() {
		return wcml_get_woocommerce_currency_option();
	}

	public function endStoreCurrencyScope() {
		remove_filter( self::CLIENT_CURRENCY_FILTER, [ $this, 'answerStoreCurrency' ] );
	}

	private function startStoreCurrencyScope() {
		add_filter( self::CLIENT_CURRENCY_FILTER, [ $this, 'answerStoreCurrency' ] );
		add_action( 'shutdown', [ $this, 'endStoreCurrencyScope' ], self::PRIORITY_AFTER_ACCOMMODATION_INSTALL );
	}

	private function hasPre113Rates() {
		$wpdb = $this->wpdb;

		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_wc_booking_pricing' AND meta_value LIKE %s LIMIT 1",
				'%' . $wpdb->esc_like( self::SERIALIZED_PRE_113_RATE_PRICE ) . '%'
			)
		);

		return (bool) $found;
	}
}
