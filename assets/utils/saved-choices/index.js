/**
 * WordPress dependencies.
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Get options for the saved values which are no longer among the choices.
 *
 * @param {Array} values  Saved values.
 * @param {Array} choices Choices of the control.
 *
 * @return {Array} Options with a label that says the choice was removed.
 */
export function getRemovedChoices(values, choices) {
	return [...new Set(values)]
		.filter(
			(value) =>
				value && !choices.some((choice) => choice.value === value)
		)
		.map((value) => ({
			value,
			label: sprintf(
				// translators: %s: saved value of a removed option.
				__('Removed option: %s', 'lazy-blocks'),
				value
			),
		}));
}

/**
 * Get the list of selected values of a control that allows several.
 *
 * @param {Array|string} value   Saved value. Text is a value saved before Multiple was turned on,
 *                               or the comma-separated default of a new Repeater row.
 * @param {Array}        choices Choices of the control.
 *
 * @return {Array} Selected values.
 */
export function getSelectedValues(value, choices) {
	if (Array.isArray(value)) return value;
	if (typeof value !== 'string' || !value) return [];

	return choices.some((choice) => choice.value === value)
		? [value]
		: value.split(',');
}
