<?php

use WCML\Options\WPML;
use WPML\FP\Fns;
use WPML\FP\Obj;
use WPML\FP\Str;
use WCML\Utilities\Resources;

class WCML_Composite_Products extends WCML_Compatibility_Helper implements \IWPML_Action {

	const META_KEY_DATA     = '_bto_data';
	const META_KEY_SCENARIO = '_bto_scenario_data';
	const FIELD_TYPE_PREFIX = 'wc_composite';

	const PRIORITY_BEFORE_COMPOSITE_CART_CHECK = 1;

	const PRODUCT_SETTINGS_META = [
		'_bto_shop_price_calc',
		'_bto_add_to_cart_form_location',
		'_bto_edit_in_cart',
		'_bto_aggregate_weight',
		'_bto_sold_individually',
		'_bto_virtual_composite',
	];

	const PRODUCT_SETTINGS_FIELD_IDS = [
		'_bto_shop_price_calc'           => '_bto_shop_price_calc',
		'_bto_add_to_cart_form_location' => '_bto_add_to_cart_form_location',
		'_bto_edit_in_cart'              => '_bto_edit_in_cart',
		'_bto_aggregate_weight'          => '_bto_aggregate_weight',
		'_bto_virtual_composite'         => '_virtual_composite',
	];

	const PRODUCT_SETTINGS_SELECTORS = [
		'_bto_sold_individually' => 'input[name="_bto_sold_individually"]',
	];

	private $sitepress;

	private $woocommerce_wpml;

	public function __construct( SitePress $sitepress, woocommerce_wpml $woocommerce_wpml ) {
		$this->sitepress        = $sitepress;
		$this->woocommerce_wpml = $woocommerce_wpml;
	}

	public function add_hooks(){

		add_filter( 'woocommerce_composite_component_default_option', [ $this, 'woocommerce_composite_component_default_option' ], 10, 3 );
		add_filter( 'wcml_cart_contents', [ $this, 'wpml_composites_compat' ], 11, 4 );
		add_action( 'woocommerce_check_cart_items', [ $this, 'convert_cart_before_composite_check' ], self::PRIORITY_BEFORE_COMPOSITE_CART_CHECK );
		add_filter( 'woocommerce_composite_component_options_query_args', [ $this, 'wpml_composites_transients_cache_per_language' ], 10, 3 );
		add_action( 'wcml_before_sync_product_data', [ $this, 'sync_composite_data_across_translations' ], 10, 2 );
		add_action( 'wpml_translation_job_saved',   [ $this, 'save_composite_data_translation' ], 10, 3 );
		add_filter( 'wpml_tm_translation_job_data', [ $this, 'append_composite_data_translation_package' ], 10, 2 );
		add_filter( 'wpml_config_array', [ $this, 'copy_product_settings_in_config' ] );

		if( is_admin() ){
			if ( ! WPML::useAte() ) {
				add_action( 'wcml_gui_additional_box_html', [ $this, 'custom_box_html' ], 10, 3 );
				add_filter( 'wcml_gui_additional_box_data', [ $this, 'custom_box_html_data' ], 10, 4 );
				add_action( 'wcml_update_extra_fields', [ $this, 'update_component_strings' ], 10, 4 );
			}

			add_filter( 'woocommerce_json_search_found_products', [ $this, 'woocommerce_json_search_found_products' ] );

			add_filter( 'wcml_js_lock_fields_input_names', [ $this, 'wcml_js_lock_fields_input_names' ] );
			add_filter( 'wcml_js_lock_fields_ids', [ $this, 'wcml_js_lock_fields_ids' ] );
			add_filter( 'wcml_js_lock_fields_selectors', [ $this, 'wcml_js_lock_fields_selectors' ] );
			add_filter( 'wcml_after_load_lock_fields_js', [ $this, 'localize_lock_fields_js' ] );
			add_action( 'init', [ $this, 'load_assets' ] );

			add_filter( 'wcml_do_not_display_custom_fields_for_product', [ $this, 'replace_tm_editor_custom_fields_with_own_sections' ] );
		}
	}

	public function woocommerce_composite_component_default_option($selected_value, $component_id, $object) {

		if( !empty( $selected_value ) )
			$selected_value = apply_filters( 'wpml_object_id', $selected_value, 'product', true );


		return $selected_value;
	}

