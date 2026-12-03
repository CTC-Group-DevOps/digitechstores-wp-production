<?php

namespace WCML\Coupons;

class AdminRestrictionsHooks implements \IWPML_Backend_Action {

	const FIELDS = [
		'product_categories'         => 'product_cat',
		'exclude_product_categories' => 'product_cat',
		'product_brands'             => 'product_brand',
		'exclude_product_brands'     => 'product_brand',
	];

	const PRIORITY_BEFORE_WC_SAVE = 9;
	const PRIORITY_AFTER_WC_SAVE  = 11;

	const PRIORITY_AFTER_BRAND_FIELDS = 11;

	private $hiddenTermIds = [];

	public function add_hooks() {
		add_action( 'woocommerce_process_shop_coupon_meta', [ $this, 'rememberHiddenTerms' ], self::PRIORITY_BEFORE_WC_SAVE );
		add_action( 'woocommerce_process_shop_coupon_meta', [ $this, 'keepHiddenTerms' ], self::PRIORITY_AFTER_WC_SAVE );
		add_action( 'woocommerce_coupon_options_usage_restriction', [ $this, 'listHiddenTerms' ], self::PRIORITY_AFTER_BRAND_FIELDS );
	}

	public function rememberHiddenTerms( $couponId ): void {
		$this->hiddenTermIds = array_map(
			function ( array $terms ) {
				return array_map(
					function ( \WP_Term $term ) {
						return (int) $term->term_id;
					},
					$terms
				);
			},
			$this->getHiddenTerms( (int) $couponId )
		);
	}

	public function keepHiddenTerms( $couponId ): void {
		foreach ( $this->hiddenTermIds as $metaKey => $termIds ) {
			$savedIds = $this->getSavedTermIds( (int) $couponId, $metaKey );
			$keptIds  = array_values( array_unique( array_merge( $savedIds, $termIds ) ) );

			if ( $keptIds !== $savedIds ) {
				update_post_meta( (int) $couponId, $metaKey, $keptIds );
			}
		}

		$this->hiddenTermIds = [];
	}

	public function listHiddenTerms( $couponId ): void {
		foreach ( $this->getHiddenTerms( (int) $couponId ) as $metaKey => $terms ) {
			?>
			<p class="form-field wcml-coupon-other-language-terms">
				<label><?php echo esc_html( $this->getFieldLabel( $metaKey ) ); ?></label>
				<span>
					<?php
					/* translators: %s is a comma-separated list of terms with their language code, for example "Kitchen (EN)". */
					echo esc_html( sprintf( __( 'Also in other languages: %s. These stay saved.', 'woocommerce-multilingual' ), $this->getTermNames( $terms, self::FIELDS[ $metaKey ] ) ) );
					?>
				</span>
			</p>
			<?php
		}
	}

	private function getHiddenTerms( int $couponId ): array {
		$hiddenTerms    = [];
		$screenLanguage = apply_filters( 'wpml_current_language', null );

		foreach ( self::FIELDS as $metaKey => $taxonomy ) {
			$terms = $this->getHiddenTermsOfField( $couponId, $metaKey, $taxonomy, $screenLanguage );
			if ( $terms ) {
				$hiddenTerms[ $metaKey ] = $terms;
			}
		}

		return $hiddenTerms;
	}

	private function getHiddenTermsOfField( int $couponId, string $metaKey, string $taxonomy, $screenLanguage ): array {
		$listedIds = taxonomy_exists( $taxonomy ) ? $this->getListedTermIds( $taxonomy ) : null;
		if ( null === $listedIds ) {
			return [];
		}

		$termIds = array_values( array_diff( $this->getSavedTermIds( $couponId, $metaKey ), $listedIds ) );
		if ( ! $termIds ) {
			return [];
		}

		return array_values(
			array_filter(
				$this->getTermsInAllLanguages( $termIds, $taxonomy ),
				function ( \WP_Term $term ) use ( $taxonomy, $screenLanguage ) {
					$language = $this->getTermLanguage( $term, $taxonomy );

					return $language && $language !== $screenLanguage;
				}
			)
		);
	}

	private function getSavedTermIds( int $couponId, string $metaKey ): array {
		return array_values( array_filter( array_map( 'intval', (array) get_post_meta( $couponId, $metaKey, true ) ) ) );
	}

	private function getListedTermIds( string $taxonomy ) {
		$termIds = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
			]
		);

		return is_array( $termIds ) ? array_map( 'intval', $termIds ) : null;
	}

	private function getTermsInAllLanguages( array $termIds, string $taxonomy ): array {
		do_action( 'wpml_switch_language', 'all' );
		$terms = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'include'    => $termIds,
				'hide_empty' => false,
			]
		);
		do_action( 'wpml_switch_language', null );

		return is_array( $terms ) ? $terms : [];
	}

	private function getTermLanguage( \WP_Term $term, string $taxonomy ) {
		return apply_filters(
			'wpml_element_language_code',
			null,
			[
				'element_id'   => $term->term_taxonomy_id,
				'element_type' => $taxonomy,
			]
		);
	}

	private function getTermNames( array $terms, string $taxonomy ): string {
		return implode(
			', ',
			array_map(
				function ( \WP_Term $term ) use ( $taxonomy ) {
					return sprintf( '%s (%s)', $term->name, strtoupper( (string) $this->getTermLanguage( $term, $taxonomy ) ) );
				},
				$terms
			)
		);
	}

	private function getFieldLabel( string $metaKey ): string {
		$labels = [
			'product_categories'         => __( 'Product categories', 'woocommerce-multilingual' ),
			'exclude_product_categories' => __( 'Exclude categories', 'woocommerce-multilingual' ),
			'product_brands'             => __( 'Product brands', 'woocommerce-multilingual' ),
			'exclude_product_brands'     => __( 'Exclude brands', 'woocommerce-multilingual' ),
		];

		return $labels[ $metaKey ];
	}
}
