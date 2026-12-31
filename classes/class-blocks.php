<?php
/**
 * LazyBlocks blocks.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LazyBlocks_Blocks class. Registers the post type, its rights, the hooks and the blocks.
 *
 * `lazyblocks()->blocks()` is also what extensions and custom code call and unhook, so it keeps the public
 * methods whose code lives in the storage, registry, render and admin classes.
 */
class LazyBlocks_Blocks {
	/**
	 * Transient key prefix for blocks cache.
	 *
	 * @var string
	 */
	const BLOCKS_CACHE_KEY_PREFIX = LazyBlocks_Block_Registry::BLOCKS_CACHE_KEY_PREFIX;

	/**
	 * Block code meta keys that save_meta_boxes() writes only for users allowed to post unfiltered HTML.
	 *
	 * @var array
	 */
	const UNFILTERED_BLOCK_META_KEYS = LazyBlocks_Block_Storage::UNFILTERED_BLOCK_META_KEYS;

	/**
	 * Stored settings of blocks.
	 *
	 * @var LazyBlocks_Block_Storage
	 */
	private $storage;

	/**
	 * List of blocks.
	 *
	 * @var LazyBlocks_Block_Registry
	 */
	private $registry;

	/**
	 * Output of blocks.
	 *
	 * @var LazyBlocks_Block_Render
	 */
	private $render;

	/**
	 * Blocks screen of WordPress admin.
	 *
	 * @var LazyBlocks_Block_Admin
	 */
	private $admin;

	/**
	 * Controls with encoded values by block slug, see `get_encoded_controls()`.
	 *
	 * @var array
	 */
	private $encoded_controls = array();

	/**
	 * Controls with encoded values inside the value of a post meta key.
	 *
	 * @var array
	 */
	private $encoded_meta = array();

	/**
	 * Post meta keys with values of Password controls as array keys.
	 *
	 * @var array
	 */
	private $password_meta_keys = array();

	/**
	 * Values that lost markup in the latest sanitizing of a post meta key, as they were sent.
	 *
	 * @var array
	 */
	private $filtered_meta = array();

	/**
	 * Keys whose next sanitizing comes from WordPress after `keep_unchanged_meta_by_id()` checked them.
	 *
	 * @var array
	 */
	private $checked_meta = array();

	/**
	 * LazyBlocks_Blocks constructor.
	 */
	public function __construct() {
		$this->storage  = new LazyBlocks_Block_Storage();
		$this->registry = new LazyBlocks_Block_Registry( $this->storage );
		$this->render   = new LazyBlocks_Block_Render( $this->storage, $this->registry, $this );
		$this->admin    = new LazyBlocks_Block_Admin( $this->storage, $this->registry );

		add_action( 'init', array( $this, 'register_post_type' ) );

		add_action( 'init', array( $this, 'remove_custom_fields_support' ), 150 );

		// It is important to have priority higher than 10 to prevent possible conflicts.
		// https://github.com/nk-crew/lazy-blocks/issues/247 .
		add_filter( 'allowed_block_types_all', array( $this, 'allowed_block_types_all' ), 100, 2 );

		// Values of Password controls in bindings of WordPress blocks.
		add_filter( 'block_bindings_source_value', array( $this, 'hide_password_binding' ), 10, 4 );

		// Additional elements in blocks list table.
		add_filter( 'display_post_states', array( $this, 'display_post_states' ), 10, 2 );
		add_filter( 'disable_months_dropdown', array( $this, 'disable_months_dropdown' ), 10, 2 );
		add_filter( 'post_class', array( $this, 'post_class' ), 10, 3 );
		add_filter( 'post_row_actions', array( $this, 'post_row_actions' ), 10, 2 );
		add_filter( 'manage_lazyblocks_posts_columns', array( $this, 'manage_posts_columns' ) );
		add_filter( 'manage_lazyblocks_posts_custom_column', array( $this, 'manage_posts_custom_column' ), 10, 2 );

		// Actions.
		add_filter( 'bulk_actions-edit-lazyblocks', array( $this, 'bulk_actions_edit' ) );
		add_filter( 'handle_bulk_actions-edit-lazyblocks', array( $this, 'handle_bulk_actions_edit' ), 10, 3 );

		// Sanitize block configs.
		add_filter( 'lzb/get_blocks', array( $this, 'sanitize_block_configs' ), 100 );

		// Disable different post statuses.
		add_action( 'save_post', array( $this, 'normalize_lazyblocks_post_status' ), 20, 2 );

		// Prevent direct meta API writes from bypassing block builder sanitization.
		add_filter( 'add_post_metadata', array( $this, 'guard_unfiltered_block_meta' ), 10, 5 );
		add_filter( 'update_post_metadata', array( $this, 'guard_unfiltered_block_meta' ), 10, 5 );
		add_filter( 'update_post_metadata_by_mid', array( $this, 'guard_unfiltered_block_meta_by_id' ), 10, 4 );
		add_filter( 'update_post_metadata', array( $this, 'keep_unchanged_meta' ), 10, 3 );
		add_filter( 'add_post_metadata', array( $this, 'forget_filtered_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'forget_written_meta' ), 10, 3 );
		add_filter( 'update_post_metadata_by_mid', array( $this, 'keep_unchanged_meta_by_id' ), 10, 4 );
		add_action( 'init', array( $this, 'protect_block_meta' ) );

		// The Customizer puts its draft back at 5.
		add_filter( 'wp_insert_post_data', array( $this, 'sanitize_encoded_post' ), 1, 3 );
		add_filter( 'wp_insert_attachment_data', array( $this, 'sanitize_encoded_post' ), 1, 3 );
		add_filter( 'widget_update_callback', array( $this, 'sanitize_encoded_widget' ), 10, 4 );
		add_filter( 'widget_customizer_setting_args', array( $this, 'sanitize_encoded_customizer_widget' ), 10, 2 );

		// Disabled the display of statuses in the list of blocks and replaced the Draft title in the submenu to Inactive.
		add_filter( 'views_edit-lazyblocks', array( $this, 'change_activation_views_labels' ) );

		// Cache invalidation hooks.
		add_action( 'save_post_lazyblocks', array( $this, 'clear_blocks_cache' ) );
		add_action( 'delete_post', array( $this, 'maybe_clear_blocks_cache_on_delete' ) );
		add_action( 'wp_trash_post', array( $this, 'maybe_clear_blocks_cache_on_delete' ) );
		add_action( 'untrash_post', array( $this, 'maybe_clear_blocks_cache_on_delete' ) );

		// Plugin and theme activation/deactivation/update cache invalidation.
		add_action( 'activated_plugin', array( $this, 'clear_blocks_cache' ) );
		add_action( 'deactivated_plugin', array( $this, 'clear_blocks_cache' ) );
		add_action( 'switch_theme', array( $this, 'clear_blocks_cache' ) );
		add_action( 'upgrader_process_complete', array( $this, 'maybe_clear_blocks_cache_on_upgrade' ), 10, 2 );

		// Manual cache clear action.
		add_action( 'admin_init', array( $this, 'handle_manual_cache_clear' ) );

		// Add cache clear link to admin.
		add_filter( 'views_edit-lazyblocks', array( $this, 'add_clear_cache_link' ) );

		// add gutenberg blocks assets.
		if ( function_exists( 'register_block_type' ) ) {
			// add custom block categories.
			add_filter( 'block_categories_all', array( $this, 'block_categories_all' ), 100 );

			// It is important to have priority higher than 10 to allow users register
			// custom blocks using standard `init` hook.
			add_action( 'init', array( $this, 'register_block' ), 20 );
			add_action( 'init', array( $this, 'register_block_render' ), 20 );
		}
	}

	/**
	 * Display inactive state and disable other post statuses in the list of all blocks.
	 *
	 * @param array   $post_states - Block States.
	 * @param WP_Post $post - Post Object with all post parameters.
	 * @return array
	 */
	public function display_post_states( $post_states, $post ) {
		return $this->admin->display_post_states( $post_states, $post );
	}

	/**
	 * Change the labels of the views in the blocks list.
	 *
	 * @param array $views - list of html links to views.
	 * @return array
	 */
	public function change_activation_views_labels( $views ) {
		return $this->admin->change_activation_views_labels( $views );
	}

	/**
	 * Normalize post status to draft or publish for 'lazyblocks' post type.
	 * This function ensures that only 'publish' and 'draft' statuses are allowed
	 * for 'lazyblocks' post type, resetting any other status to 'draft'.
	 *
	 * @param int     $post_id - Post ID.
	 * @param WP_Post $post - Post Object with all post parameters.
	 * @return void
	 */
	public function normalize_lazyblocks_post_status( $post_id, $post ) {
		// Skip if this is an autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if (
			'lazyblocks' === $post->post_type &&
			! in_array( $post->post_status, array( 'publish', 'draft', 'auto-draft', 'trash' ), true )
		) {
			// Temporarily remove this function to prevent infinite loops.
			remove_action( 'save_post', array( $this, 'normalize_lazyblocks_post_status' ) );

			// Update the post status to 'draft'.
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);

			// Re-add this function to continue monitoring post status changes.
			add_action( 'save_post', array( $this, 'normalize_lazyblocks_post_status' ), 20, 2 );
		}
	}

