<?php

use function WCML\functions\getSetting;
use WCML\Utilities\WCTaxonomies;

class WCML_Terms {
	const PRIORITY_AFTER_WC_CACHE_HELPER = 20;

	const PRIORITY_BEFORE_WC_FORCE_DEFAULT_TERM = 9;
	const PRIORITY_AFTER_WC_FORCE_DEFAULT_TERM  = 11;

	const TERM_LOOKUP_CACHE_GROUP = 'wcml_term_lookup';

	const TERM_ORDER_META_KEY = 'order';

	const PRODUCT_SHIPPING_CLASS           = 'product_shipping_class';
	const PRODUCT_BRAND                    = 'product_brand';
	private $ALL_TAXONOMY_TERMS_TRANSLATED = 0;
	private $NEW_TAXONOMY_TERMS            = 1;
	private $NEW_TAXONOMY_IGNORED          = 2;

	private $woocommerce_wpml;
	private $sitepress;
	private $wpdb;
	private $defaultCategoryProductIds = [];
	private $seedingDefaultCategories = false;

	public function __construct( woocommerce_wpml $woocommerce_wpml, \WPML\Core\ISitePress $sitepress, wpdb $wpdb ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->sitepress        = $sitepress;
		$this->wpdb             = $wpdb;
	}

	public function add_hooks() {
		if ( 1 === getSetting( 'products_sync_order', 1 ) ) {
			$this->add_term_order_sync_hooks();
			add_action( 'created_term_translation', [ $this, 'copy_term_order_from_original' ], 20, 3 );
		}

		add_action( 'created_term', [ $this, 'translated_terms_status_update' ], 10, 3 );
		add_action( 'edit_term', [ $this, 'translated_terms_status_update' ], 10, 3 );

		add_action( 'created_term', [ $this, 'set_flag_for_variation_on_attribute_update' ], 10, 3 );

		add_filter( 'wpml_taxonomy_translation_bottom', [ $this, 'sync_taxonomy_translations' ], 10, 3 );

		\WCML\Request\Ajax::register( 'wcml_sync_product_variations', [ 'authorize' => [ 'WCML_Capabilities', 'canManageWcml' ], 'description' => 'WCML manager (shop manager or administrator role, WCML_Capabilities::canManageWcml)', 'nonce' => [ 'wcml_sync_product_variations', 'wcml_nonce' ] ], [ $this, 'wcml_sync_product_variations' ] );
		\WCML\Request\Ajax::register( 'wcml_tt_sync_taxonomies_in_content', [ 'authorize' => [ 'WCML_Capabilities', 'canManageWcml' ], 'description' => 'WCML manager (shop manager or administrator role, WCML_Capabilities::canManageWcml)', 'nonce' => [ 'wcml_sync_taxonomies_in_content', 'wcml_nonce' ] ], [ $this, 'wcml_sync_taxonomies_in_content' ] );
		\WCML\Request\Ajax::register( 'wcml_tt_sync_taxonomies_in_content_preview', [ 'authorize' => [ 'WCML_Capabilities', 'canManageWcml' ], 'description' => 'WCML manager (shop manager or administrator role, WCML_Capabilities::canManageWcml)', 'nonce' => [ 'wcml_sync_taxonomies_in_content_preview', 'wcml_nonce' ] ],
			[
				$this,
				'wcml_sync_taxonomies_in_content_preview',
			]
		);

		if ( is_admin() ) {
			add_action( 'admin_menu', [ $this, 'admin_menu_setup' ] );
			add_action( 'admin_init', [ $this, 'seed_missing_default_categories_in_admin' ] );
		}

		add_filter( 'pre_option_default_product_cat', [ $this, 'pre_option_default_product_cat' ] );
		add_filter( 'update_option_default_product_cat', [ $this, 'update_option_default_product_cat' ], 1, 2 );
		add_action( 'icl_update_active_languages', [ $this, 'seed_missing_default_categories' ] );
		add_action( 'set_object_terms', [ $this, 'setDefaultCategoryLanguage' ], self::PRIORITY_BEFORE_WC_FORCE_DEFAULT_TERM, 5 );
		add_action( 'set_object_terms', [ $this, 'resetDefaultCategoryLanguage' ], self::PRIORITY_AFTER_WC_FORCE_DEFAULT_TERM );

		add_action( 'delete_term', [ $this, 'wcml_delete_term' ], 10, 4 );
		add_filter( 'get_the_terms', [ $this, 'shipping_terms' ], 10, 3 );
		add_filter( 'get_terms', [ $this, 'filter_shipping_classes_terms' ], 10, 3 );

		add_filter( 'woocommerce_get_product_terms', [ $this, 'get_product_terms_filter' ], 10, 4 );
		add_action( 'created_term_translation', [ $this, 'set_flag_to_sync' ], 10, 3 );
		add_action( 'created_term_translation', [ $this, 'repoint_default_category_on_translation' ], 10, 3 );

		add_filter( 'woocommerce_get_product_subcategories_cache_key', [ $this, 'add_lang_parameter_to_cache_key' ] );

		add_action( 'clean_term_cache', [ $this, 'flush_term_cache_added_by_wc_and_wcml' ], self::PRIORITY_AFTER_WC_CACHE_HELPER, 2 );
		add_action( 'edit_terms', [ $this, 'flush_term_cache_added_by_wc_and_wcml' ], self::PRIORITY_AFTER_WC_CACHE_HELPER, 2 );
	}

	public function admin_menu_setup() {
		global $pagenow;
		if ( $pagenow == 'edit-tags.php' && isset( $_GET['action'] ) && $_GET['action'] == 'edit' ) {
			add_action( 'admin_notices', [ $this, 'show_term_translation_screen_notices' ] );
		}

		$page = $_GET['page'] ?? '';
		$tab  = $_GET['tab'] ?? '';
		if (
			$page === WPML_PLUGIN_FOLDER . '/menu/taxonomy-translation.php'
			|| ( 'tm/menu/main.php' === $page && 'taxonomy' === $tab )
		) {
			WCML_Resources::load_management_css();
			WCML_Resources::load_taxonomy_translation_scripts();
		}

	}

	public function show_term_translation_screen_notices() {

		$taxonomies = array_keys( get_taxonomies( [ 'object_type' => [ 'product' ] ], 'objects' ) );
		$taxonomies = $taxonomies + array_keys( get_taxonomies( [ 'object_type' => [ 'product_variations' ] ], 'objects' ) );
		$taxonomies = array_unique( $taxonomies );
		$taxonomy   = $_GET['taxonomy'] ?? false;
		if ( $taxonomy && in_array( $taxonomy, $taxonomies ) ) {
			$taxonomy_obj = get_taxonomy( $taxonomy );
			$message      = sprintf(
				/* translators: %1$s/%2$s and %3$s/%4$s are opening and closing HTML link tags */
				__( 'To translate %1$s please use the %2$s translation%3$s page, inside the %4$sWPML Multilingual & Multicurrency for WooCommerce admin%5$s.', 'woocommerce-multilingual' ),
				$taxonomy_obj->labels->name,
				'<strong><a href="' . \WCML\Utilities\AdminUrl::getTab( $taxonomy ) . '">' . $taxonomy_obj->labels->singular_name,
				'</a></strong>',
				'<strong><a href="' . \WCML\Utilities\AdminUrl::getMultilingualTab() .'">',
				'</a></strong>'
			);

			echo '<div class="updated"><p>' . $message . '</p></div>';
		}

	}

