<?php

use WCML\Utilities\Resources;
use WCML\PaymentGateways\BacsAccountCurrencies;
use WCML\PaymentGateways\BacsChosenAccount;
use WCML\PaymentGateways\Strings;
use WCML\Orders\Helper as OrdersHelper;
use WCML\StandAlone\NullSitePress;
use WCML\Utilities\RequestValue;
use WCML\Utilities\WcAdminPages;
use WPML\Collect\Support\Collection;
use WPML\Core\ISitePress;
use WPML\FP\Fns;
use function WCML\functions\isStandAlone;

class WCML_WC_Gateways {

	const WCML_BACS_ACCOUNTS_CURRENCIES_OPTION = 'wcml_bacs_accounts_currencies';

	private $current_language;

	private $email_instructions;

	private $switched_for_order_details = false;

	private $gateway_ids_by_option_key = [];

	private $woocommerce_wpml;
	private $sitepress;

	public function __construct( woocommerce_wpml $woocommerce_wpml, ISitePress $sitepress ) {
		$this->sitepress        = $sitepress;
		$this->woocommerce_wpml = $woocommerce_wpml;

		$this->current_language = $this->sitepress->get_current_language();
		if ( 'all' === $this->current_language ) {
			$this->current_language = $this->sitepress->get_default_language();
		}
	}

	public function add_hooks() {
		if ( isStandAlone() ) {
			if ( WcAdminPages::isPaymentSettings() ) {
				add_action( 'init', [ $this, 'load_bacs_gateway_currency_selector_hooks' ], 11 );
			}
		} else {
			add_action( 'init', [ $this, 'on_init_hooks' ], 11 );
			add_filter( 'woocommerce_payment_gateways', Fns::withoutRecursion( Fns::identity(), [ $this, 'loaded_woocommerce_payment_gateways' ] ) );
		}

		add_action( 'woocommerce_update_options_payment_gateways_bacs', [ $this, 'save_bacs_gateway_currency' ] );

		add_filter( 'pre_update_option_woocommerce_bacs_accounts', [ BacsAccountCurrencies::class, 'rekeyBeforeAccountsUpdate' ], 10, 2 );
		add_filter( 'pre_update_option_woocommerce_bacs_accounts', [ BacsChosenAccount::class, 'rekeyBeforeAccountsUpdate' ], 10, 2 );
	}

	public function on_init_hooks() {
		add_filter( 'woocommerce_gateway_title', [ $this, 'filter_gateway_title' ], 10, 2 );
		add_filter( 'woocommerce_gateway_description', [ $this, 'filter_gateway_description' ], 10, 2 );
		add_filter( 'woocommerce_paypal_payments_gateway_description', [ $this, 'translate_paypal_payments_gateway_description' ], 10, 2 );
		add_action( 'woocommerce_email_before_order_table', [ $this, 'set_email_instructions_in_current_language' ], 9, 2 );
		add_action( 'woocommerce_email_before_order_table', [ $this, 'restore_email_instructions' ], 11, 0 );

		if ( WcAdminPages::isPaymentSettings() ) {
			$this->load_bacs_gateway_currency_selector_hooks();
		}
	}

	public function load_bacs_gateway_currency_selector_hooks() {
		if ( WcAdminPages::isSection( WcAdminPages::SECTION_BACS ) && wcml_is_multi_currency_on() ) {
			add_action( 'admin_footer', [ $this, 'append_currency_selector_to_bacs_account_settings' ] );
		}
	}

	public function loaded_woocommerce_payment_gateways( $load_gateways ) {

		foreach ( $load_gateways as $key => $gateway ) {

			$load_gateway = $gateway;

			if ( is_string( $gateway ) ) {
				if ( class_exists( $gateway ) ) {
					$load_gateway = new $gateway();
				} else {
					continue;
				}
			}

			if ( is_admin() ) {
				$this->register_gateway_settings_strings( $load_gateway->id, $load_gateway->settings );
				$this->add_gateway_settings_save_hooks( $load_gateway );
			}
			$this->payment_gateways_filters( $load_gateway );
			$load_gateways[ $key ] = $load_gateway;
		}

		return $load_gateways;
	}

	public function register_gateway_settings_strings( $gateway_id, $settings ) {
		if ( isset( $settings['enabled'] ) && 'yes' === $settings['enabled'] ) {
			foreach ( $this->get_gateway_text_keys_to_translate() as $text_key ) {
				if ( isset( $settings[ $text_key ] ) && ! $this->get_gateway_string_id( $settings[ $text_key ], $gateway_id, $text_key ) ) {
					icl_register_string(
						Strings::TRANSLATION_DOMAIN,
						Strings::getStringName( $gateway_id, $text_key ),
						$settings[ $text_key ],
						false,
						$this->sitepress->get_default_language()
					);
				}
			}
		}
	}

