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
import {
	createPortal,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';
import htmlToText from '../../assets/utils/html-to-text';

const FIELD_BLOCK = 'lazyblocks/rich-text-field';
const TOOLBAR = '.block-editor-rich-text__inline-format-toolbar';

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
 * Tells whether the focus is in a field or in its toolbar, with the menus and the popovers that the
 * toolbar opens. WordPress mounts those in other places of the document, and React sends their
 * events to the field, so each of them is remembered once it had the focus.
 *
 * React misses the focus it moves itself, as from a closed menu back to the toolbar or from a closed
 * dialog back to the text, so the decision is made from the events of the window.
 *
 * @return {Array} Whether the field has the focus, and the props of the element around it.
 */
function useFocusWithin() {
	const ref = useRef();
	const parts = useRef(new WeakSet());
	const [isFocused, setIsFocused] = useState(false);

	useLayoutEffect(() => {
		const field = ref.current;
		const { defaultView } = field.ownerDocument;

		function isPart(target) {
			// Firefox focuses the canvas when WordPress selects the formatted text again.
			if (target === target.ownerDocument.body) {
				const { anchorNode } = target.ownerDocument.getSelection();
				return field.contains(anchorNode);
			}

			// The Media Library is not a part of the React tree.
			if (target.closest(`${TOOLBAR}, .media-modal`)) return true;

			for (let node = target; node; node = node.parentElement) {
				if (parts.current.has(node)) return true;
			}
			return false;
		}

		// RichText listens on the document and replaces its last selection with the place of the
		// click. Shown earlier, it would select the old text again.
		function onFocusIn({ target }) {
			if (field.contains(target)) {
				// Before WordPress 6.6 RichText learns the place of the caret from this event alone,
				// and the browser sends none when the caret stays where it was.
				queueMicrotask(() => {
					const { ownerDocument } = field;
					const { anchorNode } = ownerDocument.getSelection();
					if (field.contains(anchorNode)) {
						ownerDocument.dispatchEvent(
							new Event('selectionchange')
						);
					}
				});
				setIsFocused(true);
			} else if (
				// The guards around the editor canvas send the focus on at once.
				target === target.ownerDocument.activeElement &&
				// The canvas with the field reports the focus inside it.
				target !== defaultView.frameElement &&
				!isPart(target)
			) {
				setIsFocused(false);
			}
		}

		const views = new Set([window, defaultView]);

		// An iframe, such as the editor canvas, takes the focus without an event of its own, and
		// Firefox makes it the active element only after the window loses the focus.
		function onBlur() {
			setTimeout(() => {
				for (const { document } of views) {
					if (document.activeElement?.tagName === 'IFRAME') {
						onFocusIn({ target: document.activeElement });
					}
				}
			});
		}

		for (const view of views) {
			view.addEventListener('focusin', onFocusIn);
			view.addEventListener('blur', onBlur);
		}
		return () => {
			for (const view of views) {
				view.removeEventListener('focusin', onFocusIn);
				view.removeEventListener('blur', onBlur);
			}
		};
	}, []);

	function onFocus({ target }) {
		if (!ref.current.contains(target)) {
			parts.current.add(target.closest('.components-popover') || target);
			setIsFocused(true);
		}
	}

	return [isFocused, { ref, onFocus }];
}

/**
 * RichText shows its toolbar for as long as the editor keeps its text selected, which lasts until
 * another RichText or block takes the selection. A field of another type and a field group never
 * take it, so the toolbar follows the focus instead.
 */
function RichTextField({ isInspector, ...props }) {
	const { clientId } = useBlockEditContext();
	const [isFocused, focusProps] = useFocusWithin();

	let field = (
		<RichText {...props} isSelected={isFocused ? undefined : false} />
	);

	// WordPress 6.5 and later shows the toolbar only in a selected block, and a field group renders
	// its fields outside blocks.
	if (!clientId) {
		field = (
			<BlockEdit name={FIELD_BLOCK} attributes={{}} isSelected>
				{field}
			</BlockEdit>
		);
	}

	// WordPress renders the inline toolbar in a slot of the editor canvas, and the sidebar covers
	// it. A slot of our own puts it above the sidebar.
	if (isInspector) {
		field = (
			<SlotFillProvider>
				{field}
				{createPortal(
					<Popover.Slot name="block-toolbar" />,
					document.body
				)}
			</SlotFillProvider>
		);
	}

	return <div {...focusProps}>{field}</div>;
}

/**
 * Control render in editor.
 */
addFilter(
	'lzb.editor.control.rich_text.render',
	'lzb.editor',
	(render, props) => (
		<BaseControl key={props.data.name} {...useBlockControlProps(props)}>
			{(field) => (
				<RichTextField
					{...field}
					isInspector={props.placement === 'inspector'}
					inlineToolbar
					format="string"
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
 * Saved value for reading.
 */
addFilter(
	'lzb.editor.control.rich_text.renderValue',
	'lzb.editor',
	(render, { value }) => (value ? htmlToText(value) : render)
);
