<?php

namespace WCML\Compatibility\WcSubscriptions\Shared;

use WC_Email;
use WC_Subscriptions_Plugin;
use WCML\Email\Registry;
use WCS_Email_Customer_Notification_Auto_Renewal;
use WCS_Email_Customer_Notification_Auto_Trial_Expiration;
use WCS_Email_Customer_Notification_Manual_Renewal;
use WCS_Email_Customer_Notification_Manual_Trial_Expiration;
use WCS_Email_Customer_Notification_Subscription_Expiration;
use WCS_Email_Customer_Renewal_Invoice;
use woocommerce_wpml;
use WPML\FP\Str;

class EmailHooks implements \IWPML_Action {

	const TEXT_DOMAIN = 'woocommerce-subscriptions';

	const CONSTRUCTOR_DEFAULT_TEXTS = [
		'WCS_Email_Completed_Renewal_Order'                       => [
			'subject' => [ 'Your %1$s renewal order from %2$s is complete', 'Default email subject for email to customer on completed renewal order', [ '{site_title}', '{order_date}' ] ],
			'heading' => [ 'Your renewal order is complete', 'Default email heading for email to customer on completed renewal order', [] ],
		],
		'WCS_Email_Completed_Switch_Order'                        => [
			'subject' => [ 'Your {site_title} subscription change from {order_date} is complete', null, [] ],
			'heading' => [ 'Your subscription change is complete', null, [] ],
		],
		'WCS_Email_Customer_Notification_Auto_Renewal'            => [
			'subject' => [ '[%1$s] %2$s, your subscription automatically renews in %3$s!', 'default email subject for subscription\'s automatic renewal notice', [ '{site_title}', '{customers_first_name}', '{time_until_renewal}' ] ],
			'heading' => [ 'Automatic renewal notice', null, [] ],
		],
		'WCS_Email_Customer_Notification_Auto_Trial_Expiration'   => [
			'subject' => [ '[%1$s] %2$s, your paid subscription starts soon!', 'default email subject for free trial expiry notification emails sent to the customer', [ '{site_title}', '{customers_first_name}' ] ],
			'heading' => [ 'Free trial expiration: automatic payment notice', null, [] ],
		],
		'WCS_Email_Customer_Notification_Manual_Renewal'          => [
			'subject' => [ '[%1$s] %2$s, your subscription is ready to be renewed!', 'default email subject for notification for a manually renewed subscription sent to the customer', [ '{site_title}', '{customers_first_name}' ] ],
			'heading' => [ 'Manual renewal notice', null, [] ],
		],
		'WCS_Email_Customer_Notification_Manual_Trial_Expiration' => [
			'subject' => [ '[%1$s] %2$s, your free trial is almost up!', 'default email subject for an email notification for a manually renewed subscription with free trial expiry emails sent to the customer', [ '{site_title}', '{customers_first_name}' ] ],
			'heading' => [ 'Free trial expiration: manual payment required', null, [] ],
		],
		'WCS_Email_Customer_Notification_Subscription_Expiration' => [
			'subject' => [ '[%1$s] %2$s, your subscription is about to expire!', 'default email subject for subscription expiry notification email sent to the customer', [ '{site_title}', '{customers_first_name}' ] ],
			'heading' => [ 'Subscription expiration notice', null, [] ],
		],
		'WCS_Email_New_Renewal_Order'                             => [
			'subject' => [ '[{site_title}] New subscription renewal order ({order_number}) - {order_date}', null, [] ],
			'heading' => [ 'New subscription renewal order', null, [] ],
		],
		'WCS_Email_New_Switch_Order'                              => [
			'subject' => [ '[{site_title}] Subscription Switched ({order_number}) - {order_date}', null, [] ],
			'heading' => [ 'Subscription Switched', null, [] ],
		],
		'WCS_Email_Cancelled_Subscription'                        => [
			'subject' => [ '[%s] Subscription Cancelled', 'default email subject for cancelled emails sent to the admin', [ '{site_title}' ] ],
			'heading' => [ 'Subscription Cancelled', null, [] ],
		],
		'WCS_Email_Expired_Subscription'                          => [
			'subject' => [ '[%s] Subscription Expired', 'default email subject for expired emails sent to the admin', [ '{site_title}' ] ],
			'heading' => [ 'Subscription Expired', null, [] ],
		],
		'WCS_Email_On_Hold_Subscription'                          => [
			'subject' => [ '[{site_title}] Subscription Suspended', 'default email subject for suspended emails sent to the admin', [] ],
			'heading' => [ 'Subscription Suspended', null, [] ],
		],
		'WCS_Email_Reactivated_Subscription'                      => [
			'subject' => [ '[%s] Subscription Reactivated', 'default email subject for reactivated emails sent to the admin', [ '{site_title}' ] ],
			'heading' => [ 'Subscription Reactivated', null, [] ],
		],
	];

	private $woocommerce_wpml;

	public function __construct( woocommerce_wpml $woocommerce_wpml ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
	}

	public function add_hooks() {
		add_action( 'init', [ $this, 'init' ], 9 );
		add_filter( 'wcml_email_text_domain', [ $this, 'set_email_text_domain' ], 10, 2 );
		add_filter( 'wcml_email_default_text', [ $this, 'getDefaultText' ], 10, 3 );

		add_filter( 'wcml_emails_to_translate', [ $this, 'registerEmails' ] );
	}

	public function init() {
		$renewal_notifications = [
			'woocommerce_generated_manual_renewal_order_renewal_notification',
			'woocommerce_order_status_failed_renewal_notification',
		];

		foreach ( $renewal_notifications as $renewal_notification ) {
			add_filter( $renewal_notification, [ $this, 'translate_renewal_notification' ], 9 );
		}
	}

	public function translate_renewal_notification( $order_id ) {
		if ( isset( WC()->mailer()->emails['WCS_Email_Customer_Renewal_Invoice'] ) ) {
			$this->woocommerce_wpml->emails->refresh_email_lang( $order_id );
		}
	}

	public function registerEmails( $emails ) {
		return Registry::add(
			$emails,
			[
				WCS_Email_Customer_Renewal_Invoice::class,
				WCS_Email_Customer_Notification_Manual_Trial_Expiration::class,
				WCS_Email_Customer_Notification_Auto_Trial_Expiration::class,
				WCS_Email_Customer_Notification_Manual_Renewal::class,
				WCS_Email_Customer_Notification_Auto_Renewal::class,
				WCS_Email_Customer_Notification_Subscription_Expiration::class,
			],
			self::TEXT_DOMAIN
		);
	}

	public function getDefaultText( $text, $email, $key ) {
		$declared = self::CONSTRUCTOR_DEFAULT_TEXTS[ get_class( $email ) ][ $key ] ?? null;
		if ( null !== $text || ! $declared ) {
			return $text;
		}

		list( $msgid, $context, $args ) = $declared;

		$translated = null === $context ? __( $msgid, self::TEXT_DOMAIN ) : _x( $msgid, $context, self::TEXT_DOMAIN );

		try {
			$formatted = $args ? vsprintf( $translated, $args ) : $translated;
		} catch ( \Throwable $e ) {
			$formatted = null;
		}

		return is_string( $formatted ) ? $formatted : null;
	}

	public function set_email_text_domain( $domain, WC_Email $email ) {

		$plugin = class_exists( 'WC_Subscriptions_Plugin' ) ? WC_Subscriptions_Plugin::instance() : null;

		if ( ! $plugin ) {
			return $domain;
		}

		return Str::startsWith( $plugin->get_plugin_directory(), $email->template_base )
			? self::TEXT_DOMAIN
			: $domain;
	}
}
