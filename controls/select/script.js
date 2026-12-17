/* eslint-disable no-param-reassign */
/**
 * WordPress dependencies.
 */

import {
	PanelBody,
	RadioControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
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
	getSelectedValues,
	getTextChoices,
} from '../../assets/utils/saved-choices';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.select.render', 'lzb.editor', (render, props) => {
	let choices = getTextChoices(props.data.choices);
	let value = props.getValue();
	const multiple = props.data.multiple === 'true';
	const allowNull = props.data.allow_null === 'true';

	if (multiple) {
		value = getSelectedValues(value, choices, !!props.data.child_of);
	} else {
		// A list was saved before Multiple was turned off. The template gets its first value too.
		value = String((Array.isArray(value) ? value[0] : value) ?? '');
	}

	choices = [
		...choices,
		...getRemovedChoices(multiple ? value : [value], choices),
	];

	if (
		!multiple &&
		(allowNull || value === '') &&
		!choices.some((choice) => choice.value === '')
	) {
		choices = [
			{
				value: '',
				label: __('-- Select --', 'lazy-blocks'),
				disabled: !allowNull,
			},
			...choices,
		];
	}

	return (
		<BaseControl {...useBlockControlProps(props, { label: false })}>
			<SelectControl
				label={props.data.label}
				options={choices}
				multiple={multiple}
				value={value}
				onChange={(val) => {
					props.onChange(val);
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
	if (data.allow_null === 'true') {
		return { valid: true };
	}

	if (Array.isArray(value) ? !value.length : !value) {
		return {
			valid: false,
			message: __('Please select an item in the list.', 'lazy-blocks'),
		};
	}

	return validationData;
}
addFilter('lzb.editor.control.select.validate', 'lzb.editor', validate);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.select.settings',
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
					<ToggleControl
						label={__('Multiple', 'lazy-blocks')}
						help={__(
							'Allows you to select multiple values',
							'lazy-blocks'
						)}
						checked={data.multiple === 'true'}
						onChange={(value) =>
							updateData({
								multiple: value ? 'true' : 'false',
							})
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
				<PanelBody>
					<BaseControl
						id="lzb-control-select-output-format"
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
