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
	useEffect,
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
 * @return {Array} Whether the field has the focus, and the props of the element around it.
 */
function useFocusWithin() {
	const ref = useRef();
	const parts = useRef(new WeakSet());
	const [isFocused, setIsFocused] = useState(false);

	// React misses the focus it moves itself, as from a closed dialog back to the text.
	useLayoutEffect(() => {
		const field = ref.current;
		const onFocusIn = () => setIsFocused(true);

		field.addEventListener('focusin', onFocusIn);
		return () => field.removeEventListener('focusin', onFocusIn);
	}, []);

	useEffect(() => {
		if (!isFocused) return;

		function isWithin(target) {
			const { activeElement, body } = target.ownerDocument;

			// The guards around the editor canvas send the focus on at once.
			if (target !== activeElement) return true;

			// Firefox focuses the canvas when WordPress selects the formatted text again.
			if (target === body) {
				const { anchorNode } = target.ownerDocument.getSelection();
				return ref.current.contains(anchorNode);
			}

			// The Media Library is not a part of the React tree.
			if (target.closest(`${TOOLBAR}, .media-modal`)) return true;

			for (let node = target; node; node = node.parentElement) {
				if (node === ref.current || parts.current.has(node)) {
					return true;
				}
			}
			return false;
		}

		function onFocusIn({ target }) {
			if (!isWithin(target)) setIsFocused(false);
		}

		const documents = [
			document,
			document.querySelector('iframe[name="editor-canvas"]')
				?.contentDocument,
		].filter(Boolean);

		for (const item of documents) {
			item.addEventListener('focusin', onFocusIn);
		}
		return () => {
			for (const item of documents) {
				item.removeEventListener('focusin', onFocusIn);
			}
		};
	}, [isFocused]);

	function onFocus({ target }) {
		if (!ref.current.contains(target)) {
			parts.current.add(target.closest('.components-popover') || target);
		}
		setIsFocused(true);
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
