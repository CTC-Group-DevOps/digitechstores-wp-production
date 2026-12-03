<?php

namespace WCML\TranslationGroup;

class Equivalence {

	const KIND_POST = 'post';
	const KIND_TERM = 'term';

	const KIND_POST_IN_LANGUAGE = 'post-in';
	const KIND_TERM_IN_LANGUAGE = 'term-in';

	private static $memo = [];

	public static function expandPosts( array $ids ) {
		return self::expand(
			$ids,
			function ( $id ) {
				return self::postGroup( $id );
			}
		);
	}

	public static function expandTerms( array $termIds, $taxonomy ) {
		return self::expand(
			$termIds,
			function ( $id ) use ( $taxonomy ) {
				return self::termGroup( $id, $taxonomy );
			}
		);
	}

	public static function samePost( $a, $b ) {
		$a = (int) $a;
		$b = (int) $b;

		return $a === $b || in_array( $b, self::postGroup( $a ), true );
	}

	public static function sameTerm( $a, $b, $taxonomy ) {
		$a = (int) $a;
		$b = (int) $b;

		return $a === $b || in_array( $b, self::termGroup( $a, $taxonomy ), true );
	}

	public static function postInLanguage( int $id, string $language ): int {
		if ( $id < 1 ) {
			return $id;
		}

		$key = self::KIND_POST_IN_LANGUAGE . '|' . $id . '|' . $language;

		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = [ self::readPostInLanguage( $id, $language ) ];
		}

		return self::$memo[ $key ][0];
	}

	public static function termInLanguage( int $termId, string $taxonomy, string $language ): int {
		if ( $termId < 1 ) {
			return $termId;
		}

		$key = self::KIND_TERM_IN_LANGUAGE . '|' . $termId . '|' . $taxonomy . '|' . $language;

		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = [ self::readTermInLanguage( $termId, $taxonomy, $language ) ];
		}

		return self::$memo[ $key ][0];
	}

	public static function reset() {
		self::$memo = [];
	}

	private static function expand( array $ids, callable $group ) {
		$result = array_map( 'intval', array_values( $ids ) );
		$seen   = array_fill_keys( $result, true );

		foreach ( $result as $id ) {
			foreach ( $group( $id ) as $member ) {
				if ( ! isset( $seen[ $member ] ) ) {
					$seen[ $member ] = true;
					$result[]        = $member;
				}
			}
		}

		return $result;
	}

	private static function postGroup( $id ) {
		$key = self::KIND_POST . '|' . $id;

		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = self::readPostGroup( $id );
		}

		return self::$memo[ $key ];
	}

	private static function termGroup( $termId, $taxonomy ) {
		$key = self::KIND_TERM . '|' . $termId . '|' . $taxonomy;

		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = self::readTermGroup( $termId, $taxonomy );
		}

		return self::$memo[ $key ];
	}

	private static function readPostGroup( $id ) {
		if ( $id < 1 ) {
			return [];
		}

		$postType = get_post_type( $id );
		if ( ! $postType || ! apply_filters( 'wpml_is_translated_post_type', false, $postType ) ) {
			return [];
		}

		$ids = [];
		foreach ( self::readTranslations( $id, (string) apply_filters( 'wpml_element_type', $postType ) ) as $translation ) {
			$ids[] = (int) $translation->element_id;
		}

		return self::positive( $ids );
	}

	private static function readTermGroup( $termId, $taxonomy ) {
		if ( $termId < 1 || ! apply_filters( 'wpml_is_translated_taxonomy', false, $taxonomy ) ) {
			return [];
		}

		$term = get_term( $termId, $taxonomy );
		if ( ! is_object( $term ) || empty( $term->term_taxonomy_id ) ) {
			return [];
		}

		$ids = [];
		foreach ( self::readTranslations( (int) $term->term_taxonomy_id, (string) apply_filters( 'wpml_element_type', $taxonomy ) ) as $translation ) {
			$ids[] = self::termIdOf( $translation, $taxonomy );
		}

		return self::positive( $ids );
	}

	private static function readPostInLanguage( $id, $language ) {
		$postType = get_post_type( $id );
		if ( ! $postType || ! apply_filters( 'wpml_is_translated_post_type', false, $postType ) ) {
			return $id;
		}

		$member = (int) apply_filters( 'wpml_object_id', $id, $postType, true, $language );

		return $member > 0 ? $member : $id;
	}

	private static function readTermInLanguage( $termId, $taxonomy, $language ) {
		if ( ! apply_filters( 'wpml_is_translated_taxonomy', false, $taxonomy ) ) {
			return $termId;
		}

		$member = (int) apply_filters( 'wpml_object_id', $termId, $taxonomy, true, $language );

		return $member > 0 ? $member : $termId;
	}

	private static function termIdOf( $translation, $taxonomy ) {
		if ( ! empty( $translation->term_id ) ) {
			return (int) $translation->term_id;
		}

		$term = get_term_by( 'term_taxonomy_id', (int) $translation->element_id, $taxonomy );

		return is_object( $term ) && ! empty( $term->term_id ) ? (int) $term->term_id : 0;
	}

	private static function readTranslations( $elementId, $elementType ) {
		$trid = apply_filters( 'wpml_element_trid', null, $elementId, $elementType );
		if ( ! $trid ) {
			return [];
		}

		$translations = apply_filters( 'wpml_get_element_translations', [], $trid, $elementType );
		if ( ! is_array( $translations ) ) {
			return [];
		}

		return array_values(
			array_filter(
				$translations,
				function ( $translation ) {
					return is_object( $translation ) && isset( $translation->element_id );
				}
			)
		);
	}

	private static function positive( array $ids ) {
		return array_values(
			array_unique(
				array_filter(
					$ids,
					function ( $id ) {
						return $id > 0;
					}
				)
			)
		);
	}
}
