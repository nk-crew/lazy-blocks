/* eslint-disable no-param-reassign */
/**
 * WordPress dependencies.
 */

import { SelectControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import Select from '../../assets/components/select';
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

	if (multiple) {
		const order = choices.map((choice) => choice.value);

		return (
			<BaseControl {...useBlockControlProps(props)}>
				{(field) => (
					<Select
						{...field}
						isMulti
						isSortable={false}
						closeMenuOnSelect={false}
						placeholder={__('Type to search…', 'lazy-blocks')}
						options={choices}
						value={choices.filter((choice) =>
							value.includes(choice.value)
						)}
						onChange={(selected) =>
							// Values are saved in the order of the choices, whatever the order of picking.
							props.onChange(
								selected
									.map((choice) => choice.value)
									.sort(
										(a, b) =>
											order.indexOf(a) - order.indexOf(b)
									)
							)
						}
					/>
				)}
			</BaseControl>
		);
	}

	return (
		<BaseControl {...useBlockControlProps(props, { label: false })}>
			<SelectControl
				label={props.data.label}
				options={choices}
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
