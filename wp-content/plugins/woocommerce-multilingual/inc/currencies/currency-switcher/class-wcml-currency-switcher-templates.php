<?php

use WCML\Multicurrency\CurrencySwitcher\CurrencySwitcherComponent;
use WCML\Multicurrency\CurrencySwitcher\CurrencySwitcherTemplateInterface;
use WCML\Multicurrency\CurrencySwitcher\UploadsFolder;
use WCML\Utilities\AdminPages;
use WCML\Utilities\Resources;
use function WPML\Container\make;

class WCML_Currency_Switcher_Templates {
	const CONFIG_FILE = 'config.json';
	const OPTION_NAME = 'wcml_currency_switcher_template_objects';

	const TEMPLATE_FILENAME_LEGACY_TWIG = 'template.twig';

	const FALLBACK_SLUG = 'wcml-dropdown';

	const UPLOADS_PREFIXES_OPTION = 'wcml_cs_uploads_style_prefixes';

	private $uploads_prefixes;

	private $woocommerce_wpml;

	private $wp_api;

	private $uploads_path;

	private $wpml_file;

	private $templates = [];

	private $enqueued_templates = [];

	private $ds = DIRECTORY_SEPARATOR;

	public function __construct( woocommerce_wpml $woocommerce_wpml, WPML_WP_API $wp_api, $wpml_file = null ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->wp_api           = $wp_api;
		$this->wpml_file        = null === $wpml_file ? make( WPML_File::class ) : $wpml_file;
	}

	public function init_hooks() {
		add_action( 'after_setup_theme', [ $this, 'after_setup_theme_action' ] );
		add_action( 'activated_plugin', [ $this, 'activated_plugin_action' ] );
		add_action( 'deactivated_plugin', [ $this, 'activated_plugin_action' ] );
		add_action( 'switch_theme', [ $this, 'activated_plugin_action' ] );
		add_action( 'admin_head', [ $this, 'admin_enqueue_template_resources' ] );

		$wcml_settings = $this->woocommerce_wpml->get_settings();
		if ( $wcml_settings['enable_multi_currency'] === $this->wp_api->constant( 'WCML_MULTI_CURRENCIES_INDEPENDENT' ) ) {
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_template_resources' ] );
		}
	}

	public function after_setup_theme_action() {
		$this->init_available_templates();
	}

	public function activated_plugin_action() {
		delete_option( self::OPTION_NAME );
	}

	public function get_template( $template_slug ) {
		$ret = false;
		if ( array_key_exists( $template_slug, $this->templates ) ) {
			$ret = $this->templates[ $template_slug ];
		}

		return $ret;
	}

	public function get_active_templates( $load_default = false ) {
		$templates     = [];
		$wcml_settings = $this->woocommerce_wpml->get_settings();

		if ( isset( $wcml_settings['currency_switchers'] ) ) {
			foreach ( $wcml_settings['currency_switchers'] as $switcher_id => $switcher ) {
				if ( ! $this->woocommerce_wpml->cs_properties->is_currency_switcher_active( $switcher_id, $wcml_settings ) ) {
					continue;
				}

				foreach ( $this->templates as $key => $template ) {
					if ( $switcher['switcher_style'] === $key && ! isset( $templates[ $key ] ) ) {
						$templates[ $key ] = $template;
					}
				}
			}
		}

		if ( ! $templates && $load_default ) {
			$templates['wcml-dropdown'] = $this->templates['wcml-dropdown'];
		}

		return $templates;
	}

	public function get_templates() {
		$templates = [];

		foreach ( $this->templates as $key => $template ) {

			$template_data = $template->get_template_data();

			if ( isset( $template_data['is_core'] ) && $template_data['is_core'] ) {
				$templates['core'][ $key ] = $template_data;
			} else {
				$templates['custom'][ $key ] = $template_data;
			}
		}

		return $templates;
	}

	private function get_uploads_path() {
		if ( ! $this->uploads_path ) {
			$uploads = wp_upload_dir( null, false );

			if ( !empty( $uploads['basedir'] ) ) {
				$this->uploads_path = $uploads['basedir'];
			}
		}

		return $this->uploads_path;
	}

