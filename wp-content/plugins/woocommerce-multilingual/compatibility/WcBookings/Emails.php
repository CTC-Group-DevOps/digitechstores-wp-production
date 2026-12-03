<?php

namespace WCML\Compatibility\WcBookings;

use WCML\Email\Registry;
use WPML\FP\Fns;
use WPML\FP\Maybe;
use WPML\FP\Obj;

use function WPML\FP\partial;
use function WPML\FP\partialRight;

class Emails implements \IWPML_Action {

	const DOMAIN = 'woocommerce-bookings';

	const PRIORITY_BEFORE_EMAIL_TRIGGER = 9;

	private $sitepress;

	private $woocommerce_wpml;

	private $woocommerce;

	private $initialStates = [];

	public function __construct( \SitePress $sitepress, \woocommerce_wpml $woocommerce_wpml, \WooCommerce $woocommerce ) {
		$this->sitepress        = $sitepress;
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->woocommerce      = $woocommerce;
	}

	public function add_hooks() {
		add_filter( 'wcml_emails_to_translate', [ $this, 'registerEmails' ] );

		wpml_collect( [
			'woocommerce_admin_new_booking_notification'              => [ \WC_Email_New_Booking::class ],
			'woocommerce_booking_pending-confirmation'                => [ \WC_Email_Booking_Pending_Confirmation::class ],
			'woocommerce_booking_confirmed_notification'              => [ \WC_Email_Booking_Confirmed::class ],
			'wc-booking-reminder'                                     => [ \WC_Email_Booking_Reminder::class ],
			'woocommerce_booking_pending-confirmation_to_cancelled_notification' => [
				\WC_Email_Booking_Cancelled::class,
				\WC_Email_Admin_Booking_Cancelled::class,
			],
			'woocommerce_booking_confirmed_to_cancelled_notification' => [
				\WC_Email_Booking_Cancelled::class,
				\WC_Email_Admin_Booking_Cancelled::class,
			],
			'woocommerce_booking_paid_to_cancelled_notification'      => [
				\WC_Email_Booking_Cancelled::class,
				\WC_Email_Admin_Booking_Cancelled::class,
			],
			'woocommerce_booking_unpaid_to_cancelled_notification'    => [
				\WC_Email_Booking_Cancelled::class,
				\WC_Email_Admin_Booking_Cancelled::class,
			],
		] )->each( function( $classes, $hook ) {
			add_action( $hook, $this->handle( $classes ), self::PRIORITY_BEFORE_EMAIL_TRIGGER );
			add_action( $hook, $this->closeEmailLanguageScope(), \WCML_Emails::PRIORITY_AFTER_EMAIL_IS_SENT );
		} );
	}

	public function registerEmails( $emails ) {
		return Registry::add(
			$emails,
			[
				\WC_Email_New_Booking::class,
				\WC_Email_Booking_Pending_Confirmation::class,
				\WC_Email_Booking_Confirmed::class,
				\WC_Email_Booking_Reminder::class,
				\WC_Email_Booking_Cancelled::class,
				\WC_Email_Admin_Booking_Cancelled::class,
			],
			self::DOMAIN
		);
	}

	private function closeEmailLanguageScope() {
		return function() {
			$this->woocommerce_wpml->emails->close_email_language_scope();
		};
	}

	public function handle( $classes ) {
		return function( $bookingId ) use ( $classes ) {
			wpml_collect( $classes )
				->map( partial( [ $this, 'sendWithoutDuplicates' ], $bookingId ) );
		};
	}

	public function sendWithoutDuplicates( $bookingId, $class ) {
		$emailObject = $this->getEmailObject( $class );
		if ( ! $emailObject ) {
			return;
		}

		if ( $emailObject->is_customer_email() ) {
			$this->woocommerce_wpml->emails->refresh_email_lang( $bookingId );
		} else {
			Maybe::fromNullable( $this->getAdminUserLanguage( $class ) )
				->map( [ $this->woocommerce_wpml->emails, 'change_email_language' ] );
		}

		if ( ! array_key_exists( $class, $this->initialStates ) ) {
			$this->initialStates[ $class ] = $emailObject->enabled;
		} else {
			$emailObject->enabled = $this->initialStates[ $class ];
		}
		if ( method_exists( $emailObject, 'trigger' ) ) {
			$emailObject->trigger( $bookingId );
		}
		$emailObject->enabled = 'no';
	}

	private function getAdminUserLanguage( $class ) {
		return Maybe::fromNullable( $this->getEmailObject( $class ) )
			->map( Obj::prop( 'recipient' ) )
			->map( partial( 'get_user_by', 'email' ) )
			->map( Obj::prop( 'ID' ) )
			->map( partialRight( [ $this->sitepress, 'get_user_admin_language' ], true ) )
			->getOrElse( null );
	}

	private function getEmailObject( $emailClass ) {
		return Maybe::of( $emailClass )
			->map( Obj::path( [ 'emails', Fns::__ ], $this->woocommerce->mailer() ) )
			->getOrElse( null );
	}

}
