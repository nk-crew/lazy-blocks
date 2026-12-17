import OptionalSetting from '../../assets/components/control-option';
/**
 * WordPress dependencies.
 */

import {
	PanelBody,
	RadioControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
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
		const { updateData, data } = props;

		return (
			<>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Alongside text', 'lazy-blocks')}
					initial={{ alongside_text: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Alongside text', 'lazy-blocks')}
							help={__(
								'Displays text alongside the color indicator',
								'lazy-blocks'
							)}
							value={data.alongside_text}
							onChange={(value) =>
								updateData({ alongside_text: value })
							}
						/>
					</PanelBody>
				</OptionalSetting>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Color picker', 'lazy-blocks')}
					initial={{ alpha: 'false', palette: 'true' }}
				>
					<PanelBody>
						<ToggleControl
							label={__('Alpha Channel', 'lazy-blocks')}
							help={__(
								'Allow semi-transparent colors.',
								'lazy-blocks'
							)}
							checked={data.alpha === 'true'}
							onChange={(value) =>
								updateData({
									alpha: value ? 'true' : 'false',
								})
							}
							__nextHasNoMarginBottom
						/>
						<ToggleControl
							label={__('Color Palette', 'lazy-blocks')}
							help={__(
								'Display color palette with predefined colors',
								'lazy-blocks'
							)}
							checked={data.palette === 'true'}
							onChange={(value) =>
								updateData({
									palette: value ? 'true' : 'false',
								})
							}
							__nextHasNoMarginBottom
						/>
					</PanelBody>
				</OptionalSetting>
				{!props.fieldGroup ? (
					<OptionalSetting
						enabled={props.optionsPanel}
						data={data}
						updateData={updateData}
						label={__('Output format', 'lazy-blocks')}
						initial={{ output_format: '' }}
					>
						<PanelBody>
							<BaseControl
								id="lazyblocks-control-color-output-format"
								label={__('Output format', 'lazy-blocks')}
								help={__(
									'Choose what the control returns to your block template.',
									'lazy-blocks'
								)}
							>
								<RadioControl
									options={[
										{
											label: __('Color', 'lazy-blocks'),
											value: '',
										},
										{
											label: __(
												'Array (Color + Slug)',
												'lazy-blocks'
											),
											value: 'array',
										},
									]}
									selected={data.output_format || ''}
									onChange={(value) =>
										updateData({ output_format: value })
									}
								/>
							</BaseControl>
						</PanelBody>
					</OptionalSetting>
				) : null}
			</>
		);
	}
);
