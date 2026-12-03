<?php

namespace WCML\Rest\Wrapper\Products;

use WCML\Rest\Exceptions\Generic;
use WCML\Rest\Exceptions\InvalidLanguage;
use WCML\Rest\Exceptions\InvalidProduct;
use WCML\Rest\ProductSaveActions;
use WCML\Rest\Wrapper\Handler;
use WCML\Utilities\Suspend\PostsQueryFiltersFactory as SuspendPostsQueryFiltersFactory;
use WPML\FP\Fns;
use WPML\FP\Obj;

class Products extends Handler {

	private $sitepress;
	private $wpmlPostTranslations;
	private $productSaveActions;
	private $strings;

	public function __construct(
		\SitePress $sitepress,
		\WPML_Post_Translation $wpmlPostTranslations,
		ProductSaveActions $productSaveActions,
		\WCML_WC_Strings $strings
	) {
		$this->sitepress            = $sitepress;
		$this->wpmlPostTranslations = $wpmlPostTranslations;
		$this->productSaveActions   = $productSaveActions;
		$this->strings              = $strings;
	}

	public function query( $args, $request ) {
		$data = $request->get_params();
		if ( isset( $data['lang'] ) && $data['lang'] === 'all' ) {
			SuspendPostsQueryFiltersFactory::create();
		}

		return $args;
	}


	public function prepare( $response, $object, $request ) {
		$response->data['translations'] = [];

		$langCode = Obj::prop( 'lang', $request->get_params() );

		if ( array_key_exists( 'attributes', $response->data ) ) {
			foreach ( $response->data['attributes'] as &$attribute ) {
				$attribute['name'] = $this->strings->get_translated_string_by_name_and_context( \WCML_WC_Strings::DOMAIN_WORDPRESS, \WCML_WC_Strings::TAXONOMY_SINGULAR_NAME_PREFIX . $attribute['name'], $langCode, $attribute['name'] );
			}
		}

		$trid = $this->wpmlPostTranslations->get_element_trid( $response->data['id'] );

		if ( $trid ) {
			$translations = $this->wpmlPostTranslations->get_element_translations( $response->data['id'], $trid );
			foreach ( $translations as $translation ) {
				$response->data['translations'][ $this->wpmlPostTranslations->get_element_lang_code( $translation ) ] = $translation;
			}
			$response->data['lang'] = $this->wpmlPostTranslations->get_element_lang_code( $response->data['id'] );
		}

		return $response;
	}


	public function validateBeforeInsert( $object, $request, $creating ) {
		if ( ! $creating || $object instanceof \WP_Error ) {
			return $object;
		}

		$params        = (array) $request->get_params();
		$langCode      = $params['lang'] ?? null;
		$translationOf = $params['translation_of'] ?? null;

		if ( $langCode ) {
			if ( ! $this->sitepress->is_active_language( $langCode ) ) {
				$error = new InvalidLanguage( $langCode );
				throw $error;
			}

			if ( $translationOf ) {
				if ( ! $this->wpmlPostTranslations->get_element_trid( $translationOf ) ) {
					$error = new InvalidProduct( $translationOf );
					throw $error;
				}

				$existingId = $this->wpmlPostTranslations->element_id_in( $translationOf, $langCode );

				if ( $existingId ) {
					return $this->translationExists( $langCode, $existingId );
				}
			}
		} elseif ( $translationOf ) {
			/* translators: Error returned by the WooCommerce REST API. Keep the two quoted parameter names in English: they are what the caller has to send. */
			$error = new Generic( __( 'Using "translation_of" requires providing a "lang" parameter too', 'woocommerce-multilingual' ) );
			throw $error;
		}

		return $object;
	}

	private function translationExists( $langCode, $existingId ) {
		return new \WP_Error(
			'wcml_translation_exists',
			sprintf(
				/* translators: Error returned by the WooCommerce REST API when a product is created as a translation in a language that already has one. %1$s: the language name, %2$d: the numeric ID of the existing translation. */
				__( 'A translation of this product in %1$s already exists (ID %2$d). Update that product instead.', 'woocommerce-multilingual' ),
				$this->sitepress->get_display_language_name( $langCode, $this->sitepress->user_lang_by_authcookie() ),
				$existingId
			),
			[
				'status'                  => 400,
				'existing_translation_id' => $existingId,
			]
		);
	}

	public function insert( $object, $request, $creating ) {
		$getParam = Obj::prop( Fns::__, $request->get_params() );

		$langCode       = $getParam( 'lang' );
		$translationOf  = $getParam( 'translation_of' );
		$trid           = null;

		if ( $langCode ) {

			if ( ! $this->sitepress->is_active_language( $langCode ) ) {
				throw new InvalidLanguage( $langCode );
			}

			if ( $translationOf ) {
				$trid = $this->wpmlPostTranslations->get_element_trid( $translationOf );

				if ( ! $trid ) {
					throw new InvalidProduct( $translationOf );
				}
			}

		} elseif ( $translationOf ) {
			/* translators: Error returned by the WooCommerce REST API. Keep the two quoted parameter names in English: they are what the caller has to send. */
			throw new Generic( __( 'Using "translation_of" requires providing a "lang" parameter too', 'woocommerce-multilingual' ) );
		}

		$this->productSaveActions->run( $object, $trid, $langCode, $translationOf, $request );
	}
}
