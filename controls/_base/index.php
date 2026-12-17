<?php
/**
 * LazyBlocks controls base class.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * LazyBlocks_Control class.
 */
class LazyBlocks_Control {
	/**
	 * Control unique name.
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Control icon SVG.
	 * You may use these icons https://material.io/resources/icons/?icon=accessibility&style=outline .
	 *
	 * @var string
	 */
	public $icon = '';

	/**
	 * Control value type [string, number, boolean, array].
	 *
	 * @var string
	 */
	public $type = 'string';

	/**
	 * Control label.
	 *
	 * @var string
	 */
	public $label;

	/**
	 * Category name.
	 *
	 * @var string
	 */
	public $category = 'basic';

	/**
	 * Default Restrictions.
	 *
	 * @var array
	 */
	public $default_restrictions = array(
		'once'                          => false,
		'as_child'                      => true,
		'hidden_from_select'            => false,

		// Display Settings.
		'name_settings'                 => true,
		'label_settings'                => true,
		'default_settings'              => true,
		'help_settings'                 => true,
		'placement_settings'            => array( 'content', 'inspector' /* , 'content-fallback', 'inspector-fallback' */ ),
		'group_settings'                => true,
		'width_settings'                => true,
		'required_settings'             => true,
		'hide_if_not_selected_settings' => true,
		'translate_settings'            => false,
		'save_in_meta_settings'         => true,
	);

	/**
	 * Restrictions.
	 *
	 * @var array
	 */
	public $restrictions;

	/**
	 * Default Attributes used in all controls.
	 *
	 * @var array
	 */
	public $default_attributes = array(
		'type'                 => 'text',
		'name'                 => '',
		'default'              => '',
		'label'                => '',
		'help'                 => '',
		'child_of'             => '',
		'placement'            => 'content',
		'group'                => 'settings',
		'width'                => '100',
		'hide_if_not_selected' => 'false',
		'required'             => 'false',
		'translate'            => 'false',
		'save_in_meta'         => 'false',
		'save_in_meta_name'    => '',
	);

	/**
	 * Attributes.
	 *
	 * @var array
	 */
	public $attributes;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Merge default restrictions with custom.
		$this->restrictions = array_merge(
			$this->default_restrictions,
			(array) $this->restrictions
		);

		// Merge default attributes with custom.
		$this->attributes = array_merge(
			$this->default_attributes,
			(array) $this->attributes
		);

		// Filters.
		add_filter( 'lzb/controls/all', array( $this, 'get_control_data' ) );
		add_filter(
			'lzb/control_value',
			function ( $value, $control_data, $block_data, $context ) {
				if ( ! $control_data || $this->name !== $control_data['type'] ) {
					return $value;
				}

				return $this->filter_control_value( $value, $control_data, $block_data, $context );
			},
			5,
			4
		);

		// Actions.
		add_action( 'enqueue_block_editor_assets', array( $this, 'register_assets' ) );
		add_action(
			'enqueue_block_editor_assets',
			function () {
				$blocks = lazyblocks()->blocks()->get_blocks();

				// Skip assets enqueue if there are no blocks.
				// Allow on block builder page even if no blocks, since we need control assets here.
				if ( empty( $blocks ) && ! in_array( get_post_type(), array( 'lazyblocks', LazyBlocks_Field_Groups::POST_TYPE ), true ) && ! lazyblocks()->field_groups()->groups_for( get_post_type() ) ) {
					return;
				}

				foreach ( (array) $this->get_script_depends() as $script ) {
					self::add_vendor_dependency( $script );
					wp_enqueue_script( $script );
				}
			},
			11
		);
		add_action(
			'enqueue_block_assets',
			function () {
				if ( ! is_admin() ) {
					return;
				}

				$blocks = lazyblocks()->blocks()->get_blocks();

				// Skip assets enqueue if there are no blocks.
				// Allow on block builder page even if no blocks, since we need control assets here.
				if ( empty( $blocks ) && ! in_array( get_post_type(), array( 'lazyblocks', LazyBlocks_Field_Groups::POST_TYPE ), true ) && ! lazyblocks()->field_groups()->groups_for( get_post_type() ) ) {
					return;
				}

				foreach ( (array) $this->get_style_depends() as $style ) {
					wp_enqueue_style( $style );
				}
			},
			11
		);
	}

	/**
	 * Make a control script of this plugin depend on the shared controls vendor chunk.
	 * Webpack moves libraries used by several controls (dnd-kit, array-move) into
	 * build/controls-vendor.js, and every build/control-* script waits for it to load.
	 *
	 * @param string $handle script handle.
	 */
	private static function add_vendor_dependency( $handle ) {
		if ( 0 !== strpos( $handle, 'lazyblocks-control-' ) ) {
			return;
		}

		$script = wp_scripts()->query( $handle, 'registered' );

		if ( ! $script ) {
			return;
		}

		if ( ! wp_script_is( 'lazyblocks-controls-vendor', 'registered' ) ) {
			LazyBlocks_Assets::register_script( 'lazyblocks-controls-vendor', 'build/controls-vendor' );
		}

		if ( ! in_array( 'lazyblocks-controls-vendor', $script->deps, true ) ) {
			$script->deps[] = 'lazyblocks-controls-vendor';
		}
	}

	/**
	 * Get control data
	 *
	 * @param array $controls available controls.
	 *
	 * @return array
	 */
	public function get_control_data( $controls ) {
		return array_merge(
			$controls,
			array(
				$this->name => array(
					'name'         => $this->name,
					'icon'         => $this->icon,
					'type'         => $this->type,
					'label'        => $this->label,
					'category'     => $this->category,
					'restrictions' => $this->restrictions,
					'attributes'   => $this->attributes,
				),
			)
		);
	}

	/**
	 * Get a saved value in the shape the Multiple setting promises now.
	 *
	 * Turning the setting on or off does not change the blocks already on pages, so a list
	 * control can get one saved value, and the other way around.
	 *
	 * @param mixed $value - control value.
	 * @param array $control_data - control data.
	 *
	 * @return mixed
	 */
	public static function get_value_for_multiple_setting( $value, $control_data ) {
		if ( 'true' !== ( $control_data['multiple'] ?? '' ) ) {
			return is_array( $value ) ? (string) reset( $value ) : $value;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		if ( '' === $value ) {
			return array();
		}

		// A new Repeater row saves the default as comma-separated text.
		$choices = array_map( 'strval', array_column( (array) ( $control_data['choices'] ?? array() ), 'value' ) );
		$values  = explode( ',', $value );
		$is_list = ! empty( $control_data['child_of'] ) || array_intersect( $values, $choices );
		return $is_list && ! in_array( $value, $choices, true ) ? $values : array( $value );
	}

	/**
	 * Filter control value.
	 *
	 * @param mixed  $value - control value.
	 * @param array  $control_data - control data.
	 * @param array  $block_data - block data.
	 * @param string $context - block render context.
	 *
	 * @return mixed
	 */
	// phpcs:ignore
	public function filter_control_value( $value, $control_data, $block_data, $context ) {
		return $value;
	}

	/**
	 * Register assets action.
	 */
	public function register_assets() {
		// nothing here.
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array script dependencies.
	 */
	public function get_script_depends() {
		return array();
	}

	/**
	 * Get style dependencies.
	 *
	 * @return array style dependencies.
	 */
	public function get_style_depends() {
		return array();
	}
}
