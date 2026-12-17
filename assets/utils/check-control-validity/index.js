/**
 * WordPress dependencies.
 */
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import getControlTypeData from '../get-control-type-data';

export const requiredMessage = __('This field is required.', 'lazy-blocks');

export const FORMATTED_TYPES = ['rich_text', 'classic_editor'];

/**
 * Whether a value fulfills a required control. Field groups have the same rule on the server, in
 * `LazyBlocks_Field_Group_Controls::has_value()`.
 *
 * @param {any}    value   Value of the control.
 * @param {Object} control Control data.
 *
 * @return {boolean} Has a value.
 */
function hasValue(value, control) {
	if (typeof value === 'string') {
		// A tag with attributes, such as an image or an embed, is content.
		const text = FORMATTED_TYPES.includes(control.type)
			? value.replace(/<\/?[a-z][a-z\d]*\s*\/?>/gi, '')
			: value;
		// The server keeps a non-breaking space, and `String.trim()` does not.
		return /[^ \t\n\r]/.test(text);
	}
	if (['image', 'file', 'link'].includes(control.type)) {
		return !!(value?.url || value?.id);
	}
	if (value && typeof value === 'object') {
		return Object.keys(value).length > 0;
	}
	// `false` can be an answer. Checkbox and Toggle refuse it in their own filters.
	return value !== undefined && value !== null;
}

export default function checkControlValidity(val, control) {
	const controlTypeData = getControlTypeData(control.type);
	const required =
		controlTypeData?.restrictions.required_settings &&
		control.required === 'true';
	const isFilled = hasValue(val, control);
	const validatesOptional =
		control.type === 'email' ||
		(control.save_in_meta !== 'true' &&
			['number', 'range'].includes(control.type));

	if (!required && (!isFilled || !validatesOptional)) {
		return false;
	}

	const { valid, message } = applyFilters(
		'lzb.editor.control.validate',
		applyFilters(
			`lzb.editor.control.${control.type}.validate`,
			{ valid: isFilled, message: '' },
			val,
			control
		),
		val,
		control
	);

	return !valid && (message || requiredMessage);
}
