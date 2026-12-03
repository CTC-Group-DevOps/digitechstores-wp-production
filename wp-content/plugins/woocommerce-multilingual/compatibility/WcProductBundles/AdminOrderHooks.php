<?php

namespace WCML\Compatibility\WcProductBundles;

class AdminOrderHooks implements \IWPML_Action {

	const PRICE_KEY         = '_price';
	const REGULAR_PRICE_KEY = '_regular_price';

	private $multiCurrency;

	public function __construct( \WCML_Multi_Currency $multiCurrency ) {
		$this->multiCurrency = $multiCurrency;
	}

	public function add_hooks() {
		add_action( 'woocommerce_bundled_add_to_order', [ $this, 'convertBundledItemTotals' ], 10, 9 );
		add_action( 'woocommerce_bundle_added_to_order', [ $this, 'convertContainerItemTotals' ], 10, 3 );
	}

	public function convertBundledItemTotals( $itemId, $order, $product, $bundledQuantity, $bundledItem, $bundle, $bundleQuantity, $itemArgs, $bundleArgs ) {
		$currency = $this->getSecondaryOrderCurrency( $order );

		if ( ! $currency || ! $bundledItem->is_priced_individually() || $this->hasConfiguredTotals( $bundleArgs, $bundledItem->get_id() ) ) {
			return;
		}

		$discount = (float) $bundledItem->get_discount();
		$priceKey = $discount && ! $bundledItem->is_discount_allowed_on_sale_price() ? self::REGULAR_PRICE_KEY : self::PRICE_KEY;
		$price    = $this->getPriceInCurrency( $product, $priceKey, $currency );

		$this->setItemTotals( $order->get_item( $itemId, false ), $product, $price * ( 1 - $discount / 100 ) );
	}

	public function convertContainerItemTotals( $item, $order, $bundle ) {
		$currency = $this->getSecondaryOrderCurrency( $order );

		if ( ! $currency ) {
			return;
		}

		$this->setItemTotals( $item, $bundle, $this->getPriceInCurrency( $bundle, MulticurrencyHooks::BASE_PRICE_KEY, $currency ) );
	}

	private function getSecondaryOrderCurrency( \WC_Order $order ): ?string {
		$currency = $order->get_currency();

		return wcml_get_woocommerce_currency_option() === $currency ? null : $currency;
	}

	private function hasConfiguredTotals( array $bundleArgs, $bundledItemId ): bool {
		return isset( $bundleArgs['configuration'][ $bundledItemId ]['args']['subtotal'] )
			|| isset( $bundleArgs['configuration'][ $bundledItemId ]['args']['total'] );
	}

	private function getPriceInCurrency( \WC_Product $product, string $priceKey, string $currency ): float {
		$customPrices = $this->multiCurrency->custom_prices->get_product_custom_prices( $product->get_id(), $currency );

		if ( $customPrices && isset( $customPrices[ $priceKey ] ) && '' !== $customPrices[ $priceKey ] ) {
			return (float) $customPrices[ $priceKey ];
		}

		$storePrice = self::REGULAR_PRICE_KEY === $priceKey ? $product->get_regular_price() : $product->get_price();

		return (float) $this->multiCurrency->prices->raw_price_filter( $storePrice, $currency );
	}

	private function setItemTotals( $item, \WC_Product $product, float $unitPrice ): void {
		if ( ! $item ) {
			return;
		}

		$total = wc_get_price_excluding_tax( $product, [ 'qty' => $item->get_quantity(), 'price' => $unitPrice ] );

		$item->set_subtotal( $total );
		$item->set_total( $total );
		$item->save();
	}
}
