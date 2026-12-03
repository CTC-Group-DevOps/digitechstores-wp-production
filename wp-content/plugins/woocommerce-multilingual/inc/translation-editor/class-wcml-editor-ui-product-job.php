<?php

use WCML\Utilities\CustomFieldPreferences;
use WCML\Utilities\SerializedMeta;
use WPML\FP\Fns;
use WPML\TM\API\Jobs;
use WPML\TM\ATE\Review\ReviewRulesFactory;
use WPML\TM\Jobs\FieldId;
use WPML\Translation\TranslationElements\FieldCompression;

class WCML_Editor_UI_Product_Job extends WPML_Editor_UI_Job {

	private $data = [];
	private $woocommerce_wpml;
	private $sitepress;
	private $tm_instance;
	private $wpdb;
	private $job_details;
	private $product;
	private $product_id;
	private $product_type;
	private $product_is_variable;
	private $product_downloadable_files;
	private $product_images_ids;
	private $product_fields;
	private $not_display_fields_for_variables_product;
	private $not_display_custom_fields_for_product;

	private $original_post;

	private $translation_job_id = 0;

	private $authorized_job_data;

	private $refused_term_messages = [];

	private $term_fields_in_job = [];

	private $job_id_to_read;

	public function __construct( $job_details, $woocommerce_wpml, $sitepress, $wpdb ) {
		global $iclTranslationManagement;

		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->sitepress        = $sitepress;
		$this->tm_instance      = $iclTranslationManagement;
		$this->wpdb             = $wpdb;

		$this->not_display_fields_for_variables_product = [
			'_purchase_note',
			'_regular_price',
			'_sale_price',
			'_price',
			'_min_variation_price',
			'_max_variation_price',
			'_min_variation_regular_price',
			'_max_variation_regular_price',
			'_min_variation_sale_price',
			'_max_variation_sale_price',
			'_downloadable_files',
		];

		$this->not_display_custom_fields_for_product = [
			'_upsell_ids',
			'_crosssell_ids',
			'_children',
			'_downloadable_files',
		];

		$this->job_details         = $job_details;
		$this->translation_job_id  = isset( $job_details['translation_job_id'] ) ? (int) $job_details['translation_job_id'] : 0;
		$this->product             = wc_get_product( $job_details['job_id'] );
		$this->original_post       = get_post( $job_details['job_id'] );
		$this->product_id          = $this->product->get_id();
		$this->product_is_variable = $this->woocommerce_wpml->products->isVariableProductObject( $this->product );
		$this->product_type        = $this->product->get_type();

		$source_lang          = $this->sitepress->get_language_for_element( $job_details['job_id'], 'post_product' );
		$target_lang          = $job_details['target'];
		$translation_complete = $this->is_translation_complete();
		$duplicate            = $this->is_duplicate();

		parent::__construct(
			$job_details['job_id'],
			'wc_product',
			/* translators: Name of the kind of content being translated, shown at the top of WPML's translation editor. Noun, singular. */
			__( 'Product', 'woocommerce-multilingual' ),
			$this->original_post->post_title,
			get_post_permalink( $this->product->get_id() ),
			$source_lang,
			$target_lang,
			$translation_complete,
			$duplicate
		);

		$this->product_downloadable_files = [];
		if ( $this->woocommerce_wpml->downloadable->isDownloadableProduct( $this->product ) ) {
			$this->product_downloadable_files = $this->woocommerce_wpml->downloadable->getDownloadableFiles( $this->product );
		}

		$this->product_images_ids = $this->woocommerce_wpml->media->product_images_ids( $this->product_id );

		$this->product_fields = [];

		$this->data = $this->get_data();

		$this->add_elements();
	}

	public function is_translation_complete() {

		$translation_complete = false;

		$targetLanguage       = $this->job_details['target'];
		$product_trid         = $this->sitepress->get_element_trid( $this->product_id, 'post_product' );
		$product_translations = $this->sitepress->get_element_translations( $product_trid, 'post_product', false, false, true );
		if ( isset( $this->job_details['translation_complete'] ) ) {
			$translation_complete = $this->job_details['translation_complete'];
		} elseif ( isset( $product_translations[ $targetLanguage ] ) ) {
			$tr_status = $this->wpdb->get_var(
				$this->wpdb->prepare(
					"
                                SELECT status FROM {$this->wpdb->prefix}icl_translation_status
                                WHERE translation_id = %d",
					$product_translations[ $targetLanguage ]->translation_id
				)
			);
			$translation_complete = $tr_status === ICL_TM_COMPLETE;
		}

		return $translation_complete;
	}

	public function is_duplicate() {

		$is_duplicate_product = false;

		$targetLanguage       = $this->job_details['target'];
		$product_trid         = $this->sitepress->get_element_trid( $this->product_id, 'post_product' );
		$product_translations = $this->sitepress->get_element_translations( $product_trid, 'post_product', false, false, true );
		if (
			! \WCML\TranslationPolicy\Loader::isCutOver()
			&& isset( $product_translations[ $targetLanguage ] )
			&& get_post_meta( $product_translations[ $targetLanguage ]->element_id, '_icl_lang_duplicate_of', true ) === $this->product_id
		) {
			$is_duplicate_product = true;
		}

		return $is_duplicate_product;
	}