	private function parse_template_config( $template_path ) {
		$config             = [];
		$configuration_file = $template_path . $this->ds . self::CONFIG_FILE;
		if ( file_exists( $configuration_file ) ) {
			$json_content = file_get_contents( $configuration_file );
			$config       = json_decode( $json_content, true );
		}

		return $config;
	}

	private function init_available_templates() {
		if ( ! AdminPages::isMultiCurrency() ) {
			$this->templates = $this->get_templates_from_transient();
		}

		if ( [] === $this->templates ) {
			$templates = [];

			$templates_paths = $this->scan_template_paths( $this->get_dirs_to_scan() );

			foreach ( $templates_paths as $template_path ) {
				$template_path = $this->wpml_file->fix_dir_separator( $template_path );

				if ( ! $this->is_php_in_uploads( $template_path ) && $this->has_php_template( $template_path ) ) {
					$templates = $this->createCurrencySwitcher( $template_path, $templates, CurrencySwitcherComponent::class );
				}
			}

			update_option( self::OPTION_NAME, $templates );

			$this->set_templates( $templates );
		}
	}

	private function get_dirs_to_scan() {
		$sub_dir = $this->ds . 'templates' . $this->ds . 'currency-switchers';

		$dirs_to_scan = [
			WCML_PLUGIN_PATH . $sub_dir,
			get_template_directory() . $this->ds . 'wpml' . $sub_dir,
			get_stylesheet_directory() . $this->ds . 'wpml' . $sub_dir,
			$this->get_uploads_path() . $this->ds . 'wpml' . $sub_dir,
		];

		return (array) apply_filters( 'wcml_cs_directories_to_scan', $dirs_to_scan );
	}

	private function get_templates_from_transient() {
		$templates = get_option( self::OPTION_NAME );
		if ( $templates && $this->are_template_paths_valid( $templates ) ) {
			return $templates;
		}
		return [];
	}


	private function are_template_paths_valid( $templates ) {
		$paths_are_valid = true;
		foreach ( $templates as $template ) {
			if ( ! $template instanceof CurrencySwitcherComponent ) {
				$paths_are_valid = false;
				break;
			}

			if ( $this->is_php_in_uploads( $this->get_template_dir( $template ) ) ) {
				$paths_are_valid = false;
				break;
			}
		}
		return $paths_are_valid;
	}

	private function is_in_uploads( $path ) {
		return UploadsFolder::contains( $path, (string) $this->get_uploads_path() );
	}

	private function is_php_in_uploads( $template_path ) {
		return $this->is_in_uploads( $template_path . $this->ds . CurrencySwitcherComponent::TEMPLATE_FILENAME );
	}

	private function get_template_dir( $template ) {
		$path = $template->get_template_data()['path'] ?? '';

		return (string) ( is_array( $path ) ? reset( $path ) : $path );
	}

	public function resolve_template( $slug ) {
		$slug     = (string) $slug;
		$template = $this->get_template( $slug );

		if ( $template ) {
			return [ $slug, $template ];
		}

		$moved = $this->get_moved_from_uploads( $slug );

		if ( $moved ) {
			return [ $moved, $this->templates[ $moved ] ];
		}

		if (
			self::FALLBACK_SLUG === $slug
			|| ! array_key_exists( self::FALLBACK_SLUG, $this->templates )
			|| ! apply_filters( 'wcml_cs_fallback_to_core_template', true, $slug )
		) {
			return null;
		}

		return [ self::FALLBACK_SLUG, $this->templates[ self::FALLBACK_SLUG ] ];
	}

	private function get_moved_from_uploads( $slug ) {
		foreach ( $this->get_moved_slug_candidates( $slug ) as $candidate ) {
			$template = $this->get_template( $candidate );

			if ( $template && empty( $template->get_template_data()['is_core'] ) && ! $this->is_php_in_uploads( $this->get_template_dir( $template ) ) ) {
				return $candidate;
			}
		}

		return null;
	}

