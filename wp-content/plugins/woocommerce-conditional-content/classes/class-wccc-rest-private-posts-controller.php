<?php
/**
 * REST controller for the plugin's private post types: content blocks and
 * condition sets are readable only by the people who can edit them.
 *
 * A non-public post type is otherwise readable by anyone through REST once it
 * is shown there: the posts controller lets any published post through before
 * it checks a capability. A content block's body is gated content.
 */
class WCCC_REST_Private_Posts_Controller extends WP_REST_Posts_Controller {

	/**
	 * Whether the current user may list posts of this type.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True when the user can edit posts of this type and the parent allows it.
	 */
	public function get_items_permissions_check( $request ) {
		$forbidden = $this->editors_only();

		return null === $forbidden ? parent::get_items_permissions_check( $request ) : $forbidden;
	}

	/**
	 * Whether the current user may read one post of this type.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return bool|WP_Error True when the user can edit posts of this type and the parent allows it.
	 */
	public function get_item_permissions_check( $request ) {
		$forbidden = $this->editors_only();

		return null === $forbidden ? parent::get_item_permissions_check( $request ) : $forbidden;
	}

	/**
	 * The refusal for a user who cannot edit posts of this type.
	 *
	 * @return WP_Error|null Null when the current user can edit posts of this type.
	 */
	private function editors_only(): ?WP_Error {
		if ( current_user_can( get_post_type_object( $this->post_type )->cap->edit_posts ) ) {
			return null;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to view these items.', 'wc_conditional_content' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
