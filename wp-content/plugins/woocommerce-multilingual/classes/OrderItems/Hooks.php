<?php

namespace WCML\OrderItems;

use IWPML_Backend_Action;
use IWPML_DIC_Action;
use IWPML_Frontend_Action;
use SitePress;
use WCML\Rest\Functions;
use WCML\StandAlone\NullSitePress;
use WCML\Utilities\ActionScheduler;
use WCML\Utilities\RequestValue;
use WPML\Core\ISitePress;
use WPML\LIB\WP\Hooks as WPHooks;
use function WPML\FP\spreadArgs;

class Hooks implements IWPML_Backend_Action, IWPML_Frontend_Action, IWPML_DIC_Action {

	const PRIORITY_BEFORE_SITE_FILTERS = 0;

	const EMAIL_ORDER_DETAILS_ACTION = 'woocommerce_email_order_details';

	private $sitepress;

	private $lineItemFactory;

	private $shippingFactory;

	private $feeFactory;

	private $prefetch;

	private $translated = [];

	const MAX_REMEMBERED_ITEMS = 1000;

	private $translatedItems;

	private $itemsTranslatedForTheEmail;

	private $editScreenItems = [];

	public function __construct(
		ISitePress $sitepress,
		LineItem\Factory $lineItemFactory,
		Shipping\Factory $shippingFactory,
		?LineItem\Prefetch $prefetch = null,
		?Fee\Factory $feeFactory = null
	) {
		$this->sitepress       = $sitepress;
		$this->lineItemFactory = $lineItemFactory;
		$this->shippingFactory = $shippingFactory;
		$this->prefetch        = $prefetch ?: new LineItem\Prefetch();
		$this->feeFactory      = $feeFactory ?: new Fee\Factory();
		$this->translatedItems = new \SplObjectStorage();

		$this->itemsTranslatedForTheEmail = new \SplObjectStorage();
	}

	public function add_hooks() {
		add_filter( 'woocommerce_order_get_items', [ $this, 'getOrderItems' ], 10, 2 );

		WPHooks::onAction( 'woocommerce_before_order_item_object_save' )
			->then( spreadArgs( [ $this, 'restoreStoredValues' ] ) );

		WPHooks::onAction( 'woocommerce_before_save_order_items', 10, 2 )
			->then( spreadArgs( [ $this, 'rememberEditScreenTranslations' ] ) );
		WPHooks::onAction( 'woocommerce_saved_order_items' )
			->then( [ $this, 'forgetEditScreenTranslations' ] );

		WPHooks::onAction( self::EMAIL_ORDER_DETAILS_ACTION, PHP_INT_MAX )
			->then( [ $this, 'restoreItemsTranslatedForTheEmail' ] );
	}

	public function restoreItemsTranslatedForTheEmail() {
		foreach ( $this->itemsTranslatedForTheEmail as $item ) {
			$this->restoreStoredValues( $item );
			$this->translatedItems->detach( $item );
			unset( $this->translated[ spl_object_hash( $item ) ] );
		}

		$this->itemsTranslatedForTheEmail = new \SplObjectStorage();
	}

	public function restoreStoredValues( $item ) {
		if ( ! is_object( $item ) ) {
			return;
		}

		if ( $this->translatedItems->contains( $item ) ) {
			$record = $this->translatedItems[ $item ];
		} elseif ( $this->editScreenItems && is_callable( [ $item, 'get_id' ] ) && isset( $this->editScreenItems[ (int) $item->get_id() ] ) ) {
			$record = $this->editScreenItems[ (int) $item->get_id() ];
		} else {
			return;
		}

		$now = $this->readValues( $item );

		foreach ( $record['props'] as $prop => $values ) {
			list( $stored, $translated ) = $values;
			if ( array_key_exists( $prop, $now['props'] ) && $translated === $now['props'][ $prop ] ) {
				$item->{'set_' . $prop}( $stored );
			}
		}

		foreach ( $record['meta'] as $metaId => $values ) {
			list( $key, $stored, $translated ) = $values;
			if ( isset( $now['meta'][ $metaId ] ) && $translated === $now['meta'][ $metaId ][1] ) {
				$item->update_meta_data( $key, $stored, $metaId );
			}
		}
	}

