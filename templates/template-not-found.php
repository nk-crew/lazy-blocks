<?php
/**
 * Output notice if block template not found.
 *
 * @var string $template_path Expected path within the theme.
 *
 * @package lazyblocks
 */

// phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable

?>

<div class="notice notice-warning">
	<?php
	echo wp_kses_post(
		sprintf(
			// translators: %1$s - template file path.
			__( 'Template file <code>%1$s</code> not found.', 'lazy-blocks' ),
			esc_html( ltrim( $template_path, '/' ) )
		)
	);
	?>
</div>