	public function find_moved_from_uploads( $slug ) {
		$candidates = $this->get_moved_slug_candidates( (string) $slug );

		if ( ! $candidates ) {
			return null;
		}

		foreach ( $this->get_template_folders( false ) as $template_slug ) {
			if ( in_array( $template_slug, $candidates, true ) ) {
				return $template_slug;
			}
		}

		return null;
	}

	public function is_uploads_slug( $slug ) {
		return (bool) $this->get_moved_slug_candidates( (string) $slug );
	}

	private function get_moved_slug_candidates( $slug ) {
		foreach ( $this->get_uploads_prefixes() as $prefix ) {
			if ( 0 === strpos( $slug, $prefix . '-' ) ) {
				$name = substr( $slug, strlen( $prefix ) + 1 );

				return [ sanitize_title_with_dashes( wp_get_theme() . ' - ' . $name ), $name ];
			}
		}

		return [];
	}

	private function get_uploads_prefixes() {
		if ( null === $this->uploads_prefixes ) {
			$stored = get_option( self::UPLOADS_PREFIXES_OPTION );

			if ( ! is_array( $stored ) || ( $stored['version'] ?? '' ) !== WCML_VERSION || ! is_array( $stored['prefixes'] ?? null ) ) {
				$stored = [
					'version'  => WCML_VERSION,
					'prefixes' => $this->read_uploads_translations(),
				];
				update_option( self::UPLOADS_PREFIXES_OPTION, $stored, false );
			}

			$prefixes = array_merge(
				/* translators: Name of the WordPress uploads folder, shown in front of a currency-switcher template's name to say where the template file lives. */
				[ 'uploads', sanitize_title_with_dashes( __( 'Uploads', 'woocommerce-multilingual' ) ) ],
				$stored['prefixes']
			);

			$this->uploads_prefixes = array_values( array_unique( array_filter( array_map( 'strval', $prefixes ) ) ) );
		}

		return $this->uploads_prefixes;
	}

	private function read_uploads_translations() {
		$prefixes = [];

		foreach ( glob( WCML_PLUGIN_PATH . '/locale/woocommerce-multilingual-*.l10n.php' ) ?: [] as $file ) {
			$translations = include $file;
			$translated   = is_array( $translations ) ? ( $translations['messages']['Uploads'] ?? '' ) : '';

			if ( is_string( $translated ) && '' !== $translated ) {
				$prefixes[] = sanitize_title_with_dashes( $translated );
			}
		}

		return $prefixes;
	}

	public function refresh_templates() {
		delete_option( self::OPTION_NAME );
		$this->templates = [];
		$this->init_available_templates();
	}

	public function get_uploads_php_templates() {
		return $this->get_template_folders( true );
	}

	public function get_twig_only_templates() {
		$found = [];

		foreach ( $this->scan_template_paths( $this->get_dirs_to_scan() ) as $template_path ) {
			$template_path = $this->wpml_file->fix_dir_separator( $template_path );

			if ( $this->is_core_template( $template_path ) || $this->has_php_template( $template_path ) ) {
				continue;
			}

			$config = $this->parse_template_config( $template_path );
			$name   = $this->get_unique_name( $config['name'] ?? null, $template_path );

			$found[ $template_path ] = sanitize_title_with_dashes( $name );
		}

		return $found;
	}

	private function get_template_folders( $in_uploads ) {
		$found = [];
		$dirs  = $this->get_dirs_to_scan();

		if ( $in_uploads ) {
			$dirs = array_filter(
				$dirs,
				function ( $dir ) {
					return is_string( $dir ) && $this->is_in_uploads( $dir );
				}
			);
		}

		foreach ( $this->scan_template_paths( $dirs ) as $template_path ) {
			$template_path = $this->wpml_file->fix_dir_separator( $template_path );

			if ( $this->is_core_template( $template_path ) || $this->is_php_in_uploads( $template_path ) !== $in_uploads ) {
				continue;
			}

			if ( $in_uploads && ! file_exists( $template_path . $this->ds . CurrencySwitcherComponent::TEMPLATE_FILENAME ) ) {
				continue;
			}

			$config = $this->parse_template_config( $template_path );
			$name   = $this->get_unique_name( $config['name'] ?? null, $template_path );

			$found[ $template_path ] = sanitize_title_with_dashes( $name );
		}

		return $found;
	}

