<?php

use WCML\StringTranslation\RegisteredStringNames;
use WPML\FP\Fns;
use WPML\FP\Lst;
use WPML\FP\Str;

use function WCML\functions\mayShowTranslationToShopper;

class WCML_WC_Strings {

	const DOMAIN_WORDPRESS              = 'WordPress';
	const TAXONOMY_SINGULAR_NAME_PREFIX = 'taxonomy singular name: ';
	const TAXONOMY_GENERAL_NAME_PREFIX  = 'taxonomy general name: ';
	const TAXONOMY_GENERAL_VALUE_PREFIX = 'Product ';
	const TAXONOMY_GENERAL_NAME_MSGID   = 'Product %s';
	const TAXONOMY_GENERAL_NAME_CONTEXT = 'Product Attribute';

	private $translations_from_mo_file = [];
	private $mo_files                  = [];
	private $current_language;

	private $registeredGeneralNames = false;

	private $woocommerce_wpml;
	private $sitepress;
	private $registeredStringNames;

	public $settings = [];

	public function __construct( woocommerce_wpml $woocommerce_wpml, \WPML\Core\ISitePress $sitepress, wpdb $wpdb, ?RegisteredStringNames $registeredStringNames = null ) {
		$this->woocommerce_wpml      = $woocommerce_wpml;
		$this->sitepress             = $sitepress;
		$this->registeredStringNames = $registeredStringNames ?? new RegisteredStringNames( $wpdb );
	}

	public function add_hooks() {

		add_action( 'init', [ $this, 'add_on_init_hooks' ] );
		add_action( 'wpml_st_string_registered', [ $this, 'resetRegisteredGeneralNames' ] );

		foreach ( wc_get_attribute_taxonomies() as $tax ) {
			add_filter(
				'woocommerce_taxonomy_args_' . wc_attribute_taxonomy_name( $tax->attribute_name ),
				function ( $args ) use ( $tax ) {
					if ( $this->is_taxonomy_labels_translation_ajax() ) {
						return $args;
					}

					return $this->translate_attribute_labels( $args, $tax->attribute_label );
				}
			);
		}
	}

	private function is_taxonomy_labels_translation_ajax() {
		if ( ! wp_doing_ajax() || ! isset( $_POST['action'] ) ) {
			return false;
		}

		$action = sanitize_text_field( wp_unslash( $_POST['action'] ) );

		return in_array(
			$action,
			[
				'wpml_get_terms_and_labels_for_taxonomy_table',
				'wpml_tt_save_labels_translation',
				'wpml_tt_change_tax_strings_language',
			],
			true
		);
	}

	public function add_on_init_hooks() {
		global $pagenow;

		$this->current_language = $this->sitepress->get_current_language();
		if ( 'all' === $this->current_language ) {
			$this->current_language = $this->sitepress->get_default_language();
		}

		add_filter( 'woocommerce_attribute_label', Fns::withoutRecursion( Fns::identity(), [ $this, 'translated_attribute_label' ] ), 10, 3 );
		add_filter( 'woocommerce_checkout_product_title', [ $this, 'translated_checkout_product_title' ], 10, 2 );
		add_filter( 'woocommerce_cart_item_name', [ $this, 'translated_cart_item_name' ], -1, 2 );

		if ( is_admin() ) {

			if ( 'edit.php' !== $pagenow && ! wpml_is_ajax() ) {
				add_filter(
					'woocommerce_attribute_taxonomies',
					[
						$this,
						'translate_attribute_taxonomies_labels',
					]
				);
			}
			add_filter( 'woocommerce_json_search_found_product_categories', [ $this, 'translate_found_product_attributes' ], 10, 2 );
			if ( 'options-permalink.php' === $pagenow ) {
				add_filter( 'gettext_with_context', [ $this, 'category_base_in_strings_language' ], 99, 3 );
				add_action( 'admin_footer', [ $this, 'show_custom_url_base_language_requirement' ] );
			}
		}

		add_action(
			'woocommerce_product_options_attributes',
			[
				$this,
				'notice_after_woocommerce_product_options_attributes',
			]
		);

		add_filter( 'woocommerce_get_breadcrumb', [ $this, 'filter_woocommerce_breadcrumbs' ] );
	}

