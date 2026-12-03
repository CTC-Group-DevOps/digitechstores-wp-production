<?php

namespace WCML\Compatibility\WcPip;

class Helper {

	private $manualEmailOrderId;

	public function getPipOrderId() {
		$order_id = false;

		if ( isset( $_GET['wc_pip_action'] ) && isset( $_GET['order_id'] ) ) {
			$order_id = $_GET['order_id'];
		} elseif ( $this->manualEmailOrderId ) {
			$order_id = $this->manualEmailOrderId;
		}

		return $order_id;
	}

	public function setManualEmailOrderId( $orderId ) {
		$this->manualEmailOrderId = $orderId ?: null;
	}

	public function getManualEmailOrderId() {
		return $this->manualEmailOrderId;
	}
}
