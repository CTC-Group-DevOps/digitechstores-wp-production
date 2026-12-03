<?php

namespace WCML\Compatibility\WcProductBundles;

use WCML\Entities\PerLanguage\RowAdapter;
use WCML\Request\MainQuery;

class CartHooks implements \IWPML_Action {

	const PRIORITY_AFTER_SET_SESSION = 1001;

	const SESSION_CART_KEY = 'cart';

	private $adapter;

	private $newCartItemKeys = [];

	private $sessionValuesOfMovedItems = [];

	private $isCartReKeyed = false;

	public function __construct( RowAdapter $adapter ) {
		$this->adapter = $adapter;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_get_cart_item_from_session', [ $this, 'resync_bundle' ], 5, 3 );
		add_filter( 'woocommerce_cart_loaded_from_session', [ $this, 'resync_bundle_clean' ], 10 );
		add_filter( 'wcml_update_cart_contents_lang_switch', [ $this, 'rememberNewCartItemKey' ], 10, 3 );
		add_action( 'woocommerce_before_calculate_totals', [ $this, 'relinkBundledCartItems' ], \WCML_Cart::PRIORITY_RECALCULATE + 1 );
		add_action( 'woocommerce_after_calculate_totals', [ $this, 'keepLoadedItemsInSessionWhenNotReKeyed' ], self::PRIORITY_AFTER_SET_SESSION );
	}

	public function keepLoadedItemsInSessionWhenNotReKeyed() {
		if ( ! $this->sessionValuesOfMovedItems || $this->isCartReKeyed || ! MainQuery::isNotFound() ) {
			return;
		}

		$cartSession = (array) WC()->session->get( self::SESSION_CART_KEY, [] );
		foreach ( $this->sessionValuesOfMovedItems as $cartItemKey => $sessionValues ) {
			if ( isset( $cartSession[ $cartItemKey ] ) ) {
				$cartSession[ $cartItemKey ] = $sessionValues;
			}
		}

		WC()->session->set( self::SESSION_CART_KEY, $cartSession );
	}

	public function rememberNewCartItemKey( $cartContents, $key, $newKey ) {
		$this->newCartItemKeys[ (string) $key ] = (string) $newKey;
		$this->isCartReKeyed                    = true;

		return $cartContents;
	}

	public function relinkBundledCartItems( $cart ) {
		if ( ! $this->newCartItemKeys ) {
			return;
		}

		$isRekeyed = (bool) array_intersect_key( $cart->cart_contents, array_flip( $this->newCartItemKeys ) );
		if ( ! $isRekeyed ) {
			return;
		}

		$newKeys               = $this->newCartItemKeys;
		$this->newCartItemKeys = [];

		foreach ( $cart->cart_contents as $cartItemKey => $cartItem ) {
			if ( isset( $cartItem['bundled_by'] ) && isset( $newKeys[ $cartItem['bundled_by'] ] ) ) {
				$cart->cart_contents[ $cartItemKey ]['bundled_by'] = $newKeys[ $cartItem['bundled_by'] ];
			}

			if ( isset( $cartItem['bundled_items'] ) && is_array( $cartItem['bundled_items'] ) ) {
				$cart->cart_contents[ $cartItemKey ]['bundled_items'] = array_map(
					function ( $childKey ) use ( $newKeys ) {
						return isset( $newKeys[ $childKey ] ) ? $newKeys[ $childKey ] : $childKey;
					},
					$cartItem['bundled_items']
				);
			}
		}
	}