	public function translated_attribute_label( $label, $name, $product_obj = false ) {
		global $product;

		$product_id = false;
		$lang       = $this->sitepress->get_current_language();

		if ( \WCML\Orders\Helper::isOrderEditAdminScreen() ) {
			$lang = $this->sitepress->get_user_admin_language( get_current_user_id(), true );
		}

		if ( is_numeric( $product_obj ) ) {
			$product_id = $product_obj;
		} elseif ( $product_obj && is_object( $product_obj ) ) {
			$product_id = $product_obj->get_id();
		} elseif ( $product && is_object( $product ) ) {
			$product_id = $product->get_id();
		}

		$product_id = apply_filters( 'wcml_translated_attribute_label_product_id', $product_id, $label, $name, $product_obj );

		$name = $this->woocommerce_wpml->attributes->filter_attribute_name(
			$name,
			$product_id,
			apply_filters( 'wcml_sanitize_name_for_translated_attribute_label', true, $name, $label )
		);

		if ( $product_id ) {

			$custom_attr_translation = $this->woocommerce_wpml->attributes->get_attr_label_translations( $product_id, $lang );

			if ( $custom_attr_translation ) {
				if ( isset( $custom_attr_translation[ $name ] ) ) {
					return $custom_attr_translation[ $name ];
				}
			}
		}

		$trnsl_label = apply_filters( 'wpml_translate_single_string', $label, self::DOMAIN_WORDPRESS, self::TAXONOMY_SINGULAR_NAME_PREFIX . $label, $lang );

		if ( $label != $trnsl_label ) {
			return $trnsl_label;
		}

		if ( is_admin() && ! wpml_is_ajax() ) {

			$singular_name   = self::TAXONOMY_SINGULAR_NAME_PREFIX . $label;
			$admin_language  = $this->sitepress->get_user_admin_language( get_current_user_id(), true );
			$string_language = $this->get_string_language( $label, self::DOMAIN_WORDPRESS, $singular_name );

			if ( $admin_language !== $string_language ) {
				$string_id = icl_get_string_id( $label, self::DOMAIN_WORDPRESS, $singular_name );
				$strings   = $string_id ? icl_get_string_translations_by_id( $string_id ) : [];
				if ( isset( $strings[ $admin_language ]['value'] ) ) {
					return $strings[ $admin_language ]['value'];
				}
			} else {
				return $label;
			}
		}

		$trnsl_labels = get_option( 'wcml_custom_attr_translations' );

		if ( ! empty( $trnsl_labels[ $lang ][ $name ] ) ) {
			return $trnsl_labels[ $lang ][ $name ];
		}

		return $label;
	}

	public function translated_cart_item_name( $title, array $values ) {

		if ( $values ) {

			$product_id = $values['variation_id'] ?: $values['product_id'];

			$translated_product_id = apply_filters( 'wpml_object_id', $product_id, 'product', true );
			if ( ! mayShowTranslationToShopper( $product_id, $translated_product_id ) ) {
				$translated_product_id = $product_id;
			}
			$translated_product = wc_get_product( $translated_product_id );
			$translated_title   = $translated_product
				? $translated_product->get_name() . $this->selectedAttributesSuffix( $title, $values )
				: '';

			if ( strstr( $title, '</a>' ) ) {
				$title = sprintf( '<a href="%s">%s</a>', $values['data']->get_permalink( $values ), $translated_title );
			} else {
				$title = $translated_title . '&nbsp;';
			}
		}

		return $title;
	}