	public function getOrderItems( $items, $order ) {
		if ( ! $items ) {
			return $items;
		}

		$shouldTranslateOrderItems = $this->shouldTranslateOrderItems();
		$shouldTranslateOrderItems = apply_filters( 'wcml_should_translate_order_items', $shouldTranslateOrderItems, $items, $order );
		if ( ! $shouldTranslateOrderItems ) {
			return $items;
		}

		$targetLanguage = $this->getTargetLanguage( $order );
		if ( ! $targetLanguage ) {
			return $items;
		}

		$isCustomerAction = $this->isOrderActionTriggeredForCustomer();
		if ( $isCustomerAction ) {
			add_filter( 'wcml_should_translate_shipping_method_title', '__return_true', self::PRIORITY_BEFORE_SITE_FILTERS );
		}

		$translatedNow = $this->translateOrderItems( $items, $targetLanguage, $order );
		if ( ! $this->isRequestThatTranslatesOrderItems() ) {
			foreach ( $translatedNow as $item ) {
				$this->itemsTranslatedForTheEmail->attach( $item );
			}
		}

		if ( $isCustomerAction ) {
			remove_filter( 'wcml_should_translate_shipping_method_title', '__return_true', self::PRIORITY_BEFORE_SITE_FILTERS );
		}

		return $items;
	}

	private function shouldTranslateOrderItems() {
		if ( ActionScheduler::isWcRunningFromAsyncActionScheduler() ) {
			return false;
		}
	
		return $this->isRequestThatTranslatesOrderItems() || doing_action( self::EMAIL_ORDER_DETAILS_ACTION );
	}

	private function isRequestThatTranslatesOrderItems() {
		return is_admin() ||
			is_view_order_page() ||
			is_order_received_page() ||
			Functions::isRestApiRequest();
	}

	private function getTargetLanguage( $order ) {
		if ( $this->isOrderEditPage() ) {
			$language = $this->sitepress->get_user_admin_language( get_current_user_id(), true );
		} elseif ( $this->isOrderActionTriggeredForCustomer() ) {
			$language = \WCML_Orders::getLanguage( $order->get_id() ) ?: $this->sitepress->get_default_language();
		} else {
			$language = $this->sitepress->get_current_language();
		}

		return apply_filters( 'wcml_get_order_items_language', $language, $order );
	}

	private function isOrderEditPage() {
		return ( \WCML\COT\Helper::isOrderEditAdminScreen() && empty( $_POST ) ) || ( isset( $_GET['post'] ) && 'shop_order' === get_post_type( $_GET['post'] ) );
	}

	private function isOrderActionTriggeredForCustomer() {
		$action = sanitize_text_field( wp_unslash( $_GET['action'] ?? '' ) );

		return RequestValue::isOneOf(
			$action,
			[ 'woocommerce_mark_order_complete', 'woocommerce_mark_order_status', 'mark_processing' ]
		);
	}

	private function translateOrderItems( $items, $targetLanguage, $order ) {

		if ( ! $targetLanguage ) {
			$targetLanguage = $this->sitepress->get_current_language();
		}

		$pending = [];
		foreach ( $items as $item ) {
			if ( $this->isTranslatable( $item ) && ! $this->isAlreadyTranslated( $item, $targetLanguage ) ) {
				$pending[] = $item;
			}
		}

		if ( ! $pending ) {
			return [];
		}

		$this->prefetch->items( $pending, $targetLanguage );

		foreach ( $pending as $item ) {
			$stored = $this->readValues( $item );
			$this->translate( $item, $targetLanguage, $order );
			$this->rememberTranslation( $item, $stored );
			$this->remember( $item, $targetLanguage );
		}

		return $pending;
	}

	private function readValues( $item ) {
		$props = [];
		if ( $item instanceof \WC_Order_Item_Product ) {
			$props = [
				'product_id'   => $item->get_product_id( 'edit' ),
				'variation_id' => $item->get_variation_id( 'edit' ),
				'name'         => $item->get_name( 'edit' ),
			];
		} elseif ( $item instanceof \WC_Order_Item_Shipping ) {
			$props = [
				'method_title' => $item->get_method_title( 'edit' ),
				'name'         => $item->get_name( 'edit' ),
			];
		} elseif ( $item instanceof \WC_Order_Item_Fee ) {
			$props = [
				'name' => $item->get_name( 'edit' ),
			];
		}

		$meta = [];
		foreach ( $item->get_meta_data() ?: [] as $metaRow ) {
			if ( ! empty( $metaRow->id ) ) {
				$meta[ (int) $metaRow->id ] = [ $metaRow->key, $metaRow->value ];
			}
		}

		return [
			'props' => $props,
			'meta'  => $meta,
		];
	}

	private function rememberTranslation( $item, $stored ) {
		$record = $this->recordTranslation(
			$stored,
			$this->readValues( $item ),
			$this->translatedItems->contains( $item ) ? $this->translatedItems[ $item ] : null
		);

		if ( $record ) {
			$this->translatedItems[ $item ] = $record;
		}
	}

