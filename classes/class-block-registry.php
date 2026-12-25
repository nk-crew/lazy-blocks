<?php
/**
 * Lazy Blocks registry.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All blocks, saved and registered in code: preparing their data, the list and its cache.
 */
class LazyBlocks_Block_Registry {
	/**
	 * Transient key prefix for blocks cache.
	 *
	 * @var string
	 */
	const BLOCKS_CACHE_KEY_PREFIX = 'lzb_blocks_cache_';

	/**
	 * Object cache group that holds the time of the last change of blocks.
	 */
	const BLOCKS_CACHE_GROUP = 'lazyblocks';

	/**
	 * Default block icon cache.
	 *
	 * @var string|null
	 */
	private static $default_icon = null;

	/**
	 * Cache hash for current request (includes controls and filter callbacks).
	 *
	 * @var string|null
	 */
	private static $cache_hash = null;

	/**
	 * Rules to sanitize SVG
	 *
	 * @var array
	 */
	private $kses_svg = array(
		'svg'      => array(
			'class'           => true,
			'aria-hidden'     => true,
			'aria-labelledby' => true,
			'role'            => true,
			'xmlns'           => true,
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,   // <= Must be lower case!
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		),
		'g'        => array(
			'fill'            => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'opacity'         => true,
			'fill-opacity'    => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
		),
		'title'    => array( 'title' => true ),
		'path'     => array(
			'd'                 => true,
			'fill'              => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
		),
		'rect'     => array(
			'x'                 => true,
			'y'                 => true,
			'fill'              => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'width'             => true,
			'height'            => true,
			'rx'                => true,
			'ry'                => true,
			'transform'         => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
		),
		'circle'   => array(
			'cx'               => true,
			'cy'               => true,
			'r'                => true,
			'fill'             => true,
			'opacity'          => true,
			'fill-opacity'     => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-dasharray' => true,
			'stroke-opacity'   => true,
			'transform'        => true,
		),
		'ellipse'  => array(
			'cx'               => true,
			'cy'               => true,
			'rx'               => true,
			'ry'               => true,
			'fill'             => true,
			'opacity'          => true,
			'fill-opacity'     => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-dasharray' => true,
			'stroke-opacity'   => true,
			'transform'        => true,
		),
		'line'     => array(
			'x1'               => true,
			'y1'               => true,
			'x2'               => true,
			'y2'               => true,
			'opacity'          => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-linecap'   => true,
			'stroke-dasharray' => true,
			'stroke-opacity'   => true,
			'transform'        => true,
		),
		'polyline' => array(
			'points'            => true,
			'fill'              => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
			'transform'         => true,
		),
		'polygon'  => array(
			'points'            => true,
			'fill'              => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
			'transform'         => true,
		),
	);

	/**
	 * Blocks list.
	 *
	 * @var array|null
	 */
	private $blocks = null;

	/**
	 * Blocks list added by user using add_blocks method.
	 *
	 * @var array|null
	 */
	private $user_blocks = null;

	/**
	 * Prepared blocks list cache for the current request.
	 *
	 * @var array
	 */
	private $blocks_result_cache = array();

	/**
	 * Bumped every time $blocks_result_cache is cleared.
	 *
	 * @var int
	 */
	private $blocks_result_cache_generation = 0;

	/**
	 * Stored settings of blocks.
	 *
	 * @var LazyBlocks_Block_Storage
	 */
	private $storage;

