<?php
/**
 * Color control test case.
 *
 * @package LazyBlocks
 */

class ColorControlTest extends WP_UnitTestCase {
	public function test_color_output_uses_the_site_editor_palette_slug() {
		$add_color = static function ( $data ) {
			return $data->update_with(
				array(
					'version'  => WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => array(
						'color' => array(
							'palette' => array(
								array( 'slug' => 'site-accent', 'color' => '#135724', 'name' => 'Site accent' ),
							),
						),
					),
				)
			);
		};
		add_filter( 'wp_theme_json_data_user', $add_color );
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
		} finally {
			remove_filter( 'wp_theme_json_data_user', $add_color );
			WP_Theme_JSON_Resolver::clean_cached_data();
		}
	}
}
