/**
 * WordPress dependencies.
 */
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import getControlTypeData from '../get-control-type-data';

export default function checkControlValidity(val, control) {
	const controlTypeData = getControlTypeData(control.type);
	const required =
		controlTypeData?.restrictions.required_settings &&
		control.required === 'true';
	const hasValue = val !== '' && val !== undefined && val !== null;
	const validatesOptional = ['number', 'range', 'email'].includes(
		control.type
	);

	if (!required && (!hasValue || !validatesOptional)) {
		return false;
	}

	const { valid, message } = applyFilters(
		'lzb.editor.control.validate',
		applyFilters(
			`lzb.editor.control.${control.type}.validate`,
			{ valid: hasValue, message: '' },
			val,
			control
		),
		val,
		control
	);

	return (
		!valid && (message || __('This control is required.', 'lazy-blocks'))
	);
}