	public function add_elements() {
		/* translators: Label of the title field of an item in WPML's translation editor for a product. Noun. */
		$this->add_field( new WPML_Editor_UI_Single_Line_Field( 'title', __( 'Title', 'woocommerce-multilingual' ), $this->data, true ) );
		if ( 'translate' === apply_filters( 'wpml_setting', '', 'translated_document_page_url' ) ) {
			/* translators: Label of the field holding the readable part of a product's web address, in WPML's translation editor. */
			$this->add_field( new WPML_Editor_UI_Single_Line_Field( 'slug', __( 'Slug', 'woocommerce-multilingual' ), $this->data, true ) );
		}

		if ( $this->woocommerce_wpml->page_builders->has_page_builders_strings( $this->product_id ) ) {
			$page_builders_strings_sections = $this->woocommerce_wpml->page_builders->get_page_builders_strings_section( $this->data, $this->product_id, $this->get_target_language() );

			foreach ( $page_builders_strings_sections as $page_builders_strings_section ) {
				$this->add_field( $page_builders_strings_section );
			}
		} else {
			/* translators: Label of the main body-text field of a product in WPML's translation editor; the two words are the names WooCommerce and WordPress each give the same field. */
			$this->add_field( new WCML_Editor_UI_WYSIWYG_Field( 'product_content', __( 'Content / Description', 'woocommerce-multilingual' ), $this->data, true ) );
		}

		/* translators: Heading of the short-description field of a product in WPML's translation editor. It is the WordPress field name. */
		$excerpt_section = new WPML_Editor_UI_Field_Section( __( 'Excerpt', 'woocommerce-multilingual' ) );
		$excerpt_section->add_field( new WCML_Editor_UI_WYSIWYG_Field( 'product_excerpt', null, $this->data, true ) );
		$this->add_field( $excerpt_section );

		/* translators: Heading of the field holding the message a shopper gets after buying the product, in WPML's translation editor. */
		$purchase_note_section = new WPML_Editor_UI_Field_Section( __( 'Purchase note', 'woocommerce-multilingual' ) );
		$purchase_note_section->add_field( new WPML_Editor_UI_TextArea_Field( '_purchase_note', null, $this->data, true ) );
		$this->add_field( $purchase_note_section );

		if ( count( $this->product_images_ids ) ) {
			/* translators: Heading of the group of product image fields in WPML's translation editor. Noun, plural. */
			$images_section = new WPML_Editor_UI_Field_Section( __( 'Images', 'woocommerce-multilingual' ) );
			foreach ( $this->product_images_ids as $image_id ) {
				$image = new WPML_Editor_UI_Field_Image( \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id, $image_id, $this->data, true );
				$images_section->add_field( $image );
			}
			$this->add_field( $images_section );
		}

		$attributes = $this->get_custom_product_atributes();
		if ( $attributes ) {
			/* translators: Heading of the group of attributes defined on this product alone, in WPML's translation editor. */
			$attributes_section = new WPML_Editor_UI_Field_Section( __( 'Custom Product attributes', 'woocommerce-multilingual' ) );
			foreach ( $attributes as $attr_key => $attribute ) {
				$group           = new WPML_Editor_UI_Field_Group( '', true );
				/* translators: Label of a name field in WPML's translation editor for a product. Noun. */
				$attribute_field = new WPML_Editor_UI_Single_Line_Field( $attr_key . '_name', __( 'Name', 'woocommerce-multilingual' ), $this->data, false );
				$group->add_field( $attribute_field );
				/* translators: Label of the field holding a custom attribute's values in WPML's translation editor; the brackets say there may be one or several. */
				$attribute_field = new WPML_Editor_UI_TextArea_Field( (string) $attr_key, __( 'Value(s)', 'woocommerce-multilingual' ), $this->data, false );
				$group->add_field( $attribute_field );
				$attributes_section->add_field( $group );
			}
			$this->add_field( $attributes_section );
		}

		$custom_fields = $this->get_product_custom_fields_to_translate( $this->product_id );

		if ( $this->product_type === 'external' ) {
			$custom_fields = array_diff( $custom_fields, [ '_product_url', '_button_text' ] );
		}

		if ( $custom_fields ) {

			/* translators: Heading of the group of extra product fields in WPML's translation editor. It is the WordPress term for them. */
			$custom_fields_section = new WPML_Editor_UI_Field_Section( __( 'Custom Fields', 'woocommerce-multilingual' ) );

			foreach ( $custom_fields as $custom_field ) {

				if ( $this->check_custom_field_is_single_value( $this->product_id, $custom_field ) ) {

					$cf_settings = new WPML_Post_Custom_Field_Setting( $this->tm_instance, $custom_field );

					$field_style = apply_filters( 'wpml_editor_custom_field_style', $cf_settings->get_editor_style(), 'field-' . $custom_field );
					$field_style = (string) apply_filters( 'wpml_tm_editor_string_style', $field_style, 'field-' . $custom_field . '-0', get_post( $this->product_id ) );

					switch ( $field_style ) {
						case 'visual':
						case '2':
							$cf_field = new WPML_Editor_UI_WYSIWYG_Field( $custom_field, $this->get_product_custom_field_label( $custom_field ), $this->data, true );
							break;
						case 'textarea':
						case '1':
							$cf_field = new WPML_Editor_UI_TextArea_Field( $custom_field, $this->get_product_custom_field_label( $custom_field ), $this->data, true );
							break;
						default:
							$cf_field = new WPML_Editor_UI_Single_Line_Field( $custom_field, $this->get_product_custom_field_label( $custom_field ), $this->data, true );
					}

					$custom_fields_section->add_field( $cf_field );

				} else {

					$custom_fields_values = (array) $this->get_custom_field_values( $this->product_id, $custom_field );

					if ( $custom_fields_values ) {
						$custom_fields_section->add_field( $this->add_custom_field_members( new WPML_Editor_UI_Field_Group(), $custom_field, $custom_fields_values ) );
					}
				}
			}

			$this->add_field( $custom_fields_section );
		}

		if ( $this->product_is_variable ) {
			$variationIds = $this->product->get_children();

			if ( ! empty( $variationIds ) ) {
				/* translators: Heading of the group of a product's variation fields in WPML's translation editor. */
				$variations_data_section = new WPML_Editor_UI_Field_Section( __( 'Variations data', 'woocommerce-multilingual' ) );
				foreach ( $variationIds as $variationId ) {
					$var_custom_fields = $this->get_product_custom_fields_to_translate( $variationId );
					if ( $var_custom_fields ) {
						$this->add_custom_fields_ui_section( $variations_data_section, $var_custom_fields, $variationId );
					}
				}
				$this->add_field( $variations_data_section );
			}
		}

		foreach ( $this->product_downloadable_files as $post_id => $file_data ) {
			if ( $this->product_is_variable ) {
				/* translators: %s is a product ID */
				$files_section = new WPML_Editor_UI_Field_Section( sprintf( __( 'Download Files for Variation #%s', 'woocommerce-multilingual' ), $post_id ) );
			} else {
				/* translators: Heading of the group of downloadable-file fields of a product in WPML's translation editor. */
				$files_section = new WPML_Editor_UI_Field_Section( __( 'Download Files', 'woocommerce-multilingual' ) );
			}

			foreach ( $file_data as $key => $file ) {
				$sub_group   = new WPML_Editor_UI_Field_Group();

				/* translators: Label of a name field in WPML's translation editor for a product. Noun. */
				$field_input = new WPML_Editor_UI_Single_Line_Field( 'file-name' . $key . $post_id, __( 'Name', 'woocommerce-multilingual' ), $this->data, false );
				$sub_group->add_field( $field_input );

				/* translators: Label of the field holding the web address of a downloadable file, in WPML's translation editor. */
				$field_input = new WPML_Editor_UI_Single_Line_Field( 'file-url' . $key . $post_id, __( 'File URL', 'woocommerce-multilingual' ), $this->data, false );
				$sub_group->add_field( $field_input );

				$files_section->add_field( $sub_group );
			}

			$this->add_field( $files_section );
		}

		$this->add_taxonomies_ui_section();

		if ( $this->product_type === 'external' ) {
			/* translators: Heading of the group of fields of a product sold on another site, in WPML's translation editor. It is the WooCommerce product type. */
			$external_product_section = new WPML_Editor_UI_Field_Section( __( 'External Product', 'woocommerce-multilingual' ) );
			/* translators: Label of the field holding the address of the other site where an external product is sold. */
			$external_product_section->add_field( new WPML_Editor_UI_Single_Line_Field( '_product_url', __( 'Product url', 'woocommerce-multilingual' ), $this->data, true ) );
			/* translators: Label of the field holding what the buy button of an external product says. */
			$external_product_section->add_field( new WPML_Editor_UI_Single_Line_Field( '_button_text', __( 'Button text', 'woocommerce-multilingual' ), $this->data, true ) );
			$this->add_field( $external_product_section );
		}

		do_action( 'wcml_gui_additional_box_html', $this, $this->product_id, $this->data );

	}