	public function resync_bundle( $cart_item, $session_values, $cart_item_key ) {
		if (
			isset( $cart_item['bundled_items'], $cart_item['data'] )
			&& is_object( $cart_item['data'] )
			&& 'bundle' === $cart_item['data']->get_type()
		) {
			$current_bundle_id = (int) apply_filters( 'wpml_object_id', $cart_item['product_id'], 'product', true );

			if ( (int) $cart_item['product_id'] !== $current_bundle_id ) {
				$this->sessionValuesOfMovedItems[ (string) $cart_item_key ] = $session_values;

				$cart_item['data'] = wc_get_product( $current_bundle_id );

				$old_bundled_item_ids = isset( $cart_item['stamp'] ) && is_array( $cart_item['stamp'] ) ? array_keys( $cart_item['stamp'] ) : [];
				$language             = (string) apply_filters( 'wpml_current_language', null );

				$cart_item['remapped_bundled_item_ids'] = $this->remapItemIds( $old_bundled_item_ids, $current_bundle_id, $language );

				if ( isset( $cart_item['stamp'] ) && is_array( $cart_item['stamp'] ) ) {
					$cart_item['stamp'] = self::rekey( $cart_item['stamp'], $cart_item['remapped_bundled_item_ids'] );
				}
			}
		}

		if ( isset( $cart_item['bundled_by'] ) && isset( WC()->cart->cart_contents[ $cart_item['bundled_by'] ] ) ) {
			$bundle_cart_item = WC()->cart->cart_contents[ $cart_item['bundled_by'] ];
			if (
				isset( $bundle_cart_item['remapped_bundled_item_ids'], $cart_item['bundled_item_id'] ) &&
				isset( $bundle_cart_item['remapped_bundled_item_ids'][ $cart_item['bundled_item_id'] ] )
			) {
				$this->sessionValuesOfMovedItems[ (string) $cart_item_key ] = $session_values;

				$remapped_bundled_item_ids    = $bundle_cart_item['remapped_bundled_item_ids'];
				$cart_item['bundled_item_id'] = $remapped_bundled_item_ids[ $cart_item['bundled_item_id'] ];
				if ( isset( $cart_item['stamp'] ) && is_array( $cart_item['stamp'] ) ) {
					$cart_item['stamp'] = self::rekey( $cart_item['stamp'], $remapped_bundled_item_ids );
				}

				$cart_item = $this->switchChildProduct( $cart_item, $bundle_cart_item );
			}
		}

		return $cart_item;
	}

	public function resync_bundle_clean( $cart ) {
		foreach ( $cart->cart_contents as $cart_item_key => $cart_item ) {
			if ( isset( $cart_item['bundled_items'], $cart_item['remapped_bundled_item_ids'] ) && $this->isBundle( $cart_item['product_id'] ) ) {
				unset( WC()->cart->cart_contents[ $cart_item_key ]['remapped_bundled_item_ids'] );
			}
		}
	}

	private function switchChildProduct( array $cartItem, array $bundleCartItem ): array {
		$hasProducts = isset( $bundleCartItem['data'], $cartItem['data'] )
			&& is_object( $bundleCartItem['data'] )
			&& is_object( $cartItem['data'] );

		if ( ! $hasProducts ) {
			return $cartItem;
		}

		if ( ! empty( $cartItem['variation_id'] ) ) {
			$productId = (int) apply_filters( 'wpml_object_id', $cartItem['variation_id'], 'product_variation', true );
		} else {
			$rows      = $this->adapter->rows( (int) $bundleCartItem['data']->get_id() );
			$productId = isset( $rows[ $cartItem['bundled_item_id'] ]['product_id'] ) ? (int) $rows[ $cartItem['bundled_item_id'] ]['product_id'] : 0;
		}

		if ( $productId && (int) $cartItem['data']->get_id() !== $productId ) {
			$product = wc_get_product( $productId );
			if ( $product ) {
				$cartItem['data'] = $product;
			}
		}

		return $cartItem;
	}

	public function remapItemIds( array $oldItemIds, int $newBundleId, string $language ): array {
		$newItemIds = array_map( 'intval', array_keys( $this->adapter->rows( $newBundleId ) ) );
		$remapped   = [];

		foreach ( $oldItemIds as $oldItemId ) {
			$oldItemId      = (int) $oldItemId;
			$originalItemId = $this->adapter->originalRowIdOf( $oldItemId );
			$originalItemId = null === $originalItemId ? $oldItemId : $originalItemId;

			if ( in_array( $originalItemId, $newItemIds, true ) ) {
				$remapped[ $oldItemId ] = $originalItemId;
				continue;
			}

			$copyItemId = $this->adapter->copyRowIdOf( $originalItemId, $language );
			if ( null !== $copyItemId && in_array( $copyItemId, $newItemIds, true ) ) {
				$remapped[ $oldItemId ] = $copyItemId;
			}
		}

		return $remapped;
	}

	private static function rekey( array $stamp, array $remapped ) {
		$rekeyed = [];
		foreach ( $stamp as $bundled_item_id => $stamp_data ) {
			if ( isset( $remapped[ $bundled_item_id ] ) ) {
				$rekeyed[ $remapped[ $bundled_item_id ] ] = $stamp_data;
			}
		}

		return $rekeyed;
	}

	private function isBundle( $product_id ) {
		$product = wc_get_product( $product_id );

		return $product && 'bundle' === $product->get_type();
	}
}
