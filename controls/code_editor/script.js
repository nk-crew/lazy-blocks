/**
 * WordPress dependencies.
 */

import { PlainText } from '@wordpress/block-editor';
import { addFilter } from '@wordpress/hooks';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

/**
 * Control render in editor.
 */
addFilter(
	'lzb.editor.control.code_editor.render',
	'lzb.editor',
	(render, props) => (
		<BaseControl {...useBlockControlProps(props)}>
			{(field) => (
				<PlainText
					{...field}
					dir="ltr"
					value={props.getValue()}
					onChange={(val) => {
						props.onChange(val);
					}}
				/>
			)}
		</BaseControl>
	)
);

/**
 * Saved value for reading. The tags are the value here.
 */
addFilter(
	'lzb.editor.control.code_editor.renderValue',
	'lzb.editor',
	(render, { value }) => (value ? <code dir="ltr">{value}</code> : render)
);
