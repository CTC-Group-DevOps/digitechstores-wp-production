<?php

namespace WCML\AdminNotices;

use WCML\StandAlone\IStandAloneAction;
use woocommerce_wpml;
use WPML_Notices;

class CurrencySwitcherTemplatesInUploads implements \IWPML_Backend_Action, \IWPML_DIC_Action, IStandAloneAction {

	use CurrencySwitcherNoticeHelpers;

	const NOTICE_ID    = 'wcml-currency-switcher-templates-in-uploads';
	const NOTICE_GROUP = 'wcml-currency-switcher';

	const KNOWN_OPTION = 'wcml_cs_uploads_php_templates';

	private $wcml;

	private $notices;

	private $refreshed = false;

	public function __construct( woocommerce_wpml $wcml, WPML_Notices $notices ) {
		$this->wcml    = $wcml;
		$this->notices = $notices;
	}

	public function add_hooks() {
		add_action( 'admin_init', [ $this, 'checkTemplates' ] );
	}

	public function checkTemplates() {
		if ( ! wcml_is_multi_currency_on() ) {
			$this->removeNotice();

			return;
		}

		$templates = $this->wcml->cs_templates->get_uploads_php_templates();

		$this->refreshWhenATemplateLeftUploads( $templates );

		if ( current_user_can( 'manage_woocommerce' ) ) {
			$this->followMovedTemplates();
		}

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

	private function refreshWhenATemplateLeftUploads( array $templates ) {
		$known = get_option( self::KNOWN_OPTION );
		$now   = array_values( $templates );
		sort( $now );

		if ( ! is_array( $known ) || array_diff( $known, $now ) ) {
			$this->refreshTemplates();
		}

		if ( $known !== $now ) {
			update_option( self::KNOWN_OPTION, $now, false );
		}
	}

	private function refreshTemplates() {
		if ( ! $this->refreshed ) {
			$this->wcml->cs_templates->refresh_templates();
			$this->refreshed = true;
		}
	}

	private function removeNotice() {
		if ( $this->notices->get_notice( self::NOTICE_ID, self::NOTICE_GROUP ) ) {
			$this->notices->remove_notice( self::NOTICE_GROUP, self::NOTICE_ID );
		}
	}

	private function followMovedTemplates() {
		$settings = $this->wcml->get_settings();
		$changed  = false;

		foreach ( (array) ( $settings['currency_switchers'] ?? [] ) as $switcherId => $switcher ) {
			$style = (string) ( $switcher['switcher_style'] ?? '' );

			if ( $this->wcml->cs_templates->get_template( $style ) || ! $this->wcml->cs_templates->is_uploads_slug( $style ) ) {
				continue;
			}

			$moved = $this->wcml->cs_templates->find_moved_from_uploads( $style );

			if ( $moved ) {
				$settings['currency_switchers'][ $switcherId ]['switcher_style'] = $moved;
				$changed = true;
			}
		}

		if ( $changed ) {
			$this->wcml->update_settings( $settings );
			$this->refreshTemplates();
		}
	}

	private function getText( array $templates ) {
		$usedBy = $this->getSwitchersByStyle();

		/* translators: Heading of an admin notice about currency switcher templates in the WordPress uploads folder, which are no longer used. */
		$text  = '<h2>' . esc_html__( 'Currency switcher templates in the uploads folder are not used', 'woocommerce-multilingual' ) . '</h2>';
		/* translators: First paragraph of the admin notice about currency switcher templates in the uploads folder. "template.php" is a file name and stays as it is. */
		$text .= '<p>' . esc_html__( 'For security, WPML Multilingual & Multicurrency for WooCommerce does not run a template.php from the uploads folder. Currency switchers that use these templates show the default dropdown until you move them into your theme:', 'woocommerce-multilingual' ) . '</p>';

		$text .= '<ul>';
		foreach ( $templates as $path => $slug ) {
			$text .= '<li><code>' . esc_html( $this->relativePath( $path ) ) . '</code>';
			if ( isset( $usedBy[ $slug ] ) ) {
				/* translators: %s is a list of currency switchers, e.g. "Product page". */
				$text .= ' – ' . esc_html( sprintf( __( 'used by: %s', 'woocommerce-multilingual' ), implode( ', ', $usedBy[ $slug ] ) ) );
			}
			$text .= '</li>';
		}
		$text .= '</ul>';

		$text .= '<p>' . sprintf(
			/* translators: %1$s is a folder path in the theme. %2$s and %3$s are the opening and closing tags of a link to the documentation. */
			esc_html__( 'Move each folder to %1$s. The switchers then use the moved template. %2$sLearn more%3$s', 'woocommerce-multilingual' ),
			'<code>' . esc_html( $this->relativePath( get_stylesheet_directory() . '/wpml/templates/currency-switchers/' ) ) . '</code>',
			'<a href="' . esc_url( \WCML_Tracking_Link::getWcmlCustomCurrencySwitcherDoc( '#templates-in-the-uploads-folder' ) ) . '" target="_blank" rel="noopener noreferrer">',
			'</a>'
		) . '</p>';

		return $text;
	}

}
