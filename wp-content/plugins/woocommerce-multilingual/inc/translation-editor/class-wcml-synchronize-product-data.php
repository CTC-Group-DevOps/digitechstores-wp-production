<?php

use WCML\Synchronization\Component\Stock;
use WCML\Synchronization\StockStatusAction;
use WCML\Terms\SuspendWpmlFiltersFactory;
use WCML\Utilities\DB;
use WCML\Utilities\FormString;
use WCML\Utilities\SerializedMeta;
use WCML\Utilities\SyncHash;
use WCML\Utilities\WCTaxonomies;
use function WCML\functions\isCli;

class WCML_Synchronize_Product_Data {

	const CUSTOM_FIELD_KEY_SEPARATOR = ':::';

	const PRIORITY_BEFORE_STOCK_EMAIL_TRIGGER = 9;

	const PRIORITY_AFTER_WPML_DELETES_TERM_RELATIONS = 20;

	private $woocommerce_wpml;
	private $sitepress;
	private $post_translations;
	private $wpdb;
	private $stockStatusAction;

	public function __construct( woocommerce_wpml $woocommerce_wpml, SitePress $sitepress, WPML_Post_Translation $post_translations, wpdb $wpdb, ?StockStatusAction $stockStatusAction = null ) {
		$this->woocommerce_wpml  = $woocommerce_wpml;
		$this->sitepress         = $sitepress;
		$this->post_translations = $post_translations;
		$this->wpdb              = $wpdb;
		$this->stockStatusAction = $stockStatusAction ?: new StockStatusAction( $sitepress );
	}

	public function add_hooks() {
		if ( is_admin() || isCli() ) {
			add_action( 'deleted_term_relationships', [ $this, 'delete_term_relationships_update_term_count' ], self::PRIORITY_AFTER_WPML_DELETES_TERM_RELATIONS, 3 );
		}

		add_action( 'woocommerce_product_set_visibility', [ $this, 'sync_product_translations_visibility' ] );

		add_action( 'woocommerce_recorded_sales', [ $this, 'sync_product_total_sales' ] );

		add_action( 'woocommerce_product_set_stock_status', [ $this, 'sync_stock_status_for_translations' ], 100, 2 );
		add_action( 'woocommerce_variation_set_stock_status', [ $this, 'sync_stock_status_for_translations' ], 10, 2 );

		add_filter( 'future_product', [ $this, 'set_schedule_for_translations' ], 10, 2 );
	}

