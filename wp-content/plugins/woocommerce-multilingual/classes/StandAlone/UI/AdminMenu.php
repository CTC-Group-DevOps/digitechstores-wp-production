<?php

namespace WCML\StandAlone\UI;

use WCML\Utilities\AdminPages;
use WCML\Utilities\AdminUrl;
use WCML_Admin_Menus;
use WCML_Multi_Currency_UI;
use WPML\Core\ISitePress;
use WCML\StandAlone\NullSitePress;
use SitePress;
use woocommerce_wpml;
use WPML\FP\Str;

class AdminMenu extends \WCML_Menu_Wrap_Base {

	private $sitepress;

	public function __construct( ISitePress $sitepress, $woocommerce_wpml ) {
		parent::__construct( $woocommerce_wpml );

		$this->sitepress = $sitepress;
	}

	protected function get_child_model() {
		$current_tab = AdminPages::getTabToDisplay();

		$model = [
			'strings'       => [
				'title' => WCML_Admin_Menus::getWcmlLabel(),
			],
			'is_standalone' => true,
			'menu'          => [
				AdminUrl::TAB_MULTILINGUAL => [
					/* translators: Tab title of the plugin's screen that lists what is translated. Adjective used as a name. */
					'title'  => __( 'Multilingual', 'woocommerce-multilingual' ),
					'active' => AdminUrl::TAB_MULTILINGUAL_STANDALONE === $current_tab ? 'nav-tab-active' : '',
					'url'    => \WCML\Utilities\AdminUrl::getMultilingualTab(),
				],
				'multi_currency'           => [
					/* translators: Tab title and heading of the plugin's screen for currencies. One word, the name of the feature. */
					'name'   => __( 'Multicurrency', 'woocommerce-multilingual' ),
					'active' => AdminUrl::TAB_MULTILINGUAL_STANDALONE !== $current_tab ? 'nav-tab-active' : '',
					'url'    => \WCML\Utilities\AdminUrl::getMultiCurrencyTab(),
				],
			],
			'show_content'  => $this->get_current_menu_content( $current_tab ),
		];

		return $model;
	}

	protected function get_current_menu_content( $current_tab ) {
		switch ( $current_tab ) {
			case AdminUrl::TAB_MULTILINGUAL_STANDALONE:
				$inP       = Str::wrap( '<p>', '</p>' );
				$inWrapper = Str::wrap( '<div class="wcml-banner">', '</div>' );

				$content   = '';
				$wrapLink  = function( $text, $url, $isExternal = true ) {
					$attrs = $isExternal ? ' target="_blank" class="wpml-external-link" ' : '';
					return sprintf( $text, '<a href="' . $url . '"' . $attrs . '">', '</a>' );
				};

				/* translators: %1$s and %2$s are opening and closing HTML link tags */
				$content .= $inP( $wrapLink( esc_html__( 'To run your store in multiple languages, you need to use the %1$sWPML plugin%2$s.', 'woocommerce-multilingual' ), \WCML_Tracking_Link::getWpmlHome( true ) ) );

				$content .= $inP(
					/* translators: %1$s and %2$s are opening and closing HTML link tags */
					$wrapLink( esc_html__( 'If you have it already, install and activate it. Otherwise, %1$sbuy WPML%2$s.', 'woocommerce-multilingual' ), \WCML_Tracking_Link::getWpmlPurchase( true ) )
					/* translators: Second half of the notice shown when WPML is missing; "Multilingual CMS" and "Multilingual Agency" are the names of WPML accounts and stay in English. */
					. ' ' . esc_html__( 'You will need either the Multilingual CMS or Multilingual Agency package to use WPML with WooCommerce.', 'woocommerce-multilingual' )
				);

				$content .= $inP(
					$wrapLink(
						/* translators: %1$s and %2$s are opening and closing HTML link tags */
						esc_html__( 'You can still use the %1$smulticurrency features%2$s without buying anything.', 'woocommerce-multilingual' ),
						\WCML\Utilities\AdminUrl::getMultiCurrencyTab(),
						false
					)
				);

				$content = $inWrapper( $content );

				return function () use ( $content ) {
					echo wp_kses_post( $content );
				};

			case AdminUrl::TAB_MULTICURRENCY:
			default:
				if ( current_user_can( 'wpml_operate_woocommerce_multilingual' ) ) {
					return [ new WCML_Multi_Currency_UI( $this->woocommerce_wpml, $this->sitepress ), 'show' ];
				}

				return function () {};
		}
	}

}
