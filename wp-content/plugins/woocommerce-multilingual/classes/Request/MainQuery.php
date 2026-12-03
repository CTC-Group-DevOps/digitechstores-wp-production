<?php

namespace WCML\Request;

use WCML\Rest\Functions;

final class MainQuery {

	const PRIORITY_AS_SOON_AS_404_IS_KNOWN = 0;

	const STATIC_FILE_EXTENSIONS = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp', 'css', 'js', 'mjs', 'map', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp4', 'webm', 'mp3', 'wav', 'pdf', 'zip' ];

	public static function isPending(): bool {
		return ! did_action( 'wp' )
			&& ! is_admin()
			&& ! wp_doing_ajax()
			&& ! wp_doing_cron()
			&& ! ( defined( 'WP_CLI' ) && WP_CLI )
			&& ! self::isRest();
	}

	public static function isNotFound(): bool {
		return did_action( 'wp' ) && is_404();
	}

	public static function isWooCommerceAjax(): bool {
		return null !== filter_input( INPUT_GET, 'wc-ajax' );
	}

	public static function isBackgroundRequest(): bool {
		return self::isWooCommerceAjax() || self::isStaticFileRequest() || self::isActionSchedulerRunner();
	}

	public static function isActionSchedulerRunner(): bool {
		return wp_doing_ajax() && 'as_async_request_queue_runner' === filter_input( INPUT_GET, 'action' );
	}

	public static function isCurrencySwitchRequest(): bool {
		return wp_doing_ajax() && \WCML_Multi_Currency::SWITCH_CURRENCY_ACTION === filter_input( INPUT_POST, 'action' );
	}

	public static function isStaticFileRequest(): bool {
		$path = (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
		if ( '' === $path ) {
			return false;
		}

		$uploadsPath = untrailingslashit( (string) wp_parse_url( wp_get_upload_dir()['baseurl'] ?? '', PHP_URL_PATH ) );
		if ( '' !== $uploadsPath && 0 === strpos( $path, $uploadsPath . '/' ) ) {
			return true;
		}

		return in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::STATIC_FILE_EXTENSIONS, true );
	}

	private static function isRest(): bool {
		$route = filter_input( INPUT_GET, 'rest_route' );

		return ( is_string( $route ) && '' !== $route ) || Functions::isRestRequest();
	}
}
