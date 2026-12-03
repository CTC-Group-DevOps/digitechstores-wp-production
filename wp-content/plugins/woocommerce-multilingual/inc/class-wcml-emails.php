<?php

use WCML\Email\Registry;
use WCML\Email\LanguageResolver;
use WPML\FP\Fns;
use WPML\FP\Obj;

class WCML_Emails {

	const DEFAULT_TEXT_VARIANT_KEYS = [ 'subject_partial', 'subject_paid', 'heading_partial', 'heading_paid' ];

	const ADDITIONAL_CONTENT_KEY = 'additional_content';

	const PRIORITY_AFTER_STATUS_CHANGE_EMAIL = 11;
	const PRIORITY_BEFORE_EMAIL_SET_LANGUAGE = 9;

	const PRIORITY_AFTER_EMAIL_IS_SENT = 1000;

	const FILTER_ACTION_LANGUAGES = 'wcml_email_action_languages';

	const PRIORITY_AFTER_ACTION_HANDLER = 11;

	private $action_languages = [];

	private $action_scope_depths = [];

	private $order_id = false;

	private $email_language_scope = [];

	private $email_currency;

	private $default_read_before_scope;

	private $converting_home_url = false;

	private $original_formats = [];

	private $admin_language = false;

	private $rest_language;

	private $wcmlStrings;

	private $sitepress;

	private $woocommerce;

	private $registry;

	public function __construct( WCML_WC_Strings $wcmlStrings, SitePress $sitepress, WooCommerce $woocommerce, ?Registry $registry = null ) {
		$this->wcmlStrings = $wcmlStrings;
		$this->sitepress   = $sitepress;
		$this->woocommerce = $woocommerce;
		$this->registry    = $registry ?? new Registry();
	}

	public function add_hooks() {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			add_action(
				'woocommerce_order_status_completed_notification',
				[
					$this,
					'email_heading_completed',
				],
				self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE
			);
			add_action( 'woocommerce_order_status_changed', [ $this, 'comments_language' ], 10 );

			$this->add_hooks_to_restore_language_for_admin_notes();
		}

		add_action( 'woocommerce_new_customer_note_notification', [ $this, 'email_heading_note' ], self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE );

		\WCML\Request\Ajax::listen( 'woocommerce_mark_order_status', [ $this, 'email_refresh_in_ajax' ], 'WooCommerce order-status change: switches the e-mail language for the host request; verifies the WooCommerce nonce and edit_shop_orders itself', self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE );

		foreach ( [ 'pending', 'failed', 'cancelled', 'on-hold' ] as $state ) {
			add_action(
				'woocommerce_order_status_' . $state . '_to_processing_notification',
				[
					$this,
					'email_heading_processing',
				],
				self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE
			);
		}

		foreach ( [ 'pending', 'failed', 'cancelled' ] as $state ) {
			add_action(
				'woocommerce_order_status_' . $state . '_to_on-hold_notification',
				[
					$this,
					'email_heading_on_hold',
				],
				self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE
			);
		}

		$this->add_hooks_to_close_the_email_language_scope();

		add_filter( 'icl_current_string_language', [ $this, 'icl_current_string_language' ], 10, 2 );

		foreach ( [ 'pending', 'failed', 'cancelled' ] as $from_state ) {
			foreach ( [ 'processing', 'completed', 'on-hold' ] as $to_state ) {
				add_action(
					'woocommerce_order_status_' . $from_state . '_to_' . $to_state . '_notification',
					[
						$this,
						'new_order_admin_email',
					],
					self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE
				);
			}
		}

		add_action( 'woocommerce_before_resend_order_emails', [ $this, 'backend_new_order_admin_email' ], self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE );

		add_filter( 'wcml_scoped_client_currency', [ $this, 'client_currency_in_email_scope' ] );

		add_filter(
			'woocommerce_allow_send_queued_transactional_email',
			[
				$this,
				'send_queued_transactional_email',
			],
			10,
			3
		);

		foreach ( [ 'processing', 'on-hold' ] as $from_state ) {
			add_action(
				'woocommerce_order_status_' . $from_state . '_to_cancelled_notification',
				[
					$this,
					'customer_cancelled_order_email',
				],
				self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE
			);
		}

		add_filter( 'woocommerce_email_get_option', [ $this, 'set_email_language_from_object' ], 1, 4 );
		add_filter( 'woocommerce_email_get_option', [ $this, 'filter_emails_strings' ], 10, 4 );
		add_filter( 'woocommerce_email_format_string', [ $this, 'format_default_text_in_email_language' ], 1, 2 );

