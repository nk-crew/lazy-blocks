/**
 * WordPress dependencies.
 */

import { TextControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import OptionalSetting from '../../assets/components/control-option';
import {
	OutputFormatSetting,
	ToggleSetting,
} from '../../assets/components/control-settings';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

import ColorControl from './color-control';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.color.render', 'lzb.editor', (render, props) => (
	<BaseControl {...useBlockControlProps(props)}>
		{(field) => (
			<ColorControl
				field={field}
				label={props.data.alongside_text}
				alpha={props.data.alpha === 'true'}
				palette={props.data.palette === 'true'}
				value={props.getValue()}
				onChange={(value) => props.onChange(value ?? '')}
			/>
		)}
	</BaseControl>
));

/**
 * Required check.
 *
 * @param {Object} validationData
 * @param {number} value
 *
 * @return {Object} validation data.
 */
function validate(validationData, value) {
	if (!value) {
		return {
			valid: false,
			message: __('Please choose a color.', 'lazy-blocks'),
		};
	}

	return validationData;
}
addFilter('lzb.editor.control.color.validate', 'lzb.editor', validate);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.color.settings',
	'lzb.constructor',
	(render, props) => {
		const { updateData, data, fieldGroup } = props;

		return (
			<>
				{!fieldGroup ? (
					<OutputFormatSetting
						{...props}
						options={[
							{ label: __('Color', 'lazy-blocks'), value: '' },
							{
								label: __(
									'Array (color + slug)',
									'lazy-blocks'
								),
								value: 'array',
							},
						]}
					/>
				) : null}
				<OptionalSetting
					data={data}
					updateData={updateData}
					label={__('Alongside text', 'lazy-blocks')}
					initial={{ alongside_text: '' }}
				>
					<TextControl
						label={__('Alongside text', 'lazy-blocks')}
						help={__(
							'Displays text alongside the color indicator.',
							'lazy-blocks'
						)}
						value={data.alongside_text}
						onChange={(value) =>
							updateData({ alongside_text: value })
						}
					/>
				</OptionalSetting>
				<ToggleSetting
					{...props}
					name="alpha"
					label={__('Alpha channel', 'lazy-blocks')}
					help={__('Allow semi-transparent colors.', 'lazy-blocks')}
				/>
				<ToggleSetting
					{...props}
					name="palette"
					initial="true"
					label={__('Color palette', 'lazy-blocks')}
					help={__(
						'Display color palette with predefined colors.',
						'lazy-blocks'
					)}
				/>
			</>
		);
	}
);