	private function selectedAttributesSuffix( $title, array $cartItem ) {
		if ( ! isset( $cartItem['data'] ) || ! $cartItem['data'] instanceof \WC_Product ) {
			return '';
		}

		$composed = wp_strip_all_tags( (string) $title );
		$name     = $cartItem['data']->get_name();

		if ( '' === $name || 0 !== strpos( $composed, $name ) ) {
			return '';
		}

		return substr( $composed, strlen( $name ) );
	}

	public function translated_checkout_product_title( $title, $product ) {

		if ( $product ) {
			$tr_product_id = apply_filters( 'wpml_object_id', $product->get_id(), 'product', true, $this->current_language );
			$title         = get_the_title( $tr_product_id );
		}

		return $title;
	}

	public function translate_default_slug( $translation, $text, $context, $domain ) {

		if ( 'slug' === $context || 'default-slug' === $context ) {
			$wc_slug        = $this->woocommerce_wpml->url_translation->get_woocommerce_product_base();
			$admin_language = is_admin() ? $this->sitepress->get_admin_language() : null;

			$strings_language = $this->get_domain_language( 'woocommerce' );

			if ( $text == $wc_slug && 'woocommerce' === $domain && $strings_language ) {
				$this->sitepress->switch_lang( $strings_language );

				try {
					$translation = _x( $text, 'URL slug', $domain );
				} finally {
					$this->sitepress->switch_lang();
				}

				if ( $admin_language ) {
					$this->sitepress->set_admin_language( $admin_language );
				}
			} else {
				$translation = $text;
			}
		}

		return $translation;

	}


	public function show_custom_url_base_language_requirement() {
		$category_base   = ( $c = get_option( 'category_base' ) ) ? $c : 'category';
		/* translators: Warning under the product-category URL field when it repeats the site's post-category URL part. */
		$category_notice = __( 'You are using the same value as for the regular category base. This is known to create conflicts resulting in urls not working properly.', 'woocommerce-multilingual' );
		?>
		<script>
			if (jQuery('input[name="woocommerce_product_category_slug"]').length && jQuery('input[name="woocommerce_product_category_slug"]').val() == '<?php echo esc_js( $category_base ); ?>') {
				jQuery('input[name="woocommerce_product_category_slug"]').parent().append('<br><i class="icon-warning-sign"><?php echo esc_js( $category_notice ); ?></i>');
			}
		</script>
		<?php

	}

	public function getUrlTranslation() {
		return $this->woocommerce_wpml->url_translation;
	}

	public function category_base_in_strings_language( $text, $original_value, $context ) {
		if ( $context === 'slug' && ( $original_value === 'product-category' || $original_value === 'product-tag' ) ) {
			$text = $original_value;
		}

		return $text;
	}

	public function product_permalink_slug() {
		$permalinks = get_option( 'woocommerce_permalinks' );
		$slug       = empty( $permalinks['product_base'] ) ? 'product' : trim( $permalinks['product_base'], '/' );

		return $slug;
	}

	public function get_domain_language( $domain ) {

		$lang_of_domain = new WPML_Language_Of_Domain( $this->sitepress );
		$domain_lang    = $lang_of_domain->get_language( $domain );

		if ( $domain_lang ) {
			$source_lang = $domain_lang;
		} else {
			$source_lang = \WCML\Utilities\LanguageCode::englishSource( $this->sitepress );
		}

		return $source_lang;
	}

	public function get_string_language( $value, $context, $name = false ) {

		if ( $name !== false ) {

			$string_language = apply_filters( 'wpml_get_string_language', null, $context, $name );

		} else {

			$string_id = icl_get_string_id( $value, $context );

			if ( ! $string_id ) {
				return $this->get_domain_language( $context );
			}

			$string_language = $this->getStringFactory()->find_by_id( $string_id )->get_language();

		}

		if ( ! $string_language ) {
			return $this->get_domain_language( $context );
		}

		return $string_language;

	}

	public function set_string_language( $value, $context, $name, $language ) {

		$string_id = icl_get_string_id( $value, $context, $name );

		if ( $string_id ) {
			$this->getStringFactory()->find_by_id( $string_id )->set_language( $language );
		}
	}