	public function sync_term_order_globally() {
		if ( ! defined( 'WOOCOMMERCE_VERSION' ) ) {
			return;
		}

		$lang = $this->sitepress->get_default_language();
		$this->sitepress->switch_lang( $lang );

		try {
			$this->sync_term_order_in_default_language( $lang );
		} finally {
			$this->sitepress->switch_lang();
		}

		$this->woocommerce_wpml->settings['is_term_order_synced'] = 'yes';
		$this->woocommerce_wpml->update_settings();
	}

	private function sync_term_order_in_default_language( $lang ) {
		$taxonomies = [];
		foreach ( (array) wc_get_attribute_taxonomies() as $woo_tax ) {
			$taxonomies[] = WCTaxonomies::TAXONOMY_PREFIX_ATTRIBUTE . $woo_tax->attribute_name;
		}
		$taxonomies[] = WCTaxonomies::TAXONOMY_PRODUCT_CATEGORY;

		foreach ( $taxonomies as $taxonomy ) {
			$terms = get_terms(
				[
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				]
			);
			if ( ! is_array( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				$term_order = get_term_meta( $term->term_id, self::TERM_ORDER_META_KEY, true );
				if ( '' === $term_order || false === $term_order ) {
					continue;
				}

				$element_type = 'tax_' . $taxonomy;
				$trid         = $this->sitepress->get_element_trid( $term->term_taxonomy_id, $element_type );
				$translations = $trid ? $this->sitepress->get_element_translations( $trid, $element_type ) : [];
				foreach ( (array) $translations as $translation ) {
					if ( $translation->language_code !== $lang ) {
						$this->write_term_order( (int) $translation->term_id, $term_order );
					}
				}
			}
		}
	}

	public function copy_term_order_from_original( $taxonomy, $term_taxonomy_id, $language_code ) {
		if ( ! $term_taxonomy_id || ! WCTaxonomies::isProductCategoryOrAttribute( (string) $taxonomy ) ) {
			return;
		}

		$element_type = 'tax_' . $taxonomy;
		$trid         = $this->sitepress->get_element_trid( (int) $term_taxonomy_id, $element_type );
		$translations = $trid ? (array) $this->sitepress->get_element_translations( $trid, $element_type, false, false, true ) : [];

		$original = null;
		foreach ( $translations as $translation ) {
			if ( ! empty( $translation->original ) ) {
				$original = $translation;
				break;
			}
		}
		if ( ! $original ) {
			return;
		}

		$term_order = get_term_meta( (int) $original->term_id, self::TERM_ORDER_META_KEY, true );
		if ( '' === $term_order || false === $term_order ) {
			return;
		}

		foreach ( $translations as $translation ) {
			if ( empty( $translation->original ) ) {
				$this->write_term_order( (int) $translation->term_id, $term_order );
			}
		}
	}

	private function write_term_order( $term_id, $term_order ) {
		if ( $term_id && (string) get_term_meta( $term_id, self::TERM_ORDER_META_KEY, true ) !== (string) $term_order ) {
			update_term_meta( $term_id, self::TERM_ORDER_META_KEY, $term_order );
		}
	}

	private function add_term_order_sync_hooks() {
		add_action( 'update_term_meta', [ $this, 'sync_term_order' ], 100, 4 );
		add_action( 'added_term_meta', [ $this, 'sync_term_order' ], 100, 4 );
	}

	private function remove_term_order_sync_hooks() {
		remove_action( 'update_term_meta', [ $this, 'sync_term_order' ], 100 );
		remove_action( 'added_term_meta', [ $this, 'sync_term_order' ], 100 );
	}

	public function sync_term_order( $meta_id, $object_id, $meta_key, $meta_value ) {
		if ( ! isset( $_POST['thetaxonomy'] ) || ! taxonomy_exists( $_POST['thetaxonomy'] ) || ! WCTaxonomies::isProductCategoryOrAttribute( $_POST['thetaxonomy'] ) || substr( $meta_key, 0, 5 ) !== 'order' ) {
			return;
		}

		$this->remove_term_order_sync_hooks();

		$wc_before_term_meta = get_option( 'db_version' ) < 34370;

		$tax = filter_input( INPUT_POST, 'thetaxonomy', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		$term_taxonomy_id = $this->wpdb->get_var( $this->wpdb->prepare( "SELECT term_taxonomy_id FROM {$this->wpdb->term_taxonomy} WHERE term_id=%d AND taxonomy=%s", $object_id, $tax ) );
		$trid             = $this->sitepress->get_element_trid( $term_taxonomy_id, 'tax_' . $tax );
		$translations     = $this->sitepress->get_element_translations( $trid, 'tax_' . $tax );
		if ( $translations ) {
			foreach ( $translations as $trans ) {
				if ( $trans->element_id !== $term_taxonomy_id ) {

					if ( $wc_before_term_meta ) {
						$this->wpdb->update(
							$this->wpdb->prefix . 'woocommerce_termmeta',
							[ 'meta_value' => $meta_value ],
							[
								'woocommerce_term_id' => $trans->term_id,
								'meta_key'            => $meta_key,
							]
						);
					} else {
						update_term_meta( $trans->term_id, $meta_key, $meta_value );
					}
				}
			}
		}

		$this->add_term_order_sync_hooks();

	}

	public function translated_terms_status_update( $term_id, $tt_id, $taxonomy ) {

		if ( isset( $_POST['product_cat_thumbnail_id'] ) || isset( $_POST['display_type'] ) ) {
			if ( $this->is_original_category( $tt_id, 'tax_' . $taxonomy ) ) {
				$trid         = $this->sitepress->get_element_trid( $tt_id, 'tax_' . $taxonomy );
				$translations = $this->sitepress->get_element_translations( $trid, 'tax_' . $taxonomy );

				foreach ( $translations as $translation ) {
					if ( ! $translation->original ) {
						if ( isset( $_POST['display_type'] ) ) {
							update_term_meta( $translation->term_id, 'display_type', esc_attr( $_POST['display_type'] ) );
						}
						if ( isset( $_POST['product_cat_thumbnail_id'] ) ) {
							update_term_meta( $translation->term_id, 'thumbnail_id', apply_filters( 'wpml_object_id', esc_attr( $_POST['product_cat_thumbnail_id'] ), 'attachment', true, $translation->language_code ) );
						}
					}
				}
			}
		}

		global $wp_taxonomies;

		if ( in_array( 'product', $wp_taxonomies[ $taxonomy ]->object_type ) || in_array( 'product_variation', $wp_taxonomies[ $taxonomy ]->object_type ) ) {
			$this->update_terms_translated_status( $taxonomy );
		}

	}

	public function is_original_category( $tt_id, $taxonomy ) {
		$is_original = $this->wpdb->get_var( $this->wpdb->prepare( "SELECT source_language_code IS NULL FROM {$this->wpdb->prefix}icl_translations WHERE element_id=%d AND element_type=%s", $tt_id, $taxonomy ) );
		return (bool) $is_original;
	}

	public function update_terms_translated_status( $taxonomy ) {

		$wcml_settings        = $this->woocommerce_wpml->get_settings();
		$is_translatable      = 1;
		$not_translated_count = 0;
		$original_terms       = [];

		if ( isset( $wcml_settings['attributes_settings'][ $taxonomy ] ) && ! $wcml_settings['attributes_settings'][ $taxonomy ] ) {
			$is_translatable = 0;
		}

		if ( $is_translatable ) {

			$active_languages = $this->sitepress->get_active_languages();

			foreach ( $active_languages as $language ) {
				$terms = $this->wpdb->get_results(
					$this->wpdb->prepare(
						"
                    SELECT t1.element_id AS e1, t2.element_id AS e2 FROM {$this->wpdb->term_taxonomy} x
                    JOIN {$this->wpdb->prefix}icl_translations t1 ON x.term_taxonomy_id = t1.element_id AND t1.element_type = %s AND t1.source_language_code IS NULL
                    LEFT JOIN {$this->wpdb->prefix}icl_translations t2 ON t2.trid = t1.trid AND t2.language_code = %s
                ",
						'tax_' . $taxonomy,
						$language['code']
					)
				);
				foreach ( $terms as $term ) {
					if ( empty( $term->e2 ) && ! in_array( $term->e1, $original_terms ) ) {
						$original_terms[] = $term->e1;
						$not_translated_count ++;
					}
				}
			}
		}

		$status = $not_translated_count ? $this->NEW_TAXONOMY_TERMS : $this->ALL_TAXONOMY_TERMS_TRANSLATED;

		if ( isset( $wcml_settings['untranstaled_terms'][ $taxonomy ] ) && $wcml_settings['untranstaled_terms'][ $taxonomy ] === $this->NEW_TAXONOMY_IGNORED ) {
			$status = $this->NEW_TAXONOMY_IGNORED;
		}

		$wcml_settings['untranstaled_terms'][ $taxonomy ] = [
			'count'  => $not_translated_count,
			'status' => $status,
		];

		$this->woocommerce_wpml->update_settings( $wcml_settings );

		return $wcml_settings['untranstaled_terms'][ $taxonomy ];

	}

	public function is_fully_translated( $taxonomy ) {

		$wcml_settings = $this->woocommerce_wpml->get_settings();

		$return = true;

		if ( ! isset( $wcml_settings['untranstaled_terms'][ $taxonomy ] ) ) {
			$wcml_settings['untranstaled_terms'][ $taxonomy ] = $this->update_terms_translated_status( $taxonomy );
		}

		if ( $wcml_settings['untranstaled_terms'][ $taxonomy ]['status'] == $this->NEW_TAXONOMY_TERMS ) {
			$return = false;
		}

		return $return;
	}

	public function get_untranslated_terms_number( $taxonomy, $force_update = false ) {

		$wcml_settings = $this->woocommerce_wpml->get_settings();

		if ( $force_update || ! isset( $wcml_settings['untranstaled_terms'][ $taxonomy ] ) ) {
			$wcml_settings['untranstaled_terms'][ $taxonomy ] = $this->update_terms_translated_status( $taxonomy );
		}

		return $wcml_settings['untranstaled_terms'][ $taxonomy ]['count'];

	}

	public function set_flag_for_variation_on_attribute_update( $term_id, $tt_id, $taxonomy ) {

		$attribute_taxonomies = wc_get_attribute_taxonomies();
		foreach ( $attribute_taxonomies as $a ) {
			$attribute_taxonomies_arr[] = WCTaxonomies::TAXONOMY_PREFIX_ATTRIBUTE . $a->attribute_name;
		}

		if ( isset( $attribute_taxonomies_arr ) && in_array( $taxonomy, $attribute_taxonomies_arr ) ) {

				$wcml_settings = $this->woocommerce_wpml->get_settings();

				$term_language = $this->sitepress->get_element_language_details( $tt_id, 'tax_' . $taxonomy );

			if ( isset( $term_language->language_code ) && $term_language->language_code != $this->sitepress->get_default_language() ) {
				$term_id = apply_filters( 'wpml_object_id', $term_id, $taxonomy, false, $this->sitepress->get_default_language() );

				$objects = get_objects_in_term( $term_id, $taxonomy );

				if ( ! isset( $wcml_settings['variations_needed'][ $taxonomy ] ) ) {
					$wcml_settings['variations_needed'][ $taxonomy ] = 0;
				}
				$wcml_settings['variations_needed'][ $taxonomy ] += count( $objects );

				$this->woocommerce_wpml->update_settings( $wcml_settings );

			}
		}

	}

	public function sync_taxonomy_translations( $html, $taxonomy, $taxonomy_obj ) {

		$is_wcml = is_admin() && $taxonomy && isset( $_GET['page'] ) && \WCML\Utilities\AdminUrl::PAGE_WPML_WCML == $_GET['page'] && isset( $_GET['tab'] );
		$is_ajax = wp_doing_ajax() && $taxonomy && isset( $_POST['action'] ) && $_POST['action'] === 'wpml_get_terms_and_labels_for_taxonomy_table';

		if ( $is_wcml || $is_ajax ) {

			$sync_tax = new WCML_Sync_Taxonomy( $this->woocommerce_wpml, $taxonomy, $taxonomy_obj );
			$html     = $sync_tax->get_view();
		}

		return $html;
	}

	public function wcml_sync_product_variations( $taxonomy ) {
		$nonce = filter_input( INPUT_POST, 'wcml_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wcml_sync_product_variations' ) ) {
			die( 'Invalid nonce' );
		}

		WCML_Capabilities::requireCanManageWcmlForAjax();

		$VARIATIONS_THRESHOLD = 20;

		$wcml_settings = $this->woocommerce_wpml->get_settings();
		$response      = [];

		$taxonomy = filter_input( INPUT_POST, 'taxonomy', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		$languages_processed = intval( $_POST['languages_processed'] );

		$condition = $languages_processed ? '>=' : '>';

		$where = isset( $_POST['last_post_id'] ) && $_POST['last_post_id'] ? ' ID ' . $condition . ' ' . intval( $_POST['last_post_id'] ) . ' AND ' : '';

		$post_ids = $this->wpdb->get_col(
			$this->wpdb->prepare(
				"                
                SELECT DISTINCT tr.object_id 
                FROM {$this->wpdb->term_relationships} tr
                JOIN {$this->wpdb->term_taxonomy} tx on tr.term_taxonomy_id = tx.term_taxonomy_id
                JOIN {$this->wpdb->posts} p ON tr.object_id = p.ID
                JOIN {$this->wpdb->prefix}icl_translations t ON t.element_id = p.ID 
                WHERE {$where} tx.taxonomy = %s AND p.post_type = 'product' AND t.element_type='post_product' AND t.source_language_code IS NULL  
                ORDER BY ID ASC
                
        ",
				$taxonomy
			)
		);

		$variations_processed = 0;
		$posts_processed      = 0;

		if ( $post_ids ) {

			foreach ( $post_ids as $post_id ) {
				$terms       = wp_get_post_terms( $post_id, $taxonomy );
				$terms_count = count( $terms );

				$trid         = $this->sitepress->get_element_trid( $post_id, 'post_product' );
				$translations = $this->sitepress->get_element_translations( $trid, 'post_product' );

				$i = 1;

				foreach ( $translations as $translation ) {

					if ( $i > $languages_processed && $translation->element_id != $post_id ) {
						$this->woocommerce_wpml->sync_product_data->sync_product_taxonomies( $post_id, $translation->element_id, $translation->language_code, $taxonomy );
						$this->woocommerce_wpml->sync_variations_data->sync_product_variations( $post_id, $translation->element_id, $translation->language_code, [ 'is_troubleshooting' => true ] );
						$this->woocommerce_wpml->translation_editor->create_product_translation_package( $post_id, $trid, $translation->language_code, ICL_TM_COMPLETE );
						$variations_processed           += $terms_count * 2;
						$response['languages_processed'] = $i;
						$i++;
						if ( $variations_processed >= $VARIATIONS_THRESHOLD ) {
							break;
						}
					} else {
						$i++;
					}
				}
				$response['last_post_id'] = $post_id;
				if ( --$i == count( $translations ) ) {
					$response['languages_processed'] = 0;
					$languages_processed             = 0;
				} else {
					break;
				}

				$posts_processed ++;

			}

			$response['go'] = 1;

		} else {

			$response['go'] = 0;

		}


		$response['progress'] = $response['go'] ? sprintf(
				/* translators: %d is a number of products */
				__( '%d products left', 'woocommerce-multilingual' ),
				count( $post_ids ) - $posts_processed
			)
			/* translators: Message shown when copying a taxonomy's terms to the other languages has finished. */
			: __( 'Synchronization complete!', 'woocommerce-multilingual' );

		if ( $response['go'] && isset( $wcml_settings['variations_needed'][ $taxonomy ] ) && ! empty( $variations_processed ) ) {
			$wcml_settings['variations_needed'][ $taxonomy ] = max( $wcml_settings['variations_needed'][ $taxonomy ] - $variations_processed, 0 );
		} else {
			if ( $response['go'] == 0 ) {
				$wcml_settings['variations_needed'][ $taxonomy ] = 0;
			}
		}
		$wcml_settings['sync_variations'] = 0;

		$this->woocommerce_wpml->update_settings( $wcml_settings );

		echo json_encode( $response );
		exit;
	}

	public function wcml_sync_taxonomies_in_content_preview() {
		$nonce = filter_input( INPUT_POST, 'wcml_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wcml_sync_taxonomies_in_content_preview' ) ) {
			die( 'Invalid nonce' );
		}

		WCML_Capabilities::requireCanManageWcmlForAjax();

		global $wp_taxonomies;

		$html = $message = $errors = '';

		$taxonomy = sanitize_text_field( (string) filter_input( INPUT_POST, 'taxonomy' ) );

		if ( isset( $wp_taxonomies[ $taxonomy ] ) ) {
			$object_types = $wp_taxonomies[ $taxonomy ]->object_type;

			foreach ( $object_types as $object_type ) {

				$html .= $this->render_assignment_status( $object_type, $taxonomy );

			}
		} else {
			$errors = sprintf(
				/* translators: %s is a taxonomy name */
				__( 'Invalid taxonomy %s', 'woocommerce-multilingual' ),
				$taxonomy
			);
		}

		echo json_encode(
			[
				'html'    => $html,
				'message' => $message,
				'errors'  => $errors,
			]
		);
		exit;
	}

	public function wcml_sync_taxonomies_in_content() {
		$nonce = filter_input( INPUT_POST, 'wcml_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wcml_sync_taxonomies_in_content' ) ) {
			die( 'Invalid nonce' );
		}

		WCML_Capabilities::requireCanManageWcmlForAjax();

		global $wp_taxonomies;

		$html = $errors = '';

		$taxonomy = sanitize_text_field( (string) filter_input( INPUT_POST, 'taxonomy' ) );
		$post     = sanitize_text_field( (string) filter_input( INPUT_POST, 'post' ) );

		if ( isset( $wp_taxonomies[ $taxonomy ] ) ) {
			$html .= $this->render_assignment_status( $post, $taxonomy, false );

		} else {
			$errors .= sprintf(
				/* translators: %s is a taxonomy name */
				__( 'Invalid taxonomy %s', 'woocommerce-multilingual' ),
				$taxonomy
			);
		}

		echo json_encode(
			[
				'html'   => $html,
				'errors' => $errors,
			]
		);
		exit;
	}

