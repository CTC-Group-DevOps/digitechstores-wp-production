<?php

namespace WCML\AdminNotices;

use WCML\Compatibility\WcSubscriptions\Factory;
use WCML\Utilities\AdminUrl;
use WPML_Notices;

class LegacySubscriptionsOnV9 implements \IWPML_Backend_Action, \IWPML_DIC_Action {

	const NOTICE_ID = 'wcml-legacy-subscriptions-on-v9';

	private $notices;

	public function __construct( WPML_Notices $notices ) {
		$this->notices = $notices;
	}

	public function add_hooks() {
		add_action( 'admin_init', [ $this, 'initNotice' ] );
	}

	public function initNotice() {
		$notice      = $this->notices->get_notice( self::NOTICE_ID );
		$needsNotice = $this->legacySubscriptionsHiddenOnV9();

		if ( $needsNotice && ! $notice ) {
			$this->addNotice();
		} elseif ( ! $needsNotice && $notice ) {
			$this->removeNotice();
		}
	}

	private function legacySubscriptionsHiddenOnV9() {
		return Factory::isV9ModelAvailable()
			&& ! Factory::legacyProductTypesEnabled()
			&& $this->hasLegacySubscriptionProducts();
	}

	private function hasLegacySubscriptionProducts() {
		$products = get_posts( [
			'post_type'      => 'product',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
			'tax_query'      => [
				[
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => [ 'subscription', 'variable-subscription' ],
				],
			],
		] );

		return ! empty( $products );
	}

	private function addNotice() {
		$text  = '<h2>' . esc_html__( 'Your subscription products are hidden from the shop', 'woocommerce-multilingual' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'This site has Simple subscription or Variable subscription products. WooCommerce Subscriptions 9 hides them from your shop while those product types are turned off. Their data and translations are safe. To sell them again, turn the product types on under Subscription product creation in the subscription settings.', 'woocommerce-multilingual' ) . '</p>';
		$text .= sprintf(
			'<a href="%s">%s</a>',
			AdminUrl::getWooSubscriptionsTab(),
			esc_html__( 'Open subscription settings', 'woocommerce-multilingual' )
		);

		$notice = $this->notices->create_notice( self::NOTICE_ID, $text );
		$notice->set_css_class_types( 'notice-warning' );
		$notice->set_restrict_to_screen_ids( RestrictedScreens::get() );
		$notice->set_dismissible( false );

		$this->notices->add_notice( $notice );
	}

	private function removeNotice() {
		$notice = $this->notices->get_notice( self::NOTICE_ID );
		$this->notices->remove_notice( $notice->get_group(), $notice->get_id() );
	}
}