	private function add_gateway_settings_save_hooks( $gateway ) {
		if ( ! method_exists( $gateway, 'get_option_key' ) ) {
			return;
		}

		$option_key = $gateway->get_option_key();

		$this->gateway_ids_by_option_key[ $option_key ] = $gateway->id;

		add_action( 'add_option_' . $option_key, [ $this, 'register_gateway_settings_strings_on_add' ], 10, 2 );
		add_action( 'update_option_' . $option_key, [ $this, 'register_gateway_settings_strings_on_update' ], 10, 3 );
	}

	public function register_gateway_settings_strings_on_add( $option, $value ) {
		if ( isset( $this->gateway_ids_by_option_key[ $option ] ) && is_array( $value ) ) {
			$this->register_gateway_settings_strings( $this->gateway_ids_by_option_key[ $option ], $value );
		}
	}

	public function register_gateway_settings_strings_on_update( $old_value, $value, $option ) {
		$this->register_gateway_settings_strings_on_add( $option, $value );
	}

	public function payment_gateways_filters( $gateway ) {
		if ( isset( $gateway->id ) ) {
			$this->translate_gateway_strings( $gateway );
		}

	}

	public function translate_gateway_strings( WC_Payment_Gateway $gateway ) {
		if ( isset( $gateway->enabled ) && 'no' !== $gateway->enabled ) {
			if ( isset( $gateway->instructions ) ) {
				$gateway->instructions = $this->translate_gateway_instructions( $gateway->instructions, $gateway->id );
			}
			if ( isset( $gateway->description ) ) {
				$gateway->description = $this->translate_gateway_description( $gateway->description, $gateway->id );
			}
			if ( isset( $gateway->title ) ) {
				$gateway->title = $this->translate_gateway_title( $gateway->title, $gateway->id );
			}
		}

	}

	public function translate_gateway_title( $title, $gateway_id ) {
		return $this->get_translated_gateway_string( $title, $gateway_id, 'title' );
	}

	public function filter_gateway_title( $title, $gateway_id ) {
		return $this->get_gateway_text_in_current_language( $title, $gateway_id, 'title' );
	}

	public function filter_gateway_description( $description, $gateway_id ) {
		return $this->get_gateway_text_in_current_language( $description, $gateway_id, 'description' );
	}

	public function set_email_instructions_in_current_language( $order, $sent_to_admin = false ) {
		$this->restore_email_instructions();

		if ( $sent_to_admin || ! $order instanceof WC_Order ) {
			return;
		}

		$gateway = wc_get_payment_gateway_by_order( $order );

		if ( ! $gateway instanceof WC_Payment_Gateway || ! isset( $gateway->instructions ) || ! is_string( $gateway->instructions ) ) {
			return;
		}

		$this->email_instructions = [ $gateway, $gateway->instructions ];
		$gateway->instructions    = $this->get_gateway_text_in_current_language( $gateway->instructions, $gateway->id, 'instructions' );
	}

	public function restore_email_instructions() {
		if ( $this->email_instructions ) {
			list( $gateway, $instructions ) = $this->email_instructions;
			$gateway->instructions          = $instructions;
			$this->email_instructions       = null;
		}
	}

	private function get_gateway_text_in_current_language( $incoming, $gateway_id, $key ) {
		$settings = get_option( 'woocommerce_' . $gateway_id . '_settings', [] );
		$original = is_array( $settings ) ? ( $settings[ $key ] ?? null ) : null;

		if ( ! is_string( $original ) || '' === $original ) {
			return $incoming;
		}

		$language         = $this->sitepress->get_current_language();
		$default_language = $this->sitepress->get_default_language();

		if ( 'all' === $language || $default_language === $language ) {
			return $original;
		}

		$translated = apply_filters(
			'wpml_translate_single_string',
			$original,
			Strings::TRANSLATION_DOMAIN,
			Strings::getStringName( $gateway_id, $key ),
			$language
		);

		return is_string( $translated ) && $translated !== $original ? $translated : $incoming;
	}

	public function translate_paypal_payments_gateway_description( $description, $gateway ) {
		$id = \WPML\FP\Obj::prop( 'id', $gateway );
		if ( is_null( $id ) ) {
			return $description;
		}

		return $this->translate_gateway_description( $description, $id );
	}