	private function scan_template_paths( $dirs_to_scan ) {
		$templates_paths = [];

		foreach ( $dirs_to_scan as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$files = scandir( $dir );
			$files = array_diff( $files, [ '..', '.' ] );
			if ( count( $files ) > 0 ) {
				foreach ( $files as $file ) {
					$template_path = $dir . '/' . $file;
					if ( is_dir( $template_path )
						&& $this->is_template_file_exists( $template_path )
						&& file_exists( $template_path . $this->ds . self::CONFIG_FILE )
					) {
						$templates_paths[] = $template_path;
					}
				}
			}
		}

		return $templates_paths;
	}


	private function get_files( $ext, $template_path, $config ): array {
		$resources = [];

		if ( isset( $config[ $ext ] ) ) {
			$config[ $ext ] = is_array( $config[ $ext ] ) ? $config[ $ext ] : [ $config[ $ext ] ];
			foreach ( $config[ $ext ] as $file ) {
				$file        = untrailingslashit( $template_path ) . $this->ds . $file;
				$resources[] = $this->wpml_file->get_uri_from_path( $file );
			}
		} else {
			$search_path = $template_path . $this->ds . '*.' . $ext;

			if ( glob( $search_path ) ) {
				foreach ( glob( $search_path ) as $file ) {
					$resources[] = $this->wpml_file->get_uri_from_path( $file );
				}
			}
		}

		return $resources;
	}

	private function is_core_template( $path ) {
		return strpos( $path, WCML_PLUGIN_PATH ) === 0;
	}

	private function get_unique_name( $name, $path ) {
		if ( is_null( $name ) ) {
			$name = basename( $path );
		}

		if ( strpos( $path, $this->wpml_file->fix_dir_separator( get_template_directory() ) ) === 0 ) {
			$theme = wp_get_theme();
			$name  = $theme . ' - ' . $name;
		} elseif ( strpos( $path, $this->wpml_file->fix_dir_separator( $this->get_uploads_path() ) ) === 0 ) {
			/* translators: Name of the WordPress uploads folder, shown in front of a currency-switcher template's name to say where the template file lives. */
			$name = __( 'Uploads', 'woocommerce-multilingual' ) . ' - ' . $name;
		} elseif (
			strpos( $path, $this->wpml_file->fix_dir_separator( WP_PLUGIN_DIR ) ) === 0
			&& ! $this->is_core_template( $path )
		) {
			$plugin_dir = $this->wpml_file->fix_dir_separator( WP_PLUGIN_DIR );
			$plugin_dir = preg_replace( '#' . preg_quote( $plugin_dir ) . '#', '', $path, 1 );
			$plugin_dir = ltrim( $plugin_dir, $this->ds );
			$plugin_dir = explode( $this->ds, $plugin_dir );

			if ( isset( $plugin_dir[0] ) ) {
				$require = ABSPATH . 'wp-admin' . $this->ds . 'includes' . $this->ds . 'plugin.php';
				require_once $require;
				foreach ( get_plugins() as $slug => $plugin ) {
					if ( strpos( $slug, $plugin_dir[0] ) === 0 ) {
						$name = $plugin['Name'] . ' - ' . $name;
						break;
					}
				}
			} else {
				$name = substr( md5( $path ), 0, 8 ) . ' - ' . $name;
			}
		}

		return $name;
	}