	public function render_assignment_status( $object_type, $taxonomy, $preview = true ) {
		global $wp_post_types, $wp_taxonomies;

		$default_language         = $this->sitepress->get_default_language();
		$is_taxonomy_translatable = $this->is_translatable_wc_taxonomy( $taxonomy );

		$posts = $this->wpdb->get_results( $this->wpdb->prepare( "SELECT * FROM {$this->wpdb->posts} AS p LEFT JOIN {$this->wpdb->prefix}icl_translations AS tr ON tr.element_id = p.ID WHERE p.post_status = 'publish' AND p.post_type = %s AND tr.source_language_code is NULL", $object_type ) );

		foreach ( $posts as $post ) {

			$terms = wp_get_post_terms( $post->ID, $taxonomy );

			$term_ids = [];
			foreach ( $terms as $term ) {
				$term_ids[] = $term->term_id;
			}

			$trid         = $this->sitepress->get_element_trid( $post->ID, 'post_' . $post->post_type );
			$translations = $this->sitepress->get_element_translations( $trid, 'post_' . $post->post_type, true, true );

			foreach ( $translations as $language => $translation ) {

				if ( $language != $default_language && $translation->element_id ) {

					$termTranslations = $is_taxonomy_translatable ? $this->getTranslationsOfTermsOfOtherLanguage( (int) $translation->element_id, $taxonomy, $language ) : [];
					if ( $preview && $termTranslations ) {
						$needs_sync = true;
						break 2;
					}
					foreach ( $termTranslations as $termId => $translatedTermId ) {
						wp_set_post_terms( $translation->element_id, [ $translatedTermId ], $taxonomy, true );
						wp_remove_object_terms( $translation->element_id, $termId, $taxonomy );
					}

					$terms_of_translation = wp_get_post_terms( $translation->element_id, $taxonomy );

					$translation_term_ids = [];
					foreach ( $terms_of_translation as $term ) {

						$term_id_original = apply_filters( 'wpml_object_id', $term->term_id, $taxonomy, false, $default_language );
						if ( ! $term_id_original || ! in_array( $term_id_original, $term_ids ) ) {
							if ( $preview ) {
								$needs_sync = true;
								break( 3 );
							}

							$current_terms = wp_get_post_terms( $translation->element_id, $taxonomy );
							$updated_terms = [];
							foreach ( $current_terms as $cterm ) {
								if ( $cterm->term_id != $term->term_id ) {
									if ( $is_taxonomy_translatable ) {
										$updated_terms[] = apply_filters( 'wpml_object_id', $cterm->term_id, $taxonomy, true, $language );
									} else {
										$updated_terms[] = $cterm->name;
									}
								}
							}

							if ( $is_taxonomy_translatable && ! is_taxonomy_hierarchical( $taxonomy ) ) {
								$updated_terms = array_unique( array_map( 'intval', $updated_terms ) );
							}

							$suspendedDefaultTerm = 'product_cat' === $taxonomy
								&& remove_action( 'set_object_terms', [ \WC_Post_Data::class, 'force_default_term' ], 10 );

							try {
								wp_set_post_terms( $translation->element_id, $updated_terms, $taxonomy );
							} finally {
								if ( $suspendedDefaultTerm ) {
									add_action( 'set_object_terms', [ \WC_Post_Data::class, 'force_default_term' ], 10, 5 );
								}
							}
						} else {
							$translation_term_ids[] = $term_id_original;
						}
					}

					foreach ( $term_ids as $term_id ) {

						if ( ! in_array( $term_id, $translation_term_ids ) ) {
							if ( $preview ) {
								$needs_sync = true;
								break( 3 );
							}
							$terms_array        = [];
							$term_id_translated = apply_filters( 'wpml_object_id', $term_id, $taxonomy, false, $language );

							$translated_term = $this->wpdb->get_row(
								$this->wpdb->prepare(
									"
                            SELECT * FROM {$this->wpdb->terms} t JOIN {$this->wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE t.term_id = %d AND x.taxonomy = %s",
									$term_id_translated,
									$taxonomy
								)
							);

							if ( is_object( $translated_term ) ) {
								$terms_array[] = $translated_term->term_id;
							}
							{

								if ( $is_taxonomy_translatable && ! is_taxonomy_hierarchical( $taxonomy ) ) {
									$terms_array = array_unique( array_map( 'intval', $terms_array ) );
								}

								wp_set_post_terms( $translation->element_id, $terms_array, $taxonomy, true );
							}
						}
					}
				}
			}
		}

		$wcml_settings                        = $this->woocommerce_wpml->get_settings();
		$wcml_settings[ 'sync_' . $taxonomy ] = 0;
		$this->woocommerce_wpml->update_settings( $wcml_settings );

		$out = '';

		if ( $preview ) {

			$out .= '<div class="wcml_tt_sync_row">';
			if ( ! empty( $needs_sync ) ) {
				$out .= '<form class="wcml_tt_do_sync">';
				$out .= '<input type="hidden" name="post" value="' . $object_type . '" />';
				$out .= wp_nonce_field( 'wcml_sync_taxonomies_in_content', 'wcml_sync_taxonomies_in_content_nonce', true, false );
				$out .= '<input type="hidden" name="taxonomy" value="' . $taxonomy . '" />';
				$out .= sprintf(
					/* translators: Line on the taxonomy synchronisation screen. %1$s: the plural name of the content type, for example "products", %2$s: the plural name of the taxonomy, for example "product categories". Both arrive in bold. */
					__( 'Some translated %1$s have different %2$s assignments.', 'woocommerce-multilingual' ),
					'<strong>' . mb_strtolower( $wp_post_types[ $object_type ]->labels->name ) . '</strong>',
					'<strong>' . mb_strtolower( $wp_taxonomies[ $taxonomy ]->labels->name ) . '</strong>'
				);
				$out .= '&nbsp;<a class="submit button-secondary" href="#">' . sprintf(
					/* translators: Button label on the taxonomy synchronisation screen. %1$s: the plural name of the taxonomy, %2$s: the plural name of the content type. Both arrive in bold. Verb phrase, imperative. */
					__( 'Update %1$s for all translated %2$s', 'woocommerce-multilingual' ),
					'<strong>' . mb_strtolower( $wp_taxonomies[ $taxonomy ]->labels->name ) . '</strong>',
					'<strong>' . mb_strtolower( $wp_post_types[ $object_type ]->labels->name ) . '</strong>'
				) . '</a>' .
					'&nbsp;<img src="' . \WCML\functions\assetLink( '/res/img/ajax-loader.gif' ) . '" alt="loading" height="16" width="16" class="wcml_tt_spinner" />';
				$out .= '</form>';
			} else {
				$out .= sprintf(
					/* translators: %1$s is a taxonomy name and %2$s is a post type name */
					__( 'All %1$s have the same %2$s assignments.', 'woocommerce-multilingual' ),
					'<strong>' . mb_strtolower( $wp_taxonomies[ $taxonomy ]->labels->name ) . '</strong>',
					'<strong>' . mb_strtolower( $wp_post_types[ $object_type ]->labels->name ) . '</strong>'
				);
			}
			$out .= '</div>';

		} else {
			$out .= sprintf(
				/* translators: %1$s is a taxonomy name and %2$s is a post type name */
				__( 'Successfully updated %1$s for all translated %2$s.', 'woocommerce-multilingual' ),
				$wp_taxonomies[ $taxonomy ]->labels->name,
				$wp_post_types[ $object_type ]->labels->name
			);

		}

		return $out;
	}

	private function getTranslationsOfTermsOfOtherLanguage( int $postId, string $taxonomy, string $language ): array {
		$wpdb  = $this->wpdb;
		$terms = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tt.term_taxonomy_id
				FROM {$wpdb->term_relationships} tr
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE tr.object_id = %d AND tt.taxonomy = %s",
				$postId,
				$taxonomy
			)
		);

