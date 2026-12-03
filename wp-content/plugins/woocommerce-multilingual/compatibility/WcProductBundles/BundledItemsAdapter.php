<?php

namespace WCML\Compatibility\WcProductBundles;

use WCML\Entities\PerLanguage\RowAdapter;

class BundledItemsAdapter implements RowAdapter, \IWPML_Action {

	const KEY_MAP_PREFIX = 'translation_item_id_of_';

	const KEY_MAP_LIKE = 'translation\_item\_id\_of\_%';

	private $wpdb;

	public function __construct( $wpdb = null ) {
		if ( null === $wpdb ) {
			global $wpdb;
		}

		$this->wpdb = $wpdb;
	}

	public function add_hooks() {
		add_action( 'woocommerce_before_delete_bundled_item', [ $this, 'beforeDeleteItem' ] );
	}

	public function beforeDeleteItem( $item ) {
		if ( is_object( $item ) && method_exists( $item, 'get_id' ) ) {
			$this->deleteLinksTo( (int) $item->get_id() );
		}
	}

	public function rows( int $entityId ): array {
		$items = \WC_PB_DB::query_bundled_items(
			[
				'bundle_id' => $entityId,
				'return'    => 'objects',
				'order_by'  => [ 'menu_order' => 'ASC' ],
			]
		);

		$defaults = ( new \WC_Bundled_Item_Data() )->get_meta_data();
		$rows     = [];

		foreach ( (array) $items as $item ) {
			$fields = [
				'product_id' => $item->get_product_id(),
				'menu_order' => $item->get_menu_order(),
			];

			foreach ( array_merge( $defaults, $item->get_meta_data() ) as $key => $value ) {
				if ( 0 !== strpos( (string) $key, self::KEY_MAP_PREFIX ) ) {
					$fields[ $key ] = $value;
				}
			}

			if ( ! isset( $fields['max_stock'] ) ) {
				$fields['max_stock'] = '';
			}

			$rows[ $item->get_id() ] = $fields;
		}

		return $rows;
	}

	public function copyRowIdOf( int $originalRowId, string $language ): ?int {
		$copyRowId = (int) \WC_PB_DB::get_bundled_item_meta( $originalRowId, self::KEY_MAP_PREFIX . $language );

		return $copyRowId > 0 ? $copyRowId : null;
	}

	public function originalRowIdOf( int $rowId ): ?int {
		$originalRowId = (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT bundled_item_id FROM {$this->wpdb->prefix}woocommerce_bundled_itemmeta WHERE meta_key LIKE %s AND meta_value = %d LIMIT 1",
				self::KEY_MAP_LIKE,
				$rowId
			)
		);

		return $originalRowId > 0 ? $originalRowId : null;
	}

	public function linkCopyRow( int $originalRowId, int $copyRowId, string $language ): void {
		\WC_PB_DB::update_bundled_item_meta( $originalRowId, self::KEY_MAP_PREFIX . $language, $copyRowId );
	}

	public function createRow( int $entityId, array $fields ): int {
		$productId = isset( $fields['product_id'] ) ? (int) $fields['product_id'] : 0;
		$menuOrder = isset( $fields['menu_order'] ) ? (int) $fields['menu_order'] : 0;
		unset( $fields['product_id'], $fields['menu_order'] );

		$rowId = \WC_PB_DB::add_bundled_item(
			[
				'bundle_id'  => $entityId,
				'product_id' => $productId,
				'menu_order' => $menuOrder,
				'meta_data'  => $fields,
			]
		);

		return $rowId ? (int) $rowId : 0;
	}

	public function updateRow( int $rowId, array $fields ): void {
		$item = \WC_PB_DB::get_bundled_item( $rowId );
		if ( ! $item ) {
			return;
		}

		foreach ( $fields as $field => $value ) {
			if ( 'product_id' === $field ) {
				$item->set_product_id( $value );
			} elseif ( 'menu_order' === $field ) {
				$item->set_menu_order( $value );
			} else {
				$item->update_meta( $field, $value );
			}
		}

		$item->save();
	}

	public function deleteRow( int $rowId ): void {
		$this->deleteLinksTo( $rowId );
		\WC_PB_DB::delete_bundled_item( $rowId );
	}

	public function flush( int $entityId ): void {
		wp_cache_delete( \WC_Cache_Helper::get_cache_prefix( 'bundled_data_items' ) . $entityId, 'bundled_data_items' );
		wc_delete_product_transients( $entityId );
	}

	private function deleteLinksTo( $rowId ) {
		$links = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT bundled_item_id, meta_key FROM {$this->wpdb->prefix}woocommerce_bundled_itemmeta WHERE meta_key LIKE %s AND meta_value = %d",
				self::KEY_MAP_LIKE,
				$rowId
			)
		);

		foreach ( (array) $links as $link ) {
			\WC_PB_DB::delete_bundled_item_meta( (int) $link->bundled_item_id, $link->meta_key, $rowId );
		}
	}
}
