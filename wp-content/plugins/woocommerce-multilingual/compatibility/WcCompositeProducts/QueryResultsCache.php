<?php

namespace WCML\Compatibility\WcCompositeProducts;

class QueryResultsCache implements \IWPML_Action {

	const TRANSIENT_PREFIX = 'wc_cp_query_results_';

	private $sitepress;

	private $hookedCompositeIds = [];

	public function __construct( \SitePress $sitepress ) {
		$this->sitepress = $sitepress;
	}

	public function add_hooks() {
		add_filter( 'woocommerce_composite_component_options_query_args', [ $this, 'addTransientHooks' ], 10, 3 );
		add_action( 'woocommerce_delete_product_transients', [ $this, 'deleteLanguageCopies' ] );
	}

	public function addTransientHooks( $args, $queryArgs, $componentData ) {
		$compositeId = isset( $componentData['composite_id'] ) ? (int) $componentData['composite_id'] : 0;

		if ( $compositeId && ! isset( $this->hookedCompositeIds[ $compositeId ] ) ) {
			$this->hookedCompositeIds[ $compositeId ] = true;

			$transient = self::TRANSIENT_PREFIX . $compositeId;
			add_filter( 'pre_transient_' . $transient, [ $this, 'getLanguageCopy' ], 10, 2 );
			add_action( 'set_transient_' . $transient, [ $this, 'setLanguageCopy' ], 10, 3 );
		}

		return $args;
	}

	public function getLanguageCopy( $value, $transient ) {
		$copy = get_transient( $this->getCopyName( $transient, $this->sitepress->get_current_language() ) );

		return is_array( $copy ) ? $copy : [];
	}

	public function setLanguageCopy( $value, $expiration, $transient ) {
		set_transient( $this->getCopyName( $transient, $this->sitepress->get_current_language() ), $value, $expiration );
		delete_transient( $transient );
	}

	public function deleteLanguageCopies( $postId ) {
		$postId = (int) $postId;

		if ( ! $postId ) {
			return;
		}

		$languages   = array_keys( $this->sitepress->get_active_languages() );
		$languages[] = 'all';

		foreach ( $languages as $language ) {
			delete_transient( $this->getCopyName( self::TRANSIENT_PREFIX . $postId, $language ) );
		}
	}

	private function getCopyName( $transient, $language ) {
		return $transient . '_' . $language;
	}
}
