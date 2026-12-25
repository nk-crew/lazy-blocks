<?php
/**
 * Color control test case.
 *
 * @package LazyBlocks
 */

class ColorControlTest extends WP_UnitTestCase {
	public function test_color_output_uses_the_site_editor_palette_slug() {
		// WordPress before 7.0 reads the palette of the site editor only for themes with theme.json.
		if ( ! is_wp_version_compatible( '7.0' ) ) {
			switch_theme( 'block-theme' );
		}

		$add_color = static function ( $data ) {
			return $data->update_with(
				array(
					'version'  => WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => array(
						'color' => array(
							'palette' => array(
								array( 'slug' => 'site-accent', 'color' => '#135724', 'name' => 'Site accent' ),
								array( 'slug' => 'site-shared', 'color' => '#AB12CD', 'name' => 'Site shared' ),
							),
						),
					),
				)
			);
		};
		$add_theme_color = static function ( $data ) {
			return $data->update_with(
				array(
					'version'  => WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => array(
						'color' => array(
							'palette' => array(
								array( 'slug' => 'theme-shared', 'color' => '#AB12CD', 'name' => 'Theme shared' ),
							),
						),
					),
				)
			);
		};
		add_filter( 'wp_theme_json_data_user', $add_color );
		add_filter( 'wp_theme_json_data_theme', $add_theme_color );
		WP_Theme_JSON_Resolver::clean_cached_data();
		try {
			$this->assertSame(
				array( 'color' => '#135724', 'slug' => 'site-accent' ),
				lazyblocks()->controls()->filter_control_value(
					'#135724',
					array( 'type' => 'color', 'name' => 'accent', 'output_format' => 'array' ),
					array( 'slug' => 'lazyblock/color-fixture' ),
					'frontend'
				)
			);
			$this->assertSame(
				array( 'color' => '#AB12CD', 'slug' => 'theme-shared' ),
				lazyblocks()->controls()->filter_control_value(
					'#AB12CD',
					array( 'type' => 'color', 'name' => 'accent', 'output_format' => 'array' ),
					array( 'slug' => 'lazyblock/color-fixture' ),
					'frontend'
				)
			);
		} finally {
			remove_filter( 'wp_theme_json_data_user', $add_color );
			remove_filter( 'wp_theme_json_data_theme', $add_theme_color );
			WP_Theme_JSON_Resolver::clean_cached_data();
		}
	}
}
