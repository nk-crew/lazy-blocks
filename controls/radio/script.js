/* eslint-disable no-param-reassign */
/**
 * WordPress dependencies.
 */

import { PanelBody, RadioControl, ToggleControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import Choices from '../../assets/components/choices';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';
import {
	getRemovedChoices,
	getTextChoices,
} from '../../assets/utils/saved-choices';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.radio.render', 'lzb.editor', (render, props) => {
	const choices = getTextChoices(props.data.choices);
	const value = String(props.getValue() ?? '');
	const options = [...choices, ...getRemovedChoices([value], choices)];

	if (
		props.data.allow_null === 'true' &&
		!choices.some((choice) => choice.value === '')
	) {
		options.unshift({
			label: __('No selection', 'lazy-blocks'),
			value: '',
		});
	}

	return (
		<BaseControl {...useBlockControlProps(props, { label: false })}>
			<RadioControl
				label={props.data.label}
				selected={value}
				options={options}
				onChange={props.onChange}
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
	if (data.allow_null === 'true') {
		return { valid: true };
	}

	if (!value) {
		return {
			valid: false,
			message: __('Please select an option.', 'lazy-blocks'),
		};
	}

	return validationData;
}
addFilter('lzb.editor.control.radio.validate', 'lzb.editor', validate);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.radio.settings',
	'lzb.constructor',
	(render, props) => {
		if (props.optionsPanel) return render;
		const { updateData, data } = props;
		const { choices } = data;

		return (
			<>
				<PanelBody>
					<Choices
						value={choices}
						onChange={(val) => updateData({ choices: val })}
					/>
				</PanelBody>
				<PanelBody>
					<ToggleControl
						label={__('Allow Null', 'lazy-blocks')}
						help={__(
							'Allows you to reset selected option value to null',
							'lazy-blocks'
						)}
						checked={data.allow_null === 'true'}
						onChange={(value) =>
							updateData({
								allow_null: value ? 'true' : 'false',
							})
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
				<PanelBody>
					<BaseControl
						id="lazyblocks-control-radio-output-format"
						label={__('Output format', 'lazy-blocks')}
						help={__(
							'Choose what the control returns to your block template.',
							'lazy-blocks'
						)}
					>
						<RadioControl
							options={[
								{
									label: __('Value', 'lazy-blocks'),
									value: '',
								},
								{
									label: __('Label', 'lazy-blocks'),
									value: 'label',
								},
								{
									label: __('Both (array)', 'lazy-blocks'),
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
			</>
		);
	}
);