		add_filter( 'woocommerce_email_setup_locale', '__return_false' );
		add_filter( 'woocommerce_email_restore_locale', '__return_false' );

		add_filter( 'woocommerce_email_heading_new_order', [ $this, 'new_order_email_heading' ] );
		add_filter( 'woocommerce_email_subject_new_order', [ $this, 'new_order_email_subject' ] );

		add_filter(
			'woocommerce_email_heading_customer_on_hold_order',
			[
				$this,
				'customer_on_hold_order_heading',
			]
		);
		add_filter(
			'woocommerce_email_subject_customer_on_hold_order',
			[
				$this,
				'customer_on_hold_order_subject',
			]
		);

		add_filter(
			'woocommerce_email_heading_customer_processing_order',
			[
				$this,
				'customer_processing_order_heading',
			]
		);
		add_filter(
			'woocommerce_email_subject_customer_processing_order',
			[
				$this,
				'customer_processing_order_subject',
			]
		);

		add_action( 'woocommerce_low_stock_notification', [ $this, 'low_stock_admin_notification' ], self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE );
		add_action( 'woocommerce_no_stock_notification', [ $this, 'no_stock_admin_notification' ], self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE );
		add_action( 'woocommerce_product_on_backorder_notification', [ $this, 'backorder_admin_notification' ], self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE );

