/* eslint-disable no-param-reassign */
/**
 * WordPress dependencies.
 */

import { RadioControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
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
