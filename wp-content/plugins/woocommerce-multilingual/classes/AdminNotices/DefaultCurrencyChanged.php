<?php

namespace WCML\AdminNotices;

use WPML_Notices;

class DefaultCurrencyChanged implements \IWPML_Backend_Action, \IWPML_DIC_Action {

	const NOTICE_ID      = 'wcml-default-currency-changed';
	const PENDING_OPTION = 'wcml_default_currency_changed_notice_pending';
	const CAPABILITY     = 'manage_woocommerce';

	const PRIORITY_BEFORE_DISMISS = 9;

	private $notices;

	public function __construct( WPML_Notices $notices ) {
		$this->notices = $notices;
	}

	public function add_hooks() {
		add_action( 'current_screen', [ $this, 'addNoticeInAdminLanguage' ] );
		\WCML\Request\Ajax::listen(
			'otgs-dismiss-notice',
			[ $this, 'addNoticeBeforeDismiss' ],
			'WPML notice dismiss: adds the default currency warning to the in-memory store of a Shop manager; WPML verifies its own nonce and dismisses',
			self::PRIORITY_BEFORE_DISMISS
		);
	}

	public function addNoticeInAdminLanguage() {
		$hasStoredCopy = (bool) $this->notices->get_notice( self::NOTICE_ID, \WCML_Multi_Currency_Configuration::NOTICES_GROUP );

		if ( ! $hasStoredCopy && ! $this->isPendingForCurrentUser() ) {
			return;
		}

		$notice = \WCML_Multi_Currency_Configuration::create_default_currency_changed_notice( $this->notices );

		if ( $this->notices->is_notice_dismissed( $notice ) ) {
			delete_option( self::PENDING_OPTION );
			$this->notices->remove_notice( \WCML_Multi_Currency_Configuration::NOTICES_GROUP, self::NOTICE_ID );
			return;
		}

		$this->notices->add_notice( $notice );
	}

	public function addNoticeBeforeDismiss() {
		if ( ! check_ajax_referer( WPML_Notices::NONCE_NAME, 'nonce', false ) ) {
			return;
		}

		$isThisNotice = isset( $_POST['id'], $_POST['group'] )
			&& self::NOTICE_ID === sanitize_text_field( wp_unslash( $_POST['id'] ) )
			&& \WCML_Multi_Currency_Configuration::NOTICES_GROUP === sanitize_text_field( wp_unslash( $_POST['group'] ) );

		if ( ! $isThisNotice || ! $this->isPendingForCurrentUser() ) {
			return;
		}

		if ( ! $this->notices->get_notice( self::NOTICE_ID, \WCML_Multi_Currency_Configuration::NOTICES_GROUP ) ) {
			$this->notices->add_notice( \WCML_Multi_Currency_Configuration::create_default_currency_changed_notice( $this->notices ) );
		}
	}

	private function isPendingForCurrentUser() {
		return wcml_is_multi_currency_on()
			&& get_option( self::PENDING_OPTION )
			&& current_user_can( self::CAPABILITY );
	}
}
