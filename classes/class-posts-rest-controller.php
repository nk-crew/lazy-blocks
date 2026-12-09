<?php
/**
 * REST controller for Lazy Blocks definitions.
 *
 * @package lazy-blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Require block editing access before WordPress checks individual definitions.
 */
class LazyBlocks_Posts_REST_Controller extends WP_REST_Posts_Controller {
	/**
	 * Check permission to read the collection.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		$permission = $this->check_definition_access();

		return is_wp_error( $permission ) ? $permission : parent::get_items_permissions_check( $request );
	}

	/**
	 * Check permission to read one definition.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		$post_id = (int) $request['id'];
		if ( 'edit' === $request['context'] && $post_id > 0 && current_user_can( 'edit_post', $post_id ) ) {
			return parent::get_item_permissions_check( $request );
		}

		$permission = $this->check_definition_access();

		return is_wp_error( $permission ) ? $permission : parent::get_item_permissions_check( $request );
	}

	/**
	 * Check the post type's edit capability for all read contexts.
	 *
	 * @return true|WP_Error
	 */
	private function check_definition_access() {
		$post_type = get_post_type_object( $this->post_type );
		if ( current_user_can( $post_type->cap->edit_posts ) ) {
			return true;
		}

		return new WP_Error(
			'rest_cannot_read',
			__( 'Sorry, you are not allowed to read Lazy Blocks definitions.', 'lazy-blocks' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
