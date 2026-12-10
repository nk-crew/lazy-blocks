/**
 * WordPress dependencies.
 */
import { applyFilters } from '@wordpress/hooks';

export default function ControlSpecificRows(props) {
	let result = applyFilters(
		`lzb.constructor.control.${props.data.type}.settings`,
		'',
		props
	);

	// The type is not registered.
	if (!result && props.controlTypeData.name === 'undefined') {
		result = applyFilters(
			'lzb.constructor.control.undefined.settings',
			'',
			props
		);
	}

	return applyFilters('lzb.constructor.control.settings', result, props);
}