	public function wpml_composites_compat( $new_cart_data, $cart_contents, $key, $new_key ) {

		if ( isset( $cart_contents[ $key ][ 'composite_children' ] ) || isset( $cart_contents[ $key ][ 'composite_parent' ] ) ) {

			$buff = $new_cart_data[ $new_key ];

			unset( $new_cart_data[ $new_key ] );

			$new_cart_data[ $key ] = $this->translate_cart_item_composite_data( $buff );

			if ( isset( $buff['composite_children'], $buff['data'] ) && $buff['data'] instanceof WC_Product_Composite ) {
				$this->load_translated_components( $buff['data'], (int) $buff['product_id'] );
			}
		}

		return $new_cart_data;
	}

	public function convert_cart_before_composite_check() {
		$cart      = function_exists( 'WC' ) ? WC()->cart : null;
		$wcml_cart = $this->woocommerce_wpml->cart;

		if (
			! $cart instanceof WC_Cart
			|| ! has_action( 'woocommerce_before_calculate_totals', [ $wcml_cart, 'woocommerce_calculate_totals' ] )
		) {
			return;
		}

		$language = $this->sitepress->get_current_language();

		foreach ( $cart->cart_contents as $cart_item ) {
			if ( ! isset( $cart_item['composite_children'], $cart_item['product_id'] ) ) {
				continue;
			}

			$tr_product_id = apply_filters( 'wpml_object_id', $cart_item['product_id'], 'product', false, $language );

			if ( $tr_product_id && (int) $tr_product_id !== (int) $cart_item['product_id'] ) {
				$wcml_cart->woocommerce_calculate_totals( $cart );

				return;
			}
		}
	}

	private function load_translated_components( $composite, $tr_product_id ) {
		$composite->set_composite_data( $this->get_composite_data( $tr_product_id ) );
		$composite->set_scenario_data( $this->get_composite_scenarios_meta( $tr_product_id ) );
	}

	private function translate_cart_item_composite_data( $cart_item ) {
		if ( ! isset( $cart_item['composite_data'] ) || ! is_array( $cart_item['composite_data'] ) ) {
			return $cart_item;
		}

		$language = $this->sitepress->get_current_language();

		$translate_id = function ( $id, $type ) use ( $language ) {
			$translated_id = apply_filters( 'wpml_object_id', $id, $type, false, $language );

			return $translated_id ? (int) $translated_id : $id;
		};

		foreach ( $cart_item['composite_data'] as $component_id => $component ) {
			if ( ! is_array( $component ) ) {
				continue;
			}

			$product_id    = $component['product_id'] ?? null;
			$tr_product_id = $product_id ? $translate_id( $product_id, 'product' ) : $product_id;

			if ( ! empty( $component['variation_id'] ) ) {
				$tr_variation_id = apply_filters( 'wpml_object_id', $component['variation_id'], 'product_variation', false, $language );

				if ( isset( $component['attributes'] ) && is_array( $component['attributes'] ) ) {
					foreach ( $component['attributes'] as $attr_key => $attribute ) {
						$component['attributes'][ $attr_key ] = $this->woocommerce_wpml->cart->get_cart_attribute_translation(
							$attr_key,
							$attribute,
							$tr_variation_id,
							$language,
							$product_id,
							$tr_product_id
						);
					}
				}

				$component['variation_id'] = $tr_variation_id ? (int) $tr_variation_id : $component['variation_id'];
			}

			if ( $product_id ) {
				$component['product_id'] = $tr_product_id;
			}

			if ( ! empty( $component['composite_id'] ) ) {
				$component['composite_id'] = $translate_id( $component['composite_id'], 'product' );
			}

			$cart_item['composite_data'][ $component_id ] = $component;
		}

		return $cart_item;
	}

	public function wpml_composites_transients_cache_per_language( $args, $query_args, $component_data ) {

		$args[ 'wpml_lang' ] = apply_filters( 'wpml_current_language', NULL );

		return $args;
	}

