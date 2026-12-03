<?php

namespace WCML\AdminNotices;

trait CurrencySwitcherNoticeHelpers {

	private function getSwitchersByStyle() {
		global $wp_registered_sidebars;

		$settings = $this->wcml->get_settings();
		$byStyle  = [];

		foreach ( (array) ( $settings['currency_switchers'] ?? [] ) as $switcherId => $switcher ) {
			if ( empty( $switcher['switcher_style'] ) ) {
				continue;
			}

			if ( 'product' === $switcherId ) {
				/* translators: Name of the currency switcher WooCommerce Multilingual adds to product pages. */
				$name = __( 'Product page', 'woocommerce-multilingual' );
			} else {
				$name = $wp_registered_sidebars[ $switcherId ]['name'] ?? (string) $switcherId;
			}

			$byStyle[ $switcher['switcher_style'] ][] = $name;
		}

		return $byStyle;
	}

	private function relativePath( string $path ): string {
		$path = wp_normalize_path( $path );
		$root = trailingslashit( wp_normalize_path( dirname( WP_CONTENT_DIR ) ) );

		return 0 === strpos( $path, $root ) ? substr( $path, strlen( $root ) ) : $path;
	}
}
