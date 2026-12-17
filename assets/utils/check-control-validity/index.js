/**
 * WordPress dependencies.
 */
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import getControlTypeData from '../get-control-type-data';

export const requiredMessage = __('This field is required.', 'lazy-blocks');

export default function checkControlValidity(val, control) {
	const controlTypeData = getControlTypeData(control.type);
	const required =
		controlTypeData?.restrictions.required_settings &&
		control.required === 'true';
	const hasValue = val !== '' && val !== undefined && val !== null;
	const validatesOptional =
		control.type === 'email' ||
		(control.save_in_meta !== 'true' &&
			['number', 'range'].includes(control.type));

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

	return !valid && (message || requiredMessage);
}