	public function sync_composite_data_across_translations( $original_product_id, $current_product_id ){

		if( $this->get_product_type( $original_product_id ) == 'composite' ){

			$composite_data = $this->get_composite_data( $original_product_id );
			$composite_scenarios_meta = $this->get_composite_scenarios_meta( $original_product_id );

			$product_trid = $this->sitepress->get_element_trid( $original_product_id, 'post_product' );
			$product_translations = $this->sitepress->get_element_translations( $product_trid, 'post_product' );

			foreach ( $product_translations as $product_translation ) {

				if ( empty($product_translation->original) ) {

					$translated_composite_data = $this->get_composite_data( $product_translation->element_id );

					foreach ( $composite_data as $component_id => $component ) {

						if( isset( $translated_composite_data[$component_id]['title'] ) ){
							$composite_data[$component_id]['title'] =  $translated_composite_data[$component_id]['title'];
						}

						if( isset( $translated_composite_data[$component_id]['description'] ) ){
							$composite_data[$component_id]['description'] =  $translated_composite_data[$component_id]['description'];
						}

						if ( $component['query_type'] == 'product_ids' ) {

							foreach ( $component['assigned_ids'] as $idx => $assigned_id ) {
								$composite_data[$component_id]['assigned_ids'][$idx] =
									apply_filters( 'wpml_object_id', $assigned_id, 'product', true, $product_translation->language_code );
							}

						} elseif( $component['query_type'] == 'category_ids' ){

							foreach ( $component['assigned_category_ids'] as $idx => $assigned_id ) {
								$composite_data[$component_id]['assigned_category_ids'][$idx] =
									apply_filters( 'wpml_object_id', $assigned_id, 'product_cat', true, $product_translation->language_code );

							}

						}

						if ( isset( $component['default_id'] ) && $component['default_id'] ) {
							$translated_default_id = apply_filters( 'wpml_object_id', $component['default_id'], get_post_type( $component['default_id'] ), false, $product_translation->language_code );
							if ( $translated_default_id ) {
								$composite_data[ $component_id ]['default_id'] = $translated_default_id;
							}
						}

					}

					update_post_meta( $product_translation->element_id, self::META_KEY_DATA, $composite_data );

					if ( $composite_scenarios_meta ) {
						$translate_product_ids = function ( $component_data ) use ( $product_translation ) {
							$translate_assigned_product_id = function( $assigned_product_id ) use ( $product_translation ) {
								return apply_filters( 'wpml_object_id', $assigned_product_id, get_post_type( $assigned_product_id ), false, $product_translation->language_code ) ?: $assigned_product_id;
							};

							return wpml_collect( (array) $component_data )
								->map( Fns::map( $translate_assigned_product_id ) )
								->toArray();
						};

						$composite_scenarios_meta = wpml_collect( $composite_scenarios_meta )
							->map( Obj::over( Obj::lensPath( [ 'component_data' ] ), $translate_product_ids ) )
							->map( Obj::over( Obj::lensPath( [ 'scenario_actions', 'conditional_options', 'component_data' ] ), $translate_product_ids ) )
							->toArray();

						update_post_meta( $product_translation->element_id, self::META_KEY_SCENARIO, $composite_scenarios_meta );
					}
				}
			}

		}
	}

