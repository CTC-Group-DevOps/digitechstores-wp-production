<?php

namespace WCML\Compatibility\WcSubscriptions\Legacy;

use WC_Product;
use WC_Product_Subscription;
use WC_Product_Subscription_Variation;
use WC_Product_Variable_Subscription;
use WCML\Utilities\DB;
use WCML_Custom_Prices_UI;
use woocommerce_wpml;
use wpdb;

class MulticurrencyHooks implements \IWPML_Action {

	private $woocommerce_wpml;

	private $wpdb;

	private $newSubscription = false;

	private $clientCurrencyFees;

	public function __construct( woocommerce_wpml $woocommerce_wpml, wpdb $wpdb ) {
		$this->woocommerce_wpml   = $woocommerce_wpml;
		$this->wpdb               = $wpdb;
		$this->clientCurrencyFees = new \SplObjectStorage();
	}

	public function add_hooks() {
		add_action( 'init', [ $this, 'init' ], 9 );

		add_filter( 'wcml_custom_prices_fields', [ $this, 'set_prices_fields' ], 10, 2 );
		add_filter( 'wcml_custom_prices_strings', [ $this, 'set_labels_for_prices_fields' ], 10, 2 );
		add_filter( 'wcml_custom_prices_fields_labels', [ $this, 'set_labels_for_prices_fields' ], 10, 2 );
		add_filter( 'wcml_update_custom_prices_values', [ $this, 'update_custom_prices_values' ], 10, 3 );
		add_action( 'wcml_after_custom_prices_block', [ $this, 'new_subscription_prices_block' ] );

		add_filter( 'woocommerce_subscriptions_product_price', [ $this, 'woocommerce_subscription_price_from' ], 10, 2 );
	}

	public function init() {
		if ( ! is_admin() ) {
			add_filter( 'woocommerce_subscriptions_product_sign_up_fee', [ $this, 'subscriptions_product_sign_up_fee_filter' ], 10, 2 );
			add_filter( 'wcs_switch_sign_up_fee', [ $this, 'keepSwitchedSignUpFee' ], 10, 2 );
			add_filter( 'wcs_switch_proration_extra_to_pay', [ $this, 'convertSignUpFeeBeforeUpgradeCost' ], 10, 3 );
		}
	}

	public function keepSwitchedSignUpFee( $signUpFee, $switchItem ) {
		if ( isset( $switchItem->product ) && is_object( $switchItem->product ) ) {
			$this->clientCurrencyFees->attach( $switchItem->product );
		}

		return $signUpFee;
	}

	public function convertSignUpFeeBeforeUpgradeCost( $extraToPay, $subscription, $cartItem ) {
		$product = $cartItem['data'] ?? null;

		if ( $product instanceof WC_Product && ! $this->clientCurrencyFees->contains( $product ) ) {
			$product->update_meta_data(
				'_subscription_sign_up_fee',
				$this->subscriptions_product_sign_up_fee_filter( $product->get_meta( '_subscription_sign_up_fee' ), $product )
			);
			$this->clientCurrencyFees->attach( $product );
		}

		return $extraToPay;
	}

	public function subscriptions_product_sign_up_fee_filter( $subscriptionSignUpFee, $product ) {
		if ( is_object( $product ) && ! $this->clientCurrencyFees->contains( $product ) && $this->isLegacySubscription( $product ) ) {
			$currency = $this->woocommerce_wpml->multi_currency->get_client_currency();

			if ( wcml_get_woocommerce_currency_option() !== $currency ) {
				$productId = $product->get_id();

				if ( $product instanceof WC_Product_Variable_Subscription ) {
					$productId = $product->get_meta( '_min_price_variation_id', true );
				}

				$originalProductId = $this->woocommerce_wpml->products->get_original_product_id( $productId );

				$manualSignUpFee = get_post_meta( $originalProductId, '_wcml_custom_prices_status', true )
					? get_post_meta( $originalProductId, '_subscription_sign_up_fee_' . $currency, true )
					: '';

				$subscriptionSignUpFee = is_numeric( $manualSignUpFee )
					? $manualSignUpFee
					: apply_filters( 'wcml_raw_price_amount', $subscriptionSignUpFee );
			}
		}

		return $subscriptionSignUpFee;
	}

	private function isLegacySubscription( $product ) {
		return in_array( $product->get_type(), [ 'subscription', 'variable-subscription', 'subscription_variation' ], true );
	}

	public function set_prices_fields( $fields, $productId ) {
		if ( $this->isSubscriptionsProduct( $productId ) || $this->newSubscription ) {
			$fields[] = '_subscription_sign_up_fee';
		}

		return $fields;
	}

	public function set_labels_for_prices_fields( $labels, $productId ) {
		if ( $this->isSubscriptionsProduct( $productId ) || $this->newSubscription ) {
			/* translators: Label of the recurring price field on a subscription product's per-currency prices. */
			$labels['_regular_price']            = __( 'Subscription Price', 'woocommerce-multilingual' );
			/* translators: Label of the one-off joining fee field on a subscription product's per-currency prices. */
			$labels['_subscription_sign_up_fee'] = __( 'Sign-up Fee', 'woocommerce-multilingual' );
		}

		return $labels;
	}

