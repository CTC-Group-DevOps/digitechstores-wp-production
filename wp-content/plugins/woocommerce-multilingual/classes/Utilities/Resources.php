<?php

namespace WCML\Utilities;

use function WPML\FP\partial;

class Resources {

	const APP_SCRIPT = '/dist/js/%s/app.js';

	public static function enqueueApp( $app ) {
		return partial( [ '\WPML\LIB\WP\App\Resources', 'enqueue' ],
			$app, WCML_PLUGIN_URL, WCML_PLUGIN_PATH, self::getAppVersion( $app ), 'woocommerce-multilingual'
		);
	}

	public static function getAppSrc( $app ) {
		return WCML_PLUGIN_URL . sprintf( self::APP_SCRIPT, $app );
	}

	public static function getAppUrl( $app ) {
		return add_query_arg( 'ver', self::getAppVersion( $app ), self::getAppSrc( $app ) );
	}

	public static function getAppVersion( $app ) {
		return self::getAssetVersion( sprintf( self::APP_SCRIPT, $app ) );
	}

	public static function getAssetVersion( $path ) {
		$file  = WCML_PLUGIN_PATH . $path;
		$mtime = is_readable( $file ) ? filemtime( $file ) : false;

		return $mtime ? (string) $mtime : WCML_VERSION;
	}

	public static function getAssetVersionFromUrl( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = (string) wp_parse_url( WCML_PLUGIN_URL, PHP_URL_PATH );

		return $base && 0 === strpos( $path, $base . '/' )
			? self::getAssetVersion( substr( $path, strlen( $base ) ) )
			: WCML_VERSION;
	}
}
