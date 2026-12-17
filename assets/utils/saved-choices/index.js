/**
 * WordPress dependencies.
 */
import { __, sprintf } from '@wordpress/i18n';

function isChoice(value, choices) {
	return choices.some((choice) => choice.value === value);
}

/**
 * Get choices with text values, as they are saved. A block registered in code can have numbers.
 *
 * @param {Array} choices Choices of the control.
 *
 * @return {Array} Choices.
 */
export function getTextChoices(choices) {
	return (Array.isArray(choices) ? choices : []).map((choice) => ({
		...choice,
		value: String(choice.value ?? ''),
	}));
}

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
		.filter((value) => value && !isChoice(value, choices))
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
 * @param {boolean}      isRow   Whether the control is in a Repeater row.
 *
 * @return {Array} Selected values.
 */
export function getSelectedValues(value, choices, isRow) {
	if (Array.isArray(value)) return value.map(String);
	if (typeof value !== 'string' || !value) return [];

	const values = value.split(',');
	const isList = isRow || values.some((item) => isChoice(item, choices));
	return isList && !isChoice(value, choices) ? values : [value];
}