	public function synchronize_products( $post_id, $post, $force_valid_context = false, $wpRestRequest = null ) {
		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_TRANSLATIONS, $post, [], [] );
	}

	public function sync_product_data( $original_product_id, $tr_product_id, $lang, $duplicate = false ) {
		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_TRANSLATIONS, get_post( $original_product_id ), [ $tr_product_id ], [ $tr_product_id => $lang ] );
	}

	public function sync_product_taxonomies( $original_product_id, $tr_product_id, $lang, $taxonomy = null ) {
		if ( $taxonomy && $this->woocommerce_wpml->terms->is_translatable_wc_taxonomy( $taxonomy ) ) {
			$terms = wp_get_object_terms( $original_product_id, $taxonomy );
			$ttIds = is_wp_error( $terms ) ? [] : wp_list_pluck( $terms, 'term_taxonomy_id' );

			$filtersSuspend = SuspendWpmlFiltersFactory::create();
			$this->wcml_update_term_count_by_ids( $ttIds, $lang, $taxonomy, $tr_product_id );
			$filtersSuspend->resume();

			return;
		}

		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, get_post( $original_product_id ), [ $tr_product_id ], [ $tr_product_id => $lang ], \WCML\Synchronization\Store::COMPONENT_TAXONOMIES );
	}

	public function delete_term_relationships_update_term_count( $object_id, $tt_ids, $taxonomy = '' ) {

		if ( ! in_array( get_post_type( $object_id ), [ 'product', 'product_variation' ], true ) ) {
			return;
		}

		$originalId   = $this->post_translations->get_original_element( $object_id ) ?? $object_id;
		$translations = $this->post_translations->get_element_translations( $originalId, false, true );

		$filtersSuspend = SuspendWpmlFiltersFactory::create();
		foreach ( $translations as $translation ) {
			$language        = $this->post_translations->get_element_lang_code( $translation );
			$translatedTtIds = $this->getTranslatedTermTaxonomyIds( $tt_ids, $language );

			if ( $translatedTtIds ) {
				$this->updateTermCountInLanguage( $translatedTtIds, $language, $taxonomy );
			}
		}
		$filtersSuspend->resume();
	}

	private function getTranslatedTermTaxonomyIds( $ttIds, $language, bool $shouldKeepUntranslated = false ) {
		global $wpml_term_translations;
		$translatedTtIds = [];

		foreach ( $ttIds as $ttId ) {
			$translatedTtId = $wpml_term_translations->element_id_in( $ttId, $language );
			if ( ! $translatedTtId && $shouldKeepUntranslated ) {
				$translatedTtId = $ttId;
			}
			if ( $translatedTtId ) {
				$translatedTtIds[] = $translatedTtId;
			}
		}

		return array_values( array_unique( array_map( 'intval', $translatedTtIds ) ) );
	}

	private function updateTermCountInLanguage( $translatedTtIds, $language, $taxonomy ) {
		$this->sitepress->switch_lang( $language );

		try {
			wp_update_term_count( $translatedTtIds, $taxonomy );
		} finally {
			$this->sitepress->switch_lang();
		}
	}


	public function wcml_update_term_count_by_ids( $tt_ids, $language, $taxonomy = '', $tr_product_id = false ) {
		$tt_ids_trans = $this->getTranslatedTermTaxonomyIds( $tt_ids, $language, WCTaxonomies::isProductAttribute( $taxonomy ) );

		if ( empty( $tt_ids_trans ) ) {
			return;
		}

		if ( in_array( $taxonomy, [ 'product_cat', 'product_tag' ], true ) ) {
			$this->updateTermCountInLanguage( $tt_ids_trans, $language, $taxonomy );
		}

		if ( $tr_product_id ) {
			$t_ids = $this->wpdb->get_col(
				$this->wpdb->prepare(
					"SELECT term_id FROM {$this->wpdb->term_taxonomy} WHERE term_taxonomy_id IN (" . DB::prepareIn( $tt_ids_trans, '%d' ) . ") LIMIT %d",
					count( $tt_ids_trans )
				)
			);
			$t_ids = array_unique( array_map( 'intval', $t_ids ) );
			wp_set_post_terms( $tr_product_id, $t_ids, $taxonomy );
		}
	}

	public function sync_linked_products( $product_id, $translated_product_id, $lang ) {

		$this->sync_up_sells_products( $product_id, $translated_product_id, $lang );
		$this->sync_cross_sells_products( $product_id, $translated_product_id, $lang );
		$this->sync_grouped_products( $product_id, $translated_product_id, $lang );

		$translated_product_parent_id = wp_get_post_parent_id( $translated_product_id );
		if ( $translated_product_parent_id ) {
			delete_transient( 'wc_product_children_' . $translated_product_parent_id );
			delete_transient( '_transient_wc_product_children_ids_' . $translated_product_parent_id );
		}

	}

	public function sync_up_sells_products( $product_id, $translated_product_id, $lang ) {

		$original_up_sells = $this->getOriginalIdList( (int) $product_id, '_upsell_ids' );
		$trnsl_up_sells    = [];
		if ( $original_up_sells ) {
			foreach ( $original_up_sells as $original_up_sell_product ) {
				$trnsl_up_sells[] = apply_filters( 'wpml_object_id', $original_up_sell_product, get_post_type( $original_up_sell_product ), false, $lang );
			}
		}
		update_post_meta( $translated_product_id, '_upsell_ids', $trnsl_up_sells );

	}

	public function sync_cross_sells_products( $product_id, $translated_product_id, $lang ) {

		$original_cross_sells = $this->getOriginalIdList( (int) $product_id, '_crosssell_ids' );
		$trnsl_cross_sells    = [];
		if ( $original_cross_sells ) {
			foreach ( $original_cross_sells as $original_cross_sell_product ) {
				$trnsl_cross_sells[] = apply_filters( 'wpml_object_id', $original_cross_sell_product, get_post_type( $original_cross_sell_product ), false, $lang );
			}
		}
		update_post_meta( $translated_product_id, '_crosssell_ids', $trnsl_cross_sells );

	}

	private function getOriginalIdList( int $productId, string $metaKey ): array {
		$ids = SerializedMeta::decodeWithoutObjects( get_post_meta( $productId, $metaKey, true ) );

		return is_array( $ids ) ? $ids : [];
	}

	public function sync_grouped_products( $product_id, $translated_product_id, $lang ) {

		$original_children   = $this->getOriginalIdList( (int) $product_id, '_children' );
		$translated_children = [];
		if ( $original_children ) {
			foreach ( $original_children as $original_children_product ) {
				$translated_children[] = apply_filters( 'wpml_object_id', $original_children_product, get_post_type( $original_children_product ), false, $lang );
			}
		}
		update_post_meta( $translated_product_id, '_children', $translated_children );

	}

	public function sync_product_stock( $product, $translatedProduct = false ) {
		$productId = $product->get_id();

		if ( $translatedProduct ) {
			$translatedProductId = $translatedProduct->get_id();
			$translations = [ $translatedProductId ];
			$translationsLanguages = [ $translatedProductId => $this->post_translations->get_element_lang_code( $translatedProductId ) ];
		} else {
			$translations = $this->post_translations->get_element_translations( $productId );
			if ( empty( $translations ) ) {
				return;
			}

			$translationsLanguages = [];
			foreach ( $translations as $index => $translation ) {
				if ( $productId === (int) $translation ) {
					unset( $translations[ $index ] );
				} else {
					$translationsLanguages[ $translation ] = $this->post_translations->get_element_lang_code( $translation );
				}
			}
		}

		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, get_post( $productId ), $translations, $translationsLanguages, \WCML\Synchronization\Store::COMPONENT_STOCK );
	}

	public function sync_product_stock_hook( $product ) {
		$productId = $product->get_id();
		$translations = $this->post_translations->get_element_translations( $productId );
		if ( empty( $translations ) ) {
			return;
		}

		$translationsLanguages = [];
		foreach ( $translations as $index => $translation ) {
			if ( $productId === (int) $translation ) {
				unset( $translations[ $index ] );
			} else {
				$translationsLanguages[ $translation ] = $this->post_translations->get_element_lang_code( $translation );
			}
		}

		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, get_post( $productId ), $translations, $translationsLanguages, \WCML\Synchronization\Store::COMPONENT_STOCK );
	}

	public function sync_product_total_sales( $order_id ) {

		$order = wc_get_order( $order_id );

		foreach ( $order->get_items() as $item ) {

			if ( $item instanceof WC_Order_Item_Product ) {
				$product_id = $item->get_product_id();
				$qty        = $item->get_quantity();
			} else {
				$product_id = $item['product_id'];
				$qty        = $item['qty'];
			}

			$qty = apply_filters( 'wcml_order_item_quantity', $qty, $order, $item );

			$data_store   = WC_Data_Store::load( 'product' );
			$translations = $this->post_translations->get_element_translations( $product_id );
			foreach ( $translations as $translation ) {
				if ( $product_id !== (int) $translation ) {
					$data_store->update_product_sales( (int) $translation, absint( $qty ), 'increase' );
				}
			}
		}
	}

	public function sync_stock_status_for_translations( $product_id, $status ) {

		if ( $this->woocommerce_wpml->products->is_original_product( $product_id ) ) {

			$translations = $this->post_translations->get_element_translations( $product_id, false, true );

			foreach ( $translations as $translation ) {
				$statusBefore = get_post_meta( $translation, Stock::STOCK_STATUS_META_KEY, true );
				$isChanged    = '' !== $statusBefore && $statusBefore !== $status;
				$this->woocommerce_wpml->products->update_stock_status( $translation, $status );

				if ( $isChanged ) {
					$this->stockStatusAction->fire( (int) $translation, $status );
				} else {
					$this->wc_taxonomies_recount_after_stock_change( $translation );
				}
			}
		}
	}

	private function wc_taxonomies_recount_after_stock_change( $product_id ) {

		remove_filter( 'get_term', [ $this->sitepress, 'get_term_adjust_id' ], 1 );

		wp_cache_delete( $product_id, 'product_cat_relationships' );
		wp_cache_delete( $product_id, 'product_tag_relationships' );

		wc_recount_after_stock_change( $product_id );

		add_filter( 'get_term', [ $this->sitepress, 'get_term_adjust_id' ], 1, 1 );

	}

	public function sync_date_and_parent( $original_product_id, $tr_product_id, $lang ) {
		$tr_parent_id = apply_filters( 'wpml_object_id', wp_get_post_parent_id( $original_product_id ), 'product', false, $lang );
		$tr_parent_id = is_null( $tr_parent_id ) ? 0 : (int) $tr_parent_id;
		$args         = [];
		if ( wp_get_post_parent_id( $tr_product_id ) !== $tr_parent_id ) {
			$args['post_parent'] = $tr_parent_id;
		}
		if ( ! empty( $this->woocommerce_wpml->settings['products_sync_date'] ) ) {
			$orig_product      = get_post( $original_product_id );
			$args['post_date'] = $orig_product->post_date;
		}
		if ( ! empty( $args ) ) {
			$this->wpdb->update(
				$this->wpdb->posts,
				$args,
				[ 'id' => $tr_product_id ]
			);
		}
	}

	public function set_schedule_for_translations( $deprecated, $post ) {

		if ( $this->woocommerce_wpml->products->is_original_product( $post->ID ) ) {
			$translations = $this->post_translations->get_element_translations( $post->ID, false, true );
			foreach ( $translations as $translation ) {
				wp_clear_scheduled_hook( 'publish_future_post', [ $translation ] );
				wp_schedule_single_event( strtotime( get_gmt_from_date( $post->post_date ) . ' GMT' ), 'publish_future_post', [ $translation ] );
			}
		}
	}

	public function icl_pro_translation_completed( $tr_product_id ) {}

	public function icl_make_duplicate( $master_post_id, $lang, $postarr, $id ) {}

	public function woocommerce_product_quick_edit_save( $product ) {}

	public function sync_downloadable_files( $originalProductId, $translationId ) {
		global $iclTranslationManagement;
		$settingFactory       = new WPML_Custom_Field_Setting_Factory( $iclTranslationManagement );
		$postmetaFieldSetting = $settingFactory->post_meta_setting( '_downloadable_files' );
		$postmetaFieldStatus  = $postmetaFieldSetting->status();
		if ( WPML_IGNORE_CUSTOM_FIELD === $postmetaFieldStatus ) {
			return;
		}
		$this->woocommerce_wpml->downloadable->sync_files_to_translations( $originalProductId, $translationId );

		self::syncDeletedCustomFields( $originalProductId, $translationId );

		do_action( 'wcml_after_duplicate_product_post_meta', $originalProductId, $translationId, false );
	}

	public function duplicate_product_post_meta( $original_product_id, $translated_product_id, $data = false ) {
		if ( ! $data ) {
			$this->sync_downloadable_files( $original_product_id, $translated_product_id );
			$wcml_data_store = wcml_product_data_store_cpt();
			$wcml_data_store->update_lookup_table_data( $translated_product_id );
			return;
		}

		global $iclTranslationManagement;
		$custom_fields    = get_post_custom( $original_product_id );
		$post_fields      = null;
		$settings_factory = new WPML_Custom_Field_Setting_Factory( $iclTranslationManagement );

		unset( $custom_fields['_thumbnail_id'] );
		unset( $custom_fields[ SyncHash::META_KEY ] );

		foreach ( $custom_fields as $key => $meta ) {
			$setting = $settings_factory->post_meta_setting( $key );

			if ( WPML_IGNORE_CUSTOM_FIELD === $setting->status() ) {
				continue;
			}

			if ( '_downloadable_files' === $key ) {
				$this->woocommerce_wpml->downloadable->sync_files_to_translations( $original_product_id, $translated_product_id, $data );
			} elseif ( WPML_TRANSLATE_CUSTOM_FIELD === $setting->status() ) {
				$post_fields = $this->sync_custom_field_value( $key, $data, $translated_product_id, $post_fields, $original_product_id );
			}
		}

		self::syncDeletedCustomFields( $original_product_id, $translated_product_id );

		$wcml_data_store = wcml_product_data_store_cpt();
		$wcml_data_store->update_lookup_table_data( $translated_product_id );

		do_action( 'wcml_after_duplicate_product_post_meta', $original_product_id, $translated_product_id, $data );
	}

	public function sync_custom_field_value( $custom_field, $translation_data, $trnsl_product_id, $post_fields, $original_product_id = false, $is_variation = false ) {

		if ( is_null( $post_fields ) ) {
			$post_fields = [];
			if ( isset( $_POST['data'] ) && ! is_array( $_POST['data'] ) ) {
				$job_data    = FormString::parse( $_POST['data'] );
				$post_fields = $job_data['fields'];
			}
		}

		$custom_filed_key = $is_variation && $original_product_id ? $custom_field . $original_product_id : $custom_field;

		if ( isset( $translation_data[ md5( $custom_filed_key ) ] ) ) {
			$meta_value = $translation_data[ md5( $custom_filed_key ) ];
			$meta_value = apply_filters( 'wcml_meta_value_before_add', $meta_value, $custom_filed_key );
			update_post_meta( $trnsl_product_id, $custom_field, $meta_value );
			unset( $post_fields[ $custom_filed_key ] );
		} else {
			foreach ( $post_fields as $post_field_key => $post_field ) {

				if ( 1 === preg_match( '/field-' . preg_quote( $custom_filed_key, '/' ) . '-.*?/', $post_field_key ) ) {
					$original_rows = get_post_meta( $original_product_id, $custom_field, false );
					$is_encoded    = array_map( [ SerializedMeta::class, 'isEncoded' ], $original_rows );
					$original_rows = array_map( [ SerializedMeta::class, 'decode' ], $original_rows );
					$single        = count( $original_rows ) === 1;
					$custom_fields = $single ? $original_rows[0] : $original_rows;

					if ( ! is_array( $custom_fields ) ) {
						if ( ! isset( $translation_data[ md5( 'field-' . $custom_filed_key . '-0' ) ] ) ) {
							continue;
						}
						$custom_fields = $original_rows;
						$single        = false;
					}

					delete_post_meta( $trnsl_product_id, $custom_field );

					$filtered_custom_fields = array_filter( $custom_fields );
					$custom_fields_values   = array_values( $filtered_custom_fields );
					$custom_fields_keys     = array_keys( $filtered_custom_fields );

					foreach ( $custom_fields_values as $custom_field_index => $custom_field_value ) {
						$custom_fields_values =
							$this->get_translated_custom_field_values(
								$custom_fields_values,
								$translation_data,
								$custom_filed_key,
								$custom_field_value,
								$custom_field_index
							);
					}

					$custom_fields_translated = $custom_fields;

					foreach ( $custom_fields_values as $index => $value ) {
						$value = $this->restore_scalar_types( $filtered_custom_fields[ $custom_fields_keys[ $index ] ], $value );
						if ( ! $single ) {
							$row_value = SerializedMeta::toStoredShape( $value, $is_encoded[ $custom_fields_keys[ $index ] ] );
							add_post_meta( $trnsl_product_id, $custom_field, $row_value, $single );
						} else {
							$custom_fields_translated[ $custom_fields_keys[ $index ] ] = $value;
						}
					}
					if ( $single ) {
						update_post_meta( $trnsl_product_id, $custom_field, SerializedMeta::toStoredShape( $custom_fields_translated, $is_encoded[0] ) );
					}
				} else {
					$meta_value = $translation_data[ md5( $post_field_key ) ];
					$field_key  = explode( ':', $post_field_key );
					if ( $field_key[0] == $custom_filed_key ) {
						if ( 'new' === substr( $field_key[1], 0, 3 ) ) {
							add_post_meta( $trnsl_product_id, $custom_field, $meta_value );
						} else {
							$current_object_id = (int) $trnsl_product_id;
							$field_key_meta    = get_metadata_by_mid( 'post', $field_key[1] );
							$field_key_owner   = $field_key_meta ? (int) $field_key_meta->post_id : 0;
							if ( $current_object_id === $field_key_owner ) {
								update_meta( $field_key[1], $custom_field, $meta_value );
							}
						}
						unset( $post_fields[ $post_field_key ] );
					}
				}
			}
		}

		return $post_fields;
	}

	public function get_translated_custom_field_values( $custom_fields_values, $translation_data, $custom_field, $custom_field_value, $custom_field_index ) {

		if ( is_scalar( $custom_field_value ) ) {
			$key_index            = $custom_field . '-' . $custom_field_index;
			$cf                   = 'field-' . $key_index;
			$meta_keys            = explode( '-', $custom_field_index );
			$meta_keys            = array_map( [ $this, 'replace_separator' ], $meta_keys );
			$custom_fields_values = $this->insert_under_keys(
				$meta_keys,
				$custom_fields_values,
				$translation_data[ md5( $cf ) ]
			);
		} else {
			foreach ( $custom_field_value as $ind => $value ) {
				$field_index          = $custom_field_index . '-' . str_replace( '-', self::CUSTOM_FIELD_KEY_SEPARATOR, $ind );
				$custom_fields_values = $this->get_translated_custom_field_values( $custom_fields_values, $translation_data, $custom_field, $value, $field_index );
			}
		}

		return $custom_fields_values;

	}

	private function restore_scalar_types( $original, $value ) {
		if ( is_array( $original ) && is_array( $value ) ) {
			foreach ( $value as $key => $member ) {
				if ( array_key_exists( $key, $original ) ) {
					$value[ $key ] = $this->restore_scalar_types( $original[ $key ], $member );
				}
			}

			return $value;
		}

		if ( is_bool( $original ) ) {
			return $original;
		}
		if ( is_int( $original ) && is_numeric( $value ) ) {
			return (int) $value;
		}
		if ( is_float( $original ) && is_numeric( $value ) ) {
			return (float) $value;
		}

		return $value;
	}

	private function replace_separator( $el ) {
		return str_replace( self::CUSTOM_FIELD_KEY_SEPARATOR, '-', $el );
	}

	private function insert_under_keys( $keys, $array, $value ) {
		$array[ $keys[0] ] = count( $keys ) === 1
			? $value
			: $this->insert_under_keys(
				array_slice( $keys, 1 ),
				( $array[ $keys[0] ] ?? [] ),
				$value
			);

		return $array;
	}

	public function icl_connect_translations_action() {}

	public function check_if_product_fields_sync_needed( $original_id, $trnsl_post_id, $fields_group ) {}

	public function sync_product_translations_visibility( $product_id ) {
		$translations = $this->post_translations->get_element_translations( $product_id, false, true );
		if ( $translations ) {

			$product = wc_get_product( $product_id );
			$terms   = [];

			$original = $this->woocommerce_wpml->products->is_original_product( $product_id )
				? $product
				: wc_get_product( $this->woocommerce_wpml->products->get_original_product_id( $product_id ) );

			if ( $original && $original->is_featured() ) {
				$terms[] = 'featured';
			}

			if ( 'outofstock' === $product->get_stock_status() ) {
				$terms[] = 'outofstock';
			}

			$rating = min( 5, round( $product->get_average_rating() ) );

			if ( $rating > 0 ) {
				$terms[] = 'rated-' . $rating;
			}

			switch ( $original ? $original->get_catalog_visibility() : '' ) {
				case 'hidden':
					$terms[] = 'exclude-from-search';
					$terms[] = 'exclude-from-catalog';
					break;
				case 'catalog':
					$terms[] = 'exclude-from-search';
					break;
				case 'search':
					$terms[] = 'exclude-from-catalog';
					break;
			}

			foreach ( $translations as $translation ) {
				if ( $product_id !== (int) $translation ) {
					wp_set_post_terms( $translation, $terms, 'product_visibility', false );
				}
			}
		}
	}

	public static function syncDeletedCustomFields( $originalId, $translationId ) {
		$settingsFactory = wpml_load_core_tm()->settings_factory();

		$isCopiedField = function( $field ) use ( $settingsFactory ) {
			return WPML_COPY_CUSTOM_FIELD === $settingsFactory->post_meta_setting( $field )->status();
		};

		$deleteFieldInTranslation = function( $field ) use ( $translationId ) {
			delete_post_meta( $translationId, $field );
		};

		$deletedInOriginal = wpml_collect( array_diff(
			array_keys( get_post_custom( $translationId ) ),
			array_keys( get_post_custom( $originalId ) )
		) );

		$deletedInOriginal
			->filter( $isCopiedField )
			->map( $deleteFieldInTranslation );
	}
}