	public function custom_box_html( $obj, $product_id, $data ){

		if( $this->get_product_type( $product_id ) == 'composite' ){

			$composite_data = $this->get_composite_data( $product_id );

			/* translators: Heading of the group of composite-product component fields in WPML's translation editor. "Composite Products" is the name of the WooCommerce extension. */
			$composite_section = new WPML_Editor_UI_Field_Section( __( 'Composite Products ( Components )', 'woocommerce-multilingual' ) );
			end( $composite_data );
			$last_key = key( $composite_data );
			$divider = true;
			foreach( $composite_data as $component_id => $component ) {
				if( $component_id ==  $last_key ){
					$divider = false;
				}
				$group = new WPML_Editor_UI_Field_Group( '', $divider );
				/* translators: Label of a name field in WPML's translation editor for a product. Noun. */
				$composite_field = new WPML_Editor_UI_Single_Line_Field( 'composite_'.$component_id.'_title', __( 'Name', 'woocommerce-multilingual' ), $data, false );
				$group->add_field( $composite_field );
				/* translators: Label of a description field in WPML's translation editor for a product. Noun. */
				$composite_field = new WPML_Editor_UI_Single_Line_Field( 'composite_'.$component_id.'_description' , __( 'Description', 'woocommerce-multilingual' ), $data, false );
				$group->add_field( $composite_field );
				$composite_section->add_field( $group );

			}

			if( $composite_data ){
				$obj->add_field( $composite_section );
			}

			$composite_scenarios_meta = $this->get_composite_scenarios_meta( $product_id );
			if( $composite_scenarios_meta ){

				/* translators: Heading of the group of composite-product scenario fields in WPML's translation editor. "Composite Products" is the name of the WooCommerce extension. */
				$composite_scenarios = new WPML_Editor_UI_Field_Section( __( 'Composite Products ( Scenarios )', 'woocommerce-multilingual' ) );
				end( $composite_scenarios_meta );
				$last_key = key( $composite_scenarios_meta );
				$divider = true;
				foreach( $composite_scenarios_meta as $scenario_key => $scenario_meta ) {
					if( $scenario_key ==  $last_key ){
						$divider = false;
					}
					$group = new WPML_Editor_UI_Field_Group( '', $divider );
					/* translators: Label of a name field in WPML's translation editor for a product. Noun. */
					$composite_scenario_field = new WPML_Editor_UI_Single_Line_Field( 'composite_scenario_'.$scenario_key.'_title', __( 'Name', 'woocommerce-multilingual' ), $data, false );
					$group->add_field( $composite_scenario_field );
					/* translators: Label of a description field in WPML's translation editor for a product. Noun. */
					$composite_scenario_field = new WPML_Editor_UI_Single_Line_Field( 'composite_scenario_'.$scenario_key.'_description' , __( 'Description', 'woocommerce-multilingual' ), $data, false );
					$group->add_field( $composite_scenario_field );
					$composite_scenarios->add_field( $group );

				}

				$obj->add_field( $composite_scenarios );

			}

		}

	}

	public function custom_box_html_data( $data, $product_id, $translation, $lang ){

		if( $this->get_product_type( $product_id ) == 'composite' ){

			$composite_data = $this->get_composite_data( $product_id );

			foreach( $composite_data as $component_id => $component ) {

				$data['composite_'.$component_id.'_title'] = [ 'original' =>
					isset( $composite_data[$component_id]['title'] ) ? $composite_data[$component_id]['title'] : '' ];

				$data['composite_'.$component_id.'_description'] = [ 'original' =>
					isset( $composite_data[$component_id]['description'] ) ? $composite_data[$component_id]['description'] : '' ];

			}

			$composite_scenarios_meta = $this->get_composite_scenarios_meta( $product_id );
			if( $composite_scenarios_meta ){
				foreach( $composite_scenarios_meta as $scenario_key => $scenario_meta ){
					$data[ 'composite_scenario_'.$scenario_key.'_title' ] = [
						'original' => isset( $scenario_meta['title'] ) ? $scenario_meta['title'] : '',
						'translation' => ''
					];

					$data[ 'composite_scenario_'.$scenario_key.'_description' ] = [
						'original' => isset( $scenario_meta['description'] ) ? $scenario_meta['description'] : '',
						'translation' => ''
					];
				}
			}

			if ( is_object( $translation ) ) {
				$translated_composite_data = $this->get_composite_data( $translation->ID );

				foreach( $composite_data as $component_id => $component ){

					$data['composite_'.$component_id.'_title'][ 'translation' ] =
						isset( $translated_composite_data[$component_id]['title'] ) ? $translated_composite_data[$component_id]['title'] : '';

					$data['composite_'.$component_id.'_description'][ 'translation' ] =
						isset( $translated_composite_data[$component_id]['description'] ) ? $translated_composite_data[$component_id]['description'] : '';

				}

				$translated_composite_scenarios_meta = $this->get_composite_scenarios_meta( $translation->ID );
				if( $translated_composite_scenarios_meta ){
					foreach( $translated_composite_scenarios_meta as $scenario_key => $translated_scenario_meta ){
						$data[ 'composite_scenario_'.$scenario_key.'_title' ][ 'translation' ] =
							isset( $translated_scenario_meta['title'] ) ? $translated_scenario_meta['title'] : '';

						$data[ 'composite_scenario_'.$scenario_key.'_description' ][ 'translation' ] =
							isset( $translated_scenario_meta['description'] ) ? $translated_scenario_meta['description'] : '';
					}
				}

			}

		}

		return $data;
	}