	public function translate_gateway_description( $description, $gateway_id ) {
		return $this->get_translated_gateway_string( $description, $gateway_id, 'description' );
	}

	public function translate_gateway_instructions( $instructions, $gateway_id ) {
		return $this->get_translated_gateway_string( $instructions, $gateway_id, 'instructions' );
	}

	public function get_translated_gateway_string_in_current_language( $text, $gateway_id, $name ) {
		$language = $this->sitepress->get_current_language();
		if ( 'all' === $language ) {
			$language = $this->sitepress->get_default_language();
		}

		return $this->get_translated_gateway_string( $text, $gateway_id, $name, $language );
	}

	public function get_translated_gateway_string( $text, $gateway_id, $name, $language = null ) {
		if ( ! is_string( $text ) ) {  
			return $text;
		}

		$gatewayLanguage  = null !== $language ? $language : $this->get_current_gateway_language();
		$translatedString = apply_filters(
			'wpml_translate_single_string',
			$text,
			Strings::TRANSLATION_DOMAIN,
			Strings::getStringName( $gateway_id, $name ),
			$gatewayLanguage
		);

		if ( $translatedString !== $text ) {
			return $translatedString;
		}

		if ( $this->isSendingOrderDetails() ) {
			$this->switch_to_order_language_until_details_are_sent( $gatewayLanguage );
		}

		if ( 'cheque' === $gateway_id && 'title' === $name ) {
			$translatedString = _x( $text, 'Check payment method', 'woocommerce' );
		} else {
			$translatedString = __( $text, 'woocommerce' );
		}

		return $translatedString;
	}

	private function get_current_gateway_language() {
		$postData = wpml_collect( $_POST );
		if ( $postData->isNotEmpty() ) {
			if ( $this->is_user_order_note( $postData ) ) {
				$current_gateway_language = WCML_Orders::getLanguage( (int) $postData->get( 'post_id' ) );
			} elseif ( $this->is_refund_line_item( $postData ) ) {
				$current_gateway_language = WCML_Orders::getLanguage( (int) $postData->get( 'order_id' ) );
			} else {
				$current_gateway_language = $this->get_order_action_gateway_language( $postData );
			}
		} else {
			$current_gateway_language = $this->get_order_ajax_action_gateway_language();
		}

		return apply_filters( 'wcml_current_gateway_language', $current_gateway_language );
	}

	private function is_user_order_note( Collection $postData ) {
		return 'woocommerce_add_order_note' === $postData->get( 'action' ) && 'customer' === $postData->get( 'note_type' );
	}

	private function is_refund_line_item( Collection $postData ){
		return 'woocommerce_refund_line_items' === $postData->get( 'action' );
	}

	private function switch_to_order_language_until_details_are_sent( $language ) {
		if ( $this->switched_for_order_details || ! $language ) {
			return;
		}

		$this->sitepress->switch_lang( $language );
		$this->switched_for_order_details = true;
		add_action( 'woocommerce_after_resend_order_email', [ $this, 'restore_language_after_order_details' ], PHP_INT_MAX, 0 );
	}

	public function restore_language_after_order_details() {
		if ( $this->switched_for_order_details ) {
			$this->sitepress->switch_lang();
			$this->switched_for_order_details = false;
		}
	}

	private function isSendingOrderDetails() {
		return OrdersHelper::isSendingOrderDetails( wpml_collect( $_POST ) );
	}


	private function get_order_action_gateway_language( Collection $postData ) {

		if ( $postData->get( 'post_ID' ) ) {

			$is_saving_new_order = RequestValue::isOneOf( $postData->get( 'post_status' ), [ 'auto-draft', 'draft' ] )
				&& in_array( $postData->get( 'action' ), [ 'editpost', 'edit_order' ], true )
				&& $postData->get( 'save' );
			if ( $is_saving_new_order && isset( $_COOKIE[ WCML_Orders::DASHBOARD_COOKIE_NAME ] ) ) {
				return sanitize_key( wp_unslash( $_COOKIE[ WCML_Orders::DASHBOARD_COOKIE_NAME ] ) );
			}

			$is_order_emails_status = RequestValue::isOneOf(
				$postData->get( 'order_status' ),
				[ 'wc-completed', 'wc-processing', 'wc-refunded', 'wc-on-hold', 'wc-cancelled' ]
			);

			$is_send_order_details_action = $this->isSendingOrderDetails();
			if ( $is_order_emails_status || $is_send_order_details_action ) {
				return WCML_Orders::getLanguage( (int) $postData->get( 'post_ID' ) );
			}
		}

		return $this->current_language;
	}

