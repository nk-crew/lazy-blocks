<?php
/**
 * Abilities API integration.
 *
 * @package Lazy Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LazyBlocks_Abilities
 *
 * Registers abilities that read and write blocks in the block builder format:
 * the post meta keys without the `lazyblocks_` prefix, as the builder's
 * `get-block-data` and `update-block-data` REST routes use them.
 */
class LazyBlocks_Abilities {
	/**
	 * Ability category slug.
	 *
	 * @var string
	 */
	const CATEGORY = 'lazy-blocks';

	/**
	 * Builder meta prefix.
	 *
	 * @var string
	 */
	const META_PREFIX = 'lazyblocks_';

	/**
	 * Post meta that records who created a block through an ability.
	 *
	 * @var string
	 */
	const CREATED_META = '_lazyblocks_ability_created';

	/**
	 * LazyBlocks_Abilities constructor.
	 */
	public function __construct() {
		// The Abilities API exists since WordPress 6.9.
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		add_filter( 'display_post_states', array( $this, 'display_post_states' ), 11, 2 );
	}

	/**
	 * Mark blocks created through an ability in the list of blocks.
	 *
	 * @param array   $post_states Post states.
	 * @param WP_Post $post        Post.
	 *
	 * @return array
	 */
	public function display_post_states( $post_states, $post ) {
		if ( 'lazyblocks' === $post->post_type && get_post_meta( $post->ID, self::CREATED_META, true ) ) {
			$post_states['lazyblocks-ability-created'] = __( 'Created by AI agent', 'lazy-blocks' );
		}

		return $post_states;
	}

