/**
 * WordPress dependencies.
 */

import {
	BlockEdit,
	RichText,
	useBlockEditContext,
} from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';
import { Popover, SlotFillProvider } from '@wordpress/components';
import { createPortal, useEffect, useRef, useState } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';
import htmlToText from '../../assets/utils/html-to-text';

const FIELD_BLOCK = 'lazyblocks/rich-text-field';

// Never inserted in content. It only gives a field of a field group the context of a block.
registerBlockType(FIELD_BLOCK, {
	// WordPress takes the editor out of its iframe for a block with an older version.
	apiVersion: 3,
	title: __('Rich Text', 'lazy-blocks'),
	category: 'text',
	supports: {
		className: false,
		customClassName: false,
		html: false,
		inserter: false,
		reusable: false,
	},
	edit: ({ children }) => children,
	save: () => null,
});

/**
 * WordPress 6.5 and later shows the toolbar of RichText only in a selected block, and a field
 * group renders its fields outside blocks.
 */
function FieldRichText(props) {
	const ref = useRef();
	const [isFocused, setIsFocused] = useState(false);

	// No block loses the selection here, so the toolbar would stay above the next field.
	useEffect(() => {
		if (!isFocused) return;

		function hideToolbar({ target }) {
			// The popovers and modals of the toolbar are outside the editor layout.
			if (
				!ref.current.contains(target) &&
				target.closest('.interface-interface-skeleton')
			) {
				setIsFocused(false);
			}
		}

		document.addEventListener('focusin', hideToolbar);
		return () => document.removeEventListener('focusin', hideToolbar);
	}, [isFocused]);

	return (
		<div ref={ref} onFocus={() => setIsFocused(true)}>
			<BlockEdit name={FIELD_BLOCK} attributes={{}} isSelected>
				<RichText
					{...props}
					isSelected={isFocused ? undefined : false}
				/>
			</BlockEdit>
		</div>
	);
}

function SidebarRichText(props) {
	const { clientId } = useBlockEditContext();

	// WordPress renders the inline toolbar in a slot of the editor canvas, and
	// the sidebar covers it. A slot of our own puts it above the sidebar.
	return (
		<SlotFillProvider>
			{clientId ? <RichText {...props} /> : <FieldRichText {...props} />}
			{createPortal(<Popover.Slot name="block-toolbar" />, document.body)}
		</SlotFillProvider>
	);
}

/**
 * Control render in editor.
 */
addFilter(
	'lzb.editor.control.rich_text.render',
	'lzb.editor',
	(render, props) => {
		const Control =
			props.placement === 'inspector' ? SidebarRichText : RichText;

		return (
			<BaseControl key={props.data.name} {...useBlockControlProps(props)}>
				{(field) => (
					<Control
						{...field}
						inlineToolbar
						format="string"
						value={props.getValue()}
						onChange={(val) => {
							props.onChange(val);
						}}
					/>
				)}
			</BaseControl>
		);
	}
);

/**
 * Saved value for reading.
 */
addFilter(
	'lzb.editor.control.rich_text.renderValue',
	'lzb.editor',
	(render, { value }) => (value ? htmlToText(value) : render)
);
