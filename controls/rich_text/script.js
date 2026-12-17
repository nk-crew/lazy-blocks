/**
 * WordPress dependencies.
 */

import { RichText } from '@wordpress/block-editor';
import { Popover, SlotFillProvider } from '@wordpress/components';
import { createPortal } from '@wordpress/element';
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
	'lzb.editor.control.rich_text.render',
	'lzb.editor',
	(render, props) => {
		const richText = (
			<RichText
				inlineToolbar
				format="string"
				value={props.getValue()}
				onChange={(val) => {
					props.onChange(val);
				}}
			/>
		);

		return (
			<BaseControl key={props.data.name} {...useBlockControlProps(props)}>
				{props.placement === 'inspector' ? (
					// WordPress renders the inline toolbar in a slot of the editor canvas, and
					// the sidebar covers it. A slot of our own puts it above the sidebar.
					<SlotFillProvider>
						{richText}
						{createPortal(
							<Popover.Slot name="block-toolbar" />,
							document.body
						)}
					</SlotFillProvider>
				) : (
					richText
				)}
			</BaseControl>
		);
	}
);
