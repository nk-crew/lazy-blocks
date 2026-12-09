import OptionalSetting from '../../assets/components/control-option';
/**
 * WordPress dependencies.
 */

import { PanelBody, TextControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.number.render', 'lzb.editor', (render, props) => {
	const maxlength = props.data.characters_limit
		? parseInt(props.data.characters_limit, 10)
		: '';

	return (
		<BaseControl {...useBlockControlProps(props, { label: false })}>
			<TextControl
				type="number"
				label={props.data.label}
				maxLength={maxlength}
				min={props.data.min}
				max={props.data.max}
				step={props.data.step}
				placeholder={props.data.placeholder}
				value={props.getValue() ?? ''}
				onChange={(val) => {
					props.onChange(val === '' ? null : parseFloat(val));
				}}
			/>
		</BaseControl>
	);
});

/**
 * Required check.
 *
 * @param {Object} validationData
 * @param {number} value
 * @param {Object} data
 *
 * @return {Object} validation data.
 */
function validate(validationData, value, data) {
	// biome-ignore lint/suspicious/noGlobalIsNan: the control value is a string, and Number.isNaN would report "abc" as valid.
	if (value === '' || isNaN(value)) {
		return { valid: false };
	}

	if (data.min !== '' && value < parseFloat(data.min)) {
		return {
			valid: false,
			message: sprintf(
				/* translators: %s: Minimum value. */
				__('Value must be greater than or equal to %s.', 'lazy-blocks'),
				parseFloat(data.min)
			),
		};
	}

	if (data.max !== '' && value > parseFloat(data.max)) {
		return {
			valid: false,
			message: sprintf(
				/* translators: %s: Maximum value. */
				__('Value must be less than or equal to %s.', 'lazy-blocks'),
				parseFloat(data.max)
			),
		};
	}

	return validationData;
}
addFilter('lzb.editor.control.number.validate', 'lzb.editor', validate);
addFilter('lzb.editor.control.range.validate', 'lzb.editor', validate);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.number.settings',
	'lzb.constructor',
	(render, props) => {
		const { updateData, data } = props;

		return (
			<>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Minimum value', 'lazy-blocks')}
					initial={{ min: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Minimum value', 'lazy-blocks')}
							type="number"
							step={data.step}
							value={data.min}
							onChange={(value) => updateData({ min: value })}
						/>
					</PanelBody>
				</OptionalSetting>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Maximum value', 'lazy-blocks')}
					initial={{ max: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Maximum value', 'lazy-blocks')}
							type="number"
							step={data.step}
							value={data.max}
							onChange={(value) => updateData({ max: value })}
						/>
					</PanelBody>
				</OptionalSetting>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Step size', 'lazy-blocks')}
					initial={{ step: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Step size', 'lazy-blocks')}
							type="number"
							value={data.step}
							onChange={(value) => updateData({ step: value })}
						/>
					</PanelBody>
				</OptionalSetting>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Placeholder', 'lazy-blocks')}
					initial={{ placeholder: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Placeholder', 'lazy-blocks')}
							value={data.placeholder}
							onChange={(value) =>
								updateData({ placeholder: value })
							}
						/>
					</PanelBody>
				</OptionalSetting>
			</>
		);
	}
);
