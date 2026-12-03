<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

class PlanPricesPayload {

	const INPUT_NAME = 'wcml_wcsatt_plan';

	const STATE_OK        = 'ok';
	const STATE_STOREWIDE = 'storewide';
	const STATE_EMPTY     = 'empty';

	public static function build( PlanPricesContext $context ) {
		if ( $context->usesStorewide() ) {
			return [
				'state'       => self::STATE_STOREWIDE,
				'notice'      => __( 'This product uses storewide subscription plans.', 'woocommerce-multilingual' ),
				'settingsUrl' => admin_url( 'admin.php?page=wc-settings&tab=subscriptions' ),
			];
		}

		$plans = $context->plans();

		if ( empty( $plans ) ) {
			return [
				'state'  => self::STATE_EMPTY,
				'notice' => __( 'No subscription plans saved yet. Add plans and save the product first.', 'woocommerce-multilingual' ),
			];
		}

		return [
			'state'      => self::STATE_OK,
			'labels'     => self::fieldLabels(),
			'currencies' => $context->currencies(),
			'plans'      => self::plans( $plans, $context ),
		];
	}

	private static function plans( array $plans, PlanPricesContext $context ) {
		$currencies = array_keys( $context->currencies() );

		return array_map(
			function ( array $plan ) use ( $context, $currencies ) {
				$fields = self::fieldsForMode( $plan['mode'] );

				return [
					'id'       => $plan['id'],
					'caption'  => self::caption( $plan ),
					'hint'     => self::modeHint( $plan['mode'] ),
					'isManual' => $context->isManual( $plan['id'] ),
					'fields'   => $fields,
					'values'   => self::values( $plan['id'], $fields, $currencies, $context ),
				];
			},
			$plans
		);
	}

	private static function values( $planId, array $fields, array $currencies, PlanPricesContext $context ) {
		$values = [];

		foreach ( $fields as $field ) {
			foreach ( $currencies as $code ) {
				$value = $context->value( $planId, $field, $code );

				$values[ $field ][ $code ] = '' === $value ? '' : wc_format_localized_price( $value );
			}
		}

		return $values;
	}

	private static function fieldsForMode( $mode ) {
		return PlanPricesContext::MODE_INHERIT === $mode
			? [ 'sign_up_fee' ]
			: PlanPricesContext::FIELDS;
	}

	private static function modeHint( $mode ) {
		return PlanPricesContext::MODE_INHERIT === $mode
			? __( "This plan charges the product's price, with the plan's discount if any. Set per-currency product prices in the product's price fields. Only the sign-up fee is specific to this plan.", 'woocommerce-multilingual' )
			: '';
	}

	private static function fieldLabels() {
		return [
			'regular_price' => __( 'Regular price', 'woocommerce-multilingual' ),
			'sale_price'    => __( 'Sale price', 'woocommerce-multilingual' ),
			'sign_up_fee'   => __( 'Sign-up fee', 'woocommerce-multilingual' ),
		];
	}

	private static function caption( array $plan ) {
		return trim(
			sprintf(
				/* translators: %s is a translated billing period from WooCommerce Subscriptions, e.g. "month" or "2 weeks" */
				_x( 'Every %s', 'subscription plan terms', 'woocommerce-multilingual' ),
				wcs_get_subscription_period_strings( $plan['interval'], $plan['period'] )
			)
		);
	}
}
