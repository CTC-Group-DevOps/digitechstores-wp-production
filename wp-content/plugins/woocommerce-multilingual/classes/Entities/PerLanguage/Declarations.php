<?php

namespace WCML\Entities\PerLanguage;

class Declarations {

	const ROW_MODES  = [ 'translate', 'relationship', 'own' ];
	const META_MODES = [ 'translate', 'relationship', 'own', 'copy' ];

	const META_PRICE_PATH = 'price_path';

	const META_CLASSIC_EDITOR = 'classic_editor';

	const RELATIONSHIP_KINDS = [ 'post', 'post_list', 'attribute_terms' ];
	const TERM_LIST_KIND     = 'term_list:';

	const META_GROUPS = [ 'linked_products' ];

	public static function all(): array {
		$bundlesActive = function () {
			return class_exists( 'WC_Product_Bundle' ) && function_exists( 'WC_PB' );
		};

		return [
			[
				'id'           => 'wc-product-bundle',
				'post_type'    => 'product',
				'product_type' => 'bundle',
				'active'       => $bundlesActive,
				'rows'         => [
					'adapter'        => \WCML\Compatibility\WcProductBundles\BundledItemsAdapter::class,
					'fields'         => [
						'translate'    => [
							'title'       => [
								'when'  => 'override_title',
								'label' => 'Title',
							],
							'description' => [
								'when'  => 'override_description',
								'label' => 'Description',
							],
						],
						'relationship' => [
							'product_id'                   => 'post',
							'allowed_variations'           => 'post_list',
							'default_variation_attributes' => 'attribute_terms',
						],
						'own'          => [],
					],
					'label'          => 'Bundled Product',
					'job_prefix'     => 'product_bundles:',
					'lock_selectors' => [
						'#bundled_product_data input:not([type="hidden"]):not([name$="[title]"]):not([name$="[description]"])',
						'#bundled_product_data select',
						'#bundled_product_data textarea:not([name$="[title]"]):not([name$="[description]"])',
						'#bundled_product_data button',
						'#bundled_product_data .add_bundled_product .sw-expanding-button',
						'#bundled_product_data .wc-bundled-item .remove_row',
					],
					'classic_editor' => [
						'section' => 'Product Bundles',
						'prefix'  => 'bundle_',
						'aliases' => [
							'title'       => 'title',
							'description' => 'desc',
						],
					],
				],
				'meta'         => [
					'copy'       => [
						'_wcpb_min_qty_limit',
						'_wcpb_max_qty_limit',
						'_wc_pb_virtual_bundle',
						'_wc_pb_layout_style',
						'_wc_pb_group_mode',
						'_wc_pb_edit_in_cart',
						'_wc_pb_aggregate_weight',
						'_wc_pb_sold_individually_context',
						'_wc_pb_add_to_cart_form_location',
					],
					'own'        => [
						'_wc_pb_bundle_stock_quantity',
						'_wc_pb_bundled_items_stock_status',
						'_wc_pb_bundled_items_stock_sync_status',
						'_wc_sw_max_price',
						'_wc_sw_max_regular_price',
					],
					'price_path' => [
						'_wc_pb_base_regular_price',
						'_wc_pb_base_sale_price',
						'_wc_pb_base_price',
					],
				],
			],
			[
				'id'           => 'wc-product-bundle-sells',
				'post_type'    => 'product',
				'product_type' => null,
				'active'       => $bundlesActive,
				'meta'         => [
					'translate'    => [
						'_wc_pb_bundle_sells_title' => [
							'label' => 'Bundle-sells Title',
							'group' => 'linked_products',
						],
					],
					'relationship'   => [ '_wc_pb_bundle_sell_ids' => 'post_list' ],
					'copy'           => [ '_wc_pb_bundle_sells_discount' ],
					'classic_editor' => [
						'section' => 'Product Bundles',
					],
				],
			],
		];
	}

