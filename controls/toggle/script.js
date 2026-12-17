/**
 * WordPress dependencies.
 */

import {
	PanelBody,
	TextControl,
	ToggleControl,
	VisuallyHidden,
} from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';
import getCheckedDefault, {
	getCheckedDefaultUpdate,
} from '../../assets/utils/get-checked-default';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.toggle.render', 'lzb.editor', (render, props) => (
	<BaseControl {...useBlockControlProps(props)}>
		<ToggleControl
			label={
				props.data.alongside_text || (
					<VisuallyHidden>{props.data.label}</VisuallyHidden>
				)
			}
			checked={!!props.getValue()}
			onChange={props.onChange}
		/>
	</BaseControl>
));

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.toggle.settings',
	'lzb.constructor',
	(render, props) => {
		const { updateData, data } = props;

		return (
			<>
				<PanelBody>
					<TextControl
						label={__('Alongside text', 'lazy-blocks')}
						help={__(
							'Displays text alongside the toggle.',
							'lazy-blocks'
						)}
						value={data.alongside_text}
						onChange={(value) =>
							updateData({ alongside_text: value })
						}
					/>
				</PanelBody>
				<PanelBody>
					<ToggleControl
						label={__('Checked by default', 'lazy-blocks')}
						checked={getCheckedDefault(data)}
						onChange={(value) =>
							updateData(getCheckedDefaultUpdate(data, value))
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</>
		);
	}
);