	public function enqueue_template_resources( $templates = false ) {
		if ( ! $templates ) {
			$templates = $this->get_active_templates( true );
		}

		$wcml_settings = $this->woocommerce_wpml->get_settings();

		foreach ( $templates as $slug => $template ) {

			$this->enqueue_template_assets( $slug, $template );

			if ( $template->has_styles() ) {
				$style_handler = $template->get_inline_style_handler();
			}
		}

		if ( $templates ) {
			if ( isset( $wcml_settings['currency_switchers'] ) ) {
				foreach ( $wcml_settings['currency_switchers'] as $key => $switcher_data ) {

					$switcher_template = $switcher_data['switcher_style'];

					if ( ! isset( $templates[ $switcher_template ] ) ) {
						continue;
					}

					$css      = $this->get_color_picket_css( $key, $switcher_data );
					$template = $templates[ $switcher_template ];

					if ( $template->has_styles() ) {
						wp_add_inline_style( $template->get_inline_style_handler(), $css );
					} else {
						echo $this->get_inline_style( $key, $switcher_template, $css );
					}
				}
			}

			if ( ! empty( $wcml_settings['currency_switcher_additional_css'] ) ) {
				$additional_css = $this->sanitize_css( $wcml_settings['currency_switcher_additional_css'] );

				if ( ! empty( $style_handler ) ) {
					wp_add_inline_style( $style_handler, $additional_css );
				} else {
					echo $this->get_inline_style( 'currency_switcher', 'additional_css', $additional_css );
				}
			}
		}
	}

	public function enqueue_template_assets( $slug, $template ) {
		$this->enqueued_templates[] = $slug;

		foreach ( $template->get_scripts() as $k => $url ) {
			wp_enqueue_script( $template->get_resource_handler( $k ), $url, [], Resources::getAssetVersionFromUrl( $url ), true );
		}

		foreach ( $template->get_styles() as $k => $url ) {
			wp_enqueue_style( $template->get_resource_handler( $k ), $url, [], Resources::getAssetVersionFromUrl( $url ) );
		}
	}


	public function maybe_late_enqueue_template( $slug, $template ) {
		if ( ! in_array( $slug, $this->enqueued_templates ) ) {
			$this->enqueue_template_assets( $slug, $template );
		}
	}


	private function sanitize_css( $css ) {
		$css = wp_strip_all_tags( $css );
		$css = preg_replace( '/\s+/S', ' ', trim( $css ) );
		return $css;
	}

	public function admin_enqueue_template_resources() {
		if ( AdminPages::isMultiCurrency() ) {
			$this->enqueue_template_resources( $this->templates );
		}
	}

	public function get_color_picket_css( $switcher_id, $switcher_data ) {
		$css           = '';
		$wrapper_class = '.' . WCML_Currency_Switcher::get_switcher_id_class( $switcher_id ) . '.' . $switcher_data['switcher_style'];

		if ( $switcher_data['color_scheme']['border_normal'] ) {
			$css .= "$wrapper_class, $wrapper_class li, $wrapper_class li li{";
			$css .= 'border-color:' . $switcher_data['color_scheme']['border_normal'] . ' ;';
			$css .= '}';
		}

		if ( $switcher_data['color_scheme']['font_other_normal'] || $switcher_data['color_scheme']['background_other_normal'] ) {
			$css .= $this->getItemSelectors( $wrapper_class, 'li' ) . '{';
			$css .= $switcher_data['color_scheme']['font_other_normal'] ? 'color:' . $switcher_data['color_scheme']['font_other_normal'] . ';' : '';
			$css .= $switcher_data['color_scheme']['background_other_normal'] ? 'background-color:' . $switcher_data['color_scheme']['background_other_normal'] . ';' : '';
			$css .= '}';
		}

		if ( $switcher_data['color_scheme']['font_other_hover'] || $switcher_data['color_scheme']['background_other_hover'] ) {
			$css .= $this->getItemSelectors( $wrapper_class, [ 'li:hover', 'li:focus', 'li:focus-within' ] ) . '{';
			$css .= $switcher_data['color_scheme']['font_other_hover'] ? 'color:' . $switcher_data['color_scheme']['font_other_hover'] . ';' : '';
			$css .= $switcher_data['color_scheme']['background_other_hover'] ? 'background-color:' . $switcher_data['color_scheme']['background_other_hover'] . ';' : '';
			$css .= '}';
		}

		if ( $switcher_data['color_scheme']['font_current_normal'] || $switcher_data['color_scheme']['background_current_normal'] ) {
			$css .= $this->getItemSelectors( $wrapper_class, '.wcml-cs-active-currency' ) . '{';
			$css .= $switcher_data['color_scheme']['font_current_normal'] ? 'color:' . $switcher_data['color_scheme']['font_current_normal'] . ';' : '';
			$css .= $switcher_data['color_scheme']['background_current_normal'] ? 'background-color:' . $switcher_data['color_scheme']['background_current_normal'] . ';' : '';
			$css .= '}';
		}

		if ( $switcher_data['color_scheme']['font_current_hover'] || $switcher_data['color_scheme']['background_current_hover'] ) {
			$css .= $this->getItemSelectors( $wrapper_class, [ '.wcml-cs-active-currency:hover', '.wcml-cs-active-currency:focus', '.wcml-cs-active-currency:focus-within' ] ) . '{';
			$css .= $switcher_data['color_scheme']['font_current_hover'] ? 'color:' . $switcher_data['color_scheme']['font_current_hover'] . ';' : '';
			$css .= $switcher_data['color_scheme']['background_current_hover'] ? 'background-color:' . $switcher_data['color_scheme']['background_current_hover'] . ';' : '';
			$css .= '}';
		}

		return $css;
	}

