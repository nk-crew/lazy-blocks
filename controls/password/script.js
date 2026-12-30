/**
 * WordPress dependencies.
 */

import { Notice, TextControl } from '@wordpress/components';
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
			<Notice
				status="info"
				isDismissible={false}
				className="lzb-block-builder-notice"
			>
				<p>
					{__(
						'The value is saved as plain text in the post, and anyone who can edit the post can read it. Do not use this field for real passwords, API keys or other secrets.',
						'lazy-blocks'
					)}
				</p>
			</Notice>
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