	public function update_custom_prices_values( $prices, $code, $variationId = false ) {
		if ( isset( $_POST['_custom_subscription_sign_up_fee'][ $code ] ) ) {
			$prices['_subscription_sign_up_fee'] = wc_format_decimal( $_POST['_custom_subscription_sign_up_fee'][ $code ] );
		}

		if ( $variationId && isset( $_POST['_custom_variation_subscription_sign_up_fee'][ $code ][ $variationId ] ) ) {
			$prices['_subscription_sign_up_fee'] = wc_format_decimal( $_POST['_custom_variation_subscription_sign_up_fee'][ $code ][ $variationId ] );
		}

		return $prices;
	}

	public function new_subscription_prices_block( $productId ) {
		if ( 'new' === $productId ) {
			$this->newSubscription = true;
			echo '<div class="wcml_prices_if_subscription" style="display: none">';
			$custom_prices_ui = new WCML_Custom_Prices_UI( $this->woocommerce_wpml, 'new' );
			$custom_prices_ui->show();
			echo '</div>';
			?>
			<script>
				jQuery(function($) {
					jQuery('.wcml_prices_if_subscription .wcml_custom_prices_input').attr('name', '_wcml_custom_prices[new_subscription]').attr( 'id', '_wcml_custom_prices[new_subscription]');
					jQuery('.wcml_prices_if_subscription .wcml_custom_prices_options_block>label').attr('for', '_wcml_custom_prices[new_subscription]');
					jQuery('.wcml_prices_if_subscription .wcml_schedule_input').each( function(){
						jQuery(this).attr('name', jQuery(this).attr('name')+'_subscription');
					});

					jQuery('.options_group>.wcml_custom_prices_block .wcml_custom_prices_input:first-child').click();
					jQuery('.options_group>.wcml_custom_prices_block .wcml_schedule_options .wcml_schedule_input:first-child').click();

					jQuery(document).on('change', 'select#product-type', function () {
						if (jQuery(this).val() == 'subscription') {
							jQuery('.wcml_prices_if_subscription').show();
							jQuery('.options_group>.wcml_custom_prices_block').hide();
						} else if (jQuery(this).val() != 'variable-subscription') {
							jQuery('.wcml_prices_if_subscription').hide();
							jQuery('.options_group>.wcml_custom_prices_block').show();
						}
					});

					jQuery(document).on('click', '#publish', function () {
						if ( jQuery('.wcml_prices_if_subscription').is( ':visible' ) ) {
							jQuery('.options_group>.wcml_custom_prices_block').remove();
							jQuery('.wcml_prices_if_subscription .wcml_custom_prices_input').attr('name', '_wcml_custom_prices[new]');
							jQuery('.wcml_prices_if_subscription .wcml_schedule_input').each( function(){
								jQuery(this).attr('name', jQuery(this).attr('name').replace('_subscription','') );
							});
						}else{
							jQuery('.wcml_prices_if_subscription').remove();
						}
					});
				});
			</script>
			<?php
		}
	}

	private function isSubscriptionsProduct( $productId ) {
		$variationTermTaxonomyIds = $this->wpdb->get_col( "SELECT tt.term_taxonomy_id FROM {$this->wpdb->terms} AS t LEFT JOIN {$this->wpdb->term_taxonomy} AS tt ON t.term_id = tt.term_id WHERE t.slug IN ( 'subscription', 'variable-subscription' ) AND tt.taxonomy = 'product_type'" );

		if ( get_post_type( $productId ) === 'product_variation' ) {
			$productId = wp_get_post_parent_id( $productId );
		}

		return (bool) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT count(object_id) FROM {$this->wpdb->term_relationships}
				WHERE object_id = %d AND term_taxonomy_id IN (" . DB::prepareIn( $variationTermTaxonomyIds, '%d' ) . ')',
				$productId
			)
		);
	}

	public function woocommerce_subscription_price_from( $price, $product ) {
		$isVariation = $product instanceof WC_Product_Subscription_Variation;

		if ( $isVariation || $product instanceof WC_Product_Subscription ) {
			$originalProductId = $this->woocommerce_wpml->products->get_original_product_id( $product->get_id() );
			$isStoredPrice = get_post_meta( $product->get_id(), '_subscription_price', true ) === $product->get_meta( '_subscription_price' );

			$manualPrice = $isStoredPrice && get_post_meta( $originalProductId, '_wcml_custom_prices_status', true )
				? get_post_meta( $originalProductId, '_price_' . $this->woocommerce_wpml->multi_currency->get_client_currency(), true )
				: '';

			if ( is_numeric( $manualPrice ) ) {
				$price = $manualPrice;
			} elseif ( $isVariation && $isStoredPrice ) {
				$price = apply_filters( 'wcml_raw_price_amount', $price );
			}
		}

		return $price;
	}
}
