<?php

namespace WCML\StandAlone;

use WCML\Utilities\AdminPages;
use WCML\Utilities\Resources;

class DependencyAssets {

	private $dependencyBaseUrl;

	public function __construct( $dependencyBaseUrl ) {
		$this->dependencyBaseUrl = $dependencyBaseUrl;
	}

	public function add_hooks() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	public function enqueue() {
		$this->registerScript( 'wpml-scripts', '/res/js/scripts.js' );
		wp_add_inline_script( 'wpml-scripts', "var icl_ajxloaderimg_src = '" . esc_url( $this->dependencyBaseUrl . '/res/img/ajax-loader.gif' ) . "';", 'before' );
		$this->registerStyle( 'wpml-styles', '/res/css/style.css' );
		$this->registerStyle( 'otgs-dialogs', '/res/css/otgs-dialogs.css', [ 'wp-jquery-ui-dialog' ] );
		$this->registerStyle( 'wpml-dialog', '/res/css/dialog.css', [ 'otgs-dialogs' ] );

		if ( AdminPages::isMultiCurrency() || AdminPages::isTab( AdminPages::TAB_MULTILINGUAL_STANDALONE ) || AdminPages::isTab( AdminPages::TAB_MULTILINGUAL ) || AdminPages::isPage( 'wc-reports' ) ) {
			wp_enqueue_script( 'wpml-scripts' );

			wp_enqueue_style( 'wpml-styles' );
			wp_enqueue_style( 'wpml-dialog' );

			wp_enqueue_style( \OTGS_Assets_Handles::SWITCHER );
			wp_enqueue_script( \OTGS_Assets_Handles::SWITCHER );
			wp_enqueue_style( \OTGS_Assets_Handles::POPOVER_TOOLTIP );
			wp_enqueue_script( \OTGS_Assets_Handles::POPOVER_TOOLTIP );

			wp_enqueue_style( \OTGS_ASSETS_ICONS_STYLES );
			wp_enqueue_style( 'otgs-icons' );
		}
	}

	private function registerScript( string $handle, string $path, array $deps = [] ) {
		$src = $this->dependencyBaseUrl . $path;
		wp_register_script( $handle, $src, $deps, Resources::getAssetVersionFromUrl( $src ) );
	}

	private function registerStyle( string $handle, string $path, array $deps = [] ) {
		$src = $this->dependencyBaseUrl . $path;
		wp_register_style( $handle, $src, $deps, Resources::getAssetVersionFromUrl( $src ) );
	}
}
