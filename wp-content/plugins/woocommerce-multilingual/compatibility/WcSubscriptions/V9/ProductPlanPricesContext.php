<?php

namespace WCML\Compatibility\WcSubscriptions\V9;

use WC_Product;
use WCML\Compatibility\WcSubscriptions\Shared\PriceResolver;
use woocommerce_wpml;

class ProductPlanPricesContext extends AbstractPlanPricesContext {

	private $wcsAtt;

	private $product;

	public function __construct( woocommerce_wpml $woocommerce_wpml, WcsAtt $wcsAtt, WC_Product $product ) {
		parent::__construct( $woocommerce_wpml );

		$this->wcsAtt  = $wcsAtt;
		$this->product = $product;
	}

	public function id() {
		return 'product';
	}

	public function capability() {
		return 'edit_products';
	}

	public function usesStorewide() {
		return $this->wcsAtt->usesStorewidePlans( $this->product );
	}

	public function plans() {
		return $this->plansFromSchemes( $this->wcsAtt->getSchemes( $this->product ) );
	}

	public function isManual( $planId ) {
		$originalId = $this->originalId();
		$key        = PriceResolver::planStatusMetaKey( $planId );

		if ( metadata_exists( 'post', $originalId, $key ) ) {
			return (bool) get_post_meta( $originalId, $key, true );
		}

		return $this->hasSavedValues( $planId, $originalId );
	}

	private function hasSavedValues( $planId, $originalId ) {
		foreach ( self::FIELDS as $field ) {
			foreach ( $this->secondaryCurrencies() as $currency ) {
				$key = PriceResolver::planPriceMetaKey( $planId, $field, $currency );

				if ( '' !== (string) get_post_meta( $originalId, $key, true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	public function value( $planId, $field, $currency ) {
		return (string) get_post_meta( $this->originalId(), PriceResolver::planPriceMetaKey( $planId, $field, $currency ), true );
	}

	public function save( array $plans ) {
		$originalId = $this->originalId();

		foreach ( $plans as $planId => $plan ) {
			update_post_meta( $originalId, PriceResolver::planStatusMetaKey( $planId ), $plan['status'] ? '1' : '0' );

			foreach ( self::FIELDS as $field ) {
				foreach ( $this->secondaryCurrencies() as $currency ) {
					$this->saveValue( $originalId, $planId, $field, $currency, $plan['values'] );
				}
			}
		}
	}

	private function saveValue( $originalId, $planId, $field, $currency, array $values ) {
		$metaKey = PriceResolver::planPriceMetaKey( $planId, $field, $currency );
		$value   = $values[ $field ][ $currency ] ?? '';

		if ( '' === $value ) {
			delete_post_meta( $originalId, $metaKey );

			return;
		}

		update_post_meta( $originalId, $metaKey, $value );
	}

	private function originalId() {
		return $this->woocommerce_wpml->products->get_original_product_id( $this->product->get_id() );
	}
}
