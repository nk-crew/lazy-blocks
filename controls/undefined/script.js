/**
 * WordPress dependencies.
 */

import { PanelBody } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

/**
 * Control render in editor.
 */
addFilter(
	'lzb.editor.control.undefined.render',
	'lzb.editor',
	(render, props) => {
		return (
			<BaseControl {...useBlockControlProps(props, { help: false })}>
				<div>
					{__(
						'This control type is unavailable. Activate the plugin that provides it.',
						'lazy-blocks'
					)}
				</div>
			</BaseControl>
		);
	}
);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.undefined.settings',
	'lzb.constructor',
	() => {
		return (
			<PanelBody>
				{__(
					'This control type is unavailable. Activate the plugin that provides it.',
					'lazy-blocks'
				)}
			</PanelBody>
		);
	}
);
