<?php
/**
 * Rest API functions
 *
 * @package Lazy Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LazyBlocks_Rest
 */
class LazyBlocks_Rest extends WP_REST_Controller {
	/**
	 * Namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'lazy-blocks/v';

	/**
	 * Version.
	 *
	 * @var string
	 */
	protected $version = '1';

	/**
	 * LazyBlocks_Rest constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register rest routes.
	 */
	public function register_routes() {
		$namespace = $this->namespace . $this->version;

		// Get Lazy Block Editor Preview.
		register_rest_route(
			$namespace,
			'/block-render/',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'get_block' ),
				'permission_callback' => array( $this, 'get_block_permission' ),
				'args'                => array(
					'name'            => array(
						'required'  => true,
						'type'      => 'string',
						'minLength' => 1,
					),
					'attributes'      => array( 'type' => array( 'object', 'null' ) ),
					'post_id'         => array(
						'type'              => array( 'integer', 'string', 'null' ),
						'oneOf'             => array(
							array(
								'type'    => 'integer',
								'minimum' => 0,
							),
							// WordPress uses theme//slug identifiers for Site Editor templates.
							array(
								'type'    => 'string',
								'pattern' => '^.+//[^/]+$',
							),
							array( 'type' => 'null' ),
						),
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => static fn( $value ) => rest_is_integer( $value ) ? (int) $value : 0,
					),
					'render_location' => array(
						'type' => array( 'string', 'null' ),
						'enum' => array( 'frontend', 'editor', null ),
					),
					'context'         => array( 'type' => array( 'object', 'null' ) ),
				),
			)
		);

		// Get Lazy Block Data.
		register_rest_route(
			$namespace,
			'/get-block-data/',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_block_data' ),
				'permission_callback' => array( $this, 'get_block_data_permission' ),
			)
		);

		// Update Lazy Block Data.
		register_rest_route(
			$namespace,
			'/update-block-data/',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_block_data' ),
				'permission_callback' => array( $this, 'update_block_data_permission' ),
			)
		);

		register_rest_route(
			$namespace,
			'/file-blocks',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_file_block' ),
				'permission_callback' => array( $this, 'file_block_permission' ),
				'args'                => array(
					'data'  => array(
						'type'     => 'object',
						'required' => true,
					),
					'theme' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/file-blocks/(?P<slug>[a-z][a-z0-9-]*/[a-z][a-z0-9-]*)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_file_block' ),
					'permission_callback' => array( $this, 'file_block_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_file_block' ),
					'permission_callback' => array( $this, 'file_block_permission' ),
					'args'                => array(
						'data'     => array(
							'required' => true,
							'type'     => 'object',
						),
						'revision' => array(
							'required' => true,
							'type'     => 'string',
							'pattern'  => '^[a-f0-9]{64}$',
						),
					),
				),
			)
		);

		// Get WP post types.
		register_rest_route(
			$namespace,
			'/get-post-types/',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_post_types' ),
				'permission_callback' => array( $this, 'get_post_types_permission' ),
			)
		);

		// Get icons for the icon picker outside the block builder.
		register_rest_route(
			$namespace,
			'/get-icons/',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_icons' ),
				'permission_callback' => array( $this, 'get_icons_permission' ),
			)
		);

		// Get Lazy Block Editor Preview.
		register_rest_route(
			$namespace,
			'/block-builder-preview/',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'block_builder_preview' ),
				'permission_callback' => array( $this, 'block_builder_preview_permission' ),
			)
		);
	}

	/**
	 * Check access to the block rendering REST route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_block_permission( $request ) {
		return self::render_block_permission( (int) $request['post_id'] );
	}

	/**
	 * Check permission to render a block, optionally in a post's context.
	 *
	 * @param int $post_id Context post ID.
	 * @return true|WP_Error
	 */
	public static function render_block_permission( $post_id ) {
		if ( 0 < $post_id ) {
			if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				$message = esc_html__( 'Sorry, you are not allowed to read Gutenberg blocks of this post.', 'lazy-blocks' );
			}
		} elseif ( ! current_user_can( 'edit_posts' ) ) {
			$message = esc_html__( 'Sorry, you are not allowed to read Gutenberg blocks as this user.', 'lazy-blocks' );
		}

		return isset( $message ) ? new WP_Error( 'lazy_block_cannot_read', $message, array( 'status' => rest_authorization_required_code() ) ) : true;
	}

	/**
	 * Check whether the reader of a post in the REST API still has to enter its password.
	 *
	 * WordPress hides the content of such a post in the response, and not its post meta.
	 *
	 * @param WP_Post         $post    Post.
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function needs_post_password( $post, $request ) {
		$password = $request['password'] ?? '';

		return post_password_required( $post ) &&
			! current_user_can( 'edit_post', $post->ID ) &&
			! ( is_string( $password ) && hash_equals( $post->post_password, $password ) );
	}

	/**
	 * Remove post meta from the REST response of a post.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param array            $keys     Meta keys as array keys.
	 * @return WP_REST_Response
	 */
	public static function remove_meta( $response, $keys ) {
		$data = $response->get_data();
		$meta = (array) ( $data['meta'] ?? array() );
		if ( array_intersect_key( $meta, $keys ) ) {
			$visible      = array_diff_key( $meta, $keys );
			$data['meta'] = is_object( $data['meta'] ) ? (object) $visible : $visible;
			$response->set_data( $data );
		}

		return $response;
	}

	/**
	 * Get read block data permissions.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|true
	 */
	public function get_block_data_permission( $request ) {
		global $post;

		$post_id = isset( $request['post_id'] ) ? intval( $request['post_id'] ) : 0;

		if ( 0 < $post_id ) {
			// phpcs:ignore
			$post = get_post( $post_id );
			if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
				return $this->error( 'lazy_block_data_cannot_read', esc_html__( 'Sorry, you are not allowed to read Gutenberg blocks data.', 'lazy-blocks' ), true );
			}
		} elseif ( ! current_user_can( 'edit_posts' ) ) {
			return $this->error( 'lazy_block_data_cannot_read', esc_html__( 'Sorry, you are not allowed to read Gutenberg blocks data as this user.', 'lazy-blocks' ), true );
		}

		return true;
	}

	/**
	 * Get edit block data permissions.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|true
	 */
	public function update_block_data_permission( $request ) {
		$post_id = isset( $request['post_id'] ) ? intval( $request['post_id'] ) : 0;
		$post    = 0 < $post_id ? get_post( $post_id ) : null;

		// Block data is stored only on block builder posts.
		if ( ! $post || 'lazyblocks' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $this->error( 'lazy_block_data_cannot_update', esc_html__( 'Sorry, you are not allowed to update this block data.', 'lazy-blocks' ), true );
		}

		return true;
	}

	/**
	 * Get read wp post types permissions.
	 *
	 * @return WP_REST_Response|true
	 */
	public function get_post_types_permission() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $this->error( 'lazy_block_data_cannot_read', esc_html__( 'Sorry, you are not allowed to read Gutenberg blocks data as this user.', 'lazy-blocks' ), true );
		}

		return true;
	}

	/**
	 * Get icons permissions.
	 *
	 * @return WP_REST_Response|true
	 */
	public function get_icons_permission() {
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}

		// The picker can render in the editor of any post type, such as pages.
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $post_type ) {
			if ( current_user_can( $post_type->cap->edit_posts ) ) {
				return true;
			}
		}

		return $this->error( 'lazy_block_icons_cannot_read', esc_html__( 'Sorry, you are not allowed to read icons as this user.', 'lazy-blocks' ), true );
	}

	/**
	 * Get block builder preview permissions.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|true
	 */
	public function block_builder_preview_permission( $request ) {
		if ( ! current_user_can( 'edit_lazyblocks' ) ) {
			return $this->error( 'lazy_block_cannot_preview', esc_html__( 'Sorry, you are not allowed to preview blocks in the block builder.', 'lazy-blocks' ), true );
		}

		// Check if the block uses PHP output method and requires unfiltered_html capability.
		$block = $request->get_param( 'block' );
		if (
			isset( $block['code_output_method'] ) &&
			'php' === $block['code_output_method'] &&
			! lazyblocks()->blocks()->is_allowed_unfiltered_html()
		) {
			return $this->error( 'lazy_block_cannot_execute_php', esc_html__( 'Not allowed to execute PHP code.', 'lazy-blocks' ), true );
		}

		return true;
	}

	/**
	 * Return a block preview in the REST route's response format.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_block( $request ) {
		$buffer_level = ob_get_level();
		ob_start();
		try {
			$result = self::render_block(
				$request->get_param( 'name' ),
				$request->get_param( 'attributes' ),
				(int) $request->get_param( 'post_id' ),
				$request->get_param( 'render_location' ) ?? 'frontend',
				$request->get_param( 'context' ),
				true
			);
		} catch ( Throwable $error ) {
			if ( WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( (string) $error );
			}
			return $this->error( 'lazy_block_render_failed', __( 'Could not render the block.', 'lazy-blocks' ), false, 500 );
		} finally {
			while ( ob_get_level() > $buffer_level && ob_end_clean() ) {
				continue;
			}
		}

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_code(), $result->get_error_message(), false, $result->get_error_data()['status'] );
		}

		$output = $result['output'];
		if ( is_wp_error( $output ) && 'lazy_block_render_failed' === $output->get_error_code() ) {
			return $this->error( $output->get_error_code(), $output->get_error_message(), false, 500 );
		}

		return null === $output ? $this->error( 'lazy_block_no_render_callback', esc_html__( 'Render callback is not specified.', 'lazy-blocks' ), false, 500 ) : $this->success( $output );
	}

	/**
	 * Render a registered Lazy Blocks definition for REST or the Abilities API.
	 *
	 * @param string      $block_name       Full block name.
	 * @param array|null  $block_attributes Block attributes.
	 * @param int         $post_id          Context post ID.
	 * @param string|null $render_location  Editor or frontend.
	 * @param array|null  $context          Block context.
	 * @param bool        $with_wrapper_context Apply registered WordPress wrapper attributes.
	 * @return array{output:mixed}|WP_Error Render callback output, or an error when the block cannot be found.
	 */
	public static function render_block( $block_name, $block_attributes, $post_id, $render_location = 'frontend', $context = null, $with_wrapper_context = false ) {
		// setup_postdata() writes these WordPress globals when rendering with a post ID.
		$global_keys              = array( 'lzb_preview_block_data', 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );
		$previous                 = array();
		$previous_block_to_render = WP_Block_Supports::$block_to_render;
		foreach ( $global_keys as $key ) {
			if ( array_key_exists( $key, $GLOBALS ) ) {
				$previous[ $key ] = $GLOBALS[ $key ];
			}
		}

		// A block can load the post of its context, so the caller has to be able to read or edit it. The Site Editor sends
		// the name of a template here, which is not a post.
		$context_post_id = is_array( $context ) ? absint( $context['postId'] ?? 0 ) : 0;
		$context_post    = $context_post_id ? get_post( $context_post_id ) : null;
		if ( $context_post && ! is_post_publicly_viewable( $context_post ) &&
			! current_user_can( 'read_post', $context_post_id ) && ! current_user_can( 'edit_post', $context_post_id )
		) {
			unset( $context['postId'], $context['postType'] );
		}

		$GLOBALS['lzb_preview_block_data'] = array(
			'post_id'          => $post_id,
			'render_location'  => $render_location,
			'block_name'       => $block_name,
			'block_attributes' => $block_attributes,
			'context'          => $context,
		);

		try {
			if ( 0 < $post_id ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				$GLOBALS['post'] = get_post( $post_id );
				setup_postdata( $GLOBALS['post'] );
			}

			$blocks = lazyblocks()->blocks();
			$block  = $blocks->get_block( $block_name );
			if ( ! $block ) {
				return new WP_Error( 'lazy_block_invalid', esc_html__( 'Invalid block.', 'lazy-blocks' ), array( 'status' => 404 ) );
			}

			if ( $with_wrapper_context && 'frontend' === $render_location ) {
				WP_Block_Supports::$block_to_render = array(
					'blockName' => $block_name,
					'attrs'     => $block_attributes ?? array(),
				);
			}

			$result = $blocks->render_callback(
				$block_attributes,
				$context,
				null,
				$render_location,
				$block,
				static function ( Throwable $e, $is_php ) use ( $block ) {
					$message = $e->getMessage();
					if ( $is_php && ! current_user_can( 'edit_lazyblocks' ) ) {
						if ( WP_DEBUG ) {
							// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
							error_log( (string) $e );
						}
						$message = in_array( $block['code']['output_method'] ?? '', array( 'php', 'template' ), true )
							? __( 'Could not render the block PHP code.', 'lazy-blocks' )
							: __( 'Could not render the block.', 'lazy-blocks' );
					}
					return new WP_Error( 'lazy_block_render_failed', $message, array( 'status' => 500 ) );
				}
			);

			return array( 'output' => $result );
		} finally {
			WP_Block_Supports::$block_to_render = $previous_block_to_render;
			foreach ( $global_keys as $key ) {
				if ( array_key_exists( $key, $previous ) ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
					$GLOBALS[ $key ] = $previous[ $key ];
				} else {
					unset( $GLOBALS[ $key ] );
				}
			}
		}
	}

	/**
	 * Update block data.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return WP_REST_Response
	 */
	public function update_block_data( $request ) {
		$post_id  = isset( $request['post_id'] ) ? intval( $request['post_id'] ) : 0;
		$data     = isset( $request['data'] ) ? $request['data'] : false;
		$response = array();
		$warning  = '';

		if ( 0 < $post_id && $data ) {
			$meta_prefix = 'lazyblocks_';
			$submitted   = array();

			// add 'lazyblocks_' prefix.
			foreach ( $data as $k => $val ) {
				$submitted[ $meta_prefix . $k ] = $val;
			}

			$blocks = lazyblocks()->blocks();
			if ( ! $blocks->is_allowed_unfiltered_html() ) {
				$protected_keys = array_unique(
					array_merge( LazyBlocks_Blocks::UNFILTERED_BLOCK_META_KEYS, $blocks->get_unfiltered_block_meta_keys() )
				);
				foreach ( $submitted as $key => $value ) {
					$stored = get_post_meta( $post_id, $key, true );
					if ( in_array( $key, $protected_keys, true ) ? $stored !== $value : $blocks->is_php_output_switch( $key, $stored, $value ) ) {
						$warning = __( 'The block settings were saved. Your account cannot save changes to block code.', 'lazy-blocks' );
						break;
					}
				}
			}
			$filtered = $blocks->save_meta_boxes( $post_id, $submitted, 'rest' );
			$defaults = $blocks->get_block_defaults();

			foreach ( array_keys( array_intersect_key( $filtered, $defaults ) ) as $key ) {
				$stored           = get_post_meta( $post_id, $key, true );
				$is_boolean       = in_array( $defaults[ $key ], array( true, false, 'true', 'false' ), true );
				$response[ $key ] = $is_boolean && in_array( $stored, array( 'true', 'false' ), true ) ? 'true' === $stored : $stored;
			}

			// Clear blocks cache after updating block data.
			$blocks->clear_blocks_cache();
		}

		$result = $this->success( $response );
		if ( $warning ) {
			$result->set_data( $result->get_data() + array( 'warning' => $warning ) );
		}
		return $result;
	}

	/**
	 * Get block data.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return WP_REST_Response
	 */
	public function get_block_data( $request ) {
		$post_id = isset( $request['post_id'] ) ? intval( $request['post_id'] ) : 0;
		$meta    = array();

		if ( 0 < $post_id ) {
			$post_meta   = lazyblocks()->blocks()->get_meta_boxes( $post_id );
			$meta_prefix = 'lazyblocks_';

			// remove 'lazyblocks_' prefix.
			foreach ( $post_meta as $k => $val ) {
				if ( substr( $k, 0, strlen( $meta_prefix ) ) === $meta_prefix ) {
					$meta[ substr( $k, strlen( $meta_prefix ) ) ] = $val;
				}
			}
		}

		return $this->success( $meta );
	}

	/**
	 * Check permission to open the file block builder.
	 *
	 * @return bool
	 */
	public function file_block_permission() {
		return current_user_can( 'edit_lazyblocks' );
	}

	/**
	 * Open a file block by its registered name.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function get_file_block( $request ) {
		$params = $request->get_url_params();
		return lazyblocks()->file_blocks()->open( $params['slug'] );
	}

	/**
	 * Save a new theme block.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function create_file_block( $request ) {
		$data = $request['data'];
		if ( ! is_string( $data['title'] ?? null ) || '' === trim( $data['title'] ) || ( isset( $data['slug'] ) && ! is_string( $data['slug'] ) ) || ! in_array( $data['code_output_method'] ?? 'html', array( 'html', 'php' ), true ) || 'site' === $request['theme'] ) {
			return new WP_Error( 'lzb_invalid_new_block', __( 'Enter a valid block name and choose a theme.', 'lazy-blocks' ), array( 'status' => 400 ) );
		}

		$files    = lazyblocks()->file_blocks()->build_package( $data );
		$service  = new LazyBlocks_Block_Packages();
		$packages = $service->group_files( $files, false );
		if ( is_wp_error( $packages ) ) {
			return $packages;
		}

		$theme  = $request['theme'];
		$result = $service->install( $packages, str_starts_with( $theme, 'theme:' ) ? $theme : 'theme:' . $theme );
		return is_wp_error( $result ) ? $result : lazyblocks()->file_blocks()->open( array_key_first( $packages ) );
	}

	/**
	 * Save a file block by its registered name.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function update_file_block( $request ) {
		$params = $request->get_url_params();
		return lazyblocks()->file_blocks()->save( $params['slug'], $request['data'], $request['revision'] );
	}

	/**
	 * Get WP post types.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return WP_REST_Response
	 */
	public function get_post_types( $request ) {
		$args     = isset( $request['args'] ) ? $request['args'] : array();
		$output   = isset( $request['output'] ) ? $request['output'] : 'names';
		$operator = isset( $request['operator'] ) ? $request['operator'] : 'and';

		$result = get_post_types( $args, $output, $operator );

		return $this->success( $result );
	}

	/**
	 * Get icons list.
	 *
	 * @return WP_REST_Response
	 */
	public function get_icons() {
		return $this->success( lazyblocks()->icons()->get_all() );
	}

	/**
	 * Returns block output from block's registered custom_render.
	 *
	 * @access public
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return WP_REST_Response
	 */
	public function block_builder_preview( $request ) {
		$block      = $request->get_param( 'block' );
		$context    = $request->get_param( 'context' );
		$attributes = $request->get_param( 'attributes' );

		global $lzb_block_builder_preview;
		$lzb_block_builder_preview = true;

		// Prepare clean block data for marshal method.
		// Add 'lazyblocks_' prefix to all block attributes.
		$block_data = array();

		foreach ( $block as $k => $val ) {
			$block_data[ 'lazyblocks_' . $k ] = $val;
		}

		$block_data = lazyblocks()->blocks()->marshal_block_data( $block_data );
		$file_block = $request->get_param( 'file_block' );
		$slug       = $block['slug'] ?? '';
		if ( is_string( $file_block ) && $file_block === $slug && isset( lazyblocks()->file_blocks()->get_bundles()[ $file_block ] ) ) {
			$block_data['slug'] = $file_block;
		}

		// Prepare standard lazyblock attributes.
		$attributes['blockId']          = 'preview-id';
		$attributes['blockUniqueClass'] = 'lazyblock-preview-class';
		$attributes['anchor']           = '';
		$attributes['className']        = '';
		$attributes['align']            = '';
		$attributes['lazyblock']        = array(
			'slug' => $block_data['slug'],
		);

		$style_variation = $request->get_param( 'styleVariation' );
		if ( is_string( $style_variation ) && '' !== $style_variation && in_array( $style_variation, array_column( $block_data['styles'], 'name' ), true ) ) {
			$attributes['className']         = 'is-style-' . sanitize_html_class( $style_variation );
			$attributes['blockUniqueClass'] .= ' ' . $attributes['className'];
		}

		/**
		 * The WP_Block_Supports class requires a block_to_render check because of its dependency chain.
		 * When get_block_wrapper_attributes runs, it calls apply_block_supports.
		 * This method then needs self::$block_to_render['blockName'], which causes an error if block_to_render is null.
		 *
		 * The issue only appears on the block designer page.
		 * When calling the REST method, the block hasn't been registered in the system yet, which causes errors.
		 * We fix this by assigning a block to the block_to_render property,
		 * Which allows the block attributes to display correctly in the block designer preview.
		 */
		if ( class_exists( 'WP_Block_Supports' ) ) {
			$block_data['blockName'] = $block_data['blockName'] ?? $block_data['slug'];

			WP_Block_Supports::$block_to_render = $block_data;
		}

		try {
			$block_result = lazyblocks()->blocks()->render_callback(
				$attributes,
				null,
				null,
				$context,
				$block_data,
				static function ( Throwable $e ) {
					throw $e;
				},
				true
			);
		} catch ( Throwable $e ) {
			$message = $e->getMessage();

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				$message .= PHP_EOL . PHP_EOL . $e->getTraceAsString();
			}

			return $this->error( 'lazy_block_render_failed', $message );
		}

		if ( isset( $block_result ) && null !== $block_result ) {
			return $this->success( $block_result );
		} else {
			return $this->error( 'lazy_block_no_render_callback', esc_html__( 'Render callback is not specified.', 'lazy-blocks' ) );
		}
	}

	/**
	 * Success rest.
	 *
	 * @param mixed $response response data.
	 *
	 * @return WP_REST_Response
	 */
	public function success( $response ) {
		return new WP_REST_Response(
			array(
				'success'  => true,
				'response' => $response,
			),
			200
		);
	}

	/**
	 * Error rest.
	 *
	 * @param mixed   $code       error code.
	 * @param mixed   $response   response data.
	 * @param boolean $true_error use true error response to stop the code processing.
	 * @param int     $status     HTTP status for the REST response.
	 * @return mixed
	 */
	public function error( $code, $response, $true_error = false, $status = 401 ) {
		if ( $true_error ) {
			return new WP_Error( $code, $response, array( 'status' => rest_authorization_required_code() ) );
		}

		return new WP_REST_Response(
			array(
				'error'      => true,
				'success'    => false,
				'error_code' => $code,
				'message'    => $response,
			),
			$status
		);
	}
}
new LazyBlocks_Rest();
