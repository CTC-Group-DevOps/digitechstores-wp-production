<?php

namespace WCML\Compatibility\WoofWcProductFilter;

class LanguageSwitcherHooks implements \IWPML_Action {

	public const PRIORITY_AFTER_COPIED_ARGUMENTS = 20;

	public function add_hooks() {
		add_filter( 'icl_ls_languages', [ $this, 'translateFilterTerms' ], self::PRIORITY_AFTER_COPIED_ARGUMENTS );
	}

	public function translateFilterTerms( $languages ) {
		if ( ! is_array( $languages ) ) {
			return $languages;
		}

		foreach ( $languages as $code => $language ) {
			$args = [];
			parse_str( (string) wp_parse_url( $language['url'] ?? '', PHP_URL_QUERY ), $args );
			foreach ( $args as $taxonomy => $value ) {
				if (
					! is_string( $taxonomy ) || ! is_string( $value ) || '' === $value
					|| ! is_object_in_taxonomy( 'product', $taxonomy )
					|| ! apply_filters( 'wpml_is_translated_taxonomy', false, $taxonomy )
				) {
					continue;
				}

				$terms = [];
				foreach ( array_map( 'sanitize_title', explode( ',', $value ) ) as $slug ) {
					$term           = get_term_by( 'slug', $slug, $taxonomy );
					$terms[ $slug ] = $term instanceof \WP_Term ? (int) $term->term_id : null;
				}

				$languages[ $code ]['url'] = add_query_arg( $taxonomy, implode( ',', $this->translateSlugs( $terms, $taxonomy, (string) $code ) ), $languages[ $code ]['url'] );
			}
		}

		return $languages;
	}

	private function translateSlugs( array $terms, string $taxonomy, string $languageCode ): array {
		$slugs = [];
		foreach ( $terms as $slug => $termId ) {
			$translatedId = $termId ? apply_filters( 'wpml_object_id', $termId, $taxonomy, true, $languageCode ) : null;
			$translated = $translatedId ? \WP_Term::get_instance( $translatedId, $taxonomy ) : null;
			$slugs[]    = $translated instanceof \WP_Term ? $translated->slug : (string) $slug;
		}

		return $slugs;
	}
}
