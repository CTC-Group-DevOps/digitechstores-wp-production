<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

class PlanPricesInput {

	public static function sanitize( array $posted ) {
		$plans = [];

		foreach ( $posted as $planId => $plan ) {
			$values = [];

			foreach ( PlanPricesContext::FIELDS as $field ) {
				foreach ( (array) ( $plan['values'][ $field ] ?? [] ) as $currency => $value ) {
					$values[ $field ][ sanitize_text_field( $currency ) ] = wc_format_decimal( $value );
				}
			}

			$plans[ sanitize_text_field( $planId ) ] = [
				'status' => ! empty( $plan['status'] ),
				'values' => $values,
			];
		}

		return $plans;
	}
}