	public static function validate( array $row ) {
		$id = isset( $row['id'] ) && is_string( $row['id'] ) && '' !== $row['id'] ? $row['id'] : null;
		if ( null === $id ) {
			self::reject( '(unnamed)', 'id', 'must be a non-empty string' );
		}

		if ( ! isset( $row['post_type'] ) || 'product' !== $row['post_type'] ) {
			self::reject( $id, 'post_type', "must be 'product', the only post type the product synchronization runs for" );
		}

		if ( ! array_key_exists( 'product_type', $row ) || ( null !== $row['product_type'] && ( ! is_string( $row['product_type'] ) || '' === $row['product_type'] ) ) ) {
			self::reject( $id, 'product_type', 'must be a product type or null for any type' );
		}

		if ( ! isset( $row['active'] ) || ! is_callable( $row['active'] ) ) {
			self::reject( $id, 'active', 'must be callable' );
		}

		if ( ! isset( $row['rows'] ) && ! isset( $row['meta'] ) ) {
			self::reject( $id, 'rows', 'or meta must be declared' );
		}

		if ( isset( $row['rows'] ) ) {
			self::validateRows( $id, $row['rows'] );
		}

		if ( isset( $row['meta'] ) ) {
			self::validateMeta( $id, $row['meta'] );
		}
	}

	private static function validateRows( $id, $rows ) {
		if ( ! is_array( $rows ) ) {
			self::reject( $id, 'rows', 'must be an array' );
		}

		if ( ! isset( $rows['adapter'] ) || ! is_string( $rows['adapter'] ) || ! is_subclass_of( $rows['adapter'], RowAdapter::class ) ) {
			self::reject( $id, 'rows.adapter', 'must name a class that implements ' . RowAdapter::class );
		}

		$fields = isset( $rows['fields'] ) && is_array( $rows['fields'] ) ? $rows['fields'] : null;
		if ( null === $fields ) {
			self::reject( $id, 'rows.fields', 'must be an array of modes' );
		}

		foreach ( array_keys( $fields ) as $mode ) {
			if ( ! in_array( $mode, self::ROW_MODES, true ) ) {
				self::reject( $id, 'rows.fields.' . $mode, 'is not a row mode (copy is the default for rows and is not listed)' );
			}
		}

		$translate = self::mapOf( $id, 'rows.fields.translate', $fields, 'translate' );
		foreach ( $translate as $field => $spec ) {
			if ( ! is_array( $spec ) || ! isset( $spec['label'] ) || ! is_string( $spec['label'] ) || '' === $spec['label'] ) {
				self::reject( $id, 'rows.fields.translate.' . $field, 'must carry a label' );
			}
			if ( isset( $spec['when'] ) && ! is_string( $spec['when'] ) ) {
				self::reject( $id, 'rows.fields.translate.' . $field, "'when' must name a copy field" );
			}
		}

		$relationship = self::mapOf( $id, 'rows.fields.relationship', $fields, 'relationship' );
		self::validateKinds( $id, 'rows.fields.relationship', $relationship );

		$own = self::listOf( $id, 'rows.fields.own', $fields, 'own' );

		$declared = self::uniqueNames( $id, 'rows.fields', [ array_keys( $translate ), array_keys( $relationship ), $own ] );

		foreach ( $translate as $field => $spec ) {
			if ( isset( $spec['when'] ) && in_array( $spec['when'], $declared, true ) ) {
				self::reject( $id, 'rows.fields.translate.' . $field, "'when' names " . $spec['when'] . ', which is not a copy field' );
			}
		}

		foreach ( [ 'label', 'job_prefix' ] as $key ) {
			if ( ! isset( $rows[ $key ] ) || ! is_string( $rows[ $key ] ) || '' === $rows[ $key ] ) {
				self::reject( $id, 'rows.' . $key, 'must be a non-empty string' );
			}
		}

		if ( array_key_exists( 'lock_selectors', $rows ) ) {
			self::listOf( $id, 'rows.lock_selectors', $rows, 'lock_selectors' );
		}

		if ( array_key_exists( 'classic_editor', $rows ) ) {
			$editor = $rows['classic_editor'];
			if (
				! is_array( $editor )
				|| ! isset( $editor['section'], $editor['prefix'], $editor['aliases'] )
				|| ! is_string( $editor['section'] )
				|| ! is_string( $editor['prefix'] )
				|| ! is_array( $editor['aliases'] )
			) {
				self::reject( $id, 'rows.classic_editor', 'must carry a section, a prefix and the field aliases' );
			}
		}
	}

