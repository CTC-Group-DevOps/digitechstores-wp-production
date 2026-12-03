<?php

use WCML\Compatibility\WcPip\Helper;

class WCML_Pip implements \IWPML_Action {

	private $helper;

	private $woocommerceWpml;

	public function __construct( Helper $helper, woocommerce_wpml $woocommerceWpml ) {
		$this->helper          = $helper;
		$this->woocommerceWpml = $woocommerceWpml;
	}

	public function add_hooks() {
		add_filter( 'wcml_send_email_order_id', [ $this, 'wcml_send_email_order_id' ] );
		add_action( 'wc_pip_print', [ $this, 'print_invoice_language' ], 10, 2 );
		add_action( 'wc_pip_sending_manual_order_email', [ $this, 'open_manual_email_language' ] );
		add_action( 'wc_pip_send_email', [ $this, 'close_manual_email_language' ], 10, 0 );
		add_action( 'wc_pip_process_orders_bulk_action_send_email', [ $this, 'close_manual_email_language' ], 10, 0 );
	}

	public function wcml_send_email_order_id( $order_id ) {
		$pip_order_id = $this->helper->getPipOrderId();

		if ( $pip_order_id ) {
			$order_id = $pip_order_id;
		}

		return $order_id;
	}

	public function print_invoice_language( $type, $order_id ) {
		$order_language = WCML_Orders::getLanguage( $order_id );

		if ( $order_language ) {
			do_action( 'wpml_switch_language', $order_language );
		}
	}

	public function open_manual_email_language( $document ) {
		$this->close_manual_email_language();

		if ( ! $document instanceof \WC_PIP_Document || ! $document->order_id || ! $document->is_type( 'invoice' ) ) {
			return;
		}

		$this->helper->setManualEmailOrderId( (int) $document->order_id );
		$this->woocommerceWpml->emails->refresh_email_lang( (int) $document->order_id );
	}

	public function close_manual_email_language() {
		if ( ! $this->helper->getManualEmailOrderId() ) {
			return;
		}

		$this->helper->setManualEmailOrderId( null );
		$this->woocommerceWpml->emails->close_email_language_scope();
	}
}