		$termTranslations = [];
		foreach ( $terms as $term ) {
			$termLanguage = apply_filters( 'wpml_element_language_code', null, [ 'element_id' => (int) $term->term_taxonomy_id, 'element_type' => $taxonomy ] );
			if ( ! $termLanguage || $termLanguage === $language ) {
				continue;
			}

			$translatedTermId = (int) apply_filters( 'wpml_object_id', (int) $term->term_id, $taxonomy, false, $language );
			if ( $translatedTermId ) {
				$termTranslations[ (int) $term->term_id ] = $translatedTermId;
			}
		}

		return $termTranslations;
	}

	public function shipping_terms( $terms, $post_id, $taxonomy ) {
		global $pagenow;

		if (
			'post.php' === $pagenow ||
			self::PRODUCT_SHIPPING_CLASS !== $taxonomy ||
			( isset( $_POST['action'] ) && 'woocommerce_load_variations' === $_POST['action'] ) ) {
			return $terms;
		}

		$post_type = get_post_type( $post_id );
		if ( ! in_array( $post_type, [ 'product', 'product_variation' ], true ) ) {
			return $terms;
		}

		$current_language = $this->sitepress->get_current_language();
		$key              = md5( wp_json_encode( [ $post_id, $current_language ] ) );
		$found            = false;
		$terms            = WPML_Non_Persistent_Cache::get( $key, __CLASS__, $found );
		if ( ! $found ) {
			remove_filter( 'get_the_terms', [ $this, 'shipping_terms' ], 10 );
			$terms = get_the_terms(
				apply_filters( 'wpml_object_id', $post_id, $post_type, true, $current_language ),
				self::PRODUCT_SHIPPING_CLASS
			);
			add_filter( 'get_the_terms', [ $this, 'shipping_terms' ], 10, 3 );
			WPML_Non_Persistent_Cache::set( $key, $terms, __CLASS__ );
		}

		return $terms;
	}

	public function filter_shipping_classes_terms( $terms, $taxonomies, $args ) {

		if ( $taxonomies && is_admin() && in_array( self::PRODUCT_SHIPPING_CLASS, $taxonomies ) ) {
			$on_wc_settings_page = isset( $_GET['page'] ) && \WCML\Utilities\AdminUrl::PAGE_WOO_SETTINGS === $_GET['page'];
			$on_shipping_tab     = isset( $_GET['tab'] ) && $_GET['tab'] === 'shipping';
			$on_classes_section  = isset( $_GET['section'] ) && $_GET['section'] === 'classes';

			if ( $on_wc_settings_page && $on_shipping_tab && ! $on_classes_section ) {
				remove_filter( 'get_terms', [ $this, 'filter_shipping_classes_terms' ] );
				$this->sitepress->switch_lang( $this->sitepress->get_default_language() );
				try {
					$terms = get_terms( $args );
				} finally {
					add_filter( 'get_terms', [ $this, 'filter_shipping_classes_terms' ], 10, 3 );
					$this->sitepress->switch_lang();
				}
			}
		}

		return $terms;
	}

	public function wcml_delete_term( $term, $tt_id, $taxonomy, $deleted_term ) {
		global $wp_taxonomies;

		foreach ( $wp_taxonomies as $key => $taxonomy_obj ) {
			if ( ( in_array( 'product', $taxonomy_obj->object_type ) || in_array( 'product_variation', $taxonomy_obj->object_type ) ) && $key == $taxonomy ) {
				$this->update_terms_translated_status( $taxonomy );
				break;
			}
		}

	}

	public function get_product_terms_filter( $terms, $product_id, $taxonomy, $args ) {

		$language = $this->sitepress->get_language_for_element( $product_id, 'post_' . get_post_type( $product_id ) );

		$is_objects_array = is_object( current( $terms ) );

		$filtered_terms = [];

		foreach ( $terms as $term ) {

			if ( ! $is_objects_array ) {
				$term_obj = get_term_by( 'name', $term, $taxonomy );

				$is_wc_filtering_by_slug = isset( $args['fields'] ) && in_array( $args['fields'], [ 'id=>slug', 'slugs' ] );
				if ( $is_wc_filtering_by_slug || ! $term_obj ) {
					$term_obj = get_term_by( 'slug', $term, $taxonomy );
					$is_slug  = true;
				}
			}

			if ( empty( $term_obj ) ) {
				$filtered_terms[] = $term;
				continue;
			}

			$trnsl_term_id = apply_filters( 'wpml_object_id', $term_obj->term_id, $taxonomy, true, $language );

			if ( $is_objects_array ) {
				$filtered_terms[] = get_term( $trnsl_term_id, $taxonomy );
			} else {
				if ( isset( $is_slug ) ) {
					$filtered_terms[] = get_term( $trnsl_term_id, $taxonomy )->slug;
				} else {
					$filtered_terms[] = ( wp_doing_ajax() && isset( $_POST['action'] ) && in_array(
						$_POST['action'],
						[
							'woocommerce_add_variation',
							'woocommerce_link_all_variations',
						]
					) ) ? strtolower( get_term( $trnsl_term_id, $taxonomy )->name ) : get_term( $trnsl_term_id, $taxonomy )->name;
				}
			}
		}

		return $filtered_terms;
	}

	public function set_flag_to_sync( $taxonomy, $el_id, $language_code ) {
		if ( ! $el_id ) {
			return;
		}

		$elem_details = $this->sitepress->get_element_language_details( $el_id, 'tax_' . $taxonomy );

		if ( ! is_object( $elem_details ) || ! isset( $elem_details->source_language_code ) ) {
			return;
		}

		$this->check_if_sync_term_translation_needed( $el_id, $taxonomy );
	}

	public function check_if_sync_terms_needed() {

		$wcml_settings                                = $this->woocommerce_wpml->get_settings();
		$wcml_settings['sync_variations']             = 0;
		$wcml_settings['sync_product_cat']            = 0;
		$wcml_settings['sync_product_tag']            = 0;
		$wcml_settings['sync_product_shipping_class'] = 0;
		$this->woocommerce_wpml->update_settings( $wcml_settings );

		$taxonomies_to_check = [ WCTaxonomies::TAXONOMY_PRODUCT_CATEGORY, WCTaxonomies::TAXONOMY_PRODUCT_TAG, self::PRODUCT_SHIPPING_CLASS ];

		foreach ( $taxonomies_to_check as $check_taxonomy ) {
			$terms = get_terms(
				$check_taxonomy,
				[ 'hide_empty' => false ]
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( $this->check_if_sync_term_translation_needed( $term->term_taxonomy_id, $check_taxonomy ) ) {
						break;
					}
				}
			}
		}

		$attribute_taxonomies = wc_get_attribute_taxonomies();
		$flag_set             = false;
		foreach ( $attribute_taxonomies as $a ) {

			$terms = get_terms(
				WCTaxonomies::TAXONOMY_PREFIX_ATTRIBUTE . $a->attribute_name,
				[ 'hide_empty' => false ]
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$flag_set = $this->check_if_sync_term_translation_needed( $term->term_taxonomy_id, WCTaxonomies::TAXONOMY_PREFIX_ATTRIBUTE . $a->attribute_name );
					if ( $flag_set ) {
						break;
					}
				}
			}

			if ( $flag_set ) {
				break;
			}
		}

	}

	public function check_if_sync_term_translation_needed( $t_id, $taxonomy ) {

		$wcml_settings = $this->woocommerce_wpml->get_settings();

		$attribute_taxonomies     = wc_get_attribute_taxonomies();
		$attribute_taxonomies_arr = [];
		foreach ( $attribute_taxonomies as $a ) {
			$attribute_taxonomies_arr[] = WCTaxonomies::TAXONOMY_PREFIX_ATTRIBUTE . $a->attribute_name;
		}

		if ( ( isset( $wcml_settings[ 'sync_' . $taxonomy ] ) && $wcml_settings[ 'sync_' . $taxonomy ] ) || ( in_array( $taxonomy, $attribute_taxonomies_arr ) && isset( $wcml_settings['sync_variations'] ) && $wcml_settings['sync_variations'] ) ) {
			return true;
		}

		$translations = $this->wpdb->get_results( $this->wpdb->prepare( "SELECT t2.element_id, t2.source_language_code FROM {$this->wpdb->prefix}icl_translations AS t1 LEFT JOIN {$this->wpdb->prefix}icl_translations AS t2 ON t1.trid = t2.trid WHERE t1.element_id = %d AND t1.element_type = %s ", $t_id, 'tax_' . $taxonomy ) );

		foreach ( $translations as $key => $translation ) {
			if ( is_null( $translation->source_language_code ) ) {
				$original_count = $this->wpdb->get_var( $this->wpdb->prepare( "SELECT count( object_id ) FROM {$this->wpdb->term_relationships} WHERE term_taxonomy_id = %d ", $translation->element_id ) );
				unset( $translations[ $key ] );
			}
		}

		foreach ( $translations as $translation ) {

			$count = $this->wpdb->get_var( $this->wpdb->prepare( "SELECT count( object_id ) FROM {$this->wpdb->term_relationships} WHERE term_taxonomy_id = %d ", $translation->element_id ) );
			if ( isset( $original_count ) && $original_count != $count ) {

				if ( in_array( $taxonomy, [ WCTaxonomies::TAXONOMY_PRODUCT_CATEGORY, WCTaxonomies::TAXONOMY_PRODUCT_TAG, self::PRODUCT_SHIPPING_CLASS ] ) ) {
					$wcml_settings[ 'sync_' . $taxonomy ] = 1;
					$this->woocommerce_wpml->update_settings( $wcml_settings );
					return true;
				}

				if ( in_array( $taxonomy, $attribute_taxonomies_arr ) ) {
					$wcml_settings['sync_variations'] = 1;
					$this->woocommerce_wpml->update_settings( $wcml_settings );
					return true;
				}
			}
		}

	}

	public function get_table_taxonomies( $taxonomies ) {

		foreach ( $taxonomies as $key => $taxonomy ) {
			if ( ! WCTaxonomies::isProductAttribute( $key ) ) {
				unset( $taxonomies[ $key ] );
			}
		}

		return $taxonomies;
	}

	public function get_wc_taxonomies() {

		global $wp_taxonomies;
		$taxonomies = [];

		foreach ( $wp_taxonomies as $key => $taxonomy ) {

			if (
				( in_array( 'product', $taxonomy->object_type ) || in_array( 'product_variation', $taxonomy->object_type ) ) &&
				! in_array( $key, $taxonomies )
			) {

				if ( WCTaxonomies::isProductAttribute( $key ) && ! $this->woocommerce_wpml->attributes->is_translatable_attribute( $key ) ) {
					continue;
				}

				$taxonomies[] = $key;
			}
		}

		return $taxonomies;

	}

	public function has_wc_taxonomies_to_translate() {

		$taxonomies = $this->get_wc_taxonomies();

		$no_tax_to_trnls = false;
		foreach ( $taxonomies as $taxonomy ) {

			$is_fully_translated = 0 === $this->get_untranslated_terms_number( $taxonomy );
			if (
				! $this->is_translatable_wc_taxonomy( $taxonomy ) ||
				$is_fully_translated
			) {
				continue;
			} else {
				$no_tax_to_trnls = true;
			}
		}

		return $no_tax_to_trnls;

	}

	private function getCachedTermLookup( string $key ) {
		$cached = wp_cache_get( $key . '|' . wp_cache_get_last_changed( 'terms' ), self::TERM_LOOKUP_CACHE_GROUP );

		return is_array( $cached ) && array_key_exists( 'data', $cached ) ? $cached : false;
	}

	private function setCachedTermLookup( string $key, $result ) {
		wp_cache_set( $key . '|' . wp_cache_get_last_changed( 'terms' ), [ 'data' => $result ], self::TERM_LOOKUP_CACHE_GROUP );

		return $result;
	}

	public function wcml_get_term_id_by_slug( $taxonomy, $slug ) {
		$slug     = sanitize_title( $slug );
		$cacheKey = "id_by_slug|$taxonomy|$slug";

		$cached = $this->getCachedTermLookup( $cacheKey );
		if ( is_array( $cached ) ) {
			return $cached['data'];
		}

		$result = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT tt.term_id FROM {$this->wpdb->terms} AS t
                        INNER JOIN {$this->wpdb->term_taxonomy} AS tt
                        ON t.term_id = tt.term_id
                        WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1",
				$taxonomy,
				$slug
			)
		);

		return $this->setCachedTermLookup( $cacheKey, $result );
	}

	public function wcml_get_term_by_id( $term_id, $taxonomy ) {
		$cacheKey = "by_id|$term_id|$taxonomy";

		$cached = $this->getCachedTermLookup( $cacheKey );
		if ( is_array( $cached ) ) {
			return $cached['data'];
		}

		$result = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"
                        SELECT * FROM {$this->wpdb->terms} t
                        JOIN {$this->wpdb->term_taxonomy} x
                        ON x.term_id = t.term_id
                        WHERE t.term_id = %d AND x.taxonomy = %s",
				$term_id,
				$taxonomy
			)
		);

		return $this->setCachedTermLookup( $cacheKey, $result );
	}

	public function prefetchTermLookups( string $taxonomy, array $slugs, array $languages ): void {
		$rowsBySlug = [];
		foreach ( array_map( 'sanitize_title', $slugs ) as $slug ) {
			if ( '' !== $slug && ! $this->getCachedTermLookup( "id_by_slug|$taxonomy|$slug" ) ) {
				$rowsBySlug[ $slug ] = [];
			}
		}
		if ( ! $rowsBySlug ) {
			return;
		}

		$wpdb = $this->wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tt.term_taxonomy_id, t.slug FROM {$wpdb->terms} AS t
                        INNER JOIN {$wpdb->term_taxonomy} AS tt ON t.term_id = tt.term_id
                        WHERE tt.taxonomy = %s AND t.slug IN (" . implode( ',', array_fill( 0, count( $rowsBySlug ), '%s' ) ) . ')',
				array_merge( [ $taxonomy ], array_keys( $rowsBySlug ) )
			)
		);
		foreach ( (array) $rows as $row ) {
			if ( ! isset( $rowsBySlug[ $row->slug ] ) ) {
				return;
			}
			$rowsBySlug[ $row->slug ][] = $row;
		}

		$ttids = [];
		foreach ( $rowsBySlug as $slug => $matches ) {
			if ( count( $matches ) < 2 ) {
				$this->setCachedTermLookup( "id_by_slug|$taxonomy|$slug", $matches ? $matches[0]->term_id : null );
			}
			if ( 1 === count( $matches ) ) {
				$ttids[ $matches[0]->term_id ] = (int) $matches[0]->term_taxonomy_id;
			}
		}
		if ( ! $ttids ) {
			return;
		}
		$this->sitepress->term_translations()->prefetch_ids( array_values( $ttids ) );

		$rowsById = [];
		foreach ( array_keys( $ttids ) as $termId ) {
			foreach ( $languages as $language ) {
				$id = (int) apply_filters( 'wpml_object_id', $termId, $taxonomy, true, $language );
				if ( $id && ! $this->getCachedTermLookup( "by_id|$id|$taxonomy" ) ) {
					$rowsById[ $id ] = null;
				}
			}
		}
		if ( ! $rowsById ) {
			return;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->terms} t
                        JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id
                        WHERE x.taxonomy = %s AND t.term_id IN (" . implode( ',', array_fill( 0, count( $rowsById ), '%d' ) ) . ')',
				array_merge( [ $taxonomy ], array_keys( $rowsById ) )
			)
		);
		foreach ( (array) $rows as $row ) {
			$rowsById[ (int) $row->term_id ] = $row;
		}
		foreach ( $rowsById as $id => $row ) {
			$this->setCachedTermLookup( "by_id|$id|$taxonomy", $row );
		}
	}

	public function wcml_get_term_by_taxonomy_id( $term_taxonomy_id, $taxonomy ) {
		$cacheKey = "by_ttid|$term_taxonomy_id|$taxonomy";

		$cached = $this->getCachedTermLookup( $cacheKey );
		if ( is_array( $cached ) ) {
			return $cached['data'];
		}

		$result = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"
                        SELECT * FROM {$this->wpdb->terms} t
                        JOIN {$this->wpdb->term_taxonomy} x
                        ON x.term_id = t.term_id
                        WHERE x.term_taxonomy_id = %d AND x.taxonomy = %s",
				$term_taxonomy_id,
				$taxonomy
			)
		);

		return $this->setCachedTermLookup( $cacheKey, $result );
	}

	public function wcml_get_term_by_slug( $slug, $taxonomy ) {
		$cacheKey = "by_slug|$slug|$taxonomy";

		$cached = $this->getCachedTermLookup( $cacheKey );
		if ( is_array( $cached ) ) {
			return $cached['data'];
		}

		$result = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"
                        SELECT * FROM {$this->wpdb->terms} t
                        JOIN {$this->wpdb->term_taxonomy} x
                        ON x.term_id = t.term_id
                        WHERE t.slug = %s AND x.taxonomy = %s LIMIT 1",
				$slug,
				$taxonomy
			)
		);

		return $this->setCachedTermLookup( $cacheKey, $result );
	}

	public function wcml_get_translated_term( $term_id, $taxonomy, $language ) {

		$tr_id = apply_filters( 'wpml_object_id', $term_id, $taxonomy, false, $language );

		if ( ! is_null( $tr_id ) ) {
			$term_id = $tr_id;
		}

		return $this->wcml_get_term_by_id( $term_id, $taxonomy );
	}

	public function is_translatable_wc_taxonomy( $taxonomy ) {
		if ( in_array( $taxonomy, [ 'product_type', 'product_visibility' ], true ) ) {
			return false;
		}

		return true;
	}

	public function setDefaultCategoryLanguage( $objectId, $terms, $ttIds, $taxonomy, $append ) {
		$this->defaultCategoryProductIds[] = ! $append && 'product_cat' === $taxonomy && ! $ttIds ? (int) $objectId : null;
	}

	public function resetDefaultCategoryLanguage() {
		array_pop( $this->defaultCategoryProductIds );
	}

	public function pre_option_default_product_cat() {
		if ( $this->seedingDefaultCategories ) {
			return false;
		}

		$productId = end( $this->defaultCategoryProductIds );
		$lang      = ( $productId ? $this->sitepress->get_language_for_element( $productId, 'post_product' ) : null )
			?: $this->sitepress->get_current_language();

		$lang          = $lang === 'all' ? $this->sitepress->get_default_language() : $lang;
		$wcml_settings = $this->woocommerce_wpml->get_settings();
		$ttid          = isset( $wcml_settings['default_categories'][ $lang ] ) ? (int) $wcml_settings['default_categories'][ $lang ] : 0;

		if ( $ttid === 0 ) {
			$defaultLang = $this->sitepress->get_default_language();
			$ttid        = isset( $wcml_settings['default_categories'][ $defaultLang ] ) ? (int) $wcml_settings['default_categories'][ $defaultLang ] : 0;
		}

		if ( $ttid === 0 ) {
			return false;
		}

		$cache_key = 'default_product_cat|' . $ttid;
		$cached    = $this->getCachedTermLookup( $cache_key );
		if ( $cached ) {
			return $cached['data'];
		}

		return $this->setCachedTermLookup(
			$cache_key,
			$this->wpdb->get_var(
				$this->wpdb->prepare(
					"SELECT term_id
		                     FROM {$this->wpdb->term_taxonomy}
		                     WHERE term_taxonomy_id= %d
		                     AND taxonomy='product_cat'",
					$ttid
				)
			)
		);
	}

	public function seed_missing_default_categories() {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return;
		}

		$wcml_settings = $this->woocommerce_wpml->get_settings();
		$missing       = array_values(
			array_diff(
				array_map( 'strval', array_keys( (array) $this->sitepress->get_languages( false, true ) ) ),
				array_map( 'strval', array_keys( (array) ( $wcml_settings['default_categories'] ?? [] ) ) )
			)
		);

		if ( $missing ) {
			$this->seed_default_categories( $missing );
		}
	}

	public function seed_missing_default_categories_in_admin() {
		if ( wp_doing_ajax() ) {
			return;
		}

		$this->seed_missing_default_categories();
	}

	private function seed_default_categories( array $language_codes ) {
		$this->seedingDefaultCategories = true;
		try {
			return WCML_Install::insert_default_categories( $language_codes );
		} finally {
			$this->seedingDefaultCategories = false;
		}
	}

	public function update_option_default_product_cat( $oldvalue, $new_value ) {
		$new_value     = $this->wpdb->get_var( $this->wpdb->prepare( "SELECT term_taxonomy_id FROM {$this->wpdb->term_taxonomy} WHERE taxonomy='product_cat' AND term_id=%d", $new_value ) );
		$ttid          = (int) $new_value;
		if ( ! $ttid ) {
			return;
		}

		$translations  = $this->sitepress->get_element_translations( $this->sitepress->get_element_trid( $ttid, 'tax_product_cat' ), 'tax_product_cat' );
		$wcml_settings = $this->woocommerce_wpml->get_settings();

		foreach ( array_keys( $this->sitepress->get_languages( false, true ) ) as $code ) {
			if ( isset( $translations[ $code ] ) ) {
				$wcml_settings['default_categories'][ $code ] = (int) $translations[ $code ]->element_id;
			}
		}

		$this->woocommerce_wpml->update_settings( $wcml_settings );
	}

	public function repoint_default_category_on_translation( $taxonomy, $ttid, $lang ) {
		if ( 'product_cat' !== $taxonomy ) {
			return;
		}

		$wcml_settings = $this->woocommerce_wpml->get_settings();
		$defaultLang   = $this->sitepress->get_default_language();
		if ( ! isset( $wcml_settings['default_categories'][ $defaultLang ] ) ) {
			return;
		}

		$trid        = $this->sitepress->get_element_trid( (int) $ttid, 'tax_product_cat' );
		$defaultTrid = $this->sitepress->get_element_trid( (int) $wcml_settings['default_categories'][ $defaultLang ], 'tax_product_cat' );
		if ( ! $trid || ! $defaultTrid || (int) $trid !== (int) $defaultTrid ) {
			return;
		}

		if ( ! isset( $wcml_settings['default_categories'][ $lang ] ) || (int) $wcml_settings['default_categories'][ $lang ] !== (int) $ttid ) {
			$wcml_settings['default_categories'][ $lang ] = (int) $ttid;
			$this->woocommerce_wpml->update_settings( $wcml_settings );
		}
	}

	public function add_lang_parameter_to_cache_key( $key ) {
		return $key . '-' . $this->sitepress->get_current_language();
	}

	public function flush_term_cache_added_by_wc_and_wcml( $ids, $taxonomy ) {
		if ( 'product_cat' === $taxonomy ) {
			$ids = is_array( $ids ) ? $ids : [ $ids ];

			$clear_ids = [ 0 ];

			foreach ( $ids as $id ) {
				$clear_ids[] = $id;
				$clear_ids   = array_merge( $clear_ids, get_ancestors( $id, 'product_cat', 'taxonomy' ) );
			}

			$clear_ids = array_unique( $clear_ids );

			$lang = apply_filters( 'wpml_current_language', null );

			foreach ( $clear_ids as $id ) {
				wp_cache_delete( "product-category-hierarchy-{$id}-{$lang}", 'product_cat' );
			}
		}
	}

	public static function wpml_is_product_shipping_class_set_as_translated() {
		return apply_filters( 'wpml_is_translated_taxonomy', false, self::PRODUCT_SHIPPING_CLASS );
	}
}