	private function getStringFactory(): WPML_ST_String_Factory {
		return WPML\Container\make( WPML_ST_String_Factory::class );
	}


	public function filter_woocommerce_breadcrumbs( $breadcrumbs ) {

		$current_language = $this->sitepress->get_current_language();
		$default_language = $this->sitepress->get_default_language();

		$woocommerce_shop_page = wc_get_page_id( 'shop' );

		if ( $woocommerce_shop_page ) {

			$is_shop_page_active = get_post_status( $woocommerce_shop_page );

			if ( ( $current_language != $default_language || ! \WCML\Utilities\LanguageCode::isEnglish( $default_language ) ) && $is_shop_page_active === 'publish' ) {

				$shop_page = get_post( $woocommerce_shop_page );

				$trnsl_base = $this->woocommerce_wpml->url_translation->get_base_translation( 'product', $current_language );
				if ( $trnsl_base['translated_base'] === '' ) {
					$trnsl_base['translated_base'] = $trnsl_base['original_value'];
				}

				if ( is_woocommerce() && $shop_page->ID && strstr( $trnsl_base['translated_base'], urldecode( $shop_page->post_name ) ) && get_option( 'page_on_front' ) != $shop_page->ID ) {
					$breadcrumbs_buff = [];
					$i                = 0;

					foreach ( $breadcrumbs as $key => $breadcrumb ) {

						if ( $key === 0 ) {

							if ( isset( $breadcrumbs[1][1] ) && $breadcrumbs[1][1] != get_post_type_archive_link( 'product' ) ) {

								if ( get_home_url() === $breadcrumbs[0][1] ) {
									$breadcrumbs_buff[ $i ] = $breadcrumb;
									$i ++;
								}

								$breadcrumbs_buff[ $i ] = [
									$shop_page->post_title,
									get_post_type_archive_link( 'product' ),
								];
								$i ++;
							}
						}

						if ( ! in_array( $breadcrumb, $breadcrumbs_buff ) ) {
							$breadcrumbs_buff[ $i ] = $breadcrumb;
						}
						$i ++;
					}

					$breadcrumbs = $breadcrumbs_buff;

					$breadcrumbs = array_values( $breadcrumbs );
				}
			}
		}

		return $breadcrumbs;
	}

	public function notice_after_woocommerce_product_options_attributes() {

		if ( isset( $_GET['post'] ) && $this->sitepress->get_default_language() != $this->sitepress->get_current_language() ) {
			$pointerFactory = new WCML\PointerUi\Factory();
			$pointerFactory
				->create( [
					'content'    => sprintf(
						/* translators: %1$s and %2$s are opening and closing HTML link tags */
						esc_html__( 'To translate attributes, go to the %1$sTranslation Dashboard%2$s and send the associated product for translation.', 'woocommerce-multilingual' ),
						'<a href="' . esc_url( \WCML\Utilities\AdminUrl::getWPMLTMDashboardProducts() ) . '">',
						'</a>'
					),
					'selectorId' => 'product_attributes',
					'method'     => 'append',
				] )
				->show();
		}
	}

	public function translate_attribute_taxonomies_labels( $attribute_taxonomies ) {

		foreach ( $attribute_taxonomies as $key => $attribute_taxonomy ) {
			$string_language = $this->get_string_language( $attribute_taxonomy->attribute_label, self::DOMAIN_WORDPRESS, self::TAXONOMY_SINGULAR_NAME_PREFIX . $attribute_taxonomy->attribute_label );

			if ( $this->sitepress->get_current_language() == $string_language ) {
				continue;
			}

			$string_id = icl_get_string_id( $attribute_taxonomy->attribute_label, self::DOMAIN_WORDPRESS, self::TAXONOMY_SINGULAR_NAME_PREFIX . $attribute_taxonomy->attribute_label );
			$strings   = icl_get_string_translations_by_id( $string_id );

			if ( $strings && isset( $strings[ $this->sitepress->get_current_language() ] ) ) {
				$attribute_taxonomies[ $key ]->attribute_label = $strings[ $this->sitepress->get_current_language() ]['value'];
			}
		}

		return $attribute_taxonomies;
	}

