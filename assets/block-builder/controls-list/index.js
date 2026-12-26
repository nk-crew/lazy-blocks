import './editor.scss';

import { Button } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { createPortal, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { closeSmall, listView } from '../../components/wordpress-icons';
import { BlockIcon } from '../block/icon-setting';
import useSlot, { HEADER_TOOLS } from '../block/use-slot';
import ControlRows from './rows';

/**
 * A control stands in the list and in the place where authors see it. Pointing at one of them
 * shows the other.
 *
 * @param {Object} canvas Ref of the canvas, which holds the content controls.
 */
function useLinkedHover(canvas) {
	useEffect(() => {
		const documents = [
			...new Set([document, canvas.current.ownerDocument]),
		];
		let linked = [];

		function unlink() {
			for (const node of linked) node.classList.remove('is-linked');
			linked = [];
		}

		function onMouseOver({ target }) {
			unlink();
			const own = target.closest?.('[data-control-id]');
			if (!own) return;
			const selector = `[data-control-id="${CSS.escape(own.dataset.controlId)}"]`;
			linked = documents
				.flatMap((item) => [...item.querySelectorAll(selector)])
				.filter((node) => node !== own);
			for (const node of linked) node.classList.add('is-linked');
		}

		for (const item of documents)
			item.addEventListener('mouseover', onMouseOver);
		return () => {
			for (const item of documents)
				item.removeEventListener('mouseover', onMouseOver);
			unlink();
		};
	}, [canvas]);
}

function Panel({
	canvas,
	data,
	title,
	returningControl,
	onSelect,
	onSelectBlock,
	onClose,
}) {
	const selected = useSelect(
		(select) => select('lazy-blocks/block-data').getSelectedControlId(),
		[]
	);
	const { clearSelectedControl } = useDispatch('lazy-blocks/block-data');
	const slot = useSlot(
		'.interface-interface-skeleton__body',
		'interface-interface-skeleton__secondary-sidebar lzb-controls-list',
		true
	);
	useLinkedHover(canvas);

	if (!slot) return null;

	return createPortal(
		<div
			role="region"
			aria-label={__('Controls', 'lazy-blocks')}
			onKeyDown={(event) => {
				if (
					event.key === 'Escape' &&
					!event.defaultPrevented &&
					event.currentTarget.contains(event.target)
				) {
					// WordPress 6.4 would also clear the selection of the block.
					event.stopPropagation();
					clearSelectedControl();
				}
			}}
		>
			<div className="lzb-controls-list-header">
				<h2>{__('Controls', 'lazy-blocks')}</h2>
				<Button
					icon={closeSmall}
					size="compact"
					label={__('Close', 'lazy-blocks')}
					onClick={onClose}
				/>
			</div>
			<Button
				className="lzb-controls-list-block"
				aria-current={data.controls[selected] ? undefined : 'true'}
				onClick={(event) => {
					clearSelectedControl();
					onSelectBlock(event.currentTarget);
				}}
			>
				<BlockIcon value={data.icon} />
				<strong>{title || __('(no title)', 'lazy-blocks')}</strong>
			</Button>
			<ControlRows
				data={data}
				returningControl={returningControl}
				onSelect={onSelect}
			/>
		</div>,
		slot
	);
}

/**
 * Every control of the block, opened by a button in the editor header.
 *
 * @param {Object}   props               Component props.
 * @param {boolean}  props.isOpen        Whether the list is open.
 * @param {Function} props.onToggle      Opens or closes the list.
 * @param {Object}   props.canvas        Ref of the canvas.
 * @param {Object}   props.data          Block data.
 * @param {string}   props.title         Title of the block.
 * @param {Object}   props.returningControl Ref with the control whose settings gave way to the list.
 * @param {Function} props.onSelect      Called after a control is selected.
 * @param {Function} props.onSelectBlock Called after the block is selected.
 */
export default function ControlsList({ isOpen, onToggle, ...props }) {
	const slot = useSlot(HEADER_TOOLS, 'lzb-controls-list-toggle');
	const toggle = useRef(null);

	return (
		<>
			{slot
				? createPortal(
						<Button
							ref={toggle}
							icon={listView}
							size="compact"
							isPressed={isOpen}
							label={__('List of controls', 'lazy-blocks')}
							onClick={onToggle}
						/>,
						slot
					)
				: null}
			{isOpen ? (
				<Panel
					{...props}
					onClose={() => {
						onToggle();
						toggle.current?.focus();
					}}
				/>
			) : null}
		</>
	);
}
