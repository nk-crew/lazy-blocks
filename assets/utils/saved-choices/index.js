/**
 * WordPress dependencies.
 */
import { __, sprintf } from '@wordpress/i18n';

function isChoice(value, choices) {
	// A block registered in code can have numbers here, while saved values are text.
	return choices.some((choice) => String(choice.value) === String(value));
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
 *
 * @return {Array} Selected values.
 */
export function getSelectedValues(value, choices) {
	if (Array.isArray(value)) return value;
	if (typeof value !== 'string' || !value) return [];

	const values = value.split(',');
	return !isChoice(value, choices) &&
		values.some((item) => isChoice(item, choices))
		? values
		: [value];
}