	public function translate_found_product_attributes( $found_attributes, $search_text ) {
		$attributes = $this->translate_attribute_taxonomies_labels(
			array_map(
				function( $attribute ) {
					return clone $attribute;
				},
				wc_get_attribute_taxonomies()
			)
		);
		$labels     = array_column( $attributes, 'attribute_label', 'attribute_id' );

		foreach ( $found_attributes as $key => $found_attribute ) {
			if ( isset( $found_attribute['id'], $labels[ $found_attribute['id'] ] ) ) {
				$found_attributes[ $key ]['name'] = $labels[ $found_attribute['id'] ];
			}
		}

		if ( ! $search_text ) {
			return $found_attributes;
		}

		$found_ids = array_column( $found_attributes, 'id' );
		$limit     = filter_input( INPUT_GET, 'limit', FILTER_VALIDATE_INT ) ?: 100;
		foreach ( $attributes as $attribute ) {
			if ( count( $found_attributes ) >= $limit ) {
				break;
			}
			if ( ! in_array( absint( $attribute->attribute_id ), $found_ids, true ) && false !== mb_stripos( $attribute->attribute_label, $search_text ) ) {
				$found_attributes[] = [
					'id'           => absint( $attribute->attribute_id ),
					'name'         => $attribute->attribute_label,
					'slug'         => wc_attribute_taxonomy_name( $attribute->attribute_name ),
					'type'         => $attribute->attribute_type,
					'order_by'     => $attribute->attribute_orderby,
					'has_archives' => ! empty( $attribute->attribute_public ),
				];
			}
		}

		return $found_attributes;
	}

	public function get_translation_from_woocommerce_mo_file( $string, $language, $return_original = true ) {

		$language = $language ?? '';

		$original_string = $string;

		if ( ! isset( $this->translations_from_mo_file[ $original_string ][ $language ] ) ) {

			if ( ! isset( $this->translations_from_mo_file[ $original_string ] ) ) {
				$this->translations_from_mo_file[ $original_string ] = [];
			}

			if ( ! isset( $this->mo_files[ $language ] ) ) {
				$translations = $this->read_woocommerce_translations( $language );
				if ( null === $translations ) {
					return $return_original ? $this->get_original_string( $original_string ) : null;
				}

				$this->mo_files[ $language ] = $translations;
			}

			if ( in_array( $string, [ 'product', 'product-category', 'product-tag' ] ) ) {
				$string = $this->get_msgid_for_mo( $string, 'slug' );
			}

			if ( isset( $this->mo_files[ $language ][ $string ] ) ) {
				$this->translations_from_mo_file[ $original_string ][ $language ] = explode( "\0", (string) $this->mo_files[ $language ][ $string ] )[0];
			} else {
				$this->translations_from_mo_file[ $original_string ][ $language ] = $return_original ? $this->get_original_string( $original_string ) : null;
			}
		}

		return $this->translations_from_mo_file[ $original_string ][ $language ];

	}

	private function read_woocommerce_translations( $language ) {
		$base = WP_LANG_DIR . '/plugins/woocommerce-' . $this->sitepress->get_locale( $language );

		$php_file = $base . '.l10n.php';
		if ( file_exists( $php_file ) ) {
			$data = include $php_file;
			if ( is_array( $data ) && isset( $data['messages'] ) && is_array( $data['messages'] ) ) {
				return $data['messages'];
			}
		}

		$mo_file = $base . '.mo';
		if ( ! file_exists( $mo_file ) ) {
			return null;
		}

		$mo = new MO();
		$mo->import_from_file( $mo_file );

		$translations = [];
		foreach ( $mo->entries as $msgid => $entry ) {
			$translations[ (string) $msgid ] = $entry->translations[0];
		}

		return $translations;
	}