	/**
	 * Constructor.
	 *
	 * @param LazyBlocks_Block_Storage $storage Stored settings of blocks.
	 */
	public function __construct( $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Add block.
	 *
	 * @param array $data - block data.
	 */
	public function add_block( $data ) {
		if ( null === $this->user_blocks ) {
			$this->user_blocks = array();
		}

		$this->user_blocks[] = apply_filters( 'lzb/add_user_block', $data );
		$this->clear_blocks_result_cache();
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
		$order = strnatcasecmp( $title_a, $title_b );
		return 0 !== $order ? $order : strcmp( $key_a, $key_b );
	}

	/**
	 * Remove block.
	 *
	 * @param string $block_slug - block slug.
	 */
	public function remove_block( $block_slug ) {
		if ( is_array( $this->user_blocks ) ) {
			foreach ( $this->user_blocks as $k => $val ) {
				if ( isset( $val['slug'] ) && $val['slug'] === $block_slug ) {
					unset( $this->user_blocks[ $k ] );
					$this->clear_blocks_result_cache();
				}
			}
		}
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
		$result = array();

		foreach ( (array) $controls as $k => $control ) {
			if ( ! isset( $control['type'] ) ) {
				continue;
			}

			$control_data = $all_controls[ $control['type'] ] ?? $all_controls['undefined'] ?? null;

			if ( isset( $control_data['attributes'] ) ) {
				$result[ $k ] = array_merge( $control_data['attributes'], $control );
			}
		}

		return $result;
	}

	/**
	 * Convert block format.
	 *
	 * @param array $block_data - block data.
	 */
	public function marshal_block_data( $block_data ) {
		$all_controls = lazyblocks()->controls()->get_controls();
		return $this->marshal_block_data_with_controls( null, null, $block_data, $all_controls );
	}

	/**
	 * Summary of prepare_block_icon
	 *
	 * @param string $icon - icon string.
	 *
	 * @return string
	 */
	public function prepare_block_icon( $icon ) {
		// add default icon.
		if ( ! $icon ) {
			// Use cached default icon to avoid repeated file reads.
			if ( null === self::$default_icon ) {
				// phpcs:ignore
				self::$default_icon = file_get_contents( lazyblocks()->plugin_path() . 'assets/svg/icon-lazyblocks.svg' );
				self::$default_icon = str_replace( 'fill="white"', 'fill="currentColor"', self::$default_icon );
			}
			$icon = self::$default_icon;
		}

		if ( $icon && strpos( $icon, 'dashicons' ) === 0 ) {
			$icon = esc_attr( str_replace( 'dashicons-', 'dashicons dashicons-', $icon ) );
		} elseif ( $icon ) {
			$icon = wp_kses( $icon, $this->kses_svg );
		}

		return $icon;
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
		$get_meta_value = function ( $name ) use ( $id, $block_data ) {
			// Get post meta data.
			if ( $id ) {
				return $this->storage->get_meta_value_by_id( $name, $id );

				// Get provided block data.
			} elseif ( $block_data ) {
				return $this->storage->get_meta_value_by_block( $name, $block_data );

				// Get defaults.
			} else {
				return $this->storage->get_meta_value( $name, '' );
			}
		};

		$icon = $this->prepare_block_icon( $get_meta_value( 'lazyblocks_icon' ) );

		$keywords = esc_attr( $get_meta_value( 'lazyblocks_keywords' ) );
		if ( $keywords ) {
			$keywords = explode( ',', $keywords );
		} else {
			$keywords = array();
		}

		// prepare default control data.
		$controls = $this->prepare_block_controls( $get_meta_value( 'lazyblocks_controls' ), $all_controls );

		$align = $get_meta_value( 'lazyblocks_supports_align' );

		if ( ! is_bool( $align ) ) {
			$align          = (array) $align;
			$align_none_key = array_search( 'none', $align, true );

			if ( false !== $align_none_key ) {
				unset( $align[ $align_none_key ] );
			}
		}

		$styles = (array) $get_meta_value( 'lazyblocks_styles' );

		$sections = LazyBlocks_Definition_Schema::block_data_sections( $get_meta_value );

		// Source code of a block registered in PHP can come from callbacks. Saved blocks have none.
		$sections['code']['editor_callback']   = '';
		$sections['code']['frontend_callback'] = '';

		// Prepare supports.
		$supports          = $sections['supports'];
		$supports['align'] = $align;

		if ( is_array( $supports['typography'] ) ) {
			$experimental_map = array(
				'fontFamily'     => '__experimentalFontFamily',
				'textDecoration' => '__experimentalTextDecoration',
				'fontStyle'      => '__experimentalFontStyle',
				'fontWeight'     => '__experimentalFontWeight',
				'letterSpacing'  => '__experimentalLetterSpacing',
				'textTransform'  => '__experimentalTextTransform',
				'writingMode'    => '__experimentalWritingMode',
			);

			foreach ( $experimental_map as $old_key => $new_key ) {
				if ( isset( $supports['typography'][ $old_key ] ) ) {
					$supports['typography'][ $new_key ] = $supports['typography'][ $old_key ];
				}
			}
		}

		$supports['ghostkit']            = array_map( static fn( $value ) => (bool) $value, $supports['ghostkit'] );
		$supports['ghostkit']['effects'] = $supports['ghostkit']['effects'] || $get_meta_value( 'lazyblocks_supports_ghostkit_scroll_reveal' );

		// Core reads border support only from this experimental key. `border` stays for export/import round trips.
		$supports['__experimentalBorder'] = $supports['border'];

		$slug = esc_html( $get_meta_value( 'lazyblocks_slug' ) );
		if ( ! str_contains( $slug, '/' ) ) {
			$slug = 'lazyblock/' . $slug;
		}

		return apply_filters(
			'lzb/block_data',
			array(
				'id'             => $id,
				'title'          => $post_title,
				'icon'           => $icon,
				'keywords'       => $keywords,
				'slug'           => $slug,
				'description'    => $get_meta_value( 'lazyblocks_description' ),
				'category'       => $this->storage->sanitize_slug( esc_html( $get_meta_value( 'lazyblocks_category' ) ) ),
				'category_label' => esc_html( $get_meta_value( 'lazyblocks_category' ) ),
				'supports'       => $supports,
				'controls'       => $controls,
				'code'           => $sections['code'],
				'style'          => $sections['style'],
				'script'         => $sections['script'],
				'styles'         => $styles,
				'condition'      => $get_meta_value( 'lazyblocks_condition_post_types' ) ? $get_meta_value( 'lazyblocks_condition_post_types' ) : array(),
				'edit_url'       => get_edit_post_link( $id ),
			),
			$get_meta_value
		);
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
		if ( $no_cache ) {
			$this->clear_blocks_result_cache();
		}

		$result_cache_key = $this->get_blocks_result_cache_key( $db_only, $keep_duplicates );

		if ( ! $no_cache && isset( $this->blocks_result_cache[ $result_cache_key ] ) ) {
			return $this->blocks_result_cache[ $result_cache_key ];
		}

		// fetch blocks.
		if ( null === $this->blocks || $no_cache ) {
			// The key is read once: a list read before another request changes a block
			// must not be stored as the list after that change.
			$cache_key = $no_cache ? '' : $this->get_cache_key();

			// Try to get blocks from transient cache first.
			if ( ! $no_cache ) {
				$cached_blocks = get_transient( $cache_key );

				if ( false !== $cached_blocks && is_array( $cached_blocks ) ) {
					$this->blocks = $this->add_edit_urls( $cached_blocks );
				}
			}

			// If no cache or cache miss, fetch from database.
			if ( null === $this->blocks || empty( $this->blocks ) || $no_cache ) {
				$this->blocks = array();

				// get all lazyblocks post types.
				// Don't use WP_Query on the admin side https://core.trac.wordpress.org/ticket/18408 .
				$all_blocks = get_posts(
					array(
						'post_type'      => 'lazyblocks',
						// phpcs:ignore
						'posts_per_page' => -1,
						'showposts'      => -1,
						'paged'          => -1,
					)
				);

				$all_controls = lazyblocks()->controls()->get_controls();

				foreach ( $all_blocks as $block ) {
					$this->blocks[] = $this->marshal_block_data_with_controls( $block->ID, $block->post_title, null, $all_controls );
				}

				// Cache the DB blocks.
				// Default expiration is 1 day (86400 seconds).
				$cache_expiration = apply_filters( 'lzb/cache_expiration', DAY_IN_SECONDS );

				if ( $cache_expiration > 0 && ! $no_cache ) {
					set_transient( $cache_key, $this->remove_edit_urls( $this->blocks ), $cache_expiration );
				}
			}
		}

		$result = $this->blocks;

		if ( ! $db_only && $this->user_blocks ) {
			$all_user_blocks = $this->user_blocks;
			$all_controls    = lazyblocks()->controls()->get_controls();

			foreach ( $all_user_blocks as $block ) {
				$user_block = array_merge( $this->marshal_block_data_with_controls(), $block );

				$user_block['controls'] = $this->prepare_block_controls( $user_block['controls'], $all_controls );

				$result[] = $user_block;
			}
		}

		if ( ! $db_only ) {
			$result = array_merge( $result, lazyblocks()->file_blocks()->get_runtime_blocks() );
		}

		// unique only.
		if ( ! $keep_duplicates ) {
			$unique_result = array();
			$slug_array    = array();

			foreach ( $result as $item ) {
				if ( ! in_array( $item['slug'], $slug_array, true ) ) {
					$slug_array[]    = $item['slug'];
					$unique_result[] = $item;
				}
			}

			$result = $unique_result;
		}

		$generation = $this->blocks_result_cache_generation;

		$result = apply_filters( 'lzb/get_blocks', $result );

		// A callback that adds or removes blocks clears the cache, and what it stored after
		// that is fresher than this list.
		if ( ! $no_cache && $generation === $this->blocks_result_cache_generation ) {
			$this->blocks_result_cache[ $result_cache_key ] = $result;
		}

		return $result;
	}

	/**
	 * Remove the edit links that depend on the current user, because all users share the cached list.
	 *
	 * @param array $blocks - blocks list.
	 *
	 * @return array
	 */
	private function remove_edit_urls( $blocks ) {
		foreach ( $blocks as &$block ) {
			// A link changed by the `lzb/block_data` filter stays.
			if ( ! empty( $block['id'] ) && array_key_exists( 'edit_url', $block ) && get_edit_post_link( $block['id'] ) === $block['edit_url'] ) {
				unset( $block['edit_url'] );
			}
		}

		return $blocks;
	}

	/**
	 * Add the edit links of the current user to a cached list.
	 *
	 * @param array $blocks - blocks list.
	 *
	 * @return array
	 */
	private function add_edit_urls( $blocks ) {
		$can_have_url = is_user_logged_in();

		if ( $can_have_url ) {
			// One query for all blocks instead of one for each link.
			_prime_post_caches( array_filter( array_column( $blocks, 'id' ) ), false, false );
		}

		foreach ( $blocks as &$block ) {
			if ( ! empty( $block['id'] ) && ! array_key_exists( 'edit_url', $block ) ) {
				$block['edit_url'] = $can_have_url ? get_edit_post_link( $block['id'] ) : null;
			}
		}

		return $blocks;
	}

	/**
	 * Get the request cache key for prepared get_blocks() results.
	 *
	 * @param bool $db_only - get blocks from database only.
	 * @param bool $keep_duplicates - get blocks with same slugs.
	 *
	 * @return string
	 */
	private function get_blocks_result_cache_key( $db_only, $keep_duplicates ) {
		return ( $db_only ? 'db' : 'all' ) . ':' . ( $keep_duplicates ? 'duplicates' : 'unique' );
	}

	/**
	 * Clear prepared blocks list cache for the current request.
	 */
	public function clear_blocks_result_cache() {
		$this->blocks_result_cache = array();
		++$this->blocks_result_cache_generation;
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
		$blocks = $this->get_blocks( $db_only );

		foreach ( $blocks as $block ) {
			if ( $name === $block['slug'] ) {
				return $block;
			}
		}

		return null;
	}

	/**
	 * Get all custom blocks categories array.
	 *
	 * @param bool $db_only - get blocks from database only.
	 *
	 * @return array|null
	 */
	public function get_blocks_categories( $db_only = false ) {
		$blocks             = $this->get_blocks( $db_only );
		$default_categories = array(
			'text',
			'media',
			'design',
			'widgets',
			'embed',
			'reusable',
		);

		$custom_categories = array();

		foreach ( $blocks as $block ) {
			if (
				! isset( $default_categories[ $block['category'] ] ) &&
				! isset( $custom_categories[ $block['category'] ] ) &&
				! in_array( $block['category'], $default_categories, true ) &&
				isset( $block['category_label'] )
			) {
				$custom_categories[ $block['category'] ] = $block['category_label'];
			}
		}

		return $custom_categories;
	}

	/**
	 * Get the cache key for blocks.
	 *
	 * The key includes a hash of registered control types and filter callbacks
	 * to automatically invalidate cache when controls or filters change
	 * (e.g., plugin activation/deactivation, Pro version toggle).
	 *
	 * @return string
	 */
	private function get_cache_key() {
		if ( null === self::$cache_hash ) {
			global $wp_filter;

			$all_controls = lazyblocks()->controls()->get_controls();

			// Count filter callbacks for block-related filters.
			// This ensures cache invalidates when Pro or third-party plugins add/remove filters.
			$block_data_count     = isset( $wp_filter['lzb/block_data'] ) ? count( $wp_filter['lzb/block_data']->callbacks ) : 0;
			$block_defaults_count = isset( $wp_filter['lzb/block_defaults'] ) ? count( $wp_filter['lzb/block_defaults']->callbacks ) : 0;

			$hash_data = array(
				'version'                => LAZY_BLOCKS_VERSION,
				'controls'               => array_keys( $all_controls ),
				'block_data_filters'     => $block_data_count,
				'block_defaults_filters' => $block_defaults_count,
			);

			self::$cache_hash = md5( wp_json_encode( $hash_data ) );
		}

		$key = self::BLOCKS_CACHE_KEY_PREFIX . self::$cache_hash;

		// A persistent object cache cannot list its keys, so a change of blocks moves on to new ones.
		if ( wp_using_ext_object_cache() ) {
			$key .= '_' . md5( wp_cache_get_last_changed( self::BLOCKS_CACHE_GROUP ) );
		}

		return $key;
	}

	/**
	 * Clear blocks cache.
	 *
	 * This method can be called programmatically to clear the blocks cache.
	 * It's automatically triggered when blocks are created, updated, deleted, trashed, or restored.
	 */
	public function clear_blocks_cache() {
		global $wpdb;

		// Delete all transients with the blocks cache prefix.
		// This prevents orphaned transients when the cache key changes
		// (e.g., controls or filters change between requests).
		$transient_prefix = '_transient_' . self::BLOCKS_CACHE_KEY_PREFIX;
		$like             = $wpdb->esc_like( $transient_prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);

		if ( ! empty( $results ) ) {
			foreach ( $results as $option_name ) {
				// Extract the transient key from the option name.
				$transient_key = substr( $option_name, strlen( '_transient_' ) );
				delete_transient( $transient_key );
			}
		}

		if ( wp_using_ext_object_cache() ) {
			// wp_cache_set_last_changed() needs WordPress 6.3.
			wp_cache_set( 'last_changed', microtime(), self::BLOCKS_CACHE_GROUP );
		}

		// Also reset in-memory cache.
		$this->blocks = null;
		$this->clear_blocks_result_cache();

		// Reset cache hash.
		self::$cache_hash = null;

		/**
		 * Fires after the blocks cache has been cleared.
		 *
		 * @since 4.2.0
		 */
		do_action( 'lzb/cache_cleared' );
	}

	/**
	 * Clear blocks cache on post delete/trash/untrash if it's a lazyblocks post type.
	 *
	 * @param int $post_id - Post ID.
	 */
	public function maybe_clear_blocks_cache_on_delete( $post_id ) {
		if ( 'lazyblocks' === get_post_type( $post_id ) ) {
			$this->clear_blocks_cache();
		}
	}

	/**
	 * Clear blocks cache on plugin or theme updates.
	 *
	 * @param WP_Upgrader $upgrader - WP_Upgrader instance.
	 * @param array       $hook_extra - Array of bulk item update data.
	 */
	public function maybe_clear_blocks_cache_on_upgrade( $upgrader, $hook_extra ) {
		// Only clear cache for plugin or theme updates.
		if ( isset( $hook_extra['type'] ) && in_array( $hook_extra['type'], array( 'plugin', 'theme' ), true ) ) {
			$this->clear_blocks_cache();
		}
	}

	/**
	 * Sanitize block configs.
	 *
	 * @param array $blocks - block list.
	 *
	 * @return array
	 */
	public function sanitize_block_configs( $blocks ) {
		if ( empty( $blocks ) ) {
			return $blocks;
		}

		$sanitize_block_data = apply_filters(
			'lzb/sanitize_block_data',
			array(
				'title',
				'description',
				'category',
				'category_label',
			)
		);

		$sanitize_control_data = apply_filters(
			'lzb/sanitize_block_control_data',
			array(
				'label',
				'help',
				'rows_label',
				'rows_add_button_label',
				'placeholder',
			)
		);

		foreach ( $blocks as &$block ) {
			foreach ( $sanitize_block_data as $name ) {
				if ( ! empty( $block[ $name ] ) ) {
					$block[ $name ] = wp_kses_post( $block[ $name ] );
				}
			}

			if ( ! empty( $block['controls'] ) ) {
				foreach ( $block['controls'] as &$control_data ) {
					foreach ( $sanitize_control_data as $name ) {
						if ( ! empty( $control_data[ $name ] ) ) {
							$control_data[ $name ] = wp_kses_post( $control_data[ $name ] );
						}
					}
				}
			}
		}

		return $blocks;
	}
}