	private function recordTranslation( $stored, $translated, $record ) {
		$record = $record ?: [
			'props' => [],
			'meta'  => [],
		];

		foreach ( $stored['props'] as $prop => $value ) {
			if ( array_key_exists( $prop, $translated['props'] ) && $value !== $translated['props'][ $prop ] ) {
				$storedValue              = isset( $record['props'][ $prop ] ) ? $record['props'][ $prop ][0] : $value;
				$record['props'][ $prop ] = [ $storedValue, $translated['props'][ $prop ] ];
			}
		}

		foreach ( $stored['meta'] as $metaId => $keyAndValue ) {
			if ( isset( $translated['meta'][ $metaId ] ) && $keyAndValue[1] !== $translated['meta'][ $metaId ][1] ) {
				$storedValue               = isset( $record['meta'][ $metaId ] ) ? $record['meta'][ $metaId ][1] : $keyAndValue[1];
				$record['meta'][ $metaId ] = [ $keyAndValue[0], $storedValue, $translated['meta'][ $metaId ][1] ];
			}
		}

		return ( $record['props'] || $record['meta'] ) ? $record : null;
	}

	public function rememberEditScreenTranslations( $orderId, $postedItems ) {
		$this->editScreenItems = [];

		$order = wc_get_order( $orderId );
		if ( ! $order ) {
			return;
		}

		$itemIds = array_merge(
			(array) ( $postedItems['order_item_id'] ?? [] ),
			(array) ( $postedItems['shipping_method_id'] ?? [] )
		);

		$copies = [];
		foreach ( $itemIds as $itemId ) {
			$copy = $order->get_item( (int) $itemId );
			if ( $this->isTranslatable( $copy ) ) {
				$copies[ (int) $itemId ] = $copy;
			}
		}

		if ( ! $copies || ! apply_filters( 'wcml_should_translate_order_items', true, array_values( $copies ), $order ) ) {
			return;
		}

		$language = apply_filters( 'wcml_get_order_items_language', $this->sitepress->get_user_admin_language( get_current_user_id(), true ), $order );
		if ( ! $language ) {
			return;
		}

		foreach ( $copies as $itemId => $copy ) {
			$stored = $this->readValues( $copy );
			$this->translate( $copy, $language, $order );

			$record = $this->recordTranslation( $stored, $this->readValues( $copy ), null );
			if ( $record ) {
				$this->editScreenItems[ $itemId ] = $record;
			}
		}
	}

	public function forgetEditScreenTranslations() {
		$this->editScreenItems = [];
	}

	private function isAlreadyTranslated( $item, $targetLanguage ) {
		$key = spl_object_hash( $item );

		return isset( $this->translated[ $key ] )
			&& $this->translated[ $key ]['item'] === $item
			&& $this->translated[ $key ]['language'] === $targetLanguage
			&& $this->translated[ $key ]['state'] === $this->getState( $item );
	}

	private function remember( $item, $targetLanguage ) {
		$key = spl_object_hash( $item );
		unset( $this->translated[ $key ] );
		$this->translated[ $key ] = [
			'item'     => $item,
			'language' => $targetLanguage,
			'state'    => $this->getState( $item ),
		];

		if ( count( $this->translated ) > self::MAX_REMEMBERED_ITEMS ) {
			array_shift( $this->translated );
		}
	}

	private function getState( $item ) {
		$state = [ $item->get_id(), $item->get_name() ];

		if ( $item instanceof \WC_Order_Item_Product ) {
			$state[] = $item->get_product_id();
			$state[] = $item->get_variation_id();
		} elseif ( $item instanceof \WC_Order_Item_Shipping ) {
			$state[] = $item->get_method_id();
			$state[] = $item->get_instance_id();
			$state[] = $item->get_method_title();
		}

		foreach ( $item->get_meta_data() as $meta ) {
			$state[] = [ $meta->id, $meta->key, $meta->value ];
		}

		return $state;
	}

	private function isTranslatable( $item ) {
		return (bool) $this->getFactory( $item );
	}

	private function getFactory( $item ) {
		if ( $item instanceof \WC_Order_Item_Product ) {
			return $this->lineItemFactory;
		}
		if ( $item instanceof \WC_Order_Item_Shipping ) {
			return $this->shippingFactory;
		}
		if ( $item instanceof \WC_Order_Item_Fee ) {
			return $this->feeFactory;
		}

		return null;
	}

	private function translate( $item, $targetLanguage, $order ) {
		$factory    = $this->getFactory( $item );
		$translator = $factory ? $factory->getTranslator( $item ) : null;
		if ( null === $translator ) {
			return;
		}
		if ( $translator instanceof OrderAware ) {
			$translator->setOrder( $order );
		}

		$translator->translateItem( $item, $targetLanguage );
	}

}