	public function add_taxonomies_ui_section() {

		$taxonomies = get_object_taxonomies( 'product', 'objects' );
		foreach ( $taxonomies as $taxonomy => $taxonomy_obj ) {
			if ( $this->woocommerce_wpml->terms->is_translatable_wc_taxonomy( $taxonomy ) && is_taxonomy_translated( $taxonomy ) ) {
				$product_terms = wp_get_post_terms( $this->product_id, $taxonomy );
				if ( $product_terms ) {
					/* translators: Warning above the product-category and tag fields in WPML's translation editor: the translation is shared by every product using that term. */
					$tax_section = new WPML_Editor_UI_Field_Section( $taxonomy_obj->label, __( 'Changes in these translations will affect terms in general! ( Not only for this product )', 'woocommerce-multilingual' ) );
					foreach ( $product_terms as $term ) {
						if ( $this->is_term_left_out_of_job( $term ) ) {
							continue;
						}
						if (
							$this->sitepress->get_setting( 'tm_block_retranslating_terms' ) &&
							! is_null( apply_filters( 'wpml_object_id', $term->term_id, $taxonomy, false, $this->get_target_language() ) )
						) {
							continue;
						}
						$term_field = new WPML_Editor_UI_Single_Line_Field( 't_' . $term->term_taxonomy_id, '', $this->data, false );
						$tax_section->add_field( $term_field );
						foreach ( array_keys( $this->get_term_fields_in_job( (int) $term->term_taxonomy_id ) ) as $field_type ) {
							if ( isset( $this->data[ $field_type ] ) ) {
								$tax_section->add_field( $this->get_term_field_input( $field_type, (int) $term->term_taxonomy_id ) );
							}
						}
					}
					if ( isset( $term_field ) ) {
						$this->add_field( $tax_section );
					}
				}
			}
		}

	}

	public function add_single_custom_field_content( $cf_fields_group, $custom_field, $custom_field_index, $custom_field_val ) {

		if ( is_scalar( $custom_field_val ) ) {
			$key_index = $custom_field . '-' . $custom_field_index;
			$cf        = 'field-' . $key_index;

			$cf_field = new WPML_Editor_UI_Single_Line_Field( $cf, $cf, $this->data, false );
			$cf_fields_group->add_field( $cf_field );

		} else {
			foreach ( $custom_field_val as $ind => $value ) {
				$cf_fields_group = $this->add_single_custom_field_content( $cf_fields_group, $custom_field, $custom_field_index . '-' . str_replace( '-', ':::', $ind ), $value );
			}
		}

		return $cf_fields_group;

	}

	private function add_custom_field_members( WPML_Editor_UI_Field_Group $group, string $field_key, array $values ): WPML_Editor_UI_Field_Group {
		foreach ( array_values( array_filter( $values ) ) as $index => $value ) {
			$group = $this->add_single_custom_field_content( $group, $field_key, $index, $value );
		}

		return $group;
	}

	public function add_single_custom_field_content_value( $element_data, $custom_field, $custom_field_index, $custom_field_val, $trnsl_custom_field_value ) {

		if ( is_scalar( $custom_field_val ) ) {
			$key_index                          = $custom_field . '-' . $custom_field_index;
			$cf                                 = 'field-' . $key_index;
			$element_data[ $cf ]                = [ 'original' => $custom_field_val ];
			$element_data[ $cf ]['translation'] = ( $trnsl_custom_field_value ) ?: '';

		} else {
			foreach ( $custom_field_val as $ind => $value ) {
				$translated_value = $trnsl_custom_field_value[ $ind ] ?? '';
				$element_data     = $this->add_single_custom_field_content_value( $element_data, $custom_field, $custom_field_index . '-' . str_replace( '-', ':::', $ind ), $value, $translated_value );
			}
		}

		return $element_data;

	}

