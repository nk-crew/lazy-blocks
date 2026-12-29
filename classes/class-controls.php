<?php
/**
 * LazyBlocks controls.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LazyBlocks_Controls class. Class to work with LazyBlocks Controls.
 */
class LazyBlocks_Controls {
	/**
	 * Types of controls that save their value as an encoded JSON string.
	 */
	const ENCODED_TYPES = array( 'repeater', 'image', 'gallery', 'file', 'link' );

	/**
	 * LazyBlocks_Controls constructor.
	 */
	public function __construct() {
		add_action( 'lzb/init', array( $this, 'include_controls' ), 5 );
	}

	/**
	 * Get all controls.
	 *
	 * @return array
	 */
	public function get_controls() {
		return apply_filters( 'lzb/controls/all', array() );
	}

	/**
	 * Get all controls categories.
	 *
	 * @return array
	 */
	public function get_controls_categories() {
		return apply_filters(
			'lzb/controls/categories',
			array(
				'basic'      => __( 'Basic', 'lazy-blocks' ),
				'content'    => __( 'Content', 'lazy-blocks' ),
				'choice'     => __( 'Choice', 'lazy-blocks' ),
				'advanced'   => __( 'Advanced', 'lazy-blocks' ),
				'layout'     => __( 'Layout', 'lazy-blocks' ),
				'deprecated' => __( 'Deprecated', 'lazy-blocks' ),
			)
		);
	}

	/**
	 * Filter control value.
	 * Used in block render callback, get meta function and inside repeater items render.
	 *
	 * @param mixed  $value - control value.
	 * @param array  $control_data - control data.
	 * @param array  $block_data - block data.
	 * @param string $context - block render context.
	 *
	 * @return mixed
	 */
	public function filter_control_value( $value, $control_data, $block_data, $context ) {
		// apply filters for control values in the same way as in class-blocks.php.
		if ( $control_data ) {
			$value = apply_filters( 'lzb/control_value', $value, $control_data, $block_data, $context );
			$value = apply_filters( 'lzb/control_value/control_type=' . $control_data['type'], $value, $control_data, $block_data, $context );
			$value = apply_filters( 'lzb/control_value/control_name=' . $control_data['name'], $value, $control_data, $block_data, $context );
			$value = apply_filters( 'lzb/control_value/block_slug=' . $block_data['slug'], $value, $control_data, $block_data, $context );
		}

		return $value;
	}

	/**
	 * Keep the markup inside an encoded JSON value to what post content allows.
	 *
	 * WordPress filters block attributes as text and does not decode them. A value that kses leaves as it
	 * is keeps its bytes.
	 *
	 * @param mixed $value - saved value, or a part of it.
	 * @param array $names - names of the controls with encoded values as keys.
	 * @param bool  $is_encoded - whether the control decodes this value.
	 *
	 * @return mixed
	 */
	public function sanitize_encoded_value( $value, $names, $is_encoded = true ) {
		if ( is_array( $value ) ) {
			$result = array();
			foreach ( $value as $key => $item ) {
				$clean_key            = is_string( $key ) ? $this->sanitize_encoded_value( $key, $names, false ) : $key;
				$result[ $clean_key ] = $this->sanitize_encoded_value( $item, $names, isset( $names[ $key ] ) );
			}
			return $result;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		$decoded = $is_encoded ? json_decode( rawurldecode( $value ), true ) : null;
		if ( null !== $decoded ) {
			$clean = $this->sanitize_encoded_value( $decoded, $names, false );
			if ( $clean === $decoded ) {
				return $value;
			}

			// The same characters stay readable as after `encodeURI()` in the editor, which looks for `:` to choose how to decode.
			$readable = str_split( ';,/?:@&=+$!*\'()#' );
			return str_replace( array_map( 'rawurlencode', $readable ), $readable, rawurlencode( wp_json_encode( $clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
		}

		// Text such as `5 < 10` has no tags, and kses would replace its characters with entities.
		return preg_match( '/<(?![\s\d])/', $value ) ? wp_kses_post( $value ) : $value;
	}

	/**
	 * Get a saved value in the shape the Multiple setting promises now, without the output format.
	 *
	 * @param mixed $value Saved value.
	 * @param array $control Control data.
	 * @param mixed $initial Value of the control before the first edit.
	 *
	 * @return mixed
	 */
	public function get_value_for_multiple_setting( $value, $control, $initial = null ) {
		$type = $this->get_controls()[ $control['type'] ] ?? array();
		if (
			! isset( $type['attributes']['multiple'] ) ||
			! in_array( $type['type'], array( 'string', 'boolean' ), true ) ||
			( is_array( $value ) && array_filter( $value, 'is_array' ) )
		) {
			return $value;
		}

		// A checked box does not name an option, and a list of options is not a state.
		if ( 'boolean' === $type['type'] ) {
			return is_array( $value ) === ( 'true' === ( $control['multiple'] ?? '' ) ) ? $value : $initial;
		}

		return LazyBlocks_Control::get_value_for_multiple_setting( $value, $control );
	}

	/**
	 * Include controls.
	 */
	public function include_controls() {
		// Sort.
		$sort = array(
			'_base',

			// Basic.
			'text',
			'textarea',
			'number',
			'range',
			'url',
			'email',
			'password',

			// Content.
			'image',
			'gallery',
			'file',
			'rich_text',
			'classic_editor',
			'code_editor',
			'inner_blocks',

			// Choice.
			'select',
			'radio',
			'checkbox',
			'toggle',

			// Advanced.
			'color',
			'date_time',

			// Layout.
			'repeater',
		);

		$all_controls = glob( dirname( __DIR__ ) . '/controls/*/index.php' );

		// include sorted controls.
		foreach ( $sort as $file_name ) {
			foreach ( $all_controls as $k => $file_path ) {
				if ( $this->ends_with( $file_path, '/' . $file_name . '/index.php' ) ) {
					require_once $file_path;
					unset( $all_controls[ $k ] );
				}
			}
		}

		// include remaining controls.
		foreach ( $all_controls as $file ) {
			require_once $file;
		}
	}

	/**
	 * Ends With Function
	 *
	 * @param string $haystack - string to check.
	 * @param string $needle - needle string.
	 *
	 * @return boolean
	 */
	private function ends_with( $haystack, $needle ) {
		return substr_compare( $haystack, $needle, -strlen( $needle ) ) === 0;
	}
}
