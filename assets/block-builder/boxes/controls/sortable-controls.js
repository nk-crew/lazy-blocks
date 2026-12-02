import {
	closestCenter,
	DndContext,
	KeyboardCode,
	KeyboardSensor,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import { SortableContext } from '@dnd-kit/sortable';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import CustomPointerSensor from '../../../utils/dnd-kit-custom-pointer-sensor';

export default function SortableControls({ ids, onMove, children }) {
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

	const sensors = useSensors(
		useSensor(CustomPointerSensor),
		useSensor(KeyboardSensor, {
			coordinateGetter: keyboardCoordinates,
		})
	);
	const position = (id) => ids.indexOf(id) + 1;

	return (
		<DndContext
			sensors={sensors}
			collisionDetection={closestCenter}
			accessibility={{
				announcements: {
					onDragStart: ({ active }) =>
						sprintf(
							// translators: %d: control position in the list.
							__(
								'Picked up control at position %d.',
								'lazy-blocks'
							),
							position(active.id)
						),
					onDragOver: ({ over }) =>
						over
							? sprintf(
									// translators: %1$d: control position, %2$d: total controls.
									__('Position %1$d of %2$d.', 'lazy-blocks'),
									position(over.id),
									ids.length
								)
							: __('Outside the control list.', 'lazy-blocks'),
					onDragEnd: ({ active, over }) =>
						sprintf(
							// translators: %d: control position in the list.
							__('Dropped at position %d.', 'lazy-blocks'),
							position(over?.id ?? active.id)
						),
					onDragCancel: () =>
						__('Control move canceled.', 'lazy-blocks'),
				},
			}}
			onDragEnd={({ active, over }) => {
				if (over && active.id !== over.id) onMove(active.id, over.id);
			}}
		>
			<div className="lzb-block-builder-controls-items">
				<SortableContext items={ids}>{children}</SortableContext>
			</div>
		</DndContext>
	);
}
