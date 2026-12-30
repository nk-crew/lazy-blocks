/**
 * WordPress dependencies.
 */

import { PlainText } from '@wordpress/block-editor';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import FieldNotice from '../../assets/components/field-notice';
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
 * Say before a save that the value keeps only the markup of post content, to users for whom that is so.
 * It runs after other renders of this control, such as the one of Lazy Blocks Pro.
 */
addFilter(
	'lzb.editor.control.code_editor.render',
	'lzb.editor/markup-notice',
	// The code that registered an existing meta key of a field group sets its rules.
	(render, props, { isBuilderPreview } = {}) =>
		render &&
		window.lazyblocksCodeEditor?.filtersMarkup &&
		!props.data.existing_meta &&
		!isBuilderPreview ? (
			<>
				{render}
				<FieldNotice status="info">
					{__(
						'When you save, scripts, iframes and other tags that are not allowed in posts are removed from this field. An administrator can add them.',
						'lazy-blocks'
					)}
				</FieldNotice>
			</>
		) : (
			render
		),
	20
);

/**
 * Saved value for reading. The tags are the value here.
 */
addFilter(
	'lzb.editor.control.code_editor.renderValue',
	'lzb.editor',
	(render, { value }) => (value ? <code dir="ltr">{value}</code> : render)
);