	public function update_component_strings( $original_product_id, $product_id, $data, $language ){

		$composite_data = $this->get_composite_data( $product_id );

		foreach( $composite_data as $component_id => $component ) {

			if(!empty($data[ md5( 'composite_'.$component_id.'_title' ) ] ) ){
				$composite_data[$component_id]['title'] = $data[ md5( 'composite_'.$component_id.'_title' ) ];
			}

			if(!empty($data[ md5( 'composite_'.$component_id.'_description' ) ])) {
				$composite_data[$component_id]['description'] = $data[ md5( 'composite_'.$component_id.'_description' ) ];
			}

		}

		update_post_meta( $product_id, self::META_KEY_DATA, $composite_data );

		$composite_scenarios_meta = $this->get_composite_scenarios_meta( $product_id );
		if( $composite_scenarios_meta ){
			foreach( $composite_scenarios_meta as $scenario_key => $scenario_meta ){
				if( !empty( $data[ md5( 'composite_scenario_'.$scenario_key.'_title' ) ] ) ){
					$composite_scenarios_meta[ $scenario_key ][ 'title' ] = $data[ md5( 'composite_scenario_'.$scenario_key.'_title' ) ];
				}

				if( !empty( $data[ md5( 'composite_scenario_'.$scenario_key.'_description' ) ])) {
					$composite_scenarios_meta[ $scenario_key ][ 'description' ] = $data[ md5( 'composite_scenario_'.$scenario_key.'_description' ) ];
				}
			}
		}

		update_post_meta( $product_id, self::META_KEY_SCENARIO, $composite_scenarios_meta );
	}

	public function append_composite_data_translation_package( $package, $post ){
		if( 'product' === $post->post_type ) {
			$add_fields_to_package = function( $data, $fields, $subtype ) use ( &$package ) {
				if ( $data ) {
					foreach( $data as $key => $meta ){
						foreach( $fields as $field ) {
							if ( ! empty( $meta[ $field ] ) ) {
								$package['contents'][ self::get_field_name( $key, $field, $subtype ) ] = [
									'translate' => 1,
									'data'      => base64_encode( $meta[ $field ] ),
									'format'    => 'base64',
								];
							}
						}
					}
				}
			};

			$add_fields_to_package( $this->get_composite_data( $post->ID ), [ 'title', 'description' ], '' );
			$add_fields_to_package( $this->get_composite_scenarios_meta( $post->ID ), [ 'title', 'description' ], 'scenario' );
		}

		return $package;
	}

	private static function get_field_name( $component_id, $field, $subtype ) {
		$subtype = $subtype ? $subtype . ':' : $subtype;
		return self::FIELD_TYPE_PREFIX . ':' . $subtype . $component_id . ':' . $field;
	}

	public function save_composite_data_translation( $post_id, $data, $job ){
		if (
			Str::startsWith( 'post_', $job->original_post_type )
			&& 'product' === get_post_type( $job->original_doc_id )
		) {
			$composite_data = $this->get_composite_data( $job->original_doc_id );

			if ( $composite_data ) {
				$get_translation = function ( $name ) use ( $data ) {
					return Obj::path( [ $name, 'data' ], $data );
				};

				$apply_translations = function ( $data, $fields, $subtype ) use ( $get_translation ) {
					foreach ( $data as $key => $meta ) {
						foreach ( $fields as $field ) {
							$translation = $get_translation( self::get_field_name( $key, $field, $subtype ) );

							if ( $translation ) {
								$data[ $key ][ $field ] = $translation;
							}
						}
					}

					return $data;
				};

				$adjust_ids = function ( $data, $lang ) {
					foreach ( $data as $key => $meta ) {
						$ids_key = $cpt = null;

						if ( 'product_ids' === $meta['query_type'] ) {
							$ids_key = 'assigned_ids';
							$cpt     = 'product';
						} elseif ( 'category_ids' === $meta['query_type'] ) {
							$ids_key = 'assigned_category_ids';
							$cpt     = 'product_cat';
						}

						if ( $ids_key && $cpt ) {
							foreach ( $meta[ $ids_key ] as $idx => $assigned_id ) {
								$data[ $key ][ $ids_key ][ $idx ] = apply_filters( 'wpml_object_id', $assigned_id, $cpt, true, $lang );
							}
						}
					}

					return $data;
				};

				update_post_meta(
					$post_id,
					self::META_KEY_DATA,
					$adjust_ids( $apply_translations( $composite_data, [ 'title', 'description' ], '' ), $job->language_code )
				);

				update_post_meta(
					$post_id,
					self::META_KEY_SCENARIO,
					$apply_translations( $this->get_composite_scenarios_meta( $job->original_doc_id ), [ 'title', 'description' ], 'scenario' )
				);
			}
		}
	}

