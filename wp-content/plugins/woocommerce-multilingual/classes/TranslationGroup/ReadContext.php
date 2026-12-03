<?php

namespace WCML\TranslationGroup;

class ReadContext {

	public static function isEditingScreenFor( $postType ) {
		if ( doing_action( 'save_post_' . $postType ) ) {
			return true;
		}

		if ( ! is_admin() || wp_doing_ajax() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		return is_object( $screen )
			&& 'post' === $screen->base
			&& $postType === $screen->post_type;
	}
}
