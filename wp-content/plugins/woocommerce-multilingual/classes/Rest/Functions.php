<?php

namespace WCML\Rest;

use WCML\Multicurrency\Analytics\Scope as AnalyticsScope;
use WPML\FP\Obj;
use WPML\FP\Str;

class Functions {

	const STORE_NAMESPACE = 'wc/store/v1';

	public static function isAnalyticsPage() {
		$path = self::getWcAdminPath();

		return null !== $path && 0 === strpos( $path, '/analytics/' );
	}

	public static function isReportPage() {
		$path = self::getWcAdminPath();

		return null !== $path && in_array( $path, AnalyticsScope::getPaths(), true );
	}

	private static function getWcAdminPath() {
		if ( ! is_admin() || 'wc-admin' !== Obj::prop( 'page', $_GET ) ) {
			return null;
		}

		return sanitize_text_field( wp_unslash( (string) Obj::prop( 'path', $_GET ) ) );
	}

	public static function isRestApiRequest() {
		return apply_filters(
			'woocommerce_rest_is_request_to_rest_api',
			self::checkEndpoint( 'wc/v' . self::getApiRequestVersion() . '/' ) || self::isWooCommerceAbilityRequest()
		);
	}

	public static function isWooCommerceAbilityRequest() {
		return self::checkEndpoint( 'wp-abilities/v1/abilities/woocommerce/' );
	}

	public static function isAnalyticsRestRequest() {
		return self::checkEndpoint( 'wc-analytics/' );
	}

	public static function isStoreAPIRequest() {
		return self::checkEndpoint( 'wc/store' );
	}

	public static function isRestRequest() {
		return self::checkEndpoint( '' );
	}

	public static function isReportDataRequest( $report ) {
		return self::checkEndpoint( 'wc-analytics/reports/' . $report );
	}

	public static function getReportExportType( $request ) {
		if ( $request instanceof \WP_REST_Request
			&& preg_match( '#/wc-analytics/reports/([a-z]+)/export/?$#', $request->get_route(), $matches ) ) {
			return $matches[1];
		}

		return null;
	}

	public static function getApiRequestVersion() {

		$version = 0;

		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return $version;
		}

		$restPrefix = trailingslashit( rest_get_url_prefix() );
		if ( preg_match( '@' . preg_quote( $restPrefix, '@' ) . 'wc/v([0-9]+)/@i', $_SERVER['REQUEST_URI'], $matches ) ) {
			$version = intval( $matches[1] );
		}

		return $version;
	}

	private static function checkEndpoint( $endpoint = 'wc/' ) {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		$rest_prefix = trailingslashit( rest_get_url_prefix() );
		return ( false !== stripos( $_SERVER['REQUEST_URI'], $rest_prefix . $endpoint ) );
	}

	public static function getStoreStrippedEndpoint( $request ) {
		$route = trim( $request->get_route(), '/' );

		if ( Str::startsWith( self::STORE_NAMESPACE, $route ) ) {
			return Str::sub( Str::len( trailingslashit( self::STORE_NAMESPACE ) ), $route );
		}

		return null;
	}

}