	private function get_order_ajax_action_gateway_language(){

		$getData = wpml_collect( $_GET );
		if ( $getData->isNotEmpty() ) {
			$is_order_ajax_action = 'woocommerce_mark_order_status' === $getData->get( 'action' )
				&& RequestValue::isOneOf( $getData->get( 'status' ), [ 'completed', 'processing', 'cancelled' ] );
			if ( $is_order_ajax_action && $getData->get( 'order_id' ) ) {
				return WCML_Orders::getLanguage( (int) $getData->get( 'order_id' ) );
			}
		}

		return $this->current_language;
	}

	private function get_gateway_string_id( $value, $gateway_id, $name ) {
		return icl_get_string_id( $value, Strings::TRANSLATION_DOMAIN, $gateway_id . '_gateway_' . $name );
	}

	public function save_bacs_gateway_currency() {
		if ( ! wcml_is_multi_currency_on() ) {
			return;
		}
		if ( ! isset( $_POST['bacs-currency'] ) || ! is_array( $_POST['bacs-currency'] ) ) {
			return;
		}

		$posted = function ( $field ) {
			return isset( $_POST[ $field ] ) && is_array( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : [];
		};

		$names    = $posted( 'bacs_account_name' );
		$numbers  = $posted( 'bacs_account_number' );
		$sorts    = $posted( 'bacs_sort_code' );
		$ibans    = $posted( 'bacs_iban' );
		$accounts = [];
		$changes  = [];

		foreach ( $posted( 'bacs-currency' ) as $row => $currency ) {
			$account    = [
				'account_name'   => $names[ $row ] ?? '',
				'account_number' => $numbers[ $row ] ?? '',
				'sort_code'      => $sorts[ $row ] ?? '',
				'iban'           => $ibans[ $row ] ?? '',
			];
			$accounts[] = $account;

			$changes[ BacsAccountCurrencies::getKey( $account ) ] = is_string( $currency ) ? $currency : '';
		}

		BacsAccountCurrencies::save( $accounts, $changes );
	}

	public function get_gateway_text_keys_to_translate() {
		return apply_filters( 'wcml_gateway_text_keys_to_translate', Strings::TRANSLATABLE_SETTINGS );
	}

	public function append_currency_selector_to_bacs_account_settings() {

		$currencies_dropdown_ui = new WCML_Currencies_Dropdown_UI( [ WCML_PLUGIN_PATH . '/templates/multi-currency/' ] );

		list( $default_dropdown, $currencies_output ) = $this->get_dropdown( $currencies_dropdown_ui );

		wp_enqueue_script( 'wcml-bacs-accounts-currencies', WCML_PLUGIN_URL . '/res/js/bacs-accounts-currencies' . WCML_JS_MIN . '.js', [ 'jquery' ], Resources::getAssetVersion( '/res/js/bacs-accounts-currencies' . WCML_JS_MIN . '.js' ), true );
		wp_localize_script(
			'wcml-bacs-accounts-currencies',
			'wcml_data',
			[
				'currencies_dropdown' => $currencies_output,
				/* translators: Column heading and field label for the currency of an order, in the WooCommerce analytics reports, the payment-gateway settings and the plugin's multicurrency screen. Noun, singular. */
				'label'               => __( 'Currency', 'woocommerce-multilingual' ),
				'default_dropdown'    => $default_dropdown,
			]
		);
	}

	public function get_dropdown( $currencies_dropdown_ui ) {

		$bacs_settings            = get_option( 'woocommerce_bacs_accounts', [] );
		$active_currencies        = $this->woocommerce_wpml->multi_currency->get_currency_codes();
		$default_currency         = wcml_get_woocommerce_currency_option();
		$bacs_accounts_currencies = BacsAccountCurrencies::get( is_array( $bacs_settings ) ? $bacs_settings : [] );
		$currencies_output        = [];

		$default_dropdown = $currencies_dropdown_ui->get( $active_currencies, $default_currency );

		if ( $bacs_settings ) {
			foreach ( $bacs_settings as $id => $account_settings ) {
				$currency                 = BacsAccountCurrencies::getCurrency( $account_settings, $bacs_accounts_currencies );
				$currencies_output[ $id ] = '' !== $currency ? $currencies_dropdown_ui->get( $active_currencies, $currency ) : $default_dropdown;
			}
		} else {
			$currencies_output[] = $default_dropdown;
		}

		return [ $default_dropdown, $currencies_output ];
	}
}