	public function add_custom_fields_ui_section( $custom_fields_section, $custom_fields, $variation_id ) {

		foreach ( $custom_fields as $custom_field ) {

			$custom_field_values = $this->get_custom_field_values( $variation_id, $custom_field );

			if ( $custom_field_values ) {

				$custom_field_id = $custom_field . $variation_id;

				if ( ! $this->is_single_value( $custom_field_values, $variation_id, $custom_field ) ) {
					$group = new WPML_Editor_UI_Field_Group( $this->get_product_custom_field_label( $custom_field, $variation_id ), true );
					$custom_fields_section->add_field( $this->add_custom_field_members( $group, $custom_field_id, (array) $custom_field_values ) );
				} elseif ( key( $this->data[ $custom_field_id ] ) !== 'original' ) {
					$group = new WPML_Editor_UI_Field_Group( $this->get_product_custom_field_label( $custom_field, $variation_id ), true );
					foreach ( $this->data[ $custom_field_id ] as $custom_field_key => $custom_field_array ) {
						if ( '_variation_description' === $custom_field ) {
							$custom_field_input = new WPML_Editor_UI_TextArea_Field( $custom_field_key, '', $this->data[ $custom_field_id ], false );
						} else {
							$custom_field_input = new WPML_Editor_UI_Single_Line_Field( $custom_field_key, '', $this->data[ $custom_field_id ], false );
						}

						$group->add_field( $custom_field_input );
					}
					$custom_fields_section->add_field( $group );
				} else {
					if ( '_variation_description' === $custom_field ) {
						$custom_field_input = new WPML_Editor_UI_TextArea_Field( $custom_field_id, $this->get_product_custom_field_label( $custom_field, $variation_id ), $this->data, true );
					} else {
						$custom_field_input = new WPML_Editor_UI_Single_Line_Field( $custom_field_id, $this->get_product_custom_field_label( $custom_field, $variation_id ), $this->data, true );
					}
					$custom_fields_section->add_field( $custom_field_input );
				}
			}
		}

	}

	private function get_original_slug() {
		return $this->original_post->post_name ?: sanitize_title( $this->original_post->post_title );
	}

	public function get_data() {
		$trn_product_id = apply_filters( 'wpml_object_id', $this->product_id, 'product', false, $this->get_target_language() );
		$translation    = false;
		if ( null !== $trn_product_id ) {
			$translation = get_post( $trn_product_id );
		}

		$element_data = [
			'title'           => [ 'original' => $this->original_post->post_title ],
			'slug'            => [ 'original' => urldecode( $this->get_original_slug() ) ],
			'product_excerpt' => [ 'original' => $this->original_post->post_excerpt ],
			'_purchase_note'  => [ 'original' => get_post_meta( $this->product_id, '_purchase_note', true ) ],
		];

		if ( $translation ) {
			$element_data['title']['translation']           = $translation->post_title;
			$element_data['slug']['translation']            = urldecode( $translation->post_name );
			$element_data['product_excerpt']['translation'] = $translation->post_excerpt;
			$element_data['_purchase_note']['translation']  = get_post_meta( $translation->ID, '_purchase_note', true );
		}

		if ( $this->woocommerce_wpml->page_builders->has_page_builders_strings( $this->product_id ) ) {
			$element_data = $this->woocommerce_wpml->page_builders->page_builders_data( $element_data, $this->product_id, $this->get_target_language() );
		} else {
			$element_data['product_content'] = [
				'original' => $this->original_post->post_content,
			];
			if ( $translation ) {
				$element_data['product_content']['translation'] = $translation->post_content;
			}
		}

		foreach ( $this->product_images_ids as $image_id ) {
			$attachment_data = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT post_title, post_excerpt, post_content FROM {$this->wpdb->posts} WHERE ID = %d", $image_id ) );
			if ( ! is_object( $attachment_data ) ) {
				continue;
			}
			$alt_text = get_post_meta( $image_id, '_wp_attachment_image_alt', true );
			$alt_text = $alt_text ?: '';
			$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-title' ]       = [ 'original' => $attachment_data->post_title ];
			$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-caption' ]     = [ 'original' => $attachment_data->post_excerpt ];
			$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-description' ] = [ 'original' => $attachment_data->post_content ];
			$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-alt-text' ]    = [ 'original' => $alt_text ];

			$trnsl_prod_image = apply_filters( 'wpml_object_id', $image_id, 'attachment', false, $this->get_target_language() );
			if ( null !== $trnsl_prod_image ) {
				$trnsl_attachment_data = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT post_title,post_excerpt,post_content FROM {$this->wpdb->posts} WHERE ID = %d", $trnsl_prod_image ) );
				$alt_text              = get_post_meta( $trnsl_prod_image, '_wp_attachment_image_alt', true );
				$alt_text              = $alt_text ?: '';
				$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-title' ]['translation']       = $trnsl_attachment_data->post_title;
				$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-caption' ]['translation']     = $trnsl_attachment_data->post_excerpt;
				$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-description' ]['translation'] = $trnsl_attachment_data->post_content;
				$element_data[ \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-alt-text' ]['translation']    = $alt_text;
			}
		}

		$attributes = $this->get_custom_product_atributes();
		if ( $attributes ) {
			foreach ( $attributes as $attr_key => $attribute ) {
				$element_data[ $attr_key . '_name' ] = [ 'original' => $attribute['name'] ];
				$element_data[ $attr_key ]           = [ 'original' => $attribute['value'] ];

				$trn_attribute = $this->woocommerce_wpml->attributes->get_custom_attribute_translation( $this->product_id, $attr_key, $attribute, $this->get_target_language() );

				$element_data[ $attr_key . '_name' ]['translation'] = $this->get_array_item( $trn_attribute, 'name' );
				$element_data[ $attr_key ]['translation']           = $this->get_array_item( $trn_attribute, 'value' );
			}
		}

		$element_data = $this->add_taxonomies_to_element_data( $element_data );

		$element_data = $this->add_custom_field_to_element_data( $element_data, $this->product_id, $translation->ID ?? false, false );

		if ( $this->product_is_variable ) {
			$variations = $this->woocommerce_wpml->sync_variations_data->get_product_variations( $this->product_id );

			if ( ! empty( $variations ) ) {
				foreach ( $variations as $variation ) {
					$element_data[ '_variation_description' . $variation->ID ] = [ 'original' => strip_tags( get_post_meta( $variation->ID, '_variation_description', true ) ) ];
					$translated_variation_id                                   = apply_filters( 'wpml_object_id', $variation->ID, 'product_variation', false, $this->get_target_language() );
					$element_data[ '_variation_description' . $variation->ID ]['translation'] = $translated_variation_id ? get_post_meta( $translated_variation_id, '_variation_description', true ) : '';

					$element_data = $this->add_custom_field_to_element_data( $element_data, $variation->ID, $translated_variation_id, true );
				}
			}
		}

		foreach ( $this->product_downloadable_files as $post_id => $file_data ) {
			$orig_product_files  = $file_data;
			$trnsl_product_files = [];
			if ( $this->product_is_variable ) {
				$trnsl_variation_id = apply_filters( 'wpml_object_id', $post_id, 'product_variation', false, $this->get_target_language() );
				if ( $trnsl_variation_id ) {
					$trnsl_product_files = $this->woocommerce_wpml->downloadable->get_files_data( $trnsl_variation_id );
				}
			} elseif ( isset( $translation->ID ) && $translation->ID ) {
				$trnsl_product_files = $this->woocommerce_wpml->downloadable->get_files_data( $translation->ID );
			}

			foreach ( $orig_product_files as $key => $product_file ) {
				$element_data[ 'file-name' . $key . $post_id ] = [ 'original' => $product_file['label'] ];
				$element_data[ 'file-url' . $key . $post_id ]  = [ 'original' => $product_file['value'] ];

				$element_data[ 'file-name' . $key . $post_id ]['translation'] = isset( $trnsl_product_files[ $key ] ) ? $trnsl_product_files[ $key ]['label'] : '';
				$element_data[ 'file-url' . $key . $post_id ]['translation']  = isset( $trnsl_product_files[ $key ] ) ? $trnsl_product_files[ $key ]['value'] : '';
			}
		}

		$element_data = apply_filters( 'wcml_gui_additional_box_data', $element_data, $this->product_id, $translation, $this->get_target_language() );

		return $element_data;
	}

	private function get_array_item( $array, $key ) {
		return isset( $array[ $key ] ) && $array[ $key ] ? $array[ $key ] : '';
	}

	private function is_term_left_out_of_job( $term ) {
		if ( ! method_exists( 'WPML_Element_Translation_Package', 'isTermCoveredInLanguage' ) ) {
			return false;
		}

		return \WPML_Element_Translation_Package::isTermCoveredInLanguage( (int) $term->term_taxonomy_id, (string) $this->get_target_language() );
	}

	public function add_taxonomies_to_element_data( $element_data ) {

		$taxonomies = get_object_taxonomies( 'product', 'objects' );

		foreach ( $taxonomies as $taxonomy => $taxonomy_obj ) {
			if ( $this->woocommerce_wpml->terms->is_translatable_wc_taxonomy( $taxonomy ) && is_taxonomy_translated( $taxonomy ) ) {
				$product_terms = wp_get_post_terms( $this->product_id, $taxonomy );
				if ( ! is_wp_error( $product_terms ) ) {
					foreach ( $product_terms as $term ) {
						if ( $this->is_term_left_out_of_job( $term ) ) {
							continue;
						}
						$translated_term = $this->woocommerce_wpml->terms->wcml_get_translated_term( $term->term_id, $taxonomy, $this->get_target_language() );
						$is_translated   = (int) $translated_term->term_taxonomy_id !== (int) $term->term_taxonomy_id;
						if ( $this->sitepress->get_setting( 'tm_block_retranslating_terms' ) && $is_translated ) {
							continue;
						}

						$element_data[ 't_' . $term->term_taxonomy_id ]                = [ 'original' => htmlspecialchars_decode( $term->name ) ];
						$element_data[ 't_' . $term->term_taxonomy_id ]['translation'] = $is_translated ? $translated_term->name : '';

						$element_data = $this->add_term_fields_to_element_data( $element_data, (int) $term->term_taxonomy_id, $is_translated ? $translated_term : null );
					}
				}
			}
		}

		return $element_data;
	}

	private function get_term_fields_in_job( int $term_taxonomy_id ): array {
		$job_id = $this->get_job_id_to_read();
		if ( ! $job_id ) {
			return [];
		}

		if ( ! isset( $this->term_fields_in_job[ $term_taxonomy_id ] ) ) {
			$wpdb              = $this->wpdb;
			$meta_field_prefix = $wpdb->esc_like( FieldId::TERM_META_FIELD_PREFIX ) . '%-' . $term_taxonomy_id;

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT field_type, field_data, field_data_translated FROM {$wpdb->prefix}icl_translate
					WHERE job_id = %d AND ( field_type = %s OR field_type LIKE %s OR field_type LIKE %s )
					ORDER BY tid",
					$job_id,
					FieldId::TERM_DESCRIPTION_PREFIX . $term_taxonomy_id,
					$meta_field_prefix,
					$meta_field_prefix . $wpdb->esc_like( '_' ) . '%'
				)
			);

			$fields = [];
			foreach ( (array) $rows as $row ) {
				$original = $this->decode_job_field( $row->field_data );
				if ( '' !== $original ) {
					$fields[ $row->field_type ] = [
						'original'    => $original,
						'translation' => $this->decode_job_field( $row->field_data_translated ),
					];
				}
			}

			$this->term_fields_in_job[ $term_taxonomy_id ] = $fields;
		}

