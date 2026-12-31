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
	 * Types of controls whose value WordPress does not check as post content: encoded JSON and an address.
	 */
	const ENCODED_TYPES = array( 'repeater', 'image', 'gallery', 'file', 'link', 'url' );

	/**
	 * Keys of addresses in the values that controls give to templates.
	 */
	const ADDRESS_KEYS = array(
		'url'      => true,
		'link'     => true,
		'user_url' => true,
		'guid'     => true,
	);

	/**
	 * Keys of texts in the values of Image, Gallery, File and Link.
	 */
	const TEXT_KEYS = array(
		'title'       => true,
		'alt'         => true,
		'caption'     => true,
		'description' => true,
	);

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
	 * @param mixed $value - saved value.
	 * @param array $names - controls with encoded values inside this one, see `LazyBlocks_Blocks::get_encoded_controls()`.
	 * @param bool  $is_encoded - whether a control decodes this value.
	 *
	 * @return mixed
	 */
	public function sanitize_encoded_value( $value, $names, $is_encoded = true ) {
		// PHP and the editor can read different text in one value.
		foreach ( array( 'php', 'editor' ) as $reader ) {
			if ( $this->sanitize_value( $value, $names, $is_encoded, $reader ) !== $value ) {
				return $this->sanitize_value( $value, $names, $is_encoded );
			}
		}

		return $value;
	}

	/**
	 * Keep the markup in a saved value, or in a part of it, to what post content allows.
	 *
	 * @param mixed       $value - saved value, or a part of it.
	 * @param array       $names - controls with encoded values inside this one.
	 * @param bool        $is_encoded - whether the control decodes this value.
	 * @param string|null $reader - whose reading to check, `php` or `editor`. Without it the result reads the same in both.
	 *
	 * @return mixed
	 */
	private function sanitize_value( $value, $names, $is_encoded, $reader = null ) {
		if ( is_array( $value ) || $value instanceof stdClass ) {
			$result = array();
			foreach ( $value as $key => $item ) {
				$key = is_string( $key ) ? $this->sanitize_value( $key, $names, false, $reader ) : $key;
				// The key of a row can have the name of a control, so a row keeps the controls of its Repeater.
				$control = in_array( $key, array( '', '/' ), true ) ? null : $names[ $key ] ?? null;
				$inner   = $control ?? array();
				if ( ! is_string( $item ) && ( null === $control || $is_encoded ) ) {
					$inner = $this->merge_names( $names, $inner );
					// The other controls of a Repeater are in its rows only, not in the list of rows or deeper.
					$inner['/'] = $is_encoded ? $names['/'] ?? array() : array();
				}

				// A template can read any value with the name of an address as one, unless another control has this name here.
				$is_text    = isset( $names['/'][ $key ] ) && ( ! $is_encoded || isset( self::TEXT_KEYS[ $key ] ) );
				$is_address = isset( $names[''][ $key ] ) && ! $is_text;

				$item = $this->sanitize_value( $item, $inner, null !== $control || $is_address && ! is_string( $item ), $reader );
				// A template can also read an address from a list.
				$is_address     = $is_address || $is_encoded && is_numeric( $key );
				$result[ $key ] = $is_address && $this->is_script_address( $item ) ? '' : $item;
			}
			return is_array( $value ) ? $result : (object) $result;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		if ( $is_encoded && $this->is_script_address( $value ) ) {
			return '';
		}

		// Browsers open a tag after `<` only here, also when a template puts the next value after its end. In text
		// such as `5 < 10` or `<= 5` kses would replace characters with entities.
		$has_tag = (bool) preg_match( '/<(?:[a-z!\/?\0]|\z)/i', $value );

		if ( $is_encoded ) {
			// In a value with `:` the editor uses decodeURI(), which leaves these characters encoded.
			$editor_value = str_contains( $value, ':' ) ? (string) preg_replace( '/%(?=2[346BCF]|3[ABDF]|40)/i', '%25', $value ) : $value;

			$json                 = rawurldecode( 'editor' === $reader ? $editor_value : $value );
			list( $clean, $kept ) = $this->sanitize_json( $json, $names, $reader );

			if ( null !== $clean ) {
				// The editor never leaves `<` as it is, and PHP does not see the first of two equal keys.
				if ( $kept && ! $has_tag && ( $reader || $editor_value === $value ) ) {
					return $value;
				}
				// The value was plain JSON, which other code can read. The editor cannot decode a bare `%`.
				if ( preg_match( '/^\s*[\[{]/', $value ) ) {
					// Old `utf8mb3` tables refuse characters of four bytes, such as emoji, unless they are JSON escapes.
					$clean = preg_replace_callback( '/[\x{10000}-\x{10FFFF}]/u', static fn( $character ) => trim( (string) wp_json_encode( $character[0] ), '"' ), $clean );
					return str_replace( '%', '\u0025', (string) $clean );
				}

				// The same characters stay readable as after `encodeURI()` in the editor, which looks for `:` to choose how to decode.
				$readable = str_split( ';,/?:@&=+$!*\'()#' );
				return str_replace( array_map( 'rawurlencode', $readable ), $readable, rawurlencode( $clean ) );
			}
		}

		if ( ! $has_tag ) {
			return $value;
		}

		$clean = wp_kses_post( $value );

		// Without the removed tag the rest can be an address that runs as a script, or JSON, whose values were
		// not checked. No control writes such a value.
		return $is_encoded && ( $this->is_script_address( $clean ) || null !== $this->sanitize_json( rawurldecode( $clean ), $names, $reader )[0] ) ? '' : $clean;
	}

	/**
	 * Merge controls by name. `array_replace_recursive()` throws when an array inside is a part of the other one.
	 *
	 * @param array $names - controls by name.
	 * @param array $others - controls to add.
	 *
	 * @return array
	 */
	private function merge_names( $names, $others ) {
		foreach ( $others as $name => $inner ) {
			$names[ $name ] = is_array( $inner ) && is_array( $names[ $name ] ?? null ) ? $this->merge_names( $names[ $name ], $inner ) : $inner;
		}

		return $names;
	}

	/**
	 * Check whether a value runs as a script when a template prints it as the address of a link.
	 *
	 * Other schemes that WordPress does not know, such as `whatsapp:`, are left alone.
	 *
	 * @param mixed $value - value of a field.
	 *
	 * @return bool
	 */
	public function is_script_address( $value ) {
		if ( ! is_string( $value ) || ! str_contains( $value, ':' ) && ! str_contains( $value, '&' ) ) {
			return false;
		}

		// A template can print entities as they are, and browsers skip spaces and control characters.
		$text = preg_replace( '/&(?:amp;)+/i', '&', $value );
		$text = preg_replace_callback(
			'/&#(?:x([0-9a-f]+)|([0-9]+));?/i',
			static fn( $code ) => (string) mb_chr( (int) ( isset( $code[2] ) ? $code[2] : hexdec( $code[1] ) ), 'UTF-8' ),
			(string) $text
		);
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return 0 === stripos( (string) preg_replace( '/[\x00-\x20]+/', '', $text ), 'javascript:' );
	}

	/**
	 * Keep the markup inside JSON to what post content allows.
	 *
	 * @param string      $json - decoded value of a control.
	 * @param array       $names - controls with encoded values inside this one.
	 * @param string|null $reader - whose reading to check, see `sanitize_value()`.
	 *
	 * @return array Clean JSON, or null when the value is not JSON, and whether nothing had to change.
	 */
	private function sanitize_json( $json, $names, $reader ) {
		// A half of an emoji, which JavaScript reads and PHP does not. The first part skips whole ones.
		$readable = preg_replace( '/\\\\(?:[^u]|ud[89ab][0-9a-f]{2}\\\\ud[c-f][0-9a-f]{2})(*SKIP)(*FAIL)|\\\\ud[89a-f][0-9a-f]{2}/i', '\\ufffd', $json );
		$decoded  = json_decode( (string) $readable );

		// No control writes such a value, and the editor could still read it.
		if ( null === $readable || in_array( json_last_error(), array( JSON_ERROR_DEPTH, JSON_ERROR_INVALID_PROPERTY_NAME ), true ) ) {
			return array( '', false );
		}
		if ( null === $decoded ) {
			return array( null, true );
		}

		// On the next save WordPress would change `<`, `>` and `&` in the value as text.
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP;
		// Each control with the same name decodes the value once more.
		$clean = (string) wp_json_encode( $this->sanitize_value( $decoded, $names, true, $reader ), $flags );

		return array( $clean, $readable === $json && wp_json_encode( $decoded, $flags ) === $clean );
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