		add_filter( 'woocommerce_rest_pre_insert_shop_order_object', [ $this, 'set_rest_language' ], 10, 2 );
	}

	private function add_hooks_to_close_the_email_language_scope() {
		foreach ( [ 'woocommerce_email_sent', 'woocommerce_email_disabled', 'woocommerce_email_skipped', 'shutdown' ] as $action ) {
			add_action( $action, [ $this, 'close_email_language_scope' ], self::PRIORITY_AFTER_EMAIL_IS_SENT );
		}

		add_action( 'init', [ $this, 'add_hooks_to_open_the_scope_for_actions' ] );
	}

	public static function addActionLanguage( array $actions, $action, callable $resolve ) {
		$actions[ $action ]   = self::listOfCallables( $actions[ $action ] ?? [] );
		$actions[ $action ][] = $resolve;

		return $actions;
	}

	private static function listOfCallables( $declared ) {
		if ( is_callable( $declared ) ) {
			return [ $declared ];
		}

		return array_values( array_filter( is_array( $declared ) ? $declared : [], 'is_callable' ) );
	}

	public function add_hooks_to_open_the_scope_for_actions() {
		$declared = apply_filters( self::FILTER_ACTION_LANGUAGES, [] );

		foreach ( is_array( $declared ) ? $declared : [] as $action => $resolvers ) {
			$resolvers = self::listOfCallables( $resolvers );

			if ( is_string( $action ) && $resolvers ) {
				$this->action_languages[ $action ] = $resolvers;
				add_action( $action, [ $this, 'openForAction' ], self::PRIORITY_BEFORE_EMAIL_SET_LANGUAGE, 10 );
				add_action( $action, [ $this, 'closeForAction' ], self::PRIORITY_AFTER_ACTION_HANDLER, 0 );
			}
		}
	}

	public function openForAction( ...$args ) {
		$action = (string) current_filter();

		if ( ! isset( $this->action_languages[ $action ] ) ) {
			return;
		}

		$this->action_scope_depths[ $action ][] = count( $this->email_language_scope );

		foreach ( $this->action_languages[ $action ] as $resolve ) {
			$language = call_user_func_array( $resolve, $args );

			if ( null !== $language ) {
				if ( is_string( $language ) && '' !== $language ) {
					$this->open_scope_for_email_language( $language );
				}

				return;
			}
		}
	}

	public function closeForAction() {
		$action = (string) current_filter();

		if ( empty( $this->action_scope_depths[ $action ] ) ) {
			return;
		}

		$this->unwind_email_language_scope( (int) array_pop( $this->action_scope_depths[ $action ] ) );
	}

	private function open_scope_for_email_language( $language ) {
		if ( $this->needsEmailLanguageScope( $language ) ) {
			$this->change_email_language( $language );
			$this->force_translating_admin_options_in_backend();
		}
	}

	private function add_hooks_to_restore_language_for_admin_notes() {
		wpml_collect( [
			'pending',
			'processing',
			'on-hold',
			'completed',
			'cancelled',
			'refunded',
			'failed',
		] )->each( function ( $status ) {
			add_action( 'woocommerce_order_status_' . $status, [ $this, 'comments_language' ], self::PRIORITY_AFTER_STATUS_CHANGE_EMAIL );
		} );
	}

	public function email_refresh_in_ajax() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		if ( ! check_admin_referer( 'woocommerce-mark-order-status' ) ) {
			return;
		}
		if ( isset( $_GET['order_id'] ) ) {
			$this->refresh_email_lang( (int) $_GET['order_id'] );

			if ( isset( $_GET['status'] ) && 'completed' === $_GET['status'] ) {
				$this->email_heading_completed( (int) $_GET['order_id'], true );
			}

			return true;
		}
	}

	public function refresh_email_lang_complete( $order_id ) {

		$this->order_id = $order_id;
		$this->refresh_email_lang( $order_id );
		$this->email_heading_completed( $order_id, true );
	}

	public function email_header( $order ) {

		if ( is_array( $order ) ) {
			$order = $order['order_id'];
		} elseif ( is_object( $order ) ) {
			$order = method_exists( 'WC_Order', 'get_id' ) ? $order->get_id() : $order->id;
		}

		$this->refresh_email_lang( $order );
	}


	public function set_email_language_from_object( $value, WC_Email $email, $old_value, $key ) {
		if ( empty( $email->object ) || doing_filter( 'woocommerce_email_classes' ) ) {
			return $value;
		}

		$isCustomerEmail = $email->is_customer_email();
		if ( ! $isCustomerEmail && ! $this->registry->has( $email ) ) {
			return $value;
		}

		$levels = count( $this->email_language_scope );
		$this->open_scope_for_email_language( $isCustomerEmail ? $this->get_email_customer_language( $email ) : $this->get_email_admin_language( $email ) );

		$opened = count( $this->email_language_scope ) > $levels;

		if (
			self::hasDefaultText( $key )
			&& ( $opened || null !== $this->getDeclaredDefaultText( $email, $key ) )
		) {
			$this->default_read_before_scope = [ $email, $key ];
		}

		if ( $opened ) {
			self::formatOrderDateInEmailLanguage( $email );
		}

		if ( $isCustomerEmail && $email->object instanceof WC_Abstract_Order ) {
			$currency             = $email->object->get_currency();
			$this->email_currency = $currency ? $currency : null;
		}

		return $value;
	}

	private function get_email_customer_language( WC_Email $email ) {
		return LanguageResolver::resolve( $email ) ?? $this->rest_language;
	}

	public function format_default_text_in_email_language( $string, $email ) {
		if ( ! $this->default_read_before_scope || $this->default_read_before_scope[0] !== $email ) {
			return $string;
		}

		$key                             = $this->default_read_before_scope[1];
		$this->default_read_before_scope = null;

		$saved = get_option( self::getSettingsOptionKey( $email ), [] );
		if ( is_array( $saved ) && '' !== (string) ( $saved[ $key ] ?? '' ) ) {
			return $string;
		}

		$default = $this->getDeclaredDefaultText( $email, $key );

		if ( null === $default ) {
			$method  = 0 === strpos( $key, 'subject' ) ? 'get_default_subject' : 'get_default_heading';
			$args    = in_array( $key, self::DEFAULT_TEXT_VARIANT_KEYS, true ) ? [ true ] : [];
			$default = call_user_func_array( [ $email, $method ], $args );
		}

		return $default ? $email->format_string( $default ) : $string;
	}

	private function getDeclaredDefaultText( WC_Email $email, $key ) {
		$text = apply_filters( 'wcml_email_default_text', null, $email, $key );

		return is_string( $text ) && '' !== $text ? $text : null;
	}

	private static function formatOrderDateInEmailLanguage( WC_Email $email ) {
		if ( ! $email->object instanceof WC_Abstract_Order ) {
			return;
		}

		$hasPlaceholder = isset( $email->placeholders['{order_date}'] );
		$legacyIndex = isset( $email->find, $email->replace ) ? array_search( '{order_date}', $email->find, true ) : false;
		$hasLegacy   = false !== $legacyIndex && array_key_exists( $legacyIndex, $email->replace );

		if ( ! $hasPlaceholder && ! $hasLegacy ) {
			return;
		}

		$date = $email->object->get_date_created();
		if ( ! $date ) {
			return;
		}

		$formatted = wc_format_datetime( $date );

		if ( $hasPlaceholder ) {
			$email->placeholders['{order_date}'] = $formatted;
		}

		if ( $hasLegacy ) {
			$email->replace[ $legacyIndex ] = $formatted;
		}
	}

	private static function hasDefaultText( $key ) {
		return in_array( $key, [ 'subject', 'subject_full', 'heading', 'heading_full' ], true )
			|| in_array( $key, self::DEFAULT_TEXT_VARIANT_KEYS, true );
	}

	public function client_currency_in_email_scope( $currency ) {
		return null !== $this->email_currency ? $this->email_currency : $currency;
	}

	public function home_url_in_email_language( $url ) {
		if ( ! $this->email_language_scope || $this->converting_home_url ) {
			return $url;
		}

		$this->converting_home_url = true;

		try {
			return (string) $this->sitepress->convert_url( $url, $this->sitepress->get_current_language() );
		} finally {
			$this->converting_home_url = false;
		}
	}

	public function date_format_in_email_language( $format ) {
		return $this->format_in_email_language( 'date_format', $format );
	}

	public function time_format_in_email_language( $format ) {
		return $this->format_in_email_language( 'time_format', $format );
	}

	private function format_in_email_language( $option, $format ) {
		$top = end( $this->email_language_scope );
		if ( ! $top ) {
			return $format;
		}

		if ( ! array_key_exists( $option, $this->original_formats ) ) {
			$this->original_formats[ $option ] = apply_filters( 'wpml_unfiltered_admin_string', false, $option );
		}

		$original = $this->original_formats[ $option ];
		if ( ! is_string( $original ) || '' === $original ) {
			return $format;
		}

		$translation = apply_filters( 'wpml_translate_single_string', $original, 'admin_texts_' . $option, $option, $top['language'] );

		return is_string( $translation ) && '' !== $translation && $translation !== $original ? $translation : $format;
	}

	public function refresh_email_lang( $order_id ) {

		$language = $this->get_order_language( $order_id );

		if ( ! empty( $language ) ) {
			$this->change_email_language( $language );
		}

		$this->force_translating_admin_options_in_backend();
	}

	private function force_translating_admin_options_in_backend() {

		do_action(
			'wpml_st_force_translate_admin_options',
			[
				'woocommerce_checkout_privacy_policy_text',
				'woocommerce_email_footer_text',
				'woocommerce_email_header_image',
				'woocommerce_email_from_address',
				'woocommerce_email_from_name',
				'woocommerce_price_decimal_sep',
				'woocommerce_price_thousand_sep',
				'woocommerce_registration_privacy_policy_text',
			]
		);
	}

	public function get_order_language( $order_id ) {

		if ( is_array( $order_id ) ) {
			if ( isset( $order_id['order_id'] ) ) {
				$order_id = $order_id['order_id'];
			} else {
				return null;
			}
		}

		$language = WCML_Orders::getLanguage( $order_id );

		if ( ! $language ) {
			$language = $this->rest_language;
		}

		return $language;
	}

	public function email_footer() {
		$this->close_email_language_scope();
	}

	private function open_email_language_scope( $lang ) {
		if ( $this->needsEmailLanguageScope( $lang ) ) {
			$this->sitepress->switch_lang( $lang, true );

			$locale          = (string) $this->sitepress->get_locale( $lang );
			$locale_switched = '' !== $locale && switch_to_locale( $locale );

			if ( ! $this->email_language_scope ) {
				add_filter( 'home_url', [ $this, 'home_url_in_email_language' ] );
				add_filter( 'woocommerce_date_format', [ $this, 'date_format_in_email_language' ] );
				add_filter( 'woocommerce_time_format', [ $this, 'time_format_in_email_language' ] );
			}

			$this->email_language_scope[] = [
				'language'  => $lang,
				'locale'    => $locale_switched,
				'countries' => $this->replace_countries(),
			];
		}
	}

	private function needsEmailLanguageScope( $lang ): bool {
		if ( ! $lang ) {
			return false;
		}

		if ( $lang !== $this->sitepress->get_current_language() ) {
			return true;
		}

		$top = end( $this->email_language_scope );
		if ( $top && $lang === $top['language'] ) {
			return false;
		}

		$locale = (string) $this->sitepress->get_locale( $lang );

		return '' !== $locale && $locale !== determine_locale();
	}

	private function replace_countries() {
		$countries = Obj::prop( 'countries', $this->woocommerce );

		if ( ! $countries instanceof WC_Countries ) {
			return null;
		}

		$this->woocommerce->countries = new WC_Countries();

		return $countries;
	}

	public function close_email_language_scope() {
		$this->unwind_email_language_scope( 0 );
	}

	private function unwind_email_language_scope( $depth ) {
		$had_levels = count( $this->email_language_scope ) > $depth;

		for ( $level = count( $this->email_language_scope ); $level > $depth; $level-- ) {
			$pushed = array_pop( $this->email_language_scope );

			if ( $pushed['locale'] ) {
				restore_previous_locale();
			}

			$this->sitepress->switch_lang();

			if ( $pushed['countries'] ) {
				$this->woocommerce->countries = $pushed['countries'];
			}
		}

		if ( 0 === $depth ) {
			if ( $had_levels ) {
				remove_filter( 'home_url', [ $this, 'home_url_in_email_language' ] );
				remove_filter( 'woocommerce_date_format', [ $this, 'date_format_in_email_language' ] );
				remove_filter( 'woocommerce_time_format', [ $this, 'time_format_in_email_language' ] );
			}

			$this->email_currency = null;
		}
	}

	public function comments_language() {

		if ( is_admin() && false !== $this->admin_language ) {
			$this->change_email_language( $this->admin_language );
		} else {
			$this->change_email_language( $this->wcmlStrings->get_domain_language( 'woocommerce' ) );
		}
	}


	public function email_heading_completed( $order_id, $no_checking = false ) {
		$email = $this->getEmailObject( WC_Email_Customer_Completed_Order::class, $no_checking );

		if ( $email instanceof WC_Email_Customer_Completed_Order ) {
			$translate = $this->getTranslatorFor(
				'admin_texts_woocommerce_customer_completed_order_settings',
				'[woocommerce_customer_completed_order_settings]',
				WCML_Orders::getLanguage( $order_id ),
				$email
			);

			$email->heading         = $translate( 'heading' );
			$email->subject         = $translate( 'subject' );
			$original_enabled_state = $email->enabled;
			$email->enabled         = 'no';
			$email->trigger( $order_id );
			$email->enabled = $original_enabled_state;
		}
	}

	public function email_heading_processing( $order_id ) {
		$this->translate_email_headings( $order_id, 'WC_Email_Customer_Processing_Order', 'woocommerce_customer_processing_order_settings' );
	}

	public function customer_processing_order_heading( $heading ) {
		return $this->get_translated_order_strings( 'heading', $heading, 'WC_Email_Customer_Processing_Order' );
	}

	public function customer_processing_order_subject( $subject ) {
		return $this->get_translated_order_strings( 'subject', $subject, 'WC_Email_Customer_Processing_Order' );
	}


	public function email_heading_on_hold( $order_id ) {
		$this->translate_email_headings( $order_id, 'WC_Email_Customer_On_Hold_Order', 'woocommerce_customer_on_hold_order_settings' );
	}

	private function translate_email_headings( $order_id, $class_name, $string_name ) {
		$email = $this->getEmailObject( $class_name );

		if ( $email ) {
			$translate = $this->getTranslatorFor(
				'admin_texts_' . $string_name,
				'[' . $string_name . ']',
				WCML_Orders::getLanguage( $order_id ),
				$email
			);

			$email->heading         = $translate( 'heading' );
			$email->subject         = $translate( 'subject' );
			$original_enabled_state = $email->enabled;
			$email->enabled         = 'no';
			if ( method_exists( $email, 'trigger' ) ) {
				$email->trigger( $order_id );
			}
			$email->enabled = $original_enabled_state;
		}
	}

	public function customer_on_hold_order_heading( $heading ) {
		return $this->get_translated_order_strings( 'heading', $heading, 'WC_Email_Customer_On_Hold_Order' );
	}

	public function customer_on_hold_order_subject( $subject ) {
		return $this->get_translated_order_strings( 'subject', $subject, 'WC_Email_Customer_On_Hold_Order' );
	}

	public function email_heading_note( $args ) {
		$email = $this->getEmailObject( WC_Email_Customer_Note::class );

		if ( $email instanceof WC_Email_Customer_Note ) {
			$translate = $this->getTranslatorFor(
				'admin_texts_woocommerce_customer_note_settings',
				'[woocommerce_customer_note_settings]',
				null,
				$email
			);

			$email->heading         = $translate( 'heading' );
			$email->subject         = $translate( 'subject' );
			$original_enabled_state = $email->enabled;
			$email->enabled         = 'no';
			$email->trigger( $args );
			$email->enabled = $original_enabled_state;
		}
	}

	public function filter_emails_strings( $value, WC_Email $email, $old_value, $key ) {

		$translated_value = false;
		$isRegistered     = $this->registry->has( $email );
		$emailStrings     = $isRegistered ? Registry::getTextKeys( $email ) : [
			'subject',
			'subject_downloadable',
			'subject_partial',
			'subject_full',
			'subject_paid',
			'heading',
			'heading_paid',
			'heading_downloadable',
			'heading_partial',
			'heading_full',
			self::ADDITIONAL_CONTENT_KEY,
		];

		if (
			isset( $email->object ) &&
			in_array( $key, $emailStrings, true )
		) {

			$isAdminEmail = $isRegistered
				? ! $email->is_customer_email()
				: in_array( $email->id, [ 'new_order', 'cancelled_order', 'failed_order' ], true );

			$domain = apply_filters( 'wcml_email_text_domain', $this->registry->getTextDomain( $email ) ?? Registry::TEXT_DOMAIN, $email );

			$translated_value = $this->get_email_translated_string( $key, $email, $isAdminEmail, $value, $domain );
		}

		return $translated_value ?: $value;
	}

	public function get_email_translated_string( $key, $email, $isAdminEmail, $originalValue = null, $originalDomain = 'woocommerce' ) {

		$language = $isAdminEmail
			? $this->get_email_admin_language( $email )
			: LanguageResolver::resolve( $email );

		if ( self::ADDITIONAL_CONTENT_KEY === $key && ! self::hasSavedOption( $email, $key ) ) {
			return $this->getDefaultAdditionalContent( $email, $language );
		}

		list( $context, $name ) = $this->get_email_context_and_name( $email );

		$translated = $this->getStringTranslation( $context, $name . $key, $language, $originalValue, $originalDomain );

		if ( $translated === $originalValue && 'woocommerce' !== $originalDomain ) {
			return $this->getStringTranslationWithGettext( $originalValue, 'woocommerce', $language );
		}

		return $translated;
	}

	public function get_email_context_and_name( $emailObject ) {
		$optionKey = self::getSettingsOptionKey( $emailObject );

		return [ 'admin_texts_' . $optionKey, '[' . $optionKey . ']' ];
	}

	private static function getSettingsOptionKey( $email ): string {
		return $email instanceof WC_Email_Customer_Refunded_Order
			? 'woocommerce_customer_refunded_order_settings'
			: $email->get_option_key();
	}

	public function new_order_admin_email( $order_id ) {
		$email = $this->getEmailObject( WC_Email_New_Order::class, true );

		if ( $email instanceof WC_Email_New_Order ) {
			$recipients = explode( ',', $email->get_recipient() );

			$allowResendForAllRecipients = function() use ( $recipients ) {
				static $numberOfAllowedResend;

				if ( null === $numberOfAllowedResend ) {
					$numberOfAllowedResend = count( $recipients );
				} else {
					$numberOfAllowedResend--;
				}

				return (bool) $numberOfAllowedResend;
			};

			add_filter( 'woocommerce_new_order_email_allows_resend', $allowResendForAllRecipients, 20 );

			foreach ( $recipients as $recipient ) {
				$admin_language = $this->get_admin_language_by_email( $recipient, $order_id );

				$this->change_email_language( $admin_language );

				$translate = $this->getTranslatorFor(
					'admin_texts_woocommerce_new_order_settings',
					'[woocommerce_new_order_settings]',
					$admin_language ?: WCML_Orders::getLanguage( $order_id ),
					$email
				);

				$email->heading   = $translate( 'heading' );
				$email->subject   = $translate( 'subject' );
				$email->recipient = $recipient;

				$email->trigger( $order_id );
			}

			add_filter(
				'woocommerce_email_enabled_new_order',
				self::getPreventDuplicatedNewOrderEmail( $order_id ),
				PHP_INT_MAX,
				2
			);

			$this->refresh_email_lang( $order_id );
		}
	}

	public function customer_cancelled_order_email( $order_id ) {
		$email = $this->getEmailObject( WC_Email_Customer_Cancelled_Order::class, true );

		if ( ! $email instanceof WC_Email_Customer_Cancelled_Order ) {
			return;
		}

		$scope_depth = count( $this->email_language_scope );

		try {
			$this->refresh_email_lang( $order_id );
			$email->trigger( $order_id );

			add_filter(
				'woocommerce_email_enabled_customer_cancelled_order',
				self::getPreventDuplicatedNewOrderEmail( $order_id ),
				PHP_INT_MAX,
				2
			);
		} finally {
			$this->unwind_email_language_scope( $scope_depth );
		}
	}

	public static function getPreventDuplicatedNewOrderEmail( $processedOrderId ) {
		return function( $isEmailEnabled, $order ) use ( $processedOrderId ) {
			return $order->get_id() === $processedOrderId ? false : $isEmailEnabled;
		};
	}

	private function get_admin_language_by_email( $recipient, $order_id = false ) {
		$user = get_user_by( 'email', $recipient );
		if ( $user ) {
			$language = $this->sitepress->get_user_admin_language( $user->ID, true );
		} else {
			$language = $this->sitepress->get_default_language();
		}

		$language = apply_filters( 'wcml_new_order_admin_email_language', $language, $recipient, $order_id );

		return apply_filters( 'wcml_get_admin_language_by_email', $language, $recipient, $order_id );
	}

	public function new_order_email_heading( $heading ) {
		return $this->get_translated_order_strings( 'heading', $heading, 'WC_Email_New_Order' );
	}

	public function new_order_email_subject( $subject ) {
		return $this->get_translated_order_strings( 'subject', $subject, 'WC_Email_New_Order' );
	}

	private function get_translated_order_strings( $type, $order_string, $class_name ) {
		$email = $this->getEmailObject( $class_name );

		if ( 'heading' === $type ) {
			$translated_string = $email->heading;
		} elseif ( 'subject' === $type ) {
			$translated_string = $email->subject;
		} else {
			return $order_string;
		}

		return $translated_string ? $email->format_string( $translated_string ) : $order_string;
	}

	public function backend_new_order_admin_email( $order_id ) {
		if ( isset( $_POST['wc_order_action'] ) && in_array(
			$_POST['wc_order_action'],
			[
				'send_email_new_order',
				'send_order_details_admin',
			]
		) ) {
			$this->new_order_admin_email( $order_id );
		}
	}

	public function change_email_language( $lang ) {
		if ( ! $this->admin_language ) {
			$this->admin_language = $this->sitepress->get_user_admin_language( get_current_user_id(), true );
		}

		$this->open_email_language_scope( $lang );
		if ( ! is_textdomain_loaded( 'woocommerce' ) ) {
			unload_textdomain( 'woocommerce', true );
		}
	}

	public function wcml_get_translated_email_string( $context, $name, $order_id = false, $language_code = null ) {

		if ( $order_id && ! $language_code ) {
			$order_language = WCML_Orders::getLanguage( $order_id );
			if ( $order_language ) {
				$language_code = $order_language;
			}
		}

		return $this->wcmlStrings->get_translated_string_by_name_and_context( $context, $name, $language_code );
	}

	public function getStringTranslation( $domain, $name, $lang = null, $originalValue = null, $originalDomain = 'woocommerce' ) {
		return $this->wcmlStrings->get_translated_string_by_name_and_context( $domain, $name, $lang ) ?: $this->getStringTranslationWithGettext( $originalValue, $originalDomain, $lang );
	}

	private function getDefaultAdditionalContent( WC_Email $email, $language ): string {
		if ( ! $language ) {
			return (string) $email->get_default_additional_content();
		}

		$switchLang = new WPML_Temporary_Switch_Language( $this->sitepress, $language );
		$default    = (string) $email->get_default_additional_content();
		$switchLang->restore_lang();

		return $default;
	}

	private static function hasSavedOption( WC_Email $email, string $key ): bool {
		$saved = get_option( self::getSettingsOptionKey( $email ), null );

		return is_array( $saved ) && array_key_exists( $key, $saved );
	}

	private function getStringTranslationWithGettext( $value, $domain, $lang ) {
		if ( $value && $lang ) {
			$switchLang  = new WPML_Temporary_Switch_Language( $this->sitepress, $lang );
			$translation = __( $value, $domain );
			$switchLang->restore_lang();

			return $translation;
		}

		return $value;
	}

	public function icl_current_string_language( $current_language, $name ) {
		$order_id = false;

		if ( isset( $_POST['action'] ) && 'editpost' === $_POST['action'] && isset( $_POST['post_type'] ) && 'shop_order' === $_POST['post_type'] && isset( $_POST['wc_order_action'] ) && 'send_email_new_order' !== $_POST['wc_order_action'] ) {
			$order_id = filter_input( INPUT_POST, 'post_ID', FILTER_SANITIZE_NUMBER_INT );
		} elseif ( isset( $_POST['action'] ) && 'woocommerce_add_order_note' === $_POST['action'] && isset( $_POST['note_type'] ) && 'customer' === $_POST['note_type'] ) {
			$order_id = filter_input( INPUT_POST, 'post_id', FILTER_SANITIZE_NUMBER_INT );
		} elseif ( isset( $_GET['action'] ) && isset( $_GET['order_id'] ) && ( 'woocommerce_mark_order_complete' === $_GET['action'] || 'woocommerce_mark_order_status' === $_GET['action'] ) ) {
			$order_id = filter_input( INPUT_GET, 'order_id', FILTER_SANITIZE_NUMBER_INT );
		} elseif ( WCML\COT\Helper::isOrderEditAdminScreen() ) {
			$order_id = filter_input( INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT );
		} elseif ( isset( $_GET['action'] ) && 'mark_completed' === $_GET['action'] && $this->order_id ) {
			$order_id = $this->order_id;
		} elseif ( isset( $_POST['action'] ) && 'woocommerce_refund_line_items' === $_POST['action'] ) {
			$order_id = filter_input( INPUT_POST, 'order_id', FILTER_SANITIZE_NUMBER_INT );
		} elseif ( empty( $_POST ) && isset( $_GET['page'] ) && \WCML\Utilities\AdminUrl::PAGE_WOO_SETTINGS === $_GET['page'] && isset( $_GET['tab'] ) && 'email' === $_GET['tab'] && '[woocommerce' === substr( $name, 0, 12 ) ) {
			$email_string = explode( ']', str_replace( '[', '', $name ) );
			$email_option = get_option( $email_string[0], [] );
			$context      = 'admin_texts_' . $email_string[0];

			$text = $email_option[ $email_string[1] ] ?? null;
			if ( null !== $text ) {
				$current_language = $this->wcmlStrings->get_string_language( $text, $context, $name );
			}
		} elseif ( $this->order_id ) {
			$order_id = $this->order_id;
		}

		$order_id = apply_filters( 'wcml_send_email_order_id', $order_id );

		if ( $order_id && did_action( 'woocommerce_after_register_post_type' ) ) {
			$order_language = WCML_Orders::getLanguage( $order_id );
			if ( $order_language ) {
				$current_language = $order_language;
			} else {
				$current_language = $this->sitepress->get_current_language();
			}
		}

		return apply_filters( 'wcml_email_language', $current_language, $order_id );
	}

	public function send_queued_transactional_email( $allow, $filter, $args ) {
		$this->order_id = $args[0];

		return $allow;
	}

	private function getEmailObject( $emailClass, $ignoreClassExists = false ) {

		$wcEmails = $this->woocommerce->mailer();
		if (
			( $ignoreClassExists || class_exists( $emailClass ) )
			&& isset( $wcEmails->emails[ $emailClass ] )
		) {
			return $wcEmails->emails[ $emailClass ];
		}

		return null;
	}

	private function getTranslatorFor( $domain, $namePrefix, $languageCode, $email ) {
		return function( $field ) use ( $domain, $namePrefix, $languageCode, $email ) {
			return $this->getStringTranslation( $domain, $namePrefix . $field, $languageCode, Obj::prop( $field, $email ) );
		};
	}

	private function get_email_admin_language( $email ) {
		return $this->get_admin_language_by_email( $email->recipient, is_callable( [ $email->object, 'get_id' ] ) ? $email->object->get_id() : false );
	}

	public function low_stock_admin_notification( $product ) {
		$this->admin_notification( $product, 'woocommerce_low_stock_notification', 'low_stock', Fns::identity() );
	}

	public function no_stock_admin_notification( $product ) {
		$this->admin_notification( $product, 'woocommerce_no_stock_notification', 'no_stock', Fns::identity() );
	}

	public function backorder_admin_notification( $args ) {
		if ( ! isset( $args['product'] ) || ! $args['product'] instanceof WC_Product ) {
			return;
		}

		$this->admin_notification(
			$args['product'],
			'woocommerce_product_on_backorder_notification',
			'backorder',
			function ( $product ) use ( $args ) {
				return array_merge( $args, [ 'product' => $product ] );
			}
		);
	}

	private function admin_notification( $product, $action, $method, callable $toArgument ) {

		$wcEmails = $this->woocommerce->mailer();

		remove_action( $action, [ $wcEmails, $method ] );

		if ( method_exists( $wcEmails, $method ) ) {
			$admin_language               = $this->get_admin_language_by_email( get_option( 'woocommerce_stock_email_recipient' ) );
			$product_id_in_admin_language = wpml_object_id_filter(
				$product->get_id(),
				'product',
				true,
				$admin_language
			);

			$this->sitepress->switch_lang( $admin_language );

			try {
				$product_in_admin_language = wc_get_product( $product_id_in_admin_language );
				if ( $product_in_admin_language instanceof WC_Product ) {
					$product_in_admin_language->set_stock_quantity( $product->get_stock_quantity() );
				}
				$wcEmails->$method( $toArgument( $product_in_admin_language ) );
			} finally {
				$this->sitepress->switch_lang();
			}
		}
	}

	public function set_rest_language( $order, $request ) {

		$this->rest_language = isset( $request['lang'] ) ? $request['lang'] : null;

		return $order;
	}
}