	/**
	 * Register CPT.
	 */
	public function register_post_type() {
		register_post_type(
			'lazyblocks',
			array(
				'labels'                => array(
					'menu_name'     => __( 'Lazy Blocks', 'lazy-blocks' ),
					'name'          => __( 'Blocks', 'lazy-blocks' ),
					'all_items'     => __( 'Blocks', 'lazy-blocks' ),
					'singular_name' => __( 'Block', 'lazy-blocks' ),
					'add_new_item'  => __( 'Add block', 'lazy-blocks' ),
				),
				'public'                => false,
				'has_archive'           => false,
				'show_ui'               => true,

				'rest_controller_class' => 'LazyBlocks_Posts_REST_Controller',

				// adding to custom menu manually.
				'show_in_menu'          => true,
				'show_in_admin_bar'     => true,
				'show_in_rest'          => true,
				// phpcs:ignore
				'menu_icon'         => 'data:image/svg+xml;base64,' . base64_encode( file_get_contents( lazyblocks()->plugin_path() . 'assets/svg/icon-lazyblocks.svg' ) ),
				'menu_position'         => 80,
				'capabilities'          => array(
					'edit_post'          => 'edit_lazyblock',
					'edit_posts'         => 'edit_lazyblocks',
					'edit_others_posts'  => 'edit_other_lazyblocks',
					'publish_posts'      => 'publish_lazyblocks',
					'read_post'          => 'read_lazyblock',
					'read_private_posts' => 'read_private_lazyblocks',
					'delete_posts'       => 'delete_lazyblocks',
					'delete_post'        => 'delete_lazyblock',
				),
				'rewrite'               => true,
				'supports'              => array(
					'title',
					'editor',
					'revisions',
				),
				'template'              => array(
					array(
						'lzb-block-builder/main',
					),
				),
				// we can't use it since blocks didn't inserted in some posts.
				// 'template_lock' => 'all',.
			)
		);
	}

	/**
	 * Remove custom fields support from block builder.
	 * Some plugins adds support for custom fields to all post types, but we don't need it in our block builder.
	 *
	 * @link https://github.com/nk-crew/lazy-blocks/issues/141
	 */
	public function remove_custom_fields_support() {
		remove_post_type_support( 'lazyblocks', 'custom-fields' );
	}

	/**
	 * Allowed blocks for lazyblocks post type.
	 *
	 * @param array  $allowed_block_types - blocks.
	 * @param object $editor_context - editor context.
	 * @return array
	 */
	public function allowed_block_types_all( $allowed_block_types, $editor_context ) {
		if ( empty( $editor_context->post ) || 'lazyblocks' !== $editor_context->post->post_type ) {
			return $allowed_block_types;
		}
		return array( 'lzb-block-builder/main' );
	}

	/**
	 * Get the Lazy Blocks role capability matrix.
	 *
	 * @return array
	 */
	public function get_role_caps_matrix() {
		return array(
			'administrator' => array(
				'edit_lazyblock',
				'edit_lazyblocks',
				'edit_other_lazyblocks',
				'publish_lazyblocks',
				'read_lazyblock',
				'read_private_lazyblocks',
				'delete_lazyblocks',
				'delete_lazyblock',
			),
			'editor'        => array(
				'read_lazyblock',
				'read_private_lazyblocks',
			),
			'author'        => array(
				'read_lazyblock',
				'read_private_lazyblocks',
			),
			'contributor'   => array(
				'read_lazyblock',
				'read_private_lazyblocks',
			),
		);
	}

	/**
	 * Synchronize Lazy Blocks capabilities for built-in roles.
	 *
	 * @return void
	 */
	public function sync_role_caps() {
		foreach ( $this->get_role_caps_matrix() as $role_name => $caps ) {
			$role = get_role( $role_name );

			if ( ! $role ) {
				continue;
			}

			foreach ( $caps as $capability ) {
				$role->add_cap( $capability );
			}
		}
	}

	/**
	 * Add Roles
	 *
	 * @deprecated 5.0.0 Use sync_role_caps().
	 *
	 * @return void
	 */
	public function add_role_caps() {
		LazyBlocks_Deprecations::with_logged_deprecation(
			'function',
			__METHOD__,
			static function () {
				_deprecated_function( self::class . '::add_role_caps', '5.0.0', 'lazyblocks()->blocks()->sync_role_caps()' );
			}
		);
		$this->sync_role_caps();
	}

	/**
	 * Disable month dropdown.
	 *
	 * @param array  $result disabled dropdown or no.
	 * @param object $post_type current post type name.
	 *
	 * @return array
	 */
	public function disable_months_dropdown( $result, $post_type ) {
		return $this->admin->disable_months_dropdown( $result, $post_type );
	}

	/**
	 * Add active/inactive class to row
	 *
	 * @param array $classes Array of post classes.
	 * @param array $classname Additional classes added to the post.
	 * @param int   $post_id The post ID.
	 * @return array
	 */
	public function post_class( $classes, $classname, $post_id ) {
		return $this->admin->post_class( $classes, $classname, $post_id );
	}

	/**
	 * Returns the admin URL for the current post type edit page.
	 *
	 * @param   array $params Extra URL params.
	 * @return  string
	 */
	public function get_admin_url( $params = array() ) {
		return $this->admin->get_admin_url( $params );
	}

