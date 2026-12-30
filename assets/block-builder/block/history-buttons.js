import { Button } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { placeCaretAtHorizontalEdge } from '@wordpress/dom';
import { createPortal, useEffect } from '@wordpress/element';
import { __, isRTL } from '@wordpress/i18n';
import { displayShortcut } from '@wordpress/keycodes';
import {
	redo as redoIcon,
	undo as undoIcon,
} from '../../components/wordpress-icons';
import useSlot, { HEADER_TOOLS } from './use-slot';

const FIELDS =
	'input:not([type="checkbox"], [type="radio"]), textarea, [contenteditable="true"]';
const SEARCH = '[type="search"], [role="combobox"]';
const SETTINGS = '.lzb-block-builder-inspector, .components-popover';

/**
 * Whether a field keeps its text to itself, such as a search or a label that is being renamed. The
 * browser undoes the typing there.
 *
 * @param {Element} target  Focused element.
 * @param {boolean} testing Whether the sidebar holds test values.
 *
 * @return {boolean} True when the text is not in the block.
 */
function hasOwnUndo(target, testing) {
	if (testing && target.closest(`${SETTINGS}, [role="dialog"]`)) return true;
	return (
		target.matches(FIELDS) &&
		(target.matches(SEARCH) || !target.closest(SETTINGS))
	);
}

/**
 * Undo and redo of the builder in the place of the WordPress buttons, which know only the title.
 *
 * @param {Object}  props         Component props.
 * @param {Object}  props.canvas  Ref of the canvas.
 * @param {boolean} props.testing Whether the sidebar holds test values, which are not a part of the block.
 */
export default function HistoryButtons({ canvas, testing }) {
	const slot = useSlot(HEADER_TOOLS, 'lzb-history');
	const [hasUndo, hasRedo] = useSelect((select) => {
		const store = select('lazy-blocks/block-data');
		return [store.hasUndo(), store.hasRedo()];
	}, []);
	const { undo, redo } = useDispatch('lazy-blocks/block-data');

	useEffect(() => {
		const documents = new Set([document, canvas.current.ownerDocument]);

		function onKeyDown(event) {
			if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
			const key = event.key.toLowerCase();
			if (key !== 'z' && key !== 'y') return;
			// The code editor has a history of its own.
			if (event.target.closest?.('.ace_editor')) return;

			event.stopImmediatePropagation();
			if (hasOwnUndo(event.target, testing)) return;
			event.preventDefault();
			if (key === 'y' || event.shiftKey) redo();
			else undo();

			const { target } = event;
			requestAnimationFrame(() => {
				if (target.isContentEditable && target.isConnected)
					placeCaretAtHorizontalEdge(target, true);
			});
		}

		for (const item of documents)
			item.addEventListener('keydown', onKeyDown, true);
		return () => {
			for (const item of documents)
				item.removeEventListener('keydown', onKeyDown, true);
		};
	}, [canvas, redo, testing, undo]);

	if (!slot) return null;

	return createPortal(
		<>
			<Button
				icon={isRTL() ? redoIcon : undoIcon}
				size="compact"
				label={__('Undo', 'lazy-blocks')}
				shortcut={displayShortcut.primary('z')}
				aria-disabled={!hasUndo}
				onClick={hasUndo ? undo : undefined}
			/>
			<Button
				icon={isRTL() ? undoIcon : redoIcon}
				size="compact"
				label={__('Redo', 'lazy-blocks')}
				shortcut={displayShortcut.primaryShift('z')}
				aria-disabled={!hasRedo}
				onClick={hasRedo ? redo : undefined}
			/>
		</>,
		slot
	);
}
