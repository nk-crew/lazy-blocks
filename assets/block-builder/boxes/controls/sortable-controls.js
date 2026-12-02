import {
	closestCenter,
	DndContext,
	KeyboardSensor,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import {
	SortableContext,
	sortableKeyboardCoordinates,
} from '@dnd-kit/sortable';
import CustomPointerSensor from '../../../utils/dnd-kit-custom-pointer-sensor';

export default function SortableControls({ ids, onMove, children }) {
	const sensors = useSensors(
		useSensor(CustomPointerSensor),
		useSensor(KeyboardSensor, {
			coordinateGetter: sortableKeyboardCoordinates,
		})
	);

	return (
		<DndContext
			sensors={sensors}
			collisionDetection={closestCenter}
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