	public function translate_attribute_labels( $args, $attribute_label ) {
		$singular_label = $this->get_translated_string_by_name_and_context( self::DOMAIN_WORDPRESS, self::TAXONOMY_SINGULAR_NAME_PREFIX . $attribute_label, null, $attribute_label );
		if ( $singular_label ) {
			$args['labels']['singular_name'] = $singular_label;
		}

		$general_label = $this->get_translated_general_name( $attribute_label );
		if ( $general_label ) {
			$args['labels']['name'] = $general_label;
		}

		return $args;
	}

	private function get_translated_general_name( $attribute_label ) {
		$registered_names = $this->getRegisteredGeneralNames();
		if ( null === $registered_names ) {
			return false;
		}

		foreach ( $this->get_general_name_candidates( $attribute_label ) as $candidate ) {
			$name = self::TAXONOMY_GENERAL_NAME_PREFIX . $candidate;
			if ( ! isset( $registered_names[ $name ] ) && ! self::isHashedStringName( $name ) ) {
				continue;
			}

			$label = $this->get_translated_string_by_name_and_context( self::DOMAIN_WORDPRESS, $name, null, $candidate );
			if ( $label && $label !== $candidate ) {
				return $label;
			}
		}

		return false;
	}

	private function getRegisteredGeneralNames(): ?array {
		if ( false === $this->registeredGeneralNames ) {
			$names = $this->registeredStringNames->get( self::DOMAIN_WORDPRESS, self::TAXONOMY_GENERAL_NAME_PREFIX );

			$this->registeredGeneralNames = null === $names ? null : array_fill_keys( $names, true );
		}

		return $this->registeredGeneralNames;
	}

	public function resetRegisteredGeneralNames(): void {
		$this->registeredGeneralNames = false;
	}

	private static function isHashedStringName( string $name ): bool {
		return WPML_Displayed_String_Filter::truncate_long_string( $name ) !== $name;
	}

	private function get_general_name_candidates( $attribute_label ) {
		$candidates = [
			self::build_taxonomy_general_name( $attribute_label ),
			$this->build_general_name_in_language( $attribute_label, $this->sitepress->get_default_language() ),
			self::TAXONOMY_GENERAL_VALUE_PREFIX . $attribute_label,
		];

		return array_unique( $candidates );
	}

	private function build_general_name_in_language( $attribute_label, $language ) {
		return sprintf( $this->get_general_name_pattern( $language ), $attribute_label );
	}

	public function get_general_name_pattern( $language ) {
		if ( $this->is_woocommerce_loaded_in( $language ) ) {
			return get_translations_for_domain( 'woocommerce' )->translate( self::TAXONOMY_GENERAL_NAME_MSGID, self::TAXONOMY_GENERAL_NAME_CONTEXT );
		}

		return $this->get_translation_from_woocommerce_mo_file(
			$this->get_msgid_for_mo( self::TAXONOMY_GENERAL_NAME_MSGID, self::TAXONOMY_GENERAL_NAME_CONTEXT ),
			$language
		);
	}

	private function is_woocommerce_loaded_in( $language ) {
		return is_textdomain_loaded( 'woocommerce' ) && determine_locale() === $this->sitepress->get_locale( $language );
	}

	public static function build_taxonomy_general_name( $attribute_label ): string {
		return sprintf( _x( self::TAXONOMY_GENERAL_NAME_MSGID, self::TAXONOMY_GENERAL_NAME_CONTEXT, 'woocommerce' ), $attribute_label );
	}

	public function get_translated_string_by_name_and_context( $context, $name, $language = null, $value = false ) {
		return apply_filters( 'wpml_translate_single_string', $value, $context, $name, $language );
	}

	public function get_msgid_for_mo( $string, $string_context ) {
		return $string_context . self::mo_context_separator() . $string;
	}

	private static function mo_context_separator() {
		return chr( 4 );
	}

	private function get_original_string( $string ) {
		return Lst::last( Str::split( self::mo_context_separator(), $string ) );
	}
}
