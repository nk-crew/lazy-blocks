import {
	closestCenter,
	DndContext,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import { SortableContext } from '@dnd-kit/sortable';
import CustomPointerSensor from '../../../utils/dnd-kit-custom-pointer-sensor';

export default function SortableControls({ ids, onMove, children }) {
	const sensors = useSensors(useSensor(CustomPointerSensor));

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