	private static function validateMeta( $id, $meta ) {
		if ( ! is_array( $meta ) ) {
			self::reject( $id, 'meta', 'must be an array' );
		}

		foreach ( array_keys( $meta ) as $mode ) {
			if ( ! in_array( $mode, self::META_MODES, true ) && self::META_PRICE_PATH !== $mode && self::META_CLASSIC_EDITOR !== $mode ) {
				self::reject( $id, 'meta.' . $mode, 'is not a meta mode' );
			}
		}

		if ( array_key_exists( self::META_CLASSIC_EDITOR, $meta ) ) {
			$editor = $meta[ self::META_CLASSIC_EDITOR ];
			if ( ! is_array( $editor ) || ! isset( $editor['section'] ) || ! is_string( $editor['section'] ) || '' === $editor['section'] ) {
				self::reject( $id, 'meta.' . self::META_CLASSIC_EDITOR, 'must carry a section' );
			}
		}

		$translate = self::mapOf( $id, 'meta.translate', $meta, 'translate' );
		foreach ( $translate as $key => $spec ) {
			if ( ! is_array( $spec ) || ! isset( $spec['label'] ) || ! is_string( $spec['label'] ) || '' === $spec['label'] ) {
				self::reject( $id, 'meta.translate.' . $key, 'must carry a label' );
			}
			if ( isset( $spec['group'] ) && ! in_array( $spec['group'], self::META_GROUPS, true ) ) {
				self::reject( $id, 'meta.translate.' . $key, 'names an unknown group' );
			}
		}

		$relationship = self::mapOf( $id, 'meta.relationship', $meta, 'relationship' );
		self::validateKinds( $id, 'meta.relationship', $relationship );

		$copy = self::listOf( $id, 'meta.copy', $meta, 'copy' );
		$own  = self::listOf( $id, 'meta.own', $meta, 'own' );
		self::listOf( $id, 'meta.' . self::META_PRICE_PATH, $meta, self::META_PRICE_PATH );

		self::uniqueNames( $id, 'meta', [ array_keys( $translate ), array_keys( $relationship ), $copy, $own ] );
	}

	private static function validateKinds( $id, $path, array $relationship ) {
		foreach ( $relationship as $name => $kind ) {
			$isTermList = is_string( $kind )
				&& 0 === strpos( $kind, self::TERM_LIST_KIND )
				&& strlen( $kind ) > strlen( self::TERM_LIST_KIND );

			if ( ! $isTermList && ! in_array( $kind, self::RELATIONSHIP_KINDS, true ) ) {
				self::reject( $id, $path . '.' . $name, 'has an unknown relationship kind' );
			}
		}
	}

	private static function mapOf( $id, $path, array $container, $key ) {
		if ( ! array_key_exists( $key, $container ) ) {
			return [];
		}
		if ( ! is_array( $container[ $key ] ) ) {
			self::reject( $id, $path, 'must be an array' );
		}

		return $container[ $key ];
	}

	private static function listOf( $id, $path, array $container, $key ) {
		$list = array_key_exists( $key, $container ) ? $container[ $key ] : [];

		if ( ! is_array( $list ) ) {
			self::reject( $id, $path, 'must be a list of names' );
		}

		foreach ( $list as $name ) {
			if ( ! is_string( $name ) || '' === $name ) {
				self::reject( $id, $path, 'must be a list of names' );
			}
		}

		return array_values( $list );
	}

	private static function uniqueNames( $id, $path, array $modes ) {
		$seen = [];
		foreach ( $modes as $names ) {
			foreach ( $names as $name ) {
				if ( isset( $seen[ $name ] ) ) {
					self::reject( $id, $path, 'declares ' . $name . ' in two modes' );
				}
				$seen[ $name ] = true;
			}
		}

		return array_map( 'strval', array_keys( $seen ) );
	}

	private static function reject( $id, $key, $reason ) {
		throw new \InvalidArgumentException( sprintf( 'Per-language entity %s: %s %s.', $id, $key, $reason ) );
	}
}