	/**
	 * Add featured image in lazyblocks list
	 *
	 * @param array  $actions actions for posts.
	 * @param object $post current post data.
	 *
	 * @return array
	 */
	public function post_row_actions( $actions = array(), $post = null ) {
		return $this->admin->post_row_actions( $actions, $post );
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions bulk actions for posts.
	 *
	 * @return array
	 */
	public function bulk_actions_edit( $actions = array() ) {
		return $this->admin->bulk_actions_edit( $actions );
	}

	/**
	 * Prepare to bulk export, activate or deactivate blocks.
	 *
	 * @param string $redirect redirect url after export or activate/deactivate blocks.
	 * @param string $action action name.
	 * @param array  $post_ids post ids for export, activate or deactivate blocks.
	 *
	 * @return string
	 */
	public function handle_bulk_actions_edit( $redirect, $action, $post_ids ) {
		return $this->admin->handle_bulk_actions_edit( $redirect, $action, $post_ids );
	}

	/**
	 * Add featured image in lazyblocks list
	 *
	 * @param array $columns columns of the table.
	 *
	 * @return array
	 */
	public function manage_posts_columns( $columns = array() ) {
		return $this->admin->manage_posts_columns( $columns );
	}

	/**
	 * Add thumb to the column
	 *
	 * @param bool $column_name column name.
	 */
	public function manage_posts_custom_column( $column_name = false ) {
		$this->admin->manage_posts_custom_column( $column_name );
	}

	/**
	 * Return default block data.
	 *
	 * @return array
	 */
	public function get_block_defaults() {
		return $this->storage->get_block_defaults();
	}

	/**
	 * Sanitize block slug name.
	 * Keep only alpha and numbers.
	 * Make it lowercase.
	 *
	 * Support also slugs with namespaces like:
	 * lazyblock/my-block
	 *
	 * @param string $slug - slug name.
	 *
	 * @return string
	 */
	public function sanitize_slug( $slug ) {
		return $this->storage->sanitize_slug( $slug );
	}

	/**
	 * Returns true if the current user is allowed to save unfiltered HTML.
	 *
	 * @return bool
	 */
	public function is_allowed_unfiltered_html() {
		return $this->storage->is_allowed_unfiltered_html();
	}

	/**
	 * Keep the markup of an HTML value in post meta to what its author may use in post content.
	 *
	 * It checks the WordPress capability and not `is_allowed_unfiltered_html()`, which is about block
	 * code. A write without a current user comes from the code of the site and stays as it is.
	 *
	 * The editor sends back every meta field, so an untouched default stays as it is too, and so does
	 * a value the post already has, see `keep_unchanged_meta()`.
	 *
	 * @param mixed  $value - meta value. Custom fields can hold an array.
	 * @param string $key - meta key.
	 * @param mixed  $initial - default of a key that is registered for one post type.
	 *
	 * @return mixed
	 */
	public function sanitize_meta_html_value( $value, $key, $initial = null ) {
		if ( ! is_user_logged_in() || current_user_can( 'unfiltered_html' ) || ( $initial ?? get_metadata_default( 'post', 0, $key, true ) ) === $value ) {
			return $this->remember_filtered_meta( $key, $value, $value );
		}

		// Browsers open a tag after `<` only here. In other text, such as the code `a < b && c`, kses would
		// replace characters with entities.
		return $this->remember_filtered_meta( $key, $value, map_deep( $value, static fn( $item ) => is_string( $item ) && preg_match( '/<(?:[a-z!\/?\0]|\z)/i', $item ) ? wp_kses_post( $item ) : $item ) );
	}

	/**
	 * Remember a value that lost markup, so that a write which does not change it keeps it.
	 *
	 * @param string $key      Meta key.
	 * @param mixed  $value    Value as it was sent.
	 * @param mixed  $filtered Value without the markup.
	 * @return mixed The filtered value.
	 */
	private function remember_filtered_meta( $key, $value, $filtered ) {
		if ( $filtered === $value || isset( $this->checked_meta[ $key ] ) ) {
			unset( $this->checked_meta[ $key ] );
			unset( $this->filtered_meta[ $key ] );
		} else {
			$this->filtered_meta[ $key ] = $value;
		}
		return $filtered;
	}

	/**
	 * Whether a value that lost markup is the one the post already has.
	 *
	 * Only the author of a change answers for its markup. The editor and the custom fields of
	 * the post screen send back every value, also those an administrator saved.
	 *
	 * @param string $key    Meta key.
	 * @param mixed  $stored Stored value, unserialized.
	 * @return bool
	 */
	private function is_unchanged_meta( $key, $stored ) {
		if ( ! array_key_exists( $key, $this->filtered_meta ) ) {
			return false;
		}
		$value = $this->filtered_meta[ $key ];
		unset( $this->filtered_meta[ $key ] );

		// A browser sends the line breaks of a form field as CRLF, and drops the first one of a textarea.
		$lines  = static fn( $item ) => is_string( $item ) ? str_replace( "\r\n", "\n", $item ) : $item;
		$stored = map_deep( $stored, $lines );
		$value  = map_deep( $value, $lines );
		return $stored === $value || ( is_string( $stored ) && is_string( $value ) && "\n" . $value === $stored );
	}

	/**
	 * Keep a stored value with its markup when a write sends it unchanged.
	 *
	 * @param null|bool $check     Whether to short-circuit the metadata update.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return null|bool
	 */
	public function keep_unchanged_meta( $check, $object_id, $meta_key ) {
		if ( null !== $check || ! isset( $this->filtered_meta[ $meta_key ] ) ) {
			return $check;
		}
		// A post can have several rows of a key, and WordPress updates them all.
		$stored = array_unique( array_map( 'maybe_serialize', (array) get_metadata_raw( 'post', $object_id, $meta_key ) ) );
		if ( 1 !== count( $stored ) ) {
			unset( $this->filtered_meta[ $meta_key ] );
			return $check;
		}
		return $this->is_unchanged_meta( $meta_key, maybe_unserialize( reset( $stored ) ) ) ? true : $check;
	}

	/**
	 * Forget a value that a new row of a key gets, so that it does not count for a later write.
	 *
	 * @param null|bool $check    Whether to short-circuit adding the metadata.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key Meta key.
	 * @return null|bool
	 */
	public function forget_filtered_meta( $check, $object_id, $meta_key ) {
		unset( $this->filtered_meta[ $meta_key ] );
		return $check;
	}

	/**
	 * Forget the value of a key once WordPress wrote it.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 */
	public function forget_written_meta( $meta_id, $object_id, $meta_key ) {
		unset( $this->filtered_meta[ $meta_key ] );
	}

	/**
	 * Apply the same rule when WordPress updates a custom field by its ID.
	 *
	 * @param null|bool    $check      Whether to short-circuit the metadata update.
	 * @param int          $meta_id    Meta ID.
	 * @param mixed        $meta_value New value, before WordPress sanitizes it.
	 * @param string|false $meta_key   New meta key, or false to keep it.
	 * @return null|bool
	 */
	public function keep_unchanged_meta_by_id( $check, $meta_id, $meta_value, $meta_key ) {
		$meta = null === $check ? get_metadata_by_mid( 'post', $meta_id ) : false;
		if ( ! $meta || ( false !== $meta_key && $meta_key !== $meta->meta_key ) ) {
			return $check;
		}

		// This filter runs before the sanitizing.
		sanitize_meta( $meta->meta_key, $meta_value, 'post', get_object_subtype( 'post', (int) $meta->post_id ) );
		if ( $this->is_unchanged_meta( $meta->meta_key, $meta->meta_value ) ) {
			return true;
		}
		// WordPress sanitizes the value again, and fires no action when the row stays the same.
		$this->checked_meta[ $meta->meta_key ] = true;
		return $check;
	}

	/**
	 * Block meta keys that only users allowed to post unfiltered HTML may write.
	 *
	 * @return array
	 */
	public function get_unfiltered_block_meta_keys() {
		return $this->storage->get_unfiltered_block_meta_keys();
	}

	/**
	 * Whether a new value switches a block to or from PHP output, which takes the right to block code.
	 *
	 * @param string $meta   Meta key.
	 * @param mixed  $stored Stored value.
	 * @param mixed  $value  New value.
	 * @return bool
	 */
	public function is_php_output_switch( $meta, $stored, $value ) {
		return $this->storage->is_php_output_switch( $meta, $stored, $value );
	}

	/**
	 * Prevent unsafe block code fields from being written outside save_meta_boxes().
	 *
	 * WordPress XML-RPC and custom fields can write post meta directly, bypassing
	 * the block builder REST endpoint where these fields are normally checked.
	 *
	 * @param null|bool $check      Whether to short-circuit the metadata update.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Metadata value to store.
	 * @param mixed     $_meta_arg  Unique flag for add_post_metadata or previous value for update_post_metadata.
	 *
	 * @return null|bool
	 */
	public function guard_unfiltered_block_meta( $check, $object_id, $meta_key, $meta_value, $_meta_arg ) {
		return $this->storage->guard_unfiltered_block_meta( $check, $object_id, $meta_key, $meta_value, $_meta_arg );
	}

	/**
	 * Sanitize block settings in every write of post meta, and keep the fields with block code in place.
	 */
	public function protect_block_meta() {
		// The guard above decides about code. HTML rules would break it when a site lets such users write it.
		$code = array_merge( self::UNFILTERED_BLOCK_META_KEYS, $this->storage->get_unfiltered_block_meta_keys() );

		foreach ( array_diff( array_keys( $this->storage->get_block_defaults() ), $code ) as $meta ) {
			add_filter( "sanitize_post_meta_{$meta}_for_lazyblocks", array( $this->storage, 'sanitize_block_meta' ), 10, 2 );
			add_filter( "sanitize_post_meta_{$meta}_for_revision", array( $this->storage, 'sanitize_block_meta' ), 10, 2 );
		}

		foreach ( array_merge( $code, array_keys( LazyBlocks_Block_Storage::PHP_OUTPUT_META_VALUES ) ) as $meta ) {
			add_filter( "auth_post_meta_{$meta}", array( $this->storage, 'can_change_block_code_field' ), 10, 3 );
		}
	}

	/**
	 * Apply the same rule when WordPress updates a custom field by its ID.
	 *
	 * @param null|bool    $check      Whether to short-circuit the metadata update.
	 * @param int          $meta_id    Meta ID.
	 * @param mixed        $meta_value Metadata value to store.
	 * @param string|false $meta_key   New meta key, or false to keep it.
	 *
	 * @return null|bool
	 */
	public function guard_unfiltered_block_meta_by_id( $check, $meta_id, $meta_value, $meta_key ) {
		return $this->storage->guard_unfiltered_block_meta_by_id( $check, $meta_id, $meta_value, $meta_key );
	}

	/**
	 * Sanitize submitted metadata before combining it with stored values.
	 *
	 * @param array $data Unslashed submitted block meta.
	 * @return array
	 */
	public function sanitize_submitted_block_data( $data ) {
		return $this->storage->sanitize_submitted_block_data( $data );
	}

	/**
	 * Filter block meta before a write.
	 *
	 * @param int    $post_id Destination post ID.
	 * @param array  $data    Proposed block meta.
	 * @param string $source  Source of the write.
	 * @param array  $row_indexes Meta value indexes by key when duplicating multiple rows.
	 * @return array
	 */
	public function filter_block_data_before_write( $post_id, $data, $source, $row_indexes = array() ) {
		return $this->storage->filter_block_data_before_write( $post_id, $data, $source, $row_indexes );
	}

	/**
	 * Save Format metabox
	 *
	 * A setting missing from the submitted data keeps its stored value, and an empty value clears
	 * it. A setting that the `lzb/block_data_before_write` filter removes is cleared too.
	 *
	 * @param int         $post_id The post ID.
	 * @param array       $data    Metaboxes data for save.
	 * @param string|null $source  Write source, or null if the data is complete and already filtered.
	 * @return array The filtered proposal.
	 */
	public function save_meta_boxes( $post_id, $data, $source = 'direct' ) {
		return $this->storage->save_meta_boxes( $post_id, $data, $source );
	}

	/**
	 * Prepare a slashed block meta value for storage.
	 *
	 * @param int    $post_id Destination post ID.
	 * @param string $meta    Block meta key.
	 * @param mixed  $value   Unslashed value.
	 * @return mixed|null Slashed value, or null if the write is disallowed.
	 */
	public function prepare_block_meta_value( $post_id, $meta, $value ) {
		return $this->storage->prepare_block_meta_value( $post_id, $meta, $value );
	}

	/**
	 * Get metabox data
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return array|null
	 */
	public function get_meta_boxes( $post_id ) {
		return $this->storage->get_meta_boxes( $post_id );
	}

	/**
	 * Add block.
	 *
	 * @param array $data - block data.
	 */
	public function add_block( $data ) {
		$this->registry->add_block( $data );
	}

	/**
	 * Compare block titles in the default order of the admin lists.
	 *
	 * @param string $title_a First title.
	 * @param string $title_b Second title.
	 * @param string $key_a First storage key.
	 * @param string $key_b Second storage key.
	 * @return int
	 */
	public static function compare_admin_block_titles( $title_a, $title_b, $key_a, $key_b ) {
		return LazyBlocks_Block_Registry::compare_admin_block_titles( $title_a, $title_b, $key_a, $key_b );
	}

	/**
	 * Remove block.
	 *
	 * @param string $block_slug - block slug.
	 */
	public function remove_block( $block_slug ) {
		$this->registry->remove_block( $block_slug );
	}

	/**
	 * Prepare block controls by adding defaults.
	 * A control of an unregistered type gets the defaults of the Undefined control.
	 *
	 * @param array $controls - block controls.
	 * @param array $all_controls - all registered controls.
	 *
	 * @return array
	 */
	public function prepare_block_controls( $controls, $all_controls ) {
		return $this->registry->prepare_block_controls( $controls, $all_controls );
	}

	/**
	 * Convert block format.
	 *
	 * @param array $block_data - block data.
	 */
	public function marshal_block_data( $block_data ) {
		return $this->registry->marshal_block_data( $block_data );
	}

	/**
	 * Summary of prepare_block_icon
	 *
	 * @param string $icon - icon string.
	 *
	 * @return string
	 */
	public function prepare_block_icon( $icon ) {
		return $this->registry->prepare_block_icon( $icon );
	}

	/**
	 * Convert block format.
	 *
	 * @param int    $id - registered block id.
	 * @param string $post_title - registered block post title.
	 * @param array  $block_data - block data.
	 * @param array  $all_controls - control data.
	 */
	public function marshal_block_data_with_controls( $id = null, $post_title = null, $block_data = null, $all_controls = null ) {
		return $this->registry->marshal_block_data_with_controls( $id, $post_title, $block_data, $all_controls );
	}

	/**
	 * Get all blocks array.
	 *
	 * The `lzb/get_blocks` filter, and the sanitize filters its callback applies, run once per
	 * request for each ($db_only, $keep_duplicates) pair; the filtered list is what later
	 * calls return, whether callbacks were added or removed since. add_block(), remove_block(),
	 * $no_cache and clear_blocks_cache() make the filter run again.
	 *
	 * @param bool $db_only - get blocks from database only.
	 * @param bool $no_cache - get blocks without cache.
	 * @param bool $keep_duplicates - get blocks with same slugs.
	 *
	 * @return array|null
	 */
	public function get_blocks( $db_only = false, $no_cache = false, $keep_duplicates = false ) {
		return $this->registry->get_blocks( $db_only, $no_cache, $keep_duplicates );
	}

	/**
	 * Clear prepared blocks list cache for the current request.
	 */
	public function clear_blocks_result_cache() {
		$this->registry->clear_blocks_result_cache();
	}

	/**
	 * Get specific block data by name.
	 *
	 * @param string $name - block name.
	 * @param bool   $db_only - get blocks from database only.
	 *
	 * @return array|null
	 */
	public function get_block( $name, $db_only = false ) {
		return $this->registry->get_block( $name, $db_only );
	}

	/**
	 * Get all custom blocks categories array.
	 *
	 * @param bool $db_only - get blocks from database only.
	 *
	 * @return array|null
	 */
	public function get_blocks_categories( $db_only = false ) {
		return $this->registry->get_blocks_categories( $db_only );
	}

	/**
	 * Clear blocks cache.
	 *
	 * This method can be called programmatically to clear the blocks cache.
	 * It's automatically triggered when blocks are created, updated, deleted, trashed, or restored.
	 */
	public function clear_blocks_cache() {
		$this->registry->clear_blocks_cache();
	}

	/**
	 * Clear blocks cache on post delete/trash/untrash if it's a lazyblocks post type.
	 *
	 * @param int $post_id - Post ID.
	 */
	public function maybe_clear_blocks_cache_on_delete( $post_id ) {
		$this->registry->maybe_clear_blocks_cache_on_delete( $post_id );
	}

	/**
	 * Clear blocks cache on plugin or theme updates.
	 *
	 * @param WP_Upgrader $upgrader - WP_Upgrader instance.
	 * @param array       $hook_extra - Array of bulk item update data.
	 */
	public function maybe_clear_blocks_cache_on_upgrade( $upgrader, $hook_extra ) {
		$this->registry->maybe_clear_blocks_cache_on_upgrade( $upgrader, $hook_extra );
	}

	/**
	 * Handle manual cache clear action from admin.
	 */
	public function handle_manual_cache_clear() {
		$this->admin->handle_manual_cache_clear();
	}

	/**
	 * Display admin notice after cache has been cleared.
	 */
	public function cache_cleared_notice() {
		$this->admin->cache_cleared_notice();
	}

	/**
	 * Add clear cache link to the views on the blocks list page.
	 *
	 * @param array $views - List of views.
	 * @return array
	 */
	public function add_clear_cache_link( $views ) {
		return $this->admin->add_clear_cache_link( $views );
	}

	/**
	 * Sanitize block configs.
	 *
	 * @param array $blocks - block list.
	 *
	 * @return array
	 */
	public function sanitize_block_configs( $blocks ) {
		return $this->registry->sanitize_block_configs( $blocks );
	}

	/**
	 * Register custom categories for blocks
	 *
	 * @param array $categories - available categories.
	 * @return array
	 */
	public function block_categories_all( $categories ) {
		// lazyblocks core category.
		$categories[] = array(
			'slug'  => 'lazyblocks',
			'title' => esc_html__( 'Lazy Blocks', 'lazy-blocks' ),
		);

		$new_categories = $this->registry->get_blocks_categories();
		if ( ! empty( $new_categories ) ) {
			foreach ( $new_categories as $slug => $category ) {
				// no duplicates.
				$allow = true;

				foreach ( $categories as $existing_cat ) {
					if ( isset( $existing_cat['slug'] ) && $slug === $existing_cat['slug'] ) {
						$allow = false;
					}
				}

				if ( $allow ) {
					$categories[] = array(
						'slug'  => $slug,
						'title' => $category,
					);
				}
			}
		}

		return $categories;
	}

	/**
	 * Add Gutenberg block assets.
	 */
	public function register_block() {
		$blocks = $this->registry->get_blocks();

		// Filter out blocks with invalid slugs (e.g., Auto Draft blocks with empty slug).
		$blocks = array_values(
			array_filter(
				$blocks,
				function ( $block ) {
					$name_after_slug = explode( '/', $block['slug'] );
					$name_after_slug = isset( $name_after_slug[1] ) ? $name_after_slug[1] : '';

					return $block['slug'] && $name_after_slug;
				}
			)
		);

		LazyBlocks_Assets::register_style( 'lazyblocks-editor', 'build/editor' );
		wp_style_add_data( 'lazyblocks-editor', 'rtl', 'replace' );

		// enqueue block js.
		LazyBlocks_Assets::register_script( 'lazyblocks-editor', 'build/editor' );

		$blocks = apply_filters( 'lzb/register_blocks', $blocks );
		foreach ( $blocks as &$block ) {
			if ( ! empty( $block['file_backed'] ) || 'php' === ( $block['code']['output_method'] ?? '' ) ) {
				unset( $block['code']['frontend_html'], $block['code']['editor_html'] );
			}
		}
		unset( $block );

		// additional data for block js.
		wp_localize_script(
			'lazyblocks-editor',
			'lazyblocksGutenberg',
			array(
				'blocks'             => $blocks,
				'controls'           => lazyblocks()->controls()->get_controls(),
				'allowed_mime_types' => get_allowed_mime_types(),
			)
		);
	}

	/**
	 * Prepare attributes.
	 *
	 * @param array          $controls - controls list.
	 * @param string|boolean $child_of - childOf control name.
	 * @param array          $block - block data.
	 *
	 * @return array.
	 */
	public function prepare_block_attributes( $controls, $child_of = '', $block = null ) {
		$all_controls = lazyblocks()->controls()->get_controls();
		$attributes   = array();

		foreach ( $controls as $k => $control ) {
			if (
				isset( $control['child_of'] ) &&
				$control['child_of'] === $child_of &&
				$control['name']
			) {
				// Prevent registering Meta controls, as we don't save the meta inside the block.
				// Meta controls prepared inside `prepare_block_meta_attributes` method.
				if ( isset( $control['save_in_meta'] ) && 'true' === $control['save_in_meta'] ) {
					continue;
				}

				$attribute_data = array(
					'type'    => 'string',
					'default' => isset( $control['default'] ) ? $control['default'] : null,
				);

				// get attribute type from control data.
				if ( isset( $control['type'] ) && isset( $all_controls[ $control['type'] ] ) ) {
					$attribute_data['type'] = $all_controls[ $control['type'] ]['type'];

					// We also check for an empty string, as it is the default value when no default is provided.
					// If this empty string is converted to a float, the control will default to `0`.
					if ( 'number' === $attribute_data['type'] && null !== $attribute_data['default'] && '' !== $attribute_data['default'] ) {
						$attribute_data['default'] = (float) $attribute_data['default'];
					}
				} else {
					// The value type is unknown. The editor drops a value that does not match the
					// registered type and deletes it from the post on save, so accept any.
					$attribute_data = array(
						'type' => array( 'null', 'boolean', 'number', 'string', 'array', 'object' ),
					);
				}

				$attributes[ $control['name'] ] = apply_filters( 'lzb/prepare_block_attribute', $attribute_data, $control, $controls, $k, $block );
			}
		}

		// reserved attributes.
		$attributes['lazyblock']        = array(
			'type'    => 'object',
			'default' => array(
				'slug' => $block['slug'],
			),
		);
		$attributes['className']        = array(
			'type'    => 'string',
			'default' => '',
		);
		$attributes['anchor']           = array(
			'type'    => 'string',
			'default' => '',
		);
		$attributes['blockId']          = array(
			'type'    => 'string',
			'default' => '',
		);
		$attributes['blockUniqueClass'] = array(
			'type'    => 'string',
			'default' => '',
		);

		// Ghost Kit.
		$attributes['ghostkitSpacings'] = array(
			'type'    => 'object',
			'default' => '',
		);
		$attributes['ghostkitSR']       = array(
			'type'    => 'string',
			'default' => '',
		);

		return $attributes;
	}

	/**
	 * Prepare meta attributes.
	 *
	 * @param array          $controls - controls list.
	 * @param string|boolean $child_of - childOf control name.
	 * @param array          $block - block data.
	 * @param array|null     $password_keys - collects the meta keys containing Password values.
	 *
	 * @return array.
	 */
	public function prepare_block_meta_attributes( $controls, $child_of = '', $block = null, &$password_keys = null ) {
		$all_controls = lazyblocks()->controls()->get_controls();
		$attributes   = array();

		$password_storage_ids = array();
		if ( null !== $password_keys ) {
			foreach ( $controls as $id => $control ) {
				if ( 'password' !== ( $control['type'] ?? '' ) ) {
					continue;
				}

				while ( isset( $controls[ $id ] ) && ! isset( $password_storage_ids[ $id ] ) ) {
					$password_storage_ids[ $id ] = true;
					$parent_id                   = $controls[ $id ]['child_of'] ?? '';
					if ( '' === $parent_id || ( ! is_string( $parent_id ) && ! is_int( $parent_id ) ) ) {
						break;
					}
					$id = $parent_id;
				}
			}
		}

		foreach ( $controls as $k => $control ) {
			if (
				isset( $control['child_of'] ) &&
				$control['child_of'] === $child_of &&
				$control['name'] &&
				isset( $control['save_in_meta'] ) &&
				'true' === $control['save_in_meta'] &&
				isset( $control['type'], $all_controls[ $control['type'] ] )
			) {
				$attribute_data = array(
					'source'  => 'meta',
					'type'    => 'string',
					'meta'    => isset( $control['save_in_meta_name'] ) && $control['save_in_meta_name'] ? $control['save_in_meta_name'] : $control['name'],
					'default' => isset( $control['default'] ) ? $control['default'] : null,
				);

				// get attribute type from control data.
				$attribute_data['type'] = $all_controls[ $control['type'] ]['type'];

				if ( 'number' === $attribute_data['type'] && null !== $attribute_data['default'] ) {
					$attribute_data['default'] = (float) $attribute_data['default'];
				}

				$attributes[ $control['name'] ] = apply_filters( 'lzb/prepare_block_attribute', $attribute_data, $control, $controls, $k, $block );
				if ( isset( $password_storage_ids[ $k ] ) ) {
					$password_keys[ $attribute_data['meta'] ] = true;

					$filtered_key = $attributes[ $control['name'] ]['meta'] ?? '';
					if ( $filtered_key ) {
						$password_keys[ $filtered_key ] = true;
					}
				}
			}
		}

		return $attributes;
	}

	/**
	 * Eval custom user code and return as string. It stays in this class, because `$this` in the code of
	 * a block is this object.
	 *
	 * @param string $code - user code string.
	 * @param array  $attributes - block attributes.
	 * @param array  $context - block context.
	 * @param array|null $args Template arguments.
	 *
	 * @return string
	 */
	// phpcs:disable
	public function php_eval( $code, $attributes, $context, $args = null ) {
		$evaluate = function () use ( $code, $attributes, $context, $args ) {
			if ( null !== $args ) {
				$block           = $args['block'];
				$render_location = $args['render_location'];
			}
			eval( '?>' . $code );
		};

		return $this->render->capture_output( $evaluate );
	}
	// phpcs:enable

	/**
	 * Get the controls with encoded values by name. The value of a name has the same for the controls inside it.
	 * An empty name holds the names the block uses for addresses, and `/` the names of other controls beside these.
	 *
	 * @param array  $controls - controls of a block.
	 * @param string $child_of - ID of the outer control.
	 *
	 * @return array
	 */
	private function get_encoded_controls( $controls, $child_of = '' ) {
		$result    = array();
		$others    = array();
		$addresses = LazyBlocks_Controls::ADDRESS_KEYS;
		foreach ( $controls as $id => $control ) {
			$type = $control['type'] ?? '';
			if ( 'url' === $type ) {
				$addresses[ $control['name'] ] = true;
			}

			$parent = $control['child_of'] ?? '';
			if ( ! is_scalar( $parent ) || (string) $parent !== $child_of ) {
				continue;
			}
			if ( in_array( $type, LazyBlocks_Controls::ENCODED_TYPES, true ) ) {
				// The builder allows two controls with one name.
				$inner = $this->get_encoded_controls( $controls, (string) $id );
				if ( 'repeater' !== $type ) {
					$inner['/'] += LazyBlocks_Controls::TEXT_KEYS;
					// These are addresses also when a text of a Repeater with the same name has their name.
					$inner['url']  = array( '' => $inner[''] );
					$inner['link'] = $inner['url'];
				}
				$result[ $control['name'] ] = array_replace_recursive( $result[ $control['name'] ] ?? array(), $inner );
			} else {
				$others[ $control['name'] ] = true;
			}
		}

		return $result || '' !== $child_of ? array(
			''  => $addresses,
			'/' => $others,
		) + $result : array();
	}

	/**
	 * Clean encoded control values in the content of a post to save. When the content is the stored one, the values its blocks
	 * already have add nothing new and stay, so a status change in cron does not touch them. A revision is compared with its post.
	 *
	 * @param array               $data - slashed post data, filtered by WordPress.
	 * @param array               $postarr - slashed and sanitized arguments.
	 * @param array|object|string $unsanitized_postarr - slashed arguments as `wp_insert_post()` got them.
	 *
	 * @return array
	 */
	public function sanitize_encoded_post( $data, $postarr = array(), $unsanitized_postarr = array() ) {
		$stored_id = (int) ( 'revision' === $data['post_type'] ? $data['post_parent'] : $postarr['ID'] ?? 0 );
		$post      = $stored_id ? get_post( $stored_id ) : null;
		$stored    = $post ? $post->post_content : '';
		$sent      = wp_unslash( wp_parse_args( $unsanitized_postarr )['post_content'] ?? '' );

		// The classic edit form sends line ends as CRLF.
		$is_same              = str_replace( "\r\n", "\n", $sent ) === str_replace( "\r\n", "\n", $stored );
		$data['post_content'] = $this->sanitize_encoded_content( $data['post_content'], $is_same ? $stored : '' );

		return $data;
	}

	/**
	 * Keep the markup inside encoded control values to what the author may use in post content.
	 *
	 * @param string $content - slashed post content.
	 * @param string $stored - content whose values stay as they are.
	 *
	 * @return string
	 */
	public function sanitize_encoded_content( $content, $stored = '' ) {
		if ( ! $this->encoded_controls || false === has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			return $content;
		}

		// WordPress has already filtered the attributes as text. It can also make a block from a comment that was not one,
		// so the content being the same is not enough.
		$kept = array();
		foreach ( $this->get_encoded_blocks( $stored ) as list( , $block_name, $attrs ) ) {
			foreach ( $attrs ?? array() as $name => $value ) {
				$kept[ $block_name ][ $name ][] = filter_block_kses_value( $value, 'post' );
			}
		}

		// Block comments are replaced in place. WordPress before 7.2 repeats parts of a post with unclosed blocks
		// when it is parsed and written again.
		$text   = wp_unslash( $content );
		$result = '';
		$end    = 0;

		foreach ( $this->get_encoded_blocks( $text ) as list( $type, $block_name, $attrs, $start, $length ) ) {
			$names = $this->encoded_controls[ $block_name ];
			$clean = $attrs ?? array();
			foreach ( $clean as $name => $value ) {
				if ( ! in_array( $value, $kept[ $block_name ][ $name ] ?? array(), true ) ) {
					$used           = array_intersect_key( $names, array_flip( array( '', '/', $name ) ) );
					$clean[ $name ] = current( lazyblocks()->controls()->sanitize_encoded_value( array( $name => $value ), $used, false ) );
				}
			}

			// Attributes that PHP cannot read are null. The editor reads some of them, and WordPress drops them on the next save.
			if ( $clean !== $attrs ) {
				$result .= substr( $text, $end, $start - $end ) . "<!-- wp:$block_name ";
				$result .= ( $clean ? serialize_block_attributes( $clean ) . ' ' : '' ) . ( 'void-block' === $type ? '/-->' : '-->' );
				$end     = $start + $length;
			}
		}

		return $end ? wp_slash( $result . substr( $text, $end ) ) : $content;
	}

	/**
	 * Find the comments that open blocks with encoded control values, as `parse_blocks()` does.
	 *
	 * @param string $content - post content.
	 *
	 * @return Generator Type, block name, attributes, start and length of each comment.
	 */
	private function get_encoded_blocks( $content ) {
		$parser           = new WP_Block_Parser();
		$parser->document = $content;
		$parser->offset   = 0;

		while ( true ) {
			$token = $parser->next_token();
			if ( 'no-more-tokens' === $token[0] ) {
				return;
			}
			$parser->offset = $token[3] + $token[4];

			if ( 'block-closer' !== $token[0] && ! empty( $this->encoded_controls[ $token[1] ] ) ) {
				yield $token;
			}
		}
	}

	/**
	 * Apply the same rule to the content of a block widget, which WordPress filters by itself.
	 *
	 * @param array|false $instance - settings of the widget to save.
	 * @param array       $_new_instance - sent settings.
	 * @param array       $_old_instance - stored settings.
	 * @param WP_Widget   $widget - widget.
	 *
	 * @return array|false
	 */
	public function sanitize_encoded_widget( $instance, $_new_instance, $_old_instance, $widget ) {
		return 'block' === $widget->id_base ? $this->sanitize_encoded_instance( $instance ) : $instance;
	}

	/**
	 * Apply the same rule in the Customizer, which saves a block widget without `widget_update_callback`.
	 *
	 * @param array  $args - arguments of the setting.
	 * @param string $id - ID of the setting, such as `widget_block[2]`.
	 *
	 * @return array
	 */
	public function sanitize_encoded_customizer_widget( $args, $id ) {
		if ( str_starts_with( $id, 'widget_block[' ) ) {
			$sanitize                  = $args['sanitize_callback'];
			$args['sanitize_callback'] = function ( $value ) use ( $sanitize ) {
				return $this->sanitize_encoded_instance( $sanitize( $value ) );
			};
		}

		return $args;
	}

	/**
	 * Clean encoded control values in the settings of a block widget.
	 *
	 * @param mixed $instance - settings of the widget.
	 *
	 * @return mixed
	 */
	private function sanitize_encoded_instance( $instance ) {
		if ( is_string( $instance['content'] ?? null ) ) {
			$instance['content'] = wp_unslash( $this->sanitize_encoded_content( wp_slash( $instance['content'] ) ) );
		}

		return $instance;
	}

	/**
	 * Keep the markup inside an encoded control value in post meta to what its author may use in post content.
	 * A write without a current user comes from the code of the site and stays as it is.
	 *
	 * @param mixed  $value - meta value.
	 * @param string $key - meta key.
	 *
	 * @return mixed
	 */
	public function sanitize_encoded_meta( $value, $key ) {
		if ( ! is_user_logged_in() || current_user_can( 'unfiltered_html' ) ) {
			return $this->remember_filtered_meta( $key, $value, $value );
		}

		return $this->remember_filtered_meta( $key, $value, lazyblocks()->controls()->sanitize_encoded_value( $value, $this->encoded_meta[ $key ] ?? array() ) );
	}

	/**
	 * Show the value of a Password control in a block binding only to users who can edit the post, as the REST API does.
	 *
	 * @param mixed    $value - value of the binding.
	 * @param string   $source - name of the source.
	 * @param array    $args - arguments of the source.
	 * @param WP_Block $block - block with the binding.
	 *
	 * @return mixed
	 */
	public function hide_password_binding( $value, $source, $args, $block ) {
		$key = $args['key'] ?? null;
		if ( 'core/post-meta' !== $source || ! is_string( $key ) || ! isset( $this->password_meta_keys[ $key ] ) ) {
			return $value;
		}

		return current_user_can( 'edit_post', $block->context['postId'] ?? 0 ) ? $value : null;
	}

	/**
	 * Register block attributes, meta data, and custom frontend render callback if exists.
	 */
	public function register_block_render() {
		$blocks             = $this->registry->get_blocks();
		$meta_registrations = array();
		$password_keys      = array();
		$multiple_keys      = array();
		$html_meta_keys     = array();
		$control_types      = lazyblocks()->controls()->get_controls();

		foreach ( $blocks as $block ) {
			if ( ! empty( $block['file_backed'] ) && WP_Block_Type_Registry::get_instance()->is_registered( $block['slug'] ) ) {
				continue;
			}

			// Check if slug valid.
			$name_after_slug = explode( '/', $block['slug'] );
			$name_after_slug = isset( $name_after_slug[1] ) ? $name_after_slug[1] : '';

			if ( ! $block['slug'] || ! $name_after_slug ) {
				continue;
			}

			$encoded_controls                         = $this->get_encoded_controls( $block['controls'] );
			$this->encoded_controls[ $block['slug'] ] = $encoded_controls;

			$attributes = $this->prepare_block_attributes( $block['controls'], '', $block );

			$data = array(
				'api_version'     => 3,
				'attributes'      => $attributes,
				'supports'        => $block['supports'],
				'render_callback' => function ( $render_attributes, $render_content = null, $block_instance = null ) use ( $block ) {
					// Usually this context is used to properly preload content in the Pro plugin.
					$render_location = is_admin() ? 'editor' : 'frontend';

					// Pass only the keys the block declares in `uses_context`: core's render_block_context
					// filter (Query Loop, Comment Template) adds keys to every inner block regardless.
					// Blocks without them keep getting null, as before.
					$context = null;

					if ( $block_instance instanceof WP_Block && ! empty( $block_instance->block_type->uses_context ) ) {
						$context = array_intersect_key( $block_instance->context, array_flip( $block_instance->block_type->uses_context ) );
						$context = empty( $context ) ? null : $context;
					}

					// Saved values are checked for the block with this name.
					$render_attributes['lazyblock'] = array( 'slug' => $block['slug'] );

					return $this->render->render_callback( $render_attributes, $context, $render_content, $render_location );
				},
				'example'         => array(),
				'styles'          => $block['styles'],
				'editor_script'   => array( 'lazyblocks-editor' ),
				'editor_style'    => array( 'lazyblocks-editor' ),
			);

			$data = apply_filters( 'lzb/register_block_type_data', $data, $block );
			$data = lazyblocks()->file_blocks()->prepare_assets( $data, $block );

			// Register block type.
			$type = register_block_type( $block['slug'], $data );
			if ( $type && ! empty( $block['file_backed'] ) ) {
				lazyblocks()->file_blocks()->remember_registration( $type );
			}

			// Register meta.
			$meta_attributes = $this->prepare_block_meta_attributes( $block['controls'], '', $block, $password_keys );
			$meta_controls   = array();
			$meta_names      = array();
			foreach ( $block['controls'] as $control ) {
				if ( empty( $control['child_of'] ) ) {
					$meta_names[ $control['name'] ] = ! empty( $control['save_in_meta_name'] ) ? $control['save_in_meta_name'] : $control['name'];
				}
				if ( empty( $control['child_of'] ) && isset( $control_types[ $control['type'] ?? '' ]['attributes']['multiple'] ) ) {
					$meta_controls[ $control['name'] ] = $control;
				}

				if (
					isset( $meta_attributes[ $control['name'] ] ) &&
					empty( $control['child_of'] ) &&
					in_array( $control['type'] ?? '', array( 'rich_text', 'classic_editor', 'code_editor' ), true )
				) {
					// A filter can register another key than the one the block reads.
					$html_meta_keys[ ! empty( $control['save_in_meta_name'] ) ? $control['save_in_meta_name'] : $control['name'] ] = true;
					$html_meta_keys[ $meta_attributes[ $control['name'] ]['meta'] ?? '' ] = true;
				}
			}

			foreach ( $meta_attributes as $name => $attribute ) {
				if ( isset( $attribute['meta'] ) && $attribute['meta'] ) {
					$meta_args = array(
						'single'  => true,
						'type'    => $attribute['type'],
						'default' => $attribute['default'],
					);

					// For array-type meta, WordPress requires show_in_rest.schema.items (since WP 5.3).
					if ( 'array' === $attribute['type'] && isset( $attribute['items'] ) ) {
						$meta_args['show_in_rest'] = array(
							'schema' => array(
								'type'  => 'array',
								'items' => $attribute['items'],
							),
						);
					} else {
						$meta_args['show_in_rest'] = true;
					}

					if ( isset( $meta_controls[ $name ] ) ) {
						$convert = static fn( $value ) => lazyblocks()->controls()->get_value_for_multiple_setting( $value, $meta_controls[ $name ], $attribute['default'] );
						$rest    = is_array( $meta_args['show_in_rest'] ) ? $meta_args['show_in_rest'] : array();

						// WordPress gives null for a value saved before the Multiple setting was changed,
						// and then refuses to save the post.
						$rest['prepare_callback']  = static fn( $value, $request, $args ) => WP_REST_Post_Meta_Fields::prepare_value( $convert( $value ), $request, $args );
						$meta_args['show_in_rest'] = $rest;

						$multiple_keys[ $attribute['meta'] ] = $convert;
					}

					$meta_registrations[] = array( $attribute['meta'], $meta_args );

					if ( isset( $encoded_controls[ $name ] ) ) {
						// A filter can register another key than the one the block reads.
						foreach ( array( $attribute['meta'], $meta_names[ $name ] ) as $key ) {
							$this->encoded_meta[ $key ] = array_replace_recursive( $this->encoded_meta[ $key ] ?? array(), $encoded_controls[ $name ] );
							add_filter( "sanitize_post_meta_{$key}", array( $this, 'sanitize_encoded_meta' ), 10, 2 );
						}
					}
				}
			}
		}

		foreach ( $meta_registrations as list( $key, $meta_args ) ) {
			if ( isset( $password_keys[ $key ] ) ) {
				$this->password_meta_keys[ $key ] = true;

				$rest = is_array( $meta_args['show_in_rest'] ) ? $meta_args['show_in_rest'] : array();
				// WordPress includes schema defaults in public endpoint descriptions.
				$rest['schema']['default'] = null;
				$rest['schema']['context'] = array( 'edit' );
				$meta_args['show_in_rest'] = $rest;
			}
			register_meta( 'post', $key, $meta_args );
		}

		foreach ( array_filter( array_keys( $html_meta_keys ) ) as $key ) {
			add_filter( "sanitize_post_meta_{$key}", array( $this, 'sanitize_meta_html_value' ), 10, 2 );
		}

		if ( $multiple_keys ) {
			add_action(
				'rest_api_init',
				static function () use ( $multiple_keys ) {
					foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
						add_filter(
							'rest_pre_insert_' . $post_type,
							static function ( $post, $request ) use ( $multiple_keys, $post_type ) {
								$id   = (int) $request['id'];
								$meta = $request['meta'];
								if ( ! $id || ! is_array( $meta ) ) {
									return $post;
								}

								$removed = array();
								foreach ( array_intersect_key( $multiple_keys, $meta ) as $key => $convert ) {
									if ( ! metadata_exists( 'post', $id, $key ) ) {
										continue;
									}

									$stored    = get_post_meta( $id, $key, true );
									$converted = $convert( $stored );
									if ( $converted === $meta[ $key ] ) {
										// The editor sends back every field. Writing an untouched one would cut a list to its first value.
										unset( $meta[ $key ] );
									} elseif (
										null === $meta[ $key ] && $converted !== $stored &&
										isset( $request->get_attributes()['args']['meta'] ) && current_user_can( 'delete_post_meta', $id, $key )
									) {
										// WordPress refuses to delete a value of another type than the registered one.
										unset( $meta[ $key ] );
										$removed[] = $key;
									}
								}
								$request->set_param( 'meta', $meta );

								if ( $removed ) {
									add_action(
										'rest_after_insert_' . $post_type,
										static function ( $saved, $saved_request ) use ( $request, $removed ) {
											// A batch can save the same post again with a new value.
											foreach ( $saved_request === $request ? $removed : array() as $key ) {
												delete_post_meta( $saved->ID, $key );
											}
										},
										10,
										2
									);
								}

								return $post;
							},
							10,
							2
						);
					}
				}
			);
		}

		if ( $meta_registrations ) {
			$meta_keys     = $password_keys + array_fill_keys( array_column( $meta_registrations, 0 ), true );
			$hide_in_posts = static function () use ( $password_keys, $meta_keys ) {
				foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
					add_filter(
						'rest_prepare_' . $post_type,
						static function ( $response, $post, $request ) use ( $password_keys, $meta_keys ) {
							// Older WordPress versions can return posts the caller cannot edit in edit-context collections.
							if ( current_user_can( 'edit_post', $post->ID ) ) {
								return $response;
							}
							return LazyBlocks_Rest::remove_meta( $response, LazyBlocks_Rest::needs_post_password( $post, $request ) ? $meta_keys : $password_keys );
						},
						10,
						3
					);
				}
			};
			add_action( 'rest_api_init', $hide_in_posts );
			// Another plugin can start the REST API before the blocks are registered.
			if ( did_action( 'rest_api_init' ) ) {
				$hide_in_posts();
			}
		}
	}

	/**
	 * Check if block content exists.
	 * We have to check for '0' string because it is a valid output.
	 *
	 * @param string $output - output string.
	 *
	 * @return bool
	 */
	public function is_block_content_exists( $output ) {
		return $this->render->is_block_content_exists( $output );
	}

	/**
	 * Render block custom frontend HTML.
	 *
	 * @param array         $attributes - The block attributes.
	 * @param array         $context - Data containing the block's context.
	 * @param string        $content - The block content.
	 * @param string        $render_location - block context [frontend, editor].
	 * @param array         $block - Data containing the block's specifications (mostly used for live block preview in the block builder).
	 * @param callable|null $handlebars_error_handler - Handles template exceptions for previews.
	 * @param bool          $is_builder_preview - Resolve the wrapper in the builder's standalone preview.
	 *
	 * @return string|null|WP_Error Rendered block content or an error.
	 */
	public function render_callback( $attributes, $context = null, $content = null, $render_location = 'frontend', $block = null, $handlebars_error_handler = null, $is_builder_preview = false ) {
		return $this->render->render_callback( $attributes, $context, $content, $render_location, $block, $handlebars_error_handler, $is_builder_preview );
	}

	/**
	 * Get the wrapper class for the inner blocks from the `class` or `className`
	 * attribute of the <InnerBlocks /> tag in the block output.
	 *
	 * @param string $html - block output.
	 *
	 * @return string Escaped class.
	 */
	public function get_inner_blocks_class( $html ) {
		return $this->render->get_inner_blocks_class( $html );
	}

	/**
	 * Check if the block output has a tag with the `useBlockProps` attribute.
	 *
	 * @param string $html - block output.
	 *
	 * @return bool
	 */
	public function has_block_props_marker( $html ) {
		return $this->render->has_block_props_marker( $html );
	}

	/**
	 * Replace every tag with the `useBlockProps` attribute by the same tag with
	 * the block wrapper attributes merged into its own attributes.
	 *
	 * @param string $html - block output.
	 * @param array  $attributes - block attributes.
	 * @param bool   $first_only - stop after the first marked tag, for the wrapper this class adds around a template without markers.
	 *
	 * @return string
	 */
	public function apply_block_props_marker( $html, $attributes, $first_only = false ) {
		return $this->render->apply_block_props_marker( $html, $attributes, $first_only );
	}

	/**
	 * Check if template exists.
	 *
	 * @param string $template_name file name.
	 * @param array  $args args for template.
	 */
	public function template_exists( $template_name, $args = array() ) {
		return $this->render->template_exists( $template_name, $args );
	}

	/**
	 * Include template. It stays in this class, because `$this` in a theme template is this object.
	 *
	 * @param string $template_name file name.
	 * @param array  $args args for template.
	 * @param string $fallback Local template to include if no filtered path exists.
	 */
	public function include_template( $template_name, $args = array(), $fallback = '' ) {
		if ( ! empty( $args ) && is_array( $args ) ) {
			// phpcs:ignore
			extract( $args );
		}

		$template = $this->render->resolve_template_path( $template_name, $args );

		if ( file_exists( $template ) ) {
			include $template;
		} elseif ( $fallback ) {
			include $fallback;
		}
	}

	/**
	 * Resolve the PHP source used by a Theme Template.
	 *
	 * @param string $template_name Template path relative to the theme.
	 * @param array  $args Render arguments.
	 * @return string Template path.
	 */
	public function resolve_template_path( $template_name, $args ) {
		return $this->render->resolve_template_path( $template_name, $args );
	}
}
