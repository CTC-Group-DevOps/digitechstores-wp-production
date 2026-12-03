<?php

use WCML\PaymentGateways\BacsAccountCurrencies;
use WCML\PaymentGateways\BacsChosenAccount;

class WCML_Payment_Gateway_Bacs extends WCML_Payment_Gateway {

	const ACCOUNTS_CURRENCIES = 'accountsCurrencies';

	public function get_output_model() {
		return [
			'id'                 => $this->get_id(),
			'title'              => $this->get_title(),
			'isSupported'        => true,
			'settings'           => $this->get_panel_settings(),
			'accounts'           => $this->get_account_options(),
			'accountsCurrencies' => $this->get_accounts_currencies(),
			/* translators: Tooltip of the currency settings of the direct bank transfer payment method. */
			'tooltip'            => __( 'Set the currency in which your customer will see the final price when they checkout. Choose which accounts they will see in their payment message.', 'woocommerce-multilingual' ),
			'strings'            => [
				/* translators: Column heading and field label for the currency of an order, in the WooCommerce analytics reports, the payment-gateway settings and the plugin's multicurrency screen. Noun, singular. */
				'labelCurrency'                 => __( 'Currency', 'woocommerce-multilingual' ),
				/* translators: Label of the dropdown that picks which bank account a currency uses, in the direct bank transfer settings. */
				'labelBankAccount'              => __( 'Bank Account', 'woocommerce-multilingual' ),
				/* translators: Option of the bank-account dropdown: every account is offered to the shopper. */
				'optionAll'                     => __( 'All Accounts', 'woocommerce-multilingual' ),
				/* translators: Option of the bank-account dropdown: every account held in the currency chosen above. */
				'optionAllIn'                   => __( 'All in selected currency', 'woocommerce-multilingual' ),
				/* translators: Heading above the list of the shop's bank accounts, each with the currency it is held in, in the direct bank transfer settings of the multicurrency screen. */
				'labelAccountsCurrencies'       => __( 'Account currencies', 'woocommerce-multilingual' ),
				/* translators: Explanation under the "Account currencies" heading: a customer is shown the bank accounts held in the currency they pay in. */
				'descriptionAccountsCurrencies' => __( 'Each account shows to customers who pay in its currency.', 'woocommerce-multilingual' ),
				/* translators: Option of a bank account's currency dropdown: the account is shown to customers paying in every currency. */
				'optionAnyCurrency'             => __( 'Any currency', 'woocommerce-multilingual' ),
			],
		];
	}

	private function get_account_options() {
		$options = [];
		foreach ( $this->get_accounts() as $account ) {
			$account = is_array( $account ) ? $account : (array) $account;

			$options[ BacsAccountCurrencies::getKey( $account ) ] = $account['account_name'] ?? '';
		}

		return $options;
	}

	private function get_panel_settings() {
		$settings = $this->get_settings();
		$accounts = $this->get_accounts();

		foreach ( $settings as $currency => $setting ) {
			if ( is_array( $setting ) ) {
				$settings[ $currency ]['value'] = BacsChosenAccount::toPanelValue( $setting['value'] ?? null, $accounts );
			}
		}

		return $settings;
	}

	private function get_accounts_currencies() {
		$accounts   = $this->get_accounts();
		$currencies = BacsAccountCurrencies::get( $accounts );

		return array_map(
			function ( $account ) use ( $currencies ) {
				$account = is_array( $account ) ? $account : (array) $account;
				$name = '';
				foreach ( [ 'account_name', 'account_number', 'iban' ] as $field ) {
					$name = trim( (string) ( $account[ $field ] ?? '' ) );
					if ( '' !== $name ) {
						break;
					}
				}

				return [
					'key'      => BacsAccountCurrencies::getKey( $account ),
					'name'     => $name,
					'currency' => BacsAccountCurrencies::getCurrency( $account, $currencies ),
				];
			},
			$accounts
		);
	}

	private function get_accounts() {
		$accounts = $this->get_gateway()->account_details;

		return is_array( $accounts ) ? array_values( $accounts ) : [];
	}

	public function save_setting( $key, $value ) {
		if ( is_array( $value ) && array_key_exists( self::ACCOUNTS_CURRENCIES, $value ) ) {
			if ( is_array( $value[ self::ACCOUNTS_CURRENCIES ] ) ) {
				BacsAccountCurrencies::save( $this->get_accounts(), $value[ self::ACCOUNTS_CURRENCIES ] );
			}
			unset( $value[ self::ACCOUNTS_CURRENCIES ] );
		}

		parent::save_setting( $key, $value );
	}

	public function add_hooks() {
		add_filter( 'woocommerce_bacs_accounts', [ $this, 'filter_bacs_accounts' ] );
	}

	public function filter_bacs_accounts( $accounts ) {

		$client_currency = $this->woocommerce_wpml->multi_currency->get_client_currency();
		$gateway_setting = $this->get_setting( $client_currency );

		$allowed_accounts = [];

		if ( $gateway_setting && ! isset( $gateway_setting['value'] ) ) {
			$gateway_setting['value'] = BacsChosenAccount::DEFAULT_POSITION;
		}

		if ( $gateway_setting && 'all' !== $gateway_setting['value'] ) {

			if ( 'all_in' === $gateway_setting['value'] ) {
				$currencies = BacsAccountCurrencies::get( is_array( $accounts ) ? $accounts : [] );
				foreach ( (array) $accounts as $account ) {
					$currency = BacsAccountCurrencies::getCurrency( $account, $currencies );
					if ( '' === $currency || $gateway_setting['currency'] === $currency ) {
						$allowed_accounts[] = $account;
					}
				}
			} else {
				$chosen = BacsChosenAccount::find( $gateway_setting['value'], is_array( $accounts ) ? $accounts : [] );
				if ( null !== $chosen ) {
					$allowed_accounts[] = $accounts[ $chosen ];
				}
			}
		}

		return $allowed_accounts ?: $accounts;
	}

}