		return $this->term_fields_in_job[ $term_taxonomy_id ];
	}

	private function get_job_id_to_read(): int {
		if ( $this->translation_job_id ) {
			return $this->translation_job_id;
		}

		if ( null === $this->job_id_to_read ) {
			$trid = $this->sitepress->get_element_trid( $this->product_id, 'post_product' );

			$this->job_id_to_read = $trid ? (int) apply_filters( 'wpml_translation_job_id', 0, [ 'trid' => $trid, 'language_code' => $this->get_target_language() ] ) : 0;
		}

		return $this->job_id_to_read;
	}

	private function add_term_fields_to_element_data( array $element_data, int $term_taxonomy_id, ?\stdClass $translated_term ): array {
		foreach ( $this->get_term_fields_in_job( $term_taxonomy_id ) as $field_type => $field ) {
			if ( '' === $field['translation'] && $translated_term ) {
				$field['translation'] = $this->get_translated_term_field_value( $field_type, $term_taxonomy_id, $translated_term );
			}
			$element_data[ $field_type ] = $field;
		}

		return $element_data;
	}

	private function decode_job_field( ?string $value ): string {
		if ( ! $value ) {
			return '';
		}

		return (string) ( class_exists( FieldCompression::class ) ? FieldCompression::decompress( $value ) : base64_decode( $value ) );
	}

	private function get_translated_term_field_value( string $field_type, int $term_taxonomy_id, \stdClass $translated_term ): string {
		if ( FieldId::is_a_term_description( $field_type ) ) {
			return (string) $translated_term->description;
		}

		if ( FieldId::forTermMeta( $term_taxonomy_id, $this->get_term_meta_key( $field_type, $term_taxonomy_id ) ) !== $field_type ) {
			return '';
		}

		$value = get_term_meta( $translated_term->term_id, $this->get_term_meta_key( $field_type, $term_taxonomy_id ), true );

		return is_scalar( $value ) ? (string) $value : '';
	}

	private function get_term_meta_key( string $field_type, int $term_taxonomy_id ): string {
		$key    = substr( $field_type, strlen( FieldId::TERM_META_FIELD_PREFIX ) );
		$suffix = '-' . $term_taxonomy_id;

		if ( substr( $key, -strlen( $suffix ) ) === $suffix ) {
			return substr( $key, 0, -strlen( $suffix ) );
		}

		$end = strpos( $key, $suffix . '_' );

		return false === $end ? $key : substr( $key, 0, $end );
	}

	private function get_term_field_input( string $field_type, int $term_taxonomy_id ): WPML_Editor_UI_Field {
		if ( FieldId::is_a_term_description( $field_type ) ) {
			/* translators: Label of a description field in WPML's translation editor for a product. Noun. */
			return new WPML_Editor_UI_TextArea_Field( $field_type, __( 'Description', 'woocommerce-multilingual' ), $this->data, false );
		}

		return new WPML_Editor_UI_Single_Line_Field( $field_type, $this->get_term_meta_key( $field_type, $term_taxonomy_id ), $this->data, false );
	}

	public function add_custom_field_to_element_data( $element_data, $element_id, $translation_id, $is_variation = false ) {
		$custom_fields = $this->get_product_custom_fields_to_translate( $element_id );
		if ( $custom_fields ) {
			foreach ( $custom_fields as $custom_field ) {
				$orig_custom_field_values      = get_post_meta( $element_id, $custom_field );
				$translated_custom_field_value = [];
				$trnsl_mid_ids                 = [];

				if ( $translation_id ) {
					$translated_custom_field_value = get_post_meta( $translation_id, $custom_field );
					$trnsl_mid_ids                 = $this->woocommerce_wpml->products->get_mid_ids_by_key( $translation_id, $custom_field );
				}

				$data_custom_field_key = $custom_field;
				if ( $is_variation ) {
					$data_custom_field_key .= $element_id;
				}

				foreach ( $orig_custom_field_values as $val_key => $orig_custom_field_value ) {

					if ( $this->check_custom_field_is_single_value( $element_id, $custom_field ) ) {

						if ( count( $orig_custom_field_values ) == 1 ) {
							$element_data[ $data_custom_field_key ]                = [ 'original' => $orig_custom_field_value ];
							$element_data[ $data_custom_field_key ]['translation'] = ( $translation_id && isset( $translated_custom_field_value[ $val_key ] ) ) ? $translated_custom_field_value[ $val_key ] : '';
						} else {

							$custom_field_key = $data_custom_field_key . ':' . ( $trnsl_mid_ids[ $val_key ] ?? 'new_' . $val_key );

							$element_data[ $data_custom_field_key ][ $custom_field_key ]                = [ 'original' => $orig_custom_field_value ];
							$element_data[ $data_custom_field_key ][ $custom_field_key ]['translation'] = ( $translation_id && isset( $translated_custom_field_value[ $val_key ] ) ) ? $translated_custom_field_value[ $val_key ] : '';
						}
					} else {

						$custom_fields            = (array) $this->get_custom_field_values( $element_id, $custom_field );
						$translated_custom_fields = [];

						if ( $custom_fields ) {

							if ( $translation_id ) {
								$translated_custom_fields = (array) $this->get_custom_field_values( $translation_id, $custom_field );
							}

							$i = 0;
							foreach ( array_filter( $custom_fields ) as $key => $field_value ) {
								$translated_custom_field_value = $translated_custom_fields[ $key ] ?? '';
								$element_data                  = $this->add_single_custom_field_content_value( $element_data, $data_custom_field_key, $i, $field_value, $translated_custom_field_value );
								$i ++;
							}
						}
					}
				}
			}
		}

		return $element_data;
	}

	public function save( $data ) {
		$this->authorized_job_data = is_array( $data ) ? $data : [];

		$targetLanguageError = $this->getTargetLanguageError();
		if ( $targetLanguageError ) {
			return new WPML_Ajax_Response( false, $targetLanguageError->get_error_message() );
		}

		$response = parent::save( $data );

		if ( $this->refused_term_messages && $response->is_success() ) {
			return new WPML_Ajax_Response( true, [ 'messages' => $this->refused_term_messages ] );
		}

		return $response;
	}

	private function getTargetLanguageError(): ?WP_Error {
		$targetLanguage = (string) $this->get_target_language();
		$sourceLanguage = (string) $this->sitepress->get_language_for_element( $this->product_id, 'post_product' );

		if ( '' !== $targetLanguage && $targetLanguage !== $sourceLanguage ) {
			return null;
		}

		return new WP_Error(
			'invalid_target_language',
			/* translators: Error shown in the product translation editor when the translation job has no valid target language. */
			__( 'The translation was not saved because this job has no valid target language. Send the product to translation again.', 'woocommerce-multilingual' )
		);
	}

	public function save_translations( $translations ) {
		global $iclTranslationManagement;

		if ( $this->original_post->post_type !== 'product' ) {
			return [];
		}

		$targetLanguageError = $this->getTargetLanguageError();
		if ( $targetLanguageError ) {
			return $targetLanguageError;
		}

		$product_trid  = $this->sitepress->get_element_trid( $this->product_id, 'post_' . $this->original_post->post_type );
		$tr_product_id = apply_filters( 'wpml_object_id', $this->product_id, 'product', false, $this->get_target_language() );

		new WCML_Editor_Save_Filters( $product_trid, $this->get_target_language() );

		if ( null === $tr_product_id ) {

			$args                 = [];
			$args['post_title']   = $translations[ md5( 'title' ) ];
			$args['post_name']    = $translations[ md5( 'slug' ) ] ?? '';
			$args['post_type']    = $this->original_post->post_type;
			$args['post_content'] = $this->get_translated_content( $translations );
			$args['post_excerpt'] = $translations[ md5( 'product_excerpt' ) ];

			if ( ! $args['post_title'] && ! $args['post_content'] && ! $args['post_excerpt'] ) {
				/* translators: Error returned when a product translation is saved with none of its three main fields filled in. */
				return new WP_Error( 'empty_content', __( 'Content, title, and excerpt are empty.', 'woocommerce-multilingual' ) );
			}

			$args['post_author']    = $this->original_post->post_author;
			$args['post_status']    = $this->original_post->post_status;
			$args['menu_order ']    = $this->original_post->menu_order;
			$args['ping_status']    = $this->original_post->ping_status;
			$args['comment_status'] = $this->original_post->comment_status;
			$product_parent         = apply_filters( 'wpml_object_id', $this->original_post->post_parent, 'product', false, $this->get_target_language() );
			$args['post_parent']    = null === $product_parent ? 0 : $product_parent;

			$_POST['to_lang'] = $this->get_target_language();
			$_POST['icl_post_language'] = $this->get_target_language();

			if ( $this->woocommerce_wpml->settings['products_sync_date'] ) {
				$args['post_date'] = $this->original_post->post_date;
			}

			$this->sitepress->switch_lang( $this->get_target_language() );

			try {
				$tr_product_id = wp_insert_post( $args );
			} finally {
				$this->sitepress->switch_lang();
			}

			$this->sitepress->set_element_language_details(
				$tr_product_id,
				'post_' . $this->original_post->post_type,
				$product_trid,
				$this->get_target_language()
			);
		} else {
			$args                   = [];
			$args['ID']             = $tr_product_id;
			$args['post_title']     = $translations[ md5( 'title' ) ];
			$args['post_content']   = $this->get_translated_content( $translations );
			$args['post_excerpt']   = $translations[ md5( 'product_excerpt' ) ];
			$args['post_author']    = $this->original_post->post_author;
			$args['post_status']    = $this->original_post->post_status;
			$args['ping_status']    = $this->original_post->ping_status;
			$args['comment_status'] = $this->original_post->comment_status;
			$product_parent         = apply_filters( 'wpml_object_id', $this->original_post->post_parent, 'product', false, $this->get_target_language() );
			$args['post_parent']    = null === $product_parent ? 0 : $product_parent;
			$_POST['to_lang']       = $this->get_target_language();

			$this->sitepress->switch_lang( $this->get_target_language() );

			try {
				wp_update_post( $args );
			} finally {
				$this->sitepress->switch_lang();
			}

			$post_name = $this->wpdb->get_var( $this->wpdb->prepare( "SELECT post_name FROM {$this->wpdb->posts} WHERE ID=%d", $tr_product_id ) );
			if ( isset( $translations[ md5( 'slug' ) ] ) && $translations[ md5( 'slug' ) ] !== $post_name ) {
				$new_post_name      = sanitize_title( $translations[ md5( 'slug' ) ] ?: $translations[ md5( 'title' ) ] );
				$_POST['new_title'] = $translations[ md5( 'title' ) ];
				$_POST['new_slug']  = $new_post_name;
				$new_slug           = wp_unique_post_slug( $new_post_name, $tr_product_id, $this->original_post->post_status, $this->original_post->post_type, $args['post_parent'] );

				wp_update_post(
					[
						'ID'        => $tr_product_id,
						'post_name' => $new_slug,
					]
				);
			}

			$this->sitepress->set_element_language_details( $tr_product_id, 'post_' . $this->original_post->post_type, $product_trid, $this->get_target_language() );
		}

		$isTranslationComplete = $this->is_translation_complete();

		if ( $tr_product_id && $isTranslationComplete ) {
			do_action( 'wpml_pro_translation_after_post_save', $tr_product_id );
		}

		$product_translations = $this->sitepress->get_element_translations( $product_trid, 'post_product', false, false, true );
		
		
		
		$post                  = $this->original_post;
		$translationsIds       = [ $tr_product_id ];
		$translationsLanguages = [ $tr_product_id => $this->get_target_language() ];

		do_action( 'wcml_before_sync_product_data', $this->product_id, $tr_product_id, $this->get_target_language() );


		$this->sitepress->copy_custom_fields( $this->product_id, $tr_product_id );

		$this->woocommerce_wpml->sync_product_data->duplicate_product_post_meta( $this->product_id, $tr_product_id, $translations );

		$this->woocommerce_wpml->page_builders->save_page_builders_strings( $translations, $this->product_id, $this->get_target_language() );
		$this->save_translated_terms();

		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, $this->original_post, $translationsIds, $translationsLanguages, \WCML\Synchronization\Store::COMPONENT_TAXONOMIES );

		do_action( 'wcml_update_extra_fields', $this->product_id, $tr_product_id, $translations, $this->get_target_language() );

		$this->woocommerce_wpml->attributes->sync_product_attr( $this->product_id, $tr_product_id, $this->get_target_language(), $translations );
		$this->woocommerce_wpml->attributes->sync_default_product_attr( $this->product_id, $tr_product_id, $this->get_target_language() );

		$this->woocommerce_wpml->sync_variations_data->sync_product_variations(
			$this->product_id,
			$tr_product_id,
			$this->get_target_language(),
			[
				'editor_translations' => $translations,
				'is_troubleshooting'  => true,
			]
		);
		$this->sitepress->copy_custom_fields( $this->product_id, $tr_product_id );

		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, $this->original_post, $translationsIds, $translationsLanguages, \WCML\Synchronization\Store::COMPONENT_LINKED );
		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, $this->original_post, $translationsIds, $translationsLanguages, \WCML\Synchronization\Store::COMPONENT_STOCK );
		do_action( \WCML\Synchronization\Hooks::HOOK_SYNCHRONIZE_PRODUCT_COMPONENT, $this->original_post, $translationsIds, $translationsLanguages, \WCML\Synchronization\Store::COMPONENT_ATTACHMENTS );

		if ( $this->product_images_ids ) {
			foreach ( $this->product_images_ids as $image_id ) {
				$trnsl_prod_image = apply_filters( 'wpml_object_id', $image_id, 'attachment', false, $this->get_target_language() );

				if ( ! $trnsl_prod_image ) {
					$trnsl_prod_image = $this->woocommerce_wpml->media->create_base_media_translation( $image_id, $this->product_id, $this->get_target_language() );
				}

				$this->wpdb->update(
					$this->wpdb->posts,
					[
						'post_title'   => $translations[ md5( \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-title' ) ],
						'post_content' => $translations[ md5( \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-description' ) ],
						'post_excerpt' => $translations[ md5( \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-caption' ) ],
					],
					[ 'id' => $trnsl_prod_image ]
				);

				if ( isset( $translations[ md5( \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-alt-text' ) ] ) ) {
					update_post_meta( $trnsl_prod_image, '_wp_attachment_image_alt', $translations[ md5( \WCML_TP_Support::PACKAGE_IMAGE_KEY_PREFIX . $image_id . '-alt-text' ) ] );
				}
			}
		}


		do_action( 'wcml_after_sync_product_data', $this->product_id, $tr_product_id, $this->get_target_language() );

		if ( $product_translations ) {
			wpml_tm_set_local_translation_status(
				(int) $product_translations[ $this->get_target_language() ]->translation_id,
				$isTranslationComplete ? ICL_TM_COMPLETE : ICL_TM_IN_PROGRESS
			);
		}

		if ( $isTranslationComplete ) {
			$this->accept_review_on_completion();
		}

		delete_post_meta( $tr_product_id, '_icl_lang_duplicate_of', $this->product_id );

		return [];

	}

	private function get_translated_content( array $translations ): string {
		$content_key = md5( 'product_content' );

		if ( array_key_exists( $content_key, $translations ) ) {
			return (string) $translations[ $content_key ];
		}

		return (string) $this->original_post->post_content;
	}

	private function accept_review_on_completion() {
		if ( ! $this->translation_job_id || ! class_exists( ReviewRulesFactory::class ) ) {
			return;
		}

		$job = Jobs::get( $this->translation_job_id );
		if ( ! is_object( $job ) ) {
			return;
		}

		ReviewRulesFactory::create()->acceptOnCompletion( $job, Fns::always( true ) );
	}

	private function save_translated_terms() {
		if ( ! $this->translation_job_id ) {
			return;
		}

		$job_data = is_array( $this->authorized_job_data ) ? $this->authorized_job_data : [];
		if ( empty( $job_data['fields'] ) || ! is_array( $job_data['fields'] ) ) {
			return;
		}

		$job = new WPML_Post_Translation_Job( $this->translation_job_id );

		foreach ( $job_data['fields'] as $field_key => $field ) {
			if ( FieldId::is_any_term_field( (string) $field_key ) && isset( $field['data'] ) ) {
				$encoded_value = class_exists( FieldCompression::class ) ?
					FieldCompression::compress( $field['data'], false ) :
					base64_encode( $field['data'] );

				$job->set_translated_field_by_type( $field_key, $encoded_value );
			}
		}

		foreach ( (array) $job->save_terms_to_post() as $refused ) {
			if ( ! empty( $refused['message'] ) ) {
				$this->refused_term_messages[] = (string) $refused['message'];
			}
		}
	}

	public function get_custom_product_atributes() {
		$attributes = get_post_meta( $this->product_id, '_product_attributes', true );
		if ( ! is_array( $attributes ) ) {
			$attributes = [];
		}

		foreach ( $attributes as $key => $attribute ) {
			if ( $attribute['is_taxonomy'] ) {
				unset( $attributes[ $key ] );
			}
		}

		return $attributes;
	}

	public function get_product_custom_field_label( $field, $variation_id = false ) {
		$label = '';
		if ( WPML_TRANSLATE_CUSTOM_FIELD === CustomFieldPreferences::mode( $field ) ) {
			if ( in_array( $field, apply_filters( 'wcml_not_display_single_fields_to_translate', $this->not_display_fields_for_variables_product ), true ) ) {
				return false;
			}

			if ( in_array( $field, apply_filters( 'wcml_do_not_display_custom_fields_for_product', $this->not_display_custom_fields_for_product ), true ) ) {
				return false;
			}

			$custom_key_label = apply_filters( 'wcml_product_content_label', $field, $this->product_id );
			if ( $custom_key_label !== $field ) {
				$label = $custom_key_label;
				return $label;
			}

			$custom_key_label = str_replace( '_', ' ', $field );
			$label            = trim( $custom_key_label[0] ) ? ucfirst( $custom_key_label ) : ucfirst( substr( $custom_key_label, 1 ) );

			if ( $variation_id ) {
				$label .= ' #' . $variation_id;
			}
		}

		return $label;
	}

	public function get_files_for_variations() {
		return $this->woocommerce_wpml->downloadable->getDownloadableFiles( $this->product );
	}

	public function get_product_custom_fields_to_translate( $product_id ) {
		if ( array_key_exists( $product_id, $this->product_fields ) ) {
			return $this->product_fields[ $product_id ];
		}

		$contents  = [];
		$meta_keys = (array) get_post_custom_keys( $product_id );
		$modes     = CustomFieldPreferences::modes( $meta_keys );
		foreach ( $meta_keys as $meta_key ) {
			if ( WPML_TRANSLATE_CUSTOM_FIELD === $modes[ $meta_key ] ) {
				if ( $this->check_custom_field_is_single_value( $product_id, $meta_key ) ) {
					if ( in_array( $meta_key, apply_filters( 'wcml_not_display_single_fields_to_translate', $this->not_display_fields_for_variables_product ), true ) ) {
						continue;
					}
				} elseif ( in_array( $meta_key, apply_filters( 'wcml_do_not_display_custom_fields_for_product', $this->not_display_custom_fields_for_product ), true ) ) {
					continue;
				}
				$contents[] = $meta_key;
			}
		}
		$this->product_fields[ $product_id ] = apply_filters( 'wcml_product_content_fields', $contents, $product_id );
		return $this->product_fields[ $product_id ];
	}

	public function check_custom_field_is_single_value( $product_id, $meta_key ) {
		return $this->is_single_value( $this->get_custom_field_values( $product_id, $meta_key ), $product_id, $meta_key );
	}

	private function is_single_value( $values, $product_id, $meta_key ): bool {
		if ( is_array( $values ) ) {
			return false;
		}

		return (bool) apply_filters( 'wcml_check_is_single', true, $product_id, $meta_key );
	}

	public function requires_translation_complete_for_each_field() {
		return false;
	}

	public function display_hide_completed_switcher() {
		return false;
	}

	public function is_hide_empty_fields() {
		return false;
	}

	public function show_media_button() {
		return true;
	}

	private function get_custom_field_values( $product_id, $field_key ) {
		$values = array_map(
			[ SerializedMeta::class, 'decode' ],
			array_filter( get_post_meta( $product_id, $field_key, false ) )
		);

		return count( $values ) === 1 ? $values[0] : $values;
	}

}
