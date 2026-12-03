<?php

class WCML_Page_Builders {

	private $sitepress;

	public function __construct( $sitepress ) {
		$this->sitepress = $sitepress;
	}

	public function get_page_builders_string_packages( $product_id ) {
		$string_packages = apply_filters( 'wpml_st_get_post_string_packages', false, $product_id );

		return apply_filters( 'wpml_pb_string_packages_to_translate', $string_packages, $product_id );
	}

	public function has_page_builders_strings( $product_id ) {
		$string_packages = $this->get_page_builders_string_packages( $product_id );

		foreach ( $string_packages ?: [] as $string_package ) {
			if ( $string_package->get_package_strings() ) {
				return true;
			}
		}

		return false;
	}

	public function get_page_builders_strings( $product_id, $target_language ) {

		$string_packages     = $this->get_page_builders_string_packages( $product_id );
		$translation_package = [];

		if ( $string_packages ) {

			foreach ( $string_packages as $package_id => $string_package ) {

				$translation_package[ $package_id ] = [
					'title'   => $string_package->title,
					'strings' => [],
				];

				$strings = $string_package->get_package_strings();

				$translated_strings = $string_package->get_translated_strings( [] );

				foreach ( $strings as $string ) {

					if ( isset( $translated_strings[ $string->name ][ $target_language ] ) ) {
						$string->translated_value = $translated_strings[ $string->name ][ $target_language ]['value'];
					}

					$translation_package[ $package_id ]['strings'][] = $string;
				}
			}
		}

		return $translation_package;

	}

	public function get_page_builders_strings_section( $data, $product_id, $target_language ) {

		$string_packages  = $this->get_page_builders_strings( $product_id, $target_language );
		$strings_sections = [];

		foreach ( $string_packages as $string_package ) {
			if ( empty( $string_package['strings'] ) ) {
				continue;
			}

			$strings_section = new WPML_Editor_UI_Field_Section( $string_package['title'] );

			foreach ( $string_package['strings'] as $string ) {
				$field_label = apply_filters( 'wpml_string_title_from_id', false, $string->id );
				$strings_section->add_field( new WCML_Editor_UI_WYSIWYG_Field( $string->name, $field_label, $data, true ) );
			}

			$strings_sections[] = $strings_section;
		}

		return $strings_sections;
	}

	public function page_builders_data( $element_data, $product_id, $target_language ) {

		$string_packages = $this->get_page_builders_strings( $product_id, $target_language );

		foreach ( $string_packages as $string_package ) {

			if ( isset( $string_package['strings'] ) ) {
				foreach ( $string_package['strings'] as $string ) {
					$element_data[ $string->name ] = [ 'original' => $string->value ];
					if ( isset( $string->translated_value ) ) {
						$element_data[ $string->name ]['translation'] = $string->translated_value;
					}
				}
			}
		}

		return $element_data;
	}

	public function save_page_builders_strings( $translations, $product_id, $target_language ) {

		$string_packages = $this->get_page_builders_strings( $product_id, $target_language );

		foreach ( $string_packages as $string_package ) {

			if ( isset( $string_package['strings'] ) ) {
				foreach ( $string_package['strings'] as $string ) {

					$field_key = md5( $string->name );

					if ( ! isset( $translations[ $field_key ] ) ) {
						continue;
					}

					do_action(
						'wpml_add_string_translation',
						$string->id,
						$target_language,
						$translations[ $field_key ],
						$this->sitepress->get_wp_api()->constant( 'ICL_TM_COMPLETE' )
					);

				}
			}
		}
	}
}