	public function wcml_js_lock_fields_input_names( $names ){

		$names[] = 'bto_style';

		return $names;
	}

	public function wcml_js_lock_fields_ids( $ids ) {
		return array_merge( (array) $ids, $this->get_copied_product_settings( self::PRODUCT_SETTINGS_FIELD_IDS ) );
	}

	public function wcml_js_lock_fields_selectors( $selectors ) {
		return array_merge( (array) $selectors, $this->get_copied_product_settings( self::PRODUCT_SETTINGS_SELECTORS ) );
	}

	private function get_copied_product_settings( array $inputsByMetaKey ) {
		$settingsFactory = wpml_load_core_tm()->settings_factory();

		$isCopied = function ( $metaKey ) use ( $settingsFactory ) {
			return WPML_COPY_CUSTOM_FIELD === $settingsFactory->post_meta_setting( $metaKey )->status();
		};

		return array_values( array_filter( $inputsByMetaKey, $isCopied, ARRAY_FILTER_USE_KEY ) );
	}

	public function copy_product_settings_in_config( $config ) {
		if ( ! is_array( $config ) || ! isset( $config['wpml-config'] ) || ! is_array( $config['wpml-config'] ) ) {
			return $config;
		}

		$fields = $config['wpml-config']['custom-fields']['custom-field'] ?? [];
		if ( ! is_array( $fields ) ) {
			return $config;
		}

		$missing = array_flip( self::PRODUCT_SETTINGS_META );

		foreach ( $fields as $field ) {
			if ( is_array( $field ) && isset( $field['value'] ) && is_string( $field['value'] ) ) {
				unset( $missing[ $field['value'] ] );
			}
		}

		foreach ( array_keys( $missing ) as $metaKey ) {
			$fields[] = [
				'value' => $metaKey,
				'attr'  => [ 'action' => 'copy' ],
			];
		}

		$config['wpml-config']['custom-fields']['custom-field'] = $fields;

		return $config;
	}

	public function localize_lock_fields_js(){
		wp_localize_script( 'wcml-composite-js', 'lock_settings' , [ 'lock_fields' => 1 ] );
	}

	public function load_assets( ){
		global $pagenow;

		$is_composite_edit_page = false;

		if( $pagenow == 'post.php' && isset( $_GET[ 'post' ] ) ){
			$wc_product = wc_get_product( $_GET[ 'post' ] );
			if( $wc_product && $wc_product->get_type() === 'composite' ){
				$is_composite_edit_page = true;
			}
		}

		if( $is_composite_edit_page || $pagenow == 'post-new.php' ){
			wp_register_script( 'wcml-composite-js', WCML_PLUGIN_URL . '/compatibility/res/js/wcml-composite.js', [ 'jquery' ], Resources::getAssetVersion( '/compatibility/res/js/wcml-composite.js' ), true );
			wp_enqueue_script( 'wcml-composite-js' );

		}

	}

	public function woocommerce_json_search_found_products( $found_products ){
		global $wpml_post_translations;

		foreach( $found_products as $id => $product_name ){
			if( $wpml_post_translations->get_element_lang_code ( $id ) != $this->sitepress->get_current_language() ){
				unset( $found_products[ $id ] );
			}
		}

		return $found_products;
	}

	public function get_composite_scenarios_meta( $product_id ){
		return get_post_meta( $product_id, self::META_KEY_SCENARIO, true );
	}

	public function get_composite_data( $product_id ){
		return get_post_meta( $product_id, self::META_KEY_DATA, true ) ?: [];
	}

	public function replace_tm_editor_custom_fields_with_own_sections( $fields ){
		$fields[] = self::META_KEY_DATA;
		$fields[] = self::META_KEY_SCENARIO;

		return $fields;
	}
}
