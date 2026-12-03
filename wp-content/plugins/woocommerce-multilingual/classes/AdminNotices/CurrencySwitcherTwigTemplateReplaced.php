<?php

namespace WCML\AdminNotices;

use WCML\StandAlone\IStandAloneAction;
use woocommerce_wpml;
use WPML_Notices;

class CurrencySwitcherTwigTemplateReplaced implements \IWPML_Backend_Action, \IWPML_DIC_Action, IStandAloneAction {

	use CurrencySwitcherNoticeHelpers;

	const NOTICE_ID    = 'wcml-currency-switcher-twig-template-replaced';
	const NOTICE_GROUP = 'wcml-currency-switcher';

	private $wcml;

	private $notices;

	public function __construct( woocommerce_wpml $wcml, WPML_Notices $notices ) {
		$this->wcml    = $wcml;
		$this->notices = $notices;
	}

	public function add_hooks() {
		add_action( 'admin_init', [ $this, 'checkTemplates' ] );
	}

	public function checkTemplates() {
		$templates = wcml_is_multi_currency_on() ? $this->getTemplatesInUse() : [];

		if ( ! $templates ) {
			$this->removeNotice();

			return;
		}

		$notice = $this->notices->create_notice( self::NOTICE_ID, $this->getText( $templates ), self::NOTICE_GROUP );
		$notice->set_css_class_types( 'notice-warning' );
		$notice->set_restrict_to_screen_ids( RestrictedScreens::get() );
		$notice->add_capability_check( [ 'manage_woocommerce' ] );
		$notice->set_dismissible( true );

		$this->notices->add_notice( $notice );
	}

	private function getTemplatesInUse() {
		$unserved = array_filter(
			$this->getSwitchersByStyle(),
			function ( $style ) {
				return ! $this->wcml->cs_templates->get_template( $style );
			},
			ARRAY_FILTER_USE_KEY
		);

		if ( ! $unserved ) {
			return [];
		}

		$inUse = [];

		foreach ( $this->wcml->cs_templates->get_twig_only_templates() as $path => $slug ) {
			if ( isset( $unserved[ $slug ] ) ) {
				$inUse[ $path ] = $unserved[ $slug ];
			}
		}

		return $inUse;
	}

	private function removeNotice() {
		if ( $this->notices->get_notice( self::NOTICE_ID, self::NOTICE_GROUP ) ) {
			$this->notices->remove_notice( self::NOTICE_GROUP, self::NOTICE_ID );
		}
	}

	private function getText( array $templates ) {
		/* translators: Heading of an admin notice: a custom currency switcher template was replaced by the built-in one. */
		$text  = '<h2>' . esc_html__( 'Your custom currency switcher template was replaced', 'woocommerce-multilingual' ) . '</h2>';
		/* translators: First paragraph of the admin notice about Twig currency switcher templates. "Twig" is a template technology and stays in English. */
		$text .= '<p>' . esc_html__( 'WPML Multilingual & Multicurrency for WooCommerce 5.9 no longer runs Twig templates. These currency switchers show the built-in dropdown instead of your template:', 'woocommerce-multilingual' ) . '</p>';

		$text .= '<ul>';
		foreach ( $templates as $path => $switchers ) {
			$text .= '<li><code>' . esc_html( $this->relativePath( $path ) ) . '</code> – '
				/* translators: %s is a list of currency switchers, e.g. "Product page". */
				. esc_html( sprintf( __( 'used by: %s', 'woocommerce-multilingual' ), implode( ', ', $switchers ) ) )
				. '</li>';
		}
		$text .= '</ul>';

		$text .= '<p>' . sprintf(
			/* translators: %1$s is a folder path in the theme. %2$s and %3$s are the opening and closing tags of a link to the documentation; %4$s and %5$s the same for a link to the multi-currency settings. */
			esc_html__( 'Rebuild the template as template.php in %1$s (%2$sLearn more%3$s), or pick another style on the %4$smulti-currency page%5$s.', 'woocommerce-multilingual' ),
			'<code>' . esc_html( $this->relativePath( get_stylesheet_directory() . '/wpml/templates/currency-switchers/' ) ) . '</code>',
			'<a href="' . esc_url( \WCML_Tracking_Link::getWcmlCustomCurrencySwitcherDoc() ) . '" target="_blank" rel="noopener noreferrer">',
			'</a>',
			'<a href="' . esc_url( \WCML\Utilities\AdminUrl::getMultiCurrencyTab( 'currency-switcher-product' ) ) . '">',
			'</a>'
		) . '</p>';

		return $text;
	}
}
