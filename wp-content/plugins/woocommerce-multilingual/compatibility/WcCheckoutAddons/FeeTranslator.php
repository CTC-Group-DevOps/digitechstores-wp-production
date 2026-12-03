<?php

namespace WCML\Compatibility\WcCheckoutAddons;

use WCML\OrderItems\Translator;
use WCML_Checkout_Addons;

class FeeTranslator implements Translator {

	public const ADD_ON_ID_META_KEY = '_wc_checkout_add_on_id';

	private $names = [];

	private $sitepress;

	public function __construct( \SitePress $sitepress ) {
		$this->sitepress = $sitepress;
	}

	public static function getStringName( $checkoutAddOnId ) {
		return $checkoutAddOnId . '_name';
	}

	public function translateItem( $item, $targetLanguage ) {
		if ( ! $item instanceof \WC_Order_Item_Fee ) {
			return;
		}

		$names = $this->getNames( (string) $item->get_meta( self::ADD_ON_ID_META_KEY ) );

		if ( ! isset( $names[ $targetLanguage ] ) || ! in_array( $item->get_name( 'edit' ), $names, true ) ) {
			return;
		}

		$item->set_name( $names[ $targetLanguage ] );
	}

	private function getNames( string $checkoutAddOnId ): array {
		if ( ! array_key_exists( $checkoutAddOnId, $this->names ) ) {
			$this->names[ $checkoutAddOnId ] = $this->readNames( $checkoutAddOnId );
		}

		return $this->names[ $checkoutAddOnId ];
	}

	private function readNames( string $checkoutAddOnId ): array {
		if ( '' === $checkoutAddOnId ) {
			return [];
		}

		$addOns = get_option( 'wc_checkout_add_ons', [] );
		$name   = $addOns[ $checkoutAddOnId ]['name'] ?? '';
		if ( ! is_string( $name ) || '' === $name ) {
			return [];
		}

		$translations = $this->readTranslations( $name, $checkoutAddOnId );

		$names = [];
		foreach ( array_keys( (array) $this->sitepress->get_languages( false, true ) ) as $language ) {
			$names[ $language ] = $translations[ $language ] ?? $name;
		}

		return $names;
	}

	private function readTranslations( string $name, string $checkoutAddOnId ): array {
		$stringId = (int) icl_get_string_id( $name, WCML_Checkout_Addons::get_string_context( $checkoutAddOnId ), self::getStringName( $checkoutAddOnId ) );
		if ( ! $stringId ) {
			return [];
		}

		$translations = [];
		foreach ( (array) icl_get_string_translations_by_id( $stringId ) as $language => $translation ) {
			$value = $translation['value'] ?? '';
			if ( ICL_STRING_TRANSLATION_COMPLETE === (int) ( $translation['status'] ?? 0 ) && is_string( $value ) && '' !== $value ) {
				$translations[ (string) $language ] = $value;
			}
		}

		return $translations;
	}
}
