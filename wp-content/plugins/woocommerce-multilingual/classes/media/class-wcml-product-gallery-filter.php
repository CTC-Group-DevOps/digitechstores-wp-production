<?php

class WCML_Product_Gallery_Filter implements IWPML_Action {

	const CACHE_GROUP = 'WCML_Product_Gallery_Filter';

	private $translation_element_factory;
	private $wpml_cache;

	private $post_translations;

	public function __construct( WPML_Translation_Element_Factory $translation_element_factory, $wpml_cache = null, $post_translations = null ) {
		$this->translation_element_factory = $translation_element_factory;
		$this->post_translations           = $post_translations;

		$this->wpml_cache = $wpml_cache;
		if ( null === $wpml_cache ) {
			$this->wpml_cache = new WPML_WP_Cache( self::CACHE_GROUP );
		}
	}

	public static function delete_cache( $product_id ) {
		wp_cache_delete( $product_id . '_image_gallery', self::CACHE_GROUP );
	}

	public function add_hooks() {
		if ( apply_filters( 'wcml_product_localize_image_ids_legacy_mode', false ) ) {
			add_filter( 'get_post_metadata', [ $this, 'localize_image_ids' ], 10, 3 );
		} else {
			add_filter( 'woocommerce_product_get_gallery_image_ids', [ $this, 'translate_image_ids' ], 10, 2 );
			add_filter( 'woocommerce_product_variation_get_gallery_image_ids', [ $this, 'translate_image_ids' ], 10, 2 );
		}
	}

	public function translate_image_ids( $gallery_org_ids, $product ) {
		$product_id        = $product->get_id();
		$cache_key         = $product_id . '_image_gallery';
		$found             = false;
		$gallery_cache_ids = $this->wpml_cache->get( $cache_key, $found );

		if ( $found && is_array( $gallery_cache_ids ) ) {
			return $gallery_cache_ids;
		}

		$gallery_ids                  = $gallery_org_ids;
		list( $source_id, $language ) = $this->get_source_and_language( (int) $product_id );
		if ( null !== $source_id ) {

			$original_gallery_value = get_post_meta( $source_id, '_product_image_gallery', true );

			if ( $original_gallery_value ) {
				$original_gallery = explode( ',', $original_gallery_value );
				$original_gallery = array_filter( $original_gallery );

				$gallery_ids = $this->translate_attachment_ids( $original_gallery, $language );
			}
		}

		$this->wpml_cache->set( $cache_key, $gallery_ids );

		return $gallery_ids;
	}

	private function get_source_and_language( $product_id ) {
		if ( $this->post_translations ) {
			return [
				$this->post_translations->get_original_element( $product_id ),
				$this->post_translations->get_element_lang_code( $product_id ),
			];
		}

		$post_element   = $this->translation_element_factory->create( $product_id, 'post' );
		$source_element = $post_element->get_source_element();

		return [ null !== $source_element ? (int) $source_element->get_id() : null, $post_element->get_language_code() ];
	}

	private function translate_attachment_ids( array $attachment_ids, $language_code ) {
		$attachment_ids = array_values( array_map( 'intval', $attachment_ids ) );

		if ( $this->post_translations ) {
			$this->post_translations->prefetch_ids( $attachment_ids );

			$translated_ids = [];
			foreach ( $attachment_ids as $attachment_id ) {
				$translated_ids[] = (int) $this->post_translations->element_id_in( $attachment_id, (string) $language_code, true );
			}

			return $translated_ids;
		}

		$translated_ids = [];
		foreach ( $attachment_ids as $attachment_id ) {
			$attachment_element    = $this->translation_element_factory->create( $attachment_id, 'post' );
			$translated_attachment = $attachment_element->get_translation( $language_code );
			$translated_ids[]      = null !== $translated_attachment ? $translated_attachment->get_id() : $attachment_id;
		}

		return $translated_ids;
	}

	public function localize_image_ids( $value, $object_id, $meta_key ) {

		$image_ids = false;
		if ( '_product_image_gallery' === $meta_key &&
			in_array( get_post_type( $object_id ), [ 'product', 'product_variation' ] ) ) {

			$cache_key = $object_id . '_image_gallery';
			$found     = false;
			$image_ids = $this->wpml_cache->get( $cache_key, $found );

			if ( ! $image_ids ) {

				remove_filter( 'get_post_metadata', [ $this, 'localize_image_ids' ] );

				$meta_value = [];

				$post_element   = $this->translation_element_factory->create( $object_id, 'post' );
				$source_element = $post_element->get_source_element();
				if ( null !== $source_element ) {
					$original_gallery_value = get_post_meta( $source_element->get_id(), '_product_image_gallery', true );
					if ( $original_gallery_value ) {
						$original_gallery = explode( ',', $original_gallery_value );
						$original_gallery = array_filter( $original_gallery );

						foreach ( $original_gallery as $attachment_id ) {
							$attachment_element    = $this->translation_element_factory->create( (int) $attachment_id, 'post' );
							$translated_attachment = $attachment_element->get_translation( $post_element->get_language_code() );
							if ( null !== $translated_attachment ) {
								$meta_value[] = $translated_attachment->get_id();
							} else {
								$meta_value[] = $attachment_id;
							}
						}
					}
				}

				if ( ! empty( $meta_value ) ) {
					$image_ids = implode( ',', $meta_value );
				}

				add_filter( 'get_post_metadata', [ $this, 'localize_image_ids' ], 10, 3 );

				$this->wpml_cache->set( $cache_key, $image_ids );
			}
		}

		return $image_ids ? [ $image_ids ] : $value;
	}
}
