<?php

namespace WCML\Multicurrency\CurrencySwitcher;

use WCML\Utilities\Resources;

class CurrencySwitcherComponent implements CurrencySwitcherTemplateInterface {
	const TEMPLATE_FILENAME = 'template.php';

	private $templateSetup;

	private $templatePaths = [];

	private $prefix = 'wcml-cs-';

	private $model;

	private ?\WPML_WP_API $wp_api = null;

	public function __construct( $templateSetup ) {
		$this->templateSetup = $this->formatTemplateSetupData( $templateSetup );
		$this->initTemplateBaseDir();
	}

	protected function initTemplateBaseDir() {
		$this->templatePaths = (array) $this->templateSetup['path'];
	}

	private function formatTemplateSetupData( array $templateSetup ): array {
		foreach ( [ 'path', 'js', 'css' ] as $k ) {
			$templateSetup[ $k ] = $templateSetup[ $k ] ?? [];
			$templateSetup[ $k ] = is_array( $templateSetup[ $k ] ) ? $templateSetup[ $k ] : [ $templateSetup[ $k ] ];
		}

		return $templateSetup;
	}

	public function get_template() {
		return self::TEMPLATE_FILENAME;
	}

	public function set_model( $model ) {
		$this->model = is_array( $model ) ? $model : [ $model ];
	}

	public function get_view() {
		return $this->renderUsingPHPTemplate();
	}

	public static function getFormattedPrice( string $currency, string $format ): string {
		$currencies = get_woocommerce_currencies();

		return str_replace(
			[ '%name%', '%symbol%', '%code%' ],
			[ $currencies[ $currency ] ?? $currency, get_woocommerce_currency_symbol( $currency ), $currency ],
			$format
		);
	}

	public function has_styles(): bool {
		return ! empty( $this->templateSetup['css'] );
	}

	public function get_inline_style_handler() {
		$count = count( $this->templateSetup['css'] );

		return $count > 0 ? $this->get_resource_handler( $count - 1 ) : null;
	}

	public function get_scripts( bool $withVersion = false ): array {
		return $withVersion
			? array_map( [ self::class, 'addResourceVersion' ], $this->templateSetup['js'] )
			: $this->templateSetup['js'];
	}

	public function get_styles( bool $withVersion = false ): array {
		return $withVersion
			? array_map( [ self::class, 'addResourceVersion' ], $this->templateSetup['css'] )
			: $this->templateSetup['css'];
	}

	public static function addResourceVersion( $url ): string {
		return $url . '?ver=' . Resources::getAssetVersionFromUrl( $url );
	}

	public function get_resource_handler( string $index ): string {
		$slug   = $this->templateSetup['slug'] ?? '';
		$prefix = $this->is_core() ? '' : $this->prefix;

		return $prefix . $slug . '-' . $index;
	}

	public function is_core(): bool {
		return isset( $this->templateSetup['is_core'] ) ? (bool) $this->templateSetup['is_core'] : false;
	}

	public function get_template_data(): array {
		return $this->templateSetup;
	}

	private function renderUsingPHPTemplate(): string {
		$template = $this->get_template();
		$model    = is_array( $this->model ) ? $this->model : [];

		foreach ( $this->templatePaths as $template_path ) {
			$template_file = $template_path . DIRECTORY_SEPARATOR . $template;
			if ( file_exists( $template_file ) ) {
				if ( UploadsFolder::contains( $template_file ) ) {
					$this->getWPML_WP_APIInstance()->error_log( 'WCML: the currency switcher template ' . $template_file . ' is in the uploads folder and was not run. Move its folder into your theme.' );

					return '';
				}

				extract( $model );

				ob_start();
				require $template_file;
				$output = ob_get_contents();
				ob_end_clean();

				if ( false === $output ) {
					return '';
				}

				return $output;
			}
		}

		return '';
	}

	protected function getWPML_WP_APIInstance(): \WPML_WP_API {
		if ( ! ( $this->wp_api instanceof \WPML_WP_API ) ) {
			$this->wp_api = new \WPML_WP_API();
		}

		return $this->wp_api;
	}
}
