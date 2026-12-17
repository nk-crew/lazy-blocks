import './editor.scss';

import { Path, SVG } from '@wordpress/components';
import classnames from 'classnames/dedupe';
import { useDragKeys } from '../sortable-list';

const dragIcon = (
	<SVG viewBox="0 0 24 24" fill="currentColor">
		<Path d="M8 5h2v2H8V5Zm0 6h2v2H8v-2Zm0 6h2v2H8v-2Zm6-12h2v2h-2V5Zm0 6h2v2h-2v-2Zm0 6h2v2h-2v-2Z" />
	</SVG>
);

/**
 * Button that moves an item of a `SortableList`.
 *
 * @param {Object} props           Component props.
 * @param {string} props.label     Accessible name.
 * @param {Object} props.sortable  Result of `useSortable`.
 * @param {string} props.className Class of the button.
 */
export default function DragHandle({ label, sortable, className }) {
	const { attributes, listeners, setActivatorNodeRef } = sortable;
	const ref = useDragKeys(setActivatorNodeRef);

	return (
		<button
			type="button"
			className={classnames('lzb-drag-handle', className)}
			ref={ref}
			{...attributes}
			{...listeners}
			aria-label={label}
		>
			{dragIcon}
		</button>
	);
}
