/**
 * WordPress dependencies.
 */

import { TextControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import {
	CharacterLimitSetting,
	PlaceholderSetting,
} from '../../assets/components/control-settings';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.email.render', 'lzb.editor', (render, props) => {
	const maxlength = props.data.characters_limit
		? parseInt(props.data.characters_limit, 10)
		: '';

	return (
		<BaseControl {...useBlockControlProps(props, { label: false })}>
			<TextControl
				type="email"
				label={props.data.label}
				maxLength={maxlength}
				placeholder={props.data.placeholder}
				value={props.getValue()}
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
 *
 * @return {Object} validation data.
 */
function validate(validationData, value) {
	if (!value) {
		return { valid: false };
	}

	if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
		return {
			valid: false,
			message: __('Please enter a valid email address.', 'lazy-blocks'),
		};
	}

	return validationData;
}
addFilter('lzb.editor.control.email.validate', 'lzb.editor', validate);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.email.settings',
	'lzb.constructor',
	(render, props) => (
		<>
			<PlaceholderSetting {...props} />
			<CharacterLimitSetting {...props} />
		</>
	)
);
