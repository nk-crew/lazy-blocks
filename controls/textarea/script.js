/**
 * WordPress dependencies.
 */

import { TextareaControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';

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
addFilter(
	'lzb.editor.control.textarea.render',
	'lzb.editor',
	(render, props) => {
		const maxlength = props.data.characters_limit
			? parseInt(props.data.characters_limit, 10)
			: '';

		return (
			<BaseControl {...useBlockControlProps(props, { label: false })}>
				<TextareaControl
					label={props.data.label}
					maxLength={maxlength}
					value={props.getValue()}
					placeholder={props.data.placeholder}
					onChange={props.onChange}
				/>
			</BaseControl>
		);
	}
);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.textarea.settings',
	'lzb.constructor',
	(render, props) => (
		<>
			<PlaceholderSetting {...props} />
			<CharacterLimitSetting {...props} />
		</>
	)
);