	private function getItemSelectors( $wrapper_class, $parent_selectors ) {
		$selectors = [];

		foreach ( (array) $parent_selectors as $parent_selector ) {
			$selectors[] = "$wrapper_class $parent_selector>button";
			$selectors[] = "$wrapper_class $parent_selector>a";
		}

		return implode( ', ', $selectors );
	}

	public function get_inline_style( $switcher_id, $switcher_template, $css ) {
		$style_id = 'wcml-cs-inline-styles-' . $switcher_id . '-' . $switcher_template;
		return '<style type="text/css" id="' . $style_id . '">' . $css . '</style>' . PHP_EOL;
	}

	public function set_templates( $templates ) {
		$this->templates = $templates;
	}

	public function check_is_active( $template ) {
		$is_active = false;

		$active_templates = $this->get_active_templates( true );

		foreach ( $active_templates as $template_key => $active_template ) {
			if ( $template === $template_key ) {
				$is_active = true;
				break;
			}
		}

		return $is_active;
	}

	public function get_first_active() {
		return current( array_keys( $this->get_active_templates( true ) ) );
	}

	public function createCurrencySwitcher( string $template_path, array $templates, string $className ): array {
		$tpl    = [];
		$config = $this->parse_template_config( $template_path );

		$tpl['path'] = $template_path;
		$tpl['name'] = $config['name'] ?? null;
		$tpl['name'] = $this->get_unique_name( $tpl['name'], $template_path );
		$tpl['slug'] = sanitize_title_with_dashes( $tpl['name'] );
		$tpl['css']  = $this->get_files( 'css', $template_path, $config );
		$tpl['js']   = $this->get_files( 'js', $template_path, $config );

		if ( $this->is_core_template( $template_path ) ) {
			$tpl['is_core'] = true;
			$tpl['slug']    = $config['slug'] ?? $tpl['slug'];
		}

		$currencySwitcher = new $className( $tpl );

		if ( $currencySwitcher instanceof CurrencySwitcherTemplateInterface ) {
			$templates[ $tpl['slug'] ] = $currencySwitcher;

			return $templates;
		}

		throw new \RuntimeException( 'Currency switcher template must implement WCML\Multicurrency\CurrencySwitcher\CurrencySwitcherTemplateInterface' );
	}

	private function is_template_file_exists( string $template_path ): bool {
		return $this->has_php_template( $template_path )
			|| file_exists( $template_path . $this->ds . self::TEMPLATE_FILENAME_LEGACY_TWIG );
	}

	private function has_php_template( string $template_path ): bool {
		return file_exists( $template_path . $this->ds . CurrencySwitcherComponent::TEMPLATE_FILENAME );
	}
}
