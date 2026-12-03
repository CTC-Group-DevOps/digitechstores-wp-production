<?php

namespace WCML\Reports\Orders;

use WCML\Reports\Language\Names;
use WCML\Utilities\Resources;
use WCML\Rest\Functions;

class Hooks implements \IWPML_Backend_Action {

	public function add_hooks() {
		if ( Functions::isAnalyticsPage() ) {
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAssets' ] );
		}
	}

	public function enqueueAssets() {
		$enqueue = Resources::enqueueApp( 'reportsOrders' );

		$enqueue(
			[
				'name' => 'wcmlReports',
				'data' => [
					'strings'       => [
						/* translators: Language of an order or a product, in the WooCommerce analytics reports and their exported files. Used as a column heading and as the label of the language filter. Noun. */
						'languageLabel' => __( 'Language', 'woocommerce-multilingual' ),
					],
					'languageNames' => Names::get(),
				],
			]
		);
	}

}
