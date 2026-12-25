import {
	closestCenter,
	DndContext,
	KeyboardCode,
	KeyboardSensor,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import { SortableContext, useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { useMergeRefs, useRefEffect } from '@wordpress/compose';
import { useRef } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import classnames from 'classnames/dedupe';
import CustomPointerSensor from '../../utils/dnd-kit-custom-pointer-sensor';

/**
 * Keyboard sensor that works in the editor canvas.
 *
 * WordPress before 6.6 stops the keys of the canvas at its `html` element, and dnd-kit listens to
 * the document.
 */
class CanvasKeyboardSensor extends KeyboardSensor {
	attach() {
		this.listeners.target = this.props.event.target.ownerDocument.body;
		super.attach();
	}

	handleKeyDown(event) {
		if (this.props.event.target.isConnected) {
			super.handleKeyDown(event);
			return;
		}

		// Undo removed the item. The key belongs to the field that has the focus.
		this.detach();
		this.props.onCancel();
	}
}

/**
 * Mouse, touch and keyboard sensors of every list that can be sorted.
 *
 * @param {Array}  ids            Ids of the items, in their order.
 * @param {Object} pointerOptions Options of the pointer sensor.
 */
export function useSortableSensors(ids, pointerOptions) {
	function keyboardCoordinates(event, { context }) {
		const direction = {
			[KeyboardCode.Up]: -1,
			[KeyboardCode.Down]: 1,
			[KeyboardCode.Left]: isRTL() ? 1 : -1,
			[KeyboardCode.Right]: isRTL() ? -1 : 1,
		}[event.code];
		if (!direction) return;
		event.preventDefault();

		const { active, collisionRect, droppableRects, over } = context;
		if (!active || !collisionRect) return;
		const index = ids.indexOf(over?.id ?? active.id);
		const target = droppableRects.get(ids[index + direction]);
		if (!target) return;
		return {
			x: target.left + (target.width - collisionRect.width) / 2,
			y: target.top + (target.height - collisionRect.height) / 2,
		};
	}

	return useSensors(
		useSensor(CustomPointerSensor, pointerOptions),
		useSensor(CanvasKeyboardSensor, {
			coordinateGetter: keyboardCoordinates,
		})
	);
}

/**
 * Keep the keys that move an item away from the editor, which moves the focus on an arrow and
 * clears the selection on Escape. The editor listens to the document of the canvas before React.
 *
 * @param {Function} setRef Ref of `useSortable` for the element that has its attributes.
 *
 * @return {Function} Ref.
 */
export function useDragKeys(setRef) {
	const ref = useRefEffect((node) => {
		function preventDefault(event) {
			if (
				event.key !== 'Tab' &&
				node.getAttribute('aria-pressed') === 'true'
			) {
				event.preventDefault();
			}
		}

		node.addEventListener('keydown', preventDefault);
		return () => node.removeEventListener('keydown', preventDefault);
	}, []);

	return useMergeRefs([ref, setRef]);
}

/**
 * What a screen reader says while an item moves.
 *
 * @param {Array} ids Ids of the items, in their order.
 */
export function getSortableAnnouncements(ids) {
	const position = (id) => ids.indexOf(id) + 1;

	return {
		onDragStart: ({ active }) =>
			sprintf(
				// translators: %d: item position in the list.
				__('Picked up item at position %d.', 'lazy-blocks'),
				position(active.id)
			),
		onDragOver: ({ over }) =>
			over
				? sprintf(
						// translators: %1$d: item position, %2$d: total items.
						__('Position %1$d of %2$d.', 'lazy-blocks'),
						position(over.id),
						ids.length
					)
				: __('Outside the list.', 'lazy-blocks'),
		onDragEnd: ({ active, over }) =>
			sprintf(
				// translators: %d: item position in the list.
				__('Dropped at position %d.', 'lazy-blocks'),
				position(over?.id ?? active.id)
			),
		onDragCancel: () => __('Move canceled.', 'lazy-blocks'),
	};
}

/**
 * List whose items are sorted by a `DragHandle` with the mouse, touch or the keyboard.
 *
 * @param {Object}   props           Component props.
 * @param {Array}    props.ids       Ids of the items, in their order.
 * @param {Function} props.onMove    Called with the ids of the moved item and of its new place.
 * @param {Object}   props.strategy  Sorting strategy of dnd-kit.
 * @param {string}   props.className Class of the list.
 * @param {Object}   props.children  Items with `useSortable`.
 */
export default function SortableList({
	ids,
	onMove,
	strategy,
	className,
	children,
}) {
	const list = useRef();
	const sensors = useSortableSensors(ids);

	return (
		<DndContext
			sensors={sensors}
			collisionDetection={closestCenter}
			accessibility={{
				// Some lists name an item by its position, so the id stays at the old place.
				restoreFocus: false,
				announcements: getSortableAnnouncements(ids),
			}}
			onDragEnd={({ active, over, activatorEvent }) => {
				if (!over || active.id === over.id) return;
				const index = ids.indexOf(over.id);
				onMove(active.id, over.id);

				if (activatorEvent.type !== 'keydown') return;
				requestAnimationFrame(() => {
					[
						...(list.current?.querySelectorAll(
							'.lzb-drag-handle'
						) ?? []),
					]
						.filter(
							(handle) =>
								handle.closest('.lzb-sortable-list') ===
								list.current
						)
						[index]?.focus({ preventScroll: true });
				});
			}}
		>
			<div ref={list} className={`lzb-sortable-list ${className || ''}`}>
				<SortableContext items={ids} strategy={strategy}>
					{children}
				</SortableContext>
			</div>
		</DndContext>
	);
}

/**
 * Item of a `SortableList`.
 *
 * Lazy Blocks Pro has its own copy of dnd-kit, whose hooks do not see the list of this plugin.
 *
 * @param {Object}   props                   Component props.
 * @param {string}   props.id                Id from the `ids` of the list.
 * @param {string}   props.className         Class of the item.
 * @param {string}   props.draggingClassName Class to add while the item moves.
 * @param {Function} props.children          Gets the `sortable` prop of `DragHandle`.
 */
export function SortableItem({ id, className, draggingClassName, children }) {
	const sortable = useSortable({ id });
	const { setNodeRef, transform, transition, isDragging, isSorting } =
		sortable;

	return (
		<div
			className={classnames(
				className,
				isDragging ? draggingClassName : ''
			)}
			ref={setNodeRef}
			style={{
				transform: CSS.Translate.toString(transform),
				transition: isSorting ? transition : '',
			}}
		>
			{children(sortable)}
		</div>
	);
}
