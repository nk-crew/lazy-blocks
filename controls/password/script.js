/**
 * WordPress dependencies.
 */

import { TextControl } from '@wordpress/components';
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
	'lzb.editor.control.password.render',
	'lzb.editor',
	(render, props) => {
		const maxlength = props.data.characters_limit
			? parseInt(props.data.characters_limit, 10)
			: '';

		return (
			<BaseControl {...useBlockControlProps(props, { label: false })}>
				<TextControl
					type="password"
					label={props.data.label}
					maxLength={maxlength}
					placeholder={props.data.placeholder}
					value={props.getValue()}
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
	'lzb.constructor.control.password.settings',
	'lzb.constructor',
	(render, props) => (
		<>
			<PlaceholderSetting {...props} />
			<CharacterLimitSetting {...props} />
		</>
	)
);

/**
 * Saved value for reading.
 */
addFilter(
	'lzb.editor.control.password.renderValue',
	'lzb.editor',
	(render, { value }) => (value ? '••••••••' : render)
);
