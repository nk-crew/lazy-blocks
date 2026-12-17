/**
 * WordPress dependencies.
 */

import { TextControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';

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
addFilter('lzb.editor.control.text.render', 'lzb.editor', (render, props) => {
	const maxlength = props.data.characters_limit
		? parseInt(props.data.characters_limit, 10)
		: '';

	return (
		<BaseControl {...useBlockControlProps(props, { label: false })}>
			<TextControl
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
 * @param {Object} data
 *
 * @return {Object} validation data.
 */
function validate(validationData, value, data) {
	if (!value.length) {
		return { valid: false };
	}

	if (data.characters_limit) {
		const limit = parseInt(data.characters_limit, 10);

		if (value.length > limit) {
			return {
				valid: false,
				message: sprintf(
					/* translators: %s: Character limit. */
					__('Please use at most %s characters.', 'lazy-blocks'),
					limit
				),
			};
		}
	}

	return validationData;
}
addFilter('lzb.editor.control.text.validate', 'lzb.editor', validate);
addFilter('lzb.editor.control.textarea.validate', 'lzb.editor', validate);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.text.settings',
	'lzb.constructor',
	(render, props) => (
		<>
			<PlaceholderSetting {...props} />
			<CharacterLimitSetting {...props} />
		</>
	)
);