	/**
	 * Register the ability category. Required before WordPress 7.2.
	 */
	public function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Lazy Blocks', 'lazy-blocks' ),
				'description' => __( 'Abilities that read and manage blocks made in the Lazy Blocks builder.', 'lazy-blocks' ),
			)
		);
	}

	/**
	 * Register abilities.
	 */
	public function register_abilities() {
		require_once __DIR__ . '/class-ability-with-controls.php';

		$block_schema    = $this->get_block_schema();
		$block_selector  = array(
			'type'                 => 'object',
			'properties'           => array(
				'id'   => array(
					'type'        => 'integer',
					'description' => __( 'Block post ID.', 'lazy-blocks' ),
					'minimum'     => 1,
				),
				'slug' => array(
					'type'        => 'string',
					'description' => __( 'Block slug or full block name.', 'lazy-blocks' ),
					'minLength'   => 1,
				),
				'name' => array(
					'type'        => 'string',
					'description' => __( 'Same as slug.', 'lazy-blocks' ),
					'minLength'   => 1,
				),
			),
			'oneOf'                => array(
				array( 'required' => array( 'id' ) ),
				array( 'required' => array( 'slug' ) ),
				array( 'required' => array( 'name' ) ),
			),
			'additionalProperties' => false,
		);
		$no_input        = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
		$source_schema   = array(
			'type' => 'string',
			'enum' => array( 'database', 'code', 'file' ),
		);
		$nullable_id     = array( 'type' => array( 'integer', 'null' ) );
		$controls_schema = array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'name'  => array( 'type' => 'string' ),
					'label' => array( 'type' => 'string' ),
					'type'  => array( 'type' => 'string' ),
				),
			),
		);

		$read_schema               = $block_schema;
		$read_schema['properties'] = array_replace(
			$block_schema['properties'],
			array(
				'id'                => $nullable_id,
				'source'            => $source_schema,
				'name'              => array( 'type' => 'string' ),
				'attributes_schema' => array( 'type' => 'object' ),
			)
		);

		wp_register_ability(
			'lazy-blocks/list-blocks',
			array(
				'label'               => __( 'List Lazy Blocks', 'lazy-blocks' ),
				'description'         => __( 'Lists blocks from the database, PHP registrations and block files, with their categories and controls. Only database blocks have a post ID. Read other blocks by slug.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $no_input,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'blocks' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'          => $block_schema['properties']['id'],
									'title'       => array( 'type' => 'string' ),
									'status'      => array( 'type' => 'string' ),
									'slug'        => array( 'type' => 'string' ),
									'category'    => array( 'type' => 'string' ),
									'description' => array( 'type' => 'string' ),
									'controls'    => $controls_schema,
									'source'      => $source_schema,
								),
							),
						),
					),
				),
				'execute_callback'    => array( $this, 'list_blocks' ),
				'permission_callback' => array( $this, 'permission' ),
				'meta'                => $this->get_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'lazy-blocks/get-block',
			array(
				'label'               => __( 'Get Lazy Block', 'lazy-blocks' ),
				'description'         => __( 'Returns the block definition, its full WordPress block name, and the JSON Schema of its block attributes.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $block_selector,
				'output_schema'       => $read_schema,
				'execute_callback'    => array( $this, 'get_block' ),
				'permission_callback' => array( $this, 'permission' ),
				'meta'                => $this->get_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'lazy-blocks/create-block',
			array(
				'ability_class'       => LazyBlocks_Ability_With_Controls::class,
				'label'               => __( 'Create Lazy Block', 'lazy-blocks' ),
				'description'         => __( 'Creates and publishes a new Lazy Blocks block. Data keys not given take the builder defaults.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'title' => array(
							'type'        => 'string',
							'description' => __( 'Block title.', 'lazy-blocks' ),
							'minLength'   => 1,
						),
						'data'  => $block_schema['properties']['data'],
					),
					'required'             => array( 'title' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $block_schema,
				'execute_callback'    => array( $this, 'create_block' ),
				'permission_callback' => array( $this, 'create_permission' ),
				'meta'                => $this->get_meta( false, false, false ),
			)
		);

		wp_register_ability(
			'lazy-blocks/update-block',
			array(
				'ability_class'       => LazyBlocks_Ability_With_Controls::class,
				'label'               => __( 'Update Lazy Block', 'lazy-blocks' ),
				'description'         => __( 'Updates the title or builder data of a Lazy Blocks block. Only the given top-level data keys change, and each given key is replaced whole: a given controls or supports object replaces the stored one instead of merging into it.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'    => array(
							'type'        => 'integer',
							'description' => __( 'Block post ID.', 'lazy-blocks' ),
							'minimum'     => 1,
						),
						'title' => array(
							'type'        => 'string',
							'description' => __( 'New block title.', 'lazy-blocks' ),
							'minLength'   => 1,
						),
						'data'  => $block_schema['properties']['data'],
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $block_schema,
				'execute_callback'    => array( $this, 'update_block' ),
				'permission_callback' => array( $this, 'update_permission' ),
				'meta'                => $this->get_meta( false, true, false ),
			)
		);

		wp_register_ability(
			'lazy-blocks/list-controls',
			array(
				'label'               => __( 'List Lazy Blocks controls', 'lazy-blocks' ),
				'description'         => __( 'Lists the registered control types and their settings, restrictions and block attribute schemas.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $no_input,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'controls' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'type'             => array( 'type' => 'string' ),
									'label'            => array( 'type' => 'string' ),
									'category'         => array( 'type' => 'string' ),
									'settings'         => array( 'type' => 'object' ),
									'restrictions'     => array( 'type' => 'object' ),
									'attribute_schema' => array( 'type' => 'object' ),
								),
							),
						),
					),
				),
				'execute_callback'    => array( $this, 'list_controls' ),
				'permission_callback' => array( $this, 'permission' ),
				'meta'                => $this->get_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'lazy-blocks/render-block',
			array(
				'label'               => __( 'Render Lazy Block', 'lazy-blocks' ),
				'description'         => __( 'Renders a Lazy Blocks block as HTML. Pass attributes from the schema returned by get-block.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'       => $block_selector['properties']['slug'],
						'attributes' => array( 'type' => 'object' ),
						'post_id'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'Post ID to use as the rendering context.', 'lazy-blocks' ),
						),
					),
					'required'             => array( 'name' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'html' => array( 'type' => 'string' ) ),
				),
				'execute_callback'    => array( $this, 'render_block' ),
				'permission_callback' => static function ( $input ) {
					return true === LazyBlocks_Rest::render_block_permission( $input['post_id'] ?? 0 );
				},
				'meta'                => $this->get_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'lazy-blocks/delete-block',
			array(
				'label'               => __( 'Trash Lazy Block', 'lazy-blocks' ),
				'description'         => __( 'Moves a database block to the WordPress trash by its post ID so it can be restored. Code and file blocks are read-only.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'id' => $block_selector['properties']['id'] ),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'     => array( 'type' => 'integer' ),
						'status' => array(
							'type' => 'string',
							'enum' => array( 'trash' ),
						),
					),
				),
				'execute_callback'    => array( $this, 'delete_block' ),
				'permission_callback' => array( $this, 'delete_permission' ),
				'meta'                => $this->get_meta( false, true, true ),
			)
		);

		wp_register_ability(
			'lazy-blocks/create-block-from-description',
			array(
				'label'               => __( 'Create a Lazy Blocks block from a description', 'lazy-blocks' ),
				'description'         => __( 'Provides a guided workflow for creating a block with the registered Lazy Blocks controls.', 'lazy-blocks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'description' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => __( 'Describe the block, its controls, and the output it should render.', 'lazy-blocks' ),
						),
					),
					'required'             => array( 'description' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'text' => array( 'type' => 'string' ) ),
				),
				'execute_callback'    => array( $this, 'create_block_prompt' ),
				'permission_callback' => array( $this, 'create_permission' ),
				'meta'                => $this->get_meta( true, false, true, 'prompt' ),
			)
		);
	}

	/**
	 * Ability meta.
	 *
	 * @param bool   $is_readonly Whether the ability only reads.
	 * @param bool   $destructive Whether the ability may overwrite existing data.
	 * @param bool   $idempotent  Whether repeated calls have no additional effect.
	 * @param string $type    MCP component type.
	 *
	 * @return array
	 */
	private function get_meta( $is_readonly, $destructive, $idempotent, $type = 'tool' ) {
		return array(
			'annotations'  => array(
				'readonly'    => $is_readonly,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			),
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => $type,
			),
		);
	}

	/**
	 * Schema of one block in the builder format.
	 *
	 * @return array
	 */
	private function get_block_schema() {
		$keys = array();

		foreach ( array_keys( lazyblocks()->blocks()->get_block_defaults() ) as $meta_key ) {
			$keys[] = substr( $meta_key, strlen( self::META_PREFIX ) );
		}

		$pro_assets = array();
		foreach ( $this->get_pro_asset_hints() as $key => $hint ) {
			$pro_assets[ $key ] = array( 'type' => 'string' );
			if ( ! lazyblocks()->is_pro() ) {
				$pro_assets[ $key ]['description'] = $this->get_pro_asset_warning() . ' ' . $hint;
			}
		}

		return array(
			'type'       => 'object',
			'properties' => array(
				'id'     => array( 'type' => 'integer' ),
				'title'  => array( 'type' => 'string' ),
				'status' => array( 'type' => 'string' ),
				'notice' => array(
					'type'        => 'string',
					'description' => __( 'Saved data that has no effect on this site, and what to do instead. Present only when there is such data.', 'lazy-blocks' ),
				),
				'data'   => array(
					'type'                 => 'object',
					'description'          => sprintf(
						/* translators: %s: comma-separated list of data keys. */
						__( 'Block builder data. Keys: %s.', 'lazy-blocks' ),
						implode( ', ', $keys )
					),
					'properties'           => array(
						'slug'               => array( 'type' => 'string' ),
						'icon'               => array( 'type' => 'string' ),
						'description'        => array( 'type' => 'string' ),
						'keywords'           => array(
							'type'        => 'string',
							'description' => __( 'Comma-separated keywords.', 'lazy-blocks' ),
						),
						'category'           => array( 'type' => 'string' ),
						'controls'           => array(
							'type'        => array( 'object', 'array' ),
							'description' => __( 'Controls keyed by control ID.', 'lazy-blocks' ),
						),
						'code_output_method' => array(
							'type' => 'string',
							'enum' => array( 'html', 'php', 'template' ),
						),
						'code_frontend_html' => array( 'type' => 'string' ),
						'code_editor_html'   => array( 'type' => 'string' ),
						'code_single_output' => array( 'type' => 'boolean' ),
						'code_show_preview'  => array( 'type' => 'string' ),
					) + $pro_assets,
					'additionalProperties' => true,
				),
			),
		);
	}

	/**
	 * Why a Pro-only data key has no effect without Pro.
	 *
	 * @return string
	 */
	private function get_pro_asset_warning() {
		return __( 'Works only with Lazy Blocks Pro, which is not active on this site: the value is saved but never loaded.', 'lazy-blocks' );
	}

	/**
	 * Data keys that only Pro loads, with the place for their code without Pro.
	 *
	 * @return string[]
	 */
	private function get_pro_asset_hints() {
		return array(
			'style_block'  => __( 'Put the CSS in a <style> tag in the block output instead: code_frontend_html, or the theme file when code_output_method is template. If the block has its own code_editor_html, put it there too.', 'lazy-blocks' ),
			'style_editor' => __( 'Put CSS for the editor only in a <style> tag in code_editor_html instead. The editor uses code_editor_html while code_single_output is false.', 'lazy-blocks' ),
			'script_view'  => __( 'Put the JavaScript in a <script> tag in the block output instead. The tag prints again for every copy of the block on a page, so let it set up only its own copy and declare no global variables.', 'lazy-blocks' ),
		);
	}

	/**
	 * Point out saved CSS and scripts that this site does not load.
	 *
	 * @param array $block Ability output for one block.
	 * @return array
	 */
	private function add_notice( $block ) {
		$unused = array_intersect_key( $this->get_pro_asset_hints(), array_filter( $block['data'] ) );

		if ( $unused && ! lazyblocks()->is_pro() ) {
			$block['notice'] = implode( ', ', array_keys( $unused ) ) . ': ' . $this->get_pro_asset_warning() . ' ' . implode( ' ', $unused );
		}

		return $block;
	}

	/**
	 * Check access to the block builder.
	 *
	 * @return bool
	 */
	public function permission() {
		return current_user_can( 'edit_lazyblocks' );
	}

	/**
	 * Permission callback for create-block, which publishes the new block.
	 *
	 * @return bool
	 */
	public function create_permission() {
		return $this->permission() && current_user_can( get_post_type_object( 'lazyblocks' )->cap->publish_posts );
	}

	/**
	 * Permission callback for update-block.
	 *
	 * @param array $input Ability input.
	 *
	 * @return bool
	 */
	public function update_permission( $input ) {
		if ( ! $this->permission() ) {
			return false;
		}

		$post = $this->get_block_post( $input['id'] );

		// A missing block is reported as not found by the execute callback.
		return is_wp_error( $post ) || current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * List blocks, including database drafts and blocks registered outside the database.
	 *
	 * @return array
	 */
	public function list_blocks() {
		$blocks = array();
		foreach ( $this->get_block_posts() as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$data     = $this->get_data( $post->ID );
			$blocks[] = array(
				'id'          => $post->ID,
				'title'       => $post->post_title,
				'status'      => $post->post_status,
				'slug'        => (string) get_post_meta( $post->ID, self::META_PREFIX . 'slug', true ),
				'category'    => (string) $data['category'],
				'description' => (string) get_post_meta( $post->ID, self::META_PREFIX . 'description', true ),
				'controls'    => $this->summarize_controls( $data['controls'] ),
				'source'      => 'database',
			);
		}

		foreach ( lazyblocks()->blocks()->get_blocks() as $block ) {
			if ( empty( $block['id'] ) ) {
				$blocks[] = array(
					'title'       => (string) $block['title'],
					'status'      => 'publish',
					'slug'        => $block['slug'],
					'category'    => (string) $block['category'],
					'description' => (string) $block['description'],
					'controls'    => $this->summarize_controls( $block['controls'] ),
					'source'      => empty( $block['file_backed'] ) ? 'code' : 'file',
				);
			}
		}

		return array( 'blocks' => $blocks );
	}

	/**
	 * Get database blocks in the order used by list-blocks.
	 *
	 * @return WP_Post[]
	 */
	private function get_block_posts() {
		return get_posts(
			array(
				'post_type'      => 'lazyblocks',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Return the common fields agents use to identify a control.
	 *
	 * @param array $controls Block controls.
	 * @return array
	 */
	private function summarize_controls( $controls ) {
		$result = array();
		foreach ( (array) $controls as $control ) {
			if ( isset( $control['type'] ) ) {
				$result[] = array(
					'name'  => (string) ( $control['name'] ?? '' ),
					'label' => (string) ( $control['label'] ?? '' ),
					'type'  => (string) $control['type'],
				);
			}
		}
		return $result;
	}

	/**
	 * Get a block definition and the schema of its content attributes.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_block( $input ) {
		$block = $this->find_block( $input );
		if ( is_wp_error( $block ) ) {
			return $block;
		}
		if ( $block instanceof WP_Post ) {
			if ( ! current_user_can( 'edit_post', $block->ID ) ) {
				return new WP_Error( 'lazy_blocks_read_forbidden', __( 'You are not allowed to read this block definition.', 'lazy-blocks' ), array( 'status' => 403 ) );
			}

			$definition = lazyblocks()->blocks()->marshal_block_data_with_controls( $block->ID, $block->post_title, null, lazyblocks()->controls()->get_controls() );
			return $this->prepare_block( $block ) + $this->get_definition_info( $definition, 'database' );
		}

		$is_file = ! empty( $block['file_backed'] );
		if ( $is_file ) {
			$file = lazyblocks()->file_blocks()->open( $block['slug'] );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			$data = $file['data'];
		} else {
			$data = array(
				'slug'                 => $block['slug'],
				'description'          => $block['description'],
				'category'             => $block['category'],
				'icon'                 => is_string( $block['icon'] ) ? $block['icon'] : '',
				'keywords'             => implode( ',', (array) $block['keywords'] ),
				'controls'             => $block['controls'],
				'supports'             => $block['supports'],
				'styles'               => $block['styles'],
				'condition_post_types' => $block['condition'],
			);
			if ( 'php' === ( $block['code']['output_method'] ?? '' ) ) {
				unset( $block['code']['frontend_html'], $block['code']['editor_html'] );
			}
			foreach ( array( 'code', 'style', 'script' ) as $section ) {
				foreach ( (array) $block[ $section ] as $key => $value ) {
					if ( ! str_ends_with( $key, '_callback' ) ) {
						$data[ $section . '_' . $key ] = $value;
					}
				}
			}
		}

		return $this->add_notice(
			array(
				'id'     => null,
				'title'  => (string) $block['title'],
				'status' => 'publish',
				'data'   => $data,
			)
		) + $this->get_definition_info( $block, $is_file ? 'file' : 'code' );
	}

	/**
	 * Resolve a block selector. Prefer the active definition for a shared slug.
	 *
	 * @param array $input Ability input.
	 * @return WP_Post|array|WP_Error
	 */
	private function find_block( $input ) {
		if ( isset( $input['id'] ) ) {
			return $this->get_block_post( $input['id'] );
		}

		$slug   = $input['slug'] ?? $input['name'];
		$name   = $this->get_block_name( $slug );
		$blocks = lazyblocks()->blocks();
		$block  = $blocks->get_block( $name );
		if ( $block ) {
			return empty( $block['id'] ) ? $block : $this->get_block_post( $block['id'] );
		}

		foreach ( $this->get_block_posts() as $post ) {
			$raw_slug = get_post_meta( $post->ID, self::META_PREFIX . 'slug', true );
			if ( $raw_slug === $slug || $name === $this->get_block_name( $raw_slug ) ) {
				return $post;
			}
		}

		return new WP_Error( 'lazy_blocks_block_not_found', __( 'Block not found.', 'lazy-blocks' ), array( 'status' => 404 ) );
	}

	/**
	 * Resolve an unqualified slug in the default namespace.
	 *
	 * @param string $slug Slug or full block name.
	 * @return string
	 */
	private function get_block_name( $slug ) {
		return str_contains( $slug, '/' ) ? $slug : 'lazyblock/' . $slug;
	}

	/**
	 * List registered controls and the attributes they produce.
	 *
	 * @return array
	 */
	public function list_controls() {
		$controls = array();
		foreach ( lazyblocks()->controls()->get_controls() as $type => $definition ) {
			$settings = $definition['attributes'] ?? array();
			$control  = array_merge(
				$settings,
				array(
					'type'         => $type,
					'name'         => 'value',
					'child_of'     => '',
					'save_in_meta' => 'false',
				)
			);
			$block    = array(
				'slug'     => 'lazyblock/example',
				'controls' => array( 'value' => $control ),
			);
			$schema   = $this->get_attribute_properties( $block )['value'];
			if ( 'false' === ( $settings['multiple'] ?? null ) ) {
				$block['controls']['value']['multiple'] = 'true';
				$multiple_schema                        = $this->get_attribute_properties( $block )['value'];
				if ( $schema['type'] !== $multiple_schema['type'] ) {
					$schema = array(
						'oneOf' => array(
							$schema,
							array( 'description' => __( 'With the multiple setting enabled.', 'lazy-blocks' ) ) + $multiple_schema,
						),
					);
				}
			}
			$controls[] = array(
				'type'             => $type,
				'label'            => $definition['label'],
				'category'         => $definition['category'],
				'settings'         => (object) $settings,
				'restrictions'     => (object) ( $definition['restrictions'] ?? array() ),
				'attribute_schema' => $schema,
			);
		}

		return array( 'controls' => $controls );
	}

	/**
	 * Render a block using the same path as the editor preview.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function render_block( $input ) {
		$name       = $this->get_block_name( $input['name'] );
		$attributes = rest_sanitize_object( $input['attributes'] ?? array() );
		$type       = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( $type ) {
			$attributes = $type->prepare_attributes_for_render( $attributes );
		}

		$result = LazyBlocks_Rest::render_block( $name, $attributes, $input['post_id'] ?? 0 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$html = $result['output'] ?? '';
		return is_wp_error( $html ) ? $html : array( 'html' => $html );
	}

	/**
	 * Require the delete capability on database blocks.
	 *
	 * @param array $input Ability input.
	 * @return bool
	 */
	public function delete_permission( $input ) {
		$block = $this->get_block_post( $input['id'] );

		return is_wp_error( $block ) ? $this->permission() : current_user_can( 'delete_post', $block->ID );
	}

	/**
	 * Move a block to the WordPress trash.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function delete_block( $input ) {
		$block = $this->get_block_post( $input['id'] );
		if ( is_wp_error( $block ) ) {
			return $block;
		}
		if ( ! current_user_can( 'delete_post', $block->ID ) ) {
			return new WP_Error( 'lazy_blocks_delete_forbidden', __( 'You are not allowed to move this block to the trash.', 'lazy-blocks' ), array( 'status' => 403 ) );
		}
		if ( ! EMPTY_TRASH_DAYS ) {
			return new WP_Error( 'lazy_blocks_trash_disabled', __( 'WordPress trash is disabled on this site.', 'lazy-blocks' ), array( 'status' => 409 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/post.php';
		if ( wp_check_post_lock( $block->ID ) ) {
			return new WP_Error( 'lazy_blocks_block_locked', __( 'This block is currently being edited by another user.', 'lazy-blocks' ), array( 'status' => 409 ) );
		}

		wp_trash_post( $block->ID );
		if ( 'trash' !== get_post_status( $block->ID ) ) {
			return new WP_Error( 'lazy_blocks_trash_failed', __( 'The block could not be moved to the trash.', 'lazy-blocks' ), array( 'status' => 409 ) );
		}

		return array(
			'id'     => $block->ID,
			'status' => 'trash',
		);
	}

	/**
	 * Return instructions for creating a block from a description.
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public function create_block_prompt( $input ) {
		return array(
			'text' => sprintf(
				/* translators: %s: the requested block description. */
				__( 'Create a Lazy Blocks block from this description: %s', 'lazy-blocks' ),
				$input['description']
			) . "\n\n" . __( 'First call mcp-adapter-execute-ability with {"ability_name":"lazy-blocks/list-controls","parameters":{}}. Choose registered control types and use their settings and restrictions. On the default MCP server, call mcp-adapter-get-ability-info with {"ability_name":"lazy-blocks/create-block"} to read the input schema. Then call mcp-adapter-execute-ability with {"ability_name":"lazy-blocks/create-block","parameters":{"title":"Block title","data":{"slug":"block-slug","controls":{"control_1":{"type":"text","name":"heading","label":"Heading"}}}}}. Put builder settings under data and give each control its own ID. Use the control name in HTML placeholders such as {{heading}}. For HTML output set data.code_output_method to "html" and data.code_frontend_html to the markup. Code fields, including frontend HTML, editor HTML and view scripts, require the unfiltered_html capability. If permission is denied, explain which fields require it. PHP output executes on the server, so use it only if the request calls for PHP.', 'lazy-blocks' ),
		);
	}

	/**
	 * Create block.
	 *
	 * @param array $input Ability input.
	 *
	 * @return array|WP_Error
	 */
	public function create_block( $input ) {
		$data       = $input['data'] ?? array();
		$has_filter = has_filter( 'lzb/block_data_before_write' );
		$slug       = $this->resolve_slug( $data['slug'] ?? '', $input['title'], 0, ! $has_filter );

		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$data['slug'] = $slug;

		$allowed = $this->check_code_fields( $data, array() );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$submitted = lazyblocks()->blocks()->sanitize_submitted_block_data( $this->prefix_block_data( $data ) );
		$meta      = $this->filter_write_meta( 0, $submitted, 'ability_create', $input['title'], $has_filter );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}

		$post_id = wp_insert_post(
			array(
				'post_title'  => wp_strip_all_tags( $input['title'] ),
				'post_status' => 'publish',
				'post_type'   => 'lazyblocks',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$this->save_data( $post_id, $meta );

		update_post_meta(
			$post_id,
			self::CREATED_META,
			wp_slash(
				array(
					'user_id'  => get_current_user_id(),
					'date_gmt' => current_time( 'mysql', true ),
					'client'   => $this->get_client_name(),
				)
			)
		);

		return $this->prepare_block( get_post( $post_id ) );
	}

	/**
	 * Update block.
	 *
	 * @param array $input Ability input.
	 *
	 * @return array|WP_Error
	 */
	public function update_block( $input ) {
		$post = $this->get_block_post( $input['id'] );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( isset( $input['data'] ) ) {
			$allowed = $this->check_code_fields( $input['data'], $this->prepare_block( $post )['data'] );

			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}

		$has_filter = has_filter( 'lzb/block_data_before_write' );
		$has_slug   = isset( $input['data']['slug'] );
		$title      = $input['title'] ?? $post->post_title;
		if ( $has_slug ) {
			$slug = $this->resolve_slug( $input['data']['slug'], $title, $post->ID, ! $has_filter );

			if ( is_wp_error( $slug ) ) {
				return $slug;
			}

			$input['data']['slug'] = $slug;
		}

		$submitted = isset( $input['data'] ) ? lazyblocks()->blocks()->sanitize_submitted_block_data( $this->prefix_block_data( $input['data'] ) ) : array();
		$meta      = null;
		$proposed  = array();
		if ( isset( $input['data'] ) && $has_filter ) {
			$proposed = array_replace( $this->prefix_block_data( $this->get_data( $post->ID ) ), $submitted );
			$meta     = $this->filter_write_meta( $post->ID, $proposed, 'ability_update', $title, $has_slug );
			if ( is_wp_error( $meta ) ) {
				return $meta;
			}
		}

		if ( isset( $input['title'] ) ) {
			$result = wp_update_post(
				array(
					'ID'         => $post->ID,
					'post_title' => wp_strip_all_tags( $input['title'] ),
				),
				true
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( isset( $input['data'] ) ) {
			if ( null === $meta || isset( $input['title'] ) ) {
				$current = array_replace( $this->prefix_block_data( $this->get_data( $post->ID ) ), $submitted );

				if ( null !== $meta ) {
					foreach ( $meta as $key => $value ) {
						if ( ! array_key_exists( $key, $proposed ) || $proposed[ $key ] !== $value ) {
							$current[ $key ] = $value;
						}
					}
					$current = array_diff_key( $current, array_diff_key( $proposed, $meta ) );
				}

				$meta = $current;
			}

			$this->save_data( $post->ID, $meta );
		}

		return $this->prepare_block( get_post( $post->ID ) );
	}

	/**
	 * Resolve the slug a block will be saved with, and refuse one the editor cannot register
	 * or another block already uses.
	 *
	 * @param string $slug    Requested slug. Empty derives it from the title, as the builder does.
	 * @param string $title   Block title.
	 * @param int    $post_id ID of the block being saved, 0 for a new one.
	 * @param bool   $check_collision Whether to check for a slug collision.
	 *
	 * @return string|WP_Error
	 */
	private function resolve_slug( $slug, $title, $post_id, $check_collision = true ) {
		$blocks = lazyblocks()->blocks();

		if ( '' === $slug ) {
			$slug = sanitize_title( $title );
		}

		$slug = $blocks->sanitize_slug( $slug );

		// The same pattern the builder validates (assets/utils/block-slug isValidSlug).
		$name = false === strpos( $slug, '/' ) ? 'lazyblock/' . $slug : $slug;

		if ( ! preg_match( '/^[a-z][a-z0-9-]*\/[a-z][a-z0-9-]*$/', $name ) ) {
			return new WP_Error(
				'lazy_blocks_invalid_slug',
				__( 'Block slug must include only lowercase alphanumeric characters or dashes, and start with a letter.', 'lazy-blocks' ),
				array( 'status' => 400 )
			);
		}

		if ( ! $check_collision || ( $post_id && get_post_meta( $post_id, self::META_PREFIX . 'slug', true ) === $slug ) ) {
			return $slug;
		}

		$taken = (bool) get_posts(
			array(
				'post_type'      => 'lazyblocks',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'post__not_in'   => array( $post_id ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => self::META_PREFIX . 'slug',
						'value' => $slug,
					),
				),
			)
		);

		if ( ! $taken ) {
			foreach ( $blocks->get_blocks() as $block ) {
				if ( isset( $block['slug'] ) && $name === $block['slug'] && ( empty( $block['id'] ) || (int) $block['id'] !== $post_id ) ) {
					$taken = true;
					break;
				}
			}
		}

		// A block being saved is registered under its stored slug, so a registered new name belongs to another block.
		if ( ! $taken ) {
			$taken = WP_Block_Type_Registry::get_instance()->is_registered( $name );
		}

		if ( $taken ) {
			return new WP_Error(
				'lazy_blocks_slug_taken',
				__( 'Another block already uses this slug.', 'lazy-blocks' ),
				array( 'status' => 400 )
			);
		}

		return $slug;
	}

	/**
	 * Refuse code fields from a user who may not post unfiltered HTML. save_meta_boxes() would
	 * drop them silently, and the caller would not learn that its code was not saved.
	 *
	 * @param array $data   Block data to save.
	 * @param array $stored Block data saved now, as get-block returns it. Empty for a new block.
	 *
	 * @return true|WP_Error
	 */
	private function check_code_fields( $data, $stored ) {
		$blocks = lazyblocks()->blocks();

		if ( $blocks->is_allowed_unfiltered_html() ) {
			return true;
		}

		$refused = array();

		// save_meta_boxes() skips the built-in keys even when a site filters them out of the list.
		$meta_keys = array_unique( array_merge( LazyBlocks_Blocks::UNFILTERED_BLOCK_META_KEYS, $blocks->get_unfiltered_block_meta_keys() ) );

		foreach ( $meta_keys as $meta_key ) {
			if ( ! str_starts_with( $meta_key, self::META_PREFIX ) ) {
				continue;
			}

			$key   = substr( $meta_key, strlen( self::META_PREFIX ) );
			$saved = (string) ( $stored[ $key ] ?? '' );

			// A value equal to the saved one changes nothing, so get-block output can be sent back.
			if ( array_key_exists( $key, $data ) && (string) $data[ $key ] !== $saved ) {
				$refused[] = $key;
			}
		}

		if ( isset( $data['code_output_method'] ) && $blocks->is_php_output_switch( self::META_PREFIX . 'code_output_method', $stored['code_output_method'] ?? '', $data['code_output_method'] ) ) {
			$refused[] = 'code_output_method';
		}

		if ( ! $refused ) {
			return true;
		}

		return new WP_Error(
			'lazy_blocks_unfiltered_html_required',
			sprintf(
				/* translators: %s: comma-separated list of data keys. */
				__( 'Only users allowed to post unfiltered HTML can change the block code: %s. Remove these keys from data, or run the ability as a user with the unfiltered_html capability.', 'lazy-blocks' ),
				implode( ', ', $refused )
			),
			array( 'status' => 403 )
		);
	}

	/**
	 * Name of the application password the request authenticated with, which MCP clients
	 * connect through. The MCP Adapter passes no client name to abilities.
	 *
	 * @return string
	 */
	private function get_client_name() {
		$uuid = rest_get_authenticated_app_password();

		if ( ! $uuid ) {
			return '';
		}

		$password = WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid );

		return $password ? $password['name'] : '';
	}

	/**
	 * Get block post by ID.
	 *
	 * @param int $id Post ID.
	 *
	 * @return WP_Post|WP_Error
	 */
	private function get_block_post( $id ) {
		$post = get_post( $id );

		if ( ! $post || 'lazyblocks' !== $post->post_type || 'trash' === $post->post_status ) {
			return new WP_Error(
				'lazy_blocks_block_not_found',
				__( 'Block not found.', 'lazy-blocks' ),
				array( 'status' => 404 )
			);
		}

		return $post;
	}

	/**
	 * Block data without the meta prefix, as the builder's get-block-data route returns it.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return array
	 */
	private function get_data( $post_id ) {
		$data = array();

		foreach ( lazyblocks()->blocks()->get_meta_boxes( $post_id ) as $key => $val ) {
			$data[ substr( $key, strlen( self::META_PREFIX ) ) ] = $val;
		}

		return $data;
	}

	/**
	 * Add the storage prefix to ability block keys.
	 *
	 * @param array $data Ability block data.
	 * @return array
	 */
	private function prefix_block_data( $data ) {
		$meta = array();

		foreach ( $data as $key => $val ) {
			$meta[ self::META_PREFIX . $key ] = $val;
		}

		return $meta;
	}

	/**
	 * Filter proposed metadata and validate any change to the ability's slug.
	 *
	 * @param int    $post_id Destination post ID, or 0 before creation.
	 * @param array  $meta    Proposed metadata with the storage prefix.
	 * @param string $source  Write source.
	 * @param string $title   Proposed block title.
	 * @param bool   $check_slug Whether collision checking was deferred until after filtering.
	 * @return array|WP_Error
	 */
	private function filter_write_meta( $post_id, $meta, $source, $title, $check_slug ) {
		$filtered = lazyblocks()->blocks()->filter_block_data_before_write( $post_id, $meta, $source );
		$slug_key = self::META_PREFIX . 'slug';

		if ( $check_slug || ( $filtered[ $slug_key ] ?? '' ) !== ( $meta[ $slug_key ] ?? '' ) ) {
			$slug = $this->resolve_slug( $filtered[ $slug_key ] ?? '', $title, $post_id );
			if ( is_wp_error( $slug ) ) {
				return $slug;
			}
			$filtered[ $slug_key ] = $slug;
		}

		return $filtered;
	}

	/**
	 * Store filtered block metadata using the shared writer.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta    Filtered block metadata.
	 */
	private function save_data( $post_id, $meta ) {
		lazyblocks()->blocks()->save_meta_boxes( $post_id, $meta, null );
		lazyblocks()->blocks()->clear_blocks_cache();
	}

	/**
	 * Prepare ability output for one block.
	 *
	 * @param WP_Post $post Block post.
	 *
	 * @return array
	 */
	private function prepare_block( $post ) {
		$data   = $this->get_data( $post->ID );
		$schema = $this->get_block_schema();

		// get_meta_value() turns any stored 'true'/'false' into a boolean, also for text fields.
		foreach ( $schema['properties']['data']['properties'] as $key => $property ) {
			if ( 'string' === $property['type'] && isset( $data[ $key ] ) && is_bool( $data[ $key ] ) ) {
				$data[ $key ] = $data[ $key ] ? 'true' : 'false';
			}
		}

		return $this->add_notice(
			array(
				'id'     => $post->ID,
				'title'  => $post->post_title,
				'status' => $post->post_status,
				'data'   => $data,
			)
		);
	}

	/**
	 * Describe the block name, origin and attributes used in post content.
	 *
	 * @param array  $block  Runtime block definition.
	 * @param string $source Where the definition is stored.
	 * @return array
	 */
	private function get_definition_info( $block, $source ) {
		$type       = WP_Block_Type_Registry::get_instance()->get_registered( $block['slug'] );
		$attributes = null;
		if ( $type && ( 'database' !== $source || ( lazyblocks()->blocks()->get_block( $block['slug'] )['id'] ?? null ) === $block['id'] ) ) {
			$attributes = $type->get_attributes();
		}

		return array(
			'source'            => $source,
			'name'              => $block['slug'],
			'attributes_schema' => array(
				'type'       => 'object',
				'properties' => $this->get_attribute_properties( $block, '', $attributes ),
			),
		);
	}

	/**
	 * Describe the attributes registered for a block or stored in a repeater row.
	 *
	 * @param array         $block      Runtime block definition.
	 * @param string|number $child_of   Parent repeater ID for row attributes.
	 * @param array|null    $attributes Registered attributes, when available.
	 * @return array
	 */
	private function get_attribute_properties( $block, $child_of = '', $attributes = null ) {
		$attributes = $attributes ?? lazyblocks()->blocks()->prepare_block_attributes( $block['controls'], $child_of, $block );
		if ( '' !== $child_of ) {
			$attributes = array_intersect_key(
				$attributes,
				array_flip( array_column( wp_list_filter( $block['controls'], array( 'child_of' => $child_of ) ), 'name' ) )
			);
		}

		$media_properties = array(
			'id'  => array( 'type' => 'integer' ),
			'url' => array( 'type' => 'string' ),
			'alt' => array( 'type' => 'string' ),
		);
		foreach ( $block['controls'] as $id => $control ) {
			$name = $control['name'];
			if ( $control['child_of'] !== $child_of || ! isset( $attributes[ $name ]['type'] ) ) {
				continue;
			}

			$types = (array) $attributes[ $name ]['type'];
			if ( in_array( $control['type'], array( 'image', 'file' ), true ) && in_array( 'object', $types, true ) ) {
				$attributes[ $name ] += array( 'properties' => $media_properties );
			} elseif ( 'gallery' === $control['type'] && in_array( 'array', $types, true ) ) {
				$attributes[ $name ] += array(
					'items' => array(
						'type'       => 'object',
						'properties' => $media_properties,
					),
				);
			} elseif ( 'repeater' === $control['type'] && in_array( 'array', $types, true ) ) {
				$items            = array( 'type' => 'object' );
				$child_attributes = $this->get_attribute_properties( $block, $id );
				if ( $child_attributes ) {
					$items['properties'] = $child_attributes;
				}
				$attributes[ $name ] += array( 'items' => $items );
			}
		}

		return $attributes;
	}
}

new LazyBlocks_Abilities();
