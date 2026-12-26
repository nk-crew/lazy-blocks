import { DndContext, DragOverlay, MeasuringStrategy } from '@dnd-kit/core';
import { SortableContext, useSortable } from '@dnd-kit/sortable';
import { speak } from '@wordpress/a11y';
import { Button, Dropdown } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import classnames from 'classnames/dedupe';
import { useSortableSensors } from '../../components/sortable-list';
import { chevronDown, plus } from '../../components/wordpress-icons';
import getControlTypeData from '../../utils/get-control-type-data';
import { useAddControl } from '../boxes/controls/add-control';
import { ControlItem } from '../boxes/controls/control';
import {
	CONTROL_GROUPS,
	getControlGroup,
	getInspectorGroup,
	isGroupAllowed,
} from '../boxes/controls/groups';
import ControlTypePicker from '../boxes/controls/type-picker';
import { getDropTarget, isPanelStart, moveControl } from './move';

// The rows differ in width, and the label that is dragged is smaller than a row. A pointer outside
// the list drops nothing.
function closestRow(
	{ collisionRect, droppableRects, droppableContainers, pointerCoordinates },
	list
) {
	if (pointerCoordinates) {
		const { x, y } = pointerCoordinates;
		const { left, right, top, bottom } = list.getBoundingClientRect();
		if (x < left || x > right || y < top || y > bottom) return [];
	}

	const middle = ({ top, height }) => top + height / 2;
	return droppableContainers
		.filter(({ id }) => droppableRects.has(id))
		.map((droppableContainer) => ({
			id: droppableContainer.id,
			data: {
				droppableContainer,
				value: Math.abs(
					middle(droppableRects.get(droppableContainer.id)) -
						middle(collisionRect)
				),
			},
		}))
		.sort((a, b) => a.data.value - b.data.value);
}

function getName({ label, name, type }) {
	return decodeEntities(label || name || getControlTypeData(type).label);
}

function AddControl({ data, label, isWide = false }) {
	const addControl = useAddControl();

	return (
		<Dropdown
			className={classnames(
				'lzb-controls-list-add',
				isWide ? 'is-wide' : ''
			)}
			contentClassName="lzb-control-type-picker-popover block-editor-inserter__popover is-quick"
			popoverProps={{ placement: 'right-start', shift: true }}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					className={isWide ? 'lzb-add-button' : undefined}
					icon={isWide ? undefined : plus}
					label={isWide ? undefined : label}
					aria-expanded={isOpen}
					aria-haspopup="dialog"
					onClick={(event) => {
						event.stopPropagation();
						onToggle();
					}}
				>
					{isWide ? label : null}
				</Button>
			)}
			renderContent={({ onClose }) => (
				// A React event of the popover reaches the row with the button.
				<div role="presentation" onClick={(e) => e.stopPropagation()}>
					<ControlTypePicker
						data={data}
						onPick={(type) => {
							onClose();
							addControl(type, data);
						}}
					/>
				</div>
			)}
		/>
	);
}

function GroupHeader({ id, title, className, children }) {
	const { setNodeRef } = useSortable({ id, disabled: { draggable: true } });

	return (
		<div
			ref={setNodeRef}
			className={classnames('lzb-controls-list-group', className)}
		>
			<h3>{title}</h3>
			{children}
		</div>
	);
}

function Row({ isSelected, className, children }) {
	const row = useRef(null);

	useEffect(() => {
		if (isSelected) row.current.scrollIntoView({ block: 'nearest' });
	}, [isSelected]);

	return (
		<div
			ref={row}
			className={classnames(
				'lzb-block-builder-controls-item-wrap lzb-controls-list-row',
				className
			)}
		>
			{children}
		</div>
	);
}

/**
 * Rows of the controls by the place where authors see them. A row moves by its handle within the
 * group, to another one and into a repeater.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.data     Block data.
 * @param {Object}   props.returningControl Ref with the control that gets the focus.
 * @param {Function} props.onSelect Called with the id and the row of the selected control.
 */
export default function ControlRows({ data, returningControl, onSelect }) {
	const { controls } = data;
	const root = useRef(null);
	const [closed, setClosed] = useState({});
	const [drag, setDrag] = useState(null);
	const selected = useSelect(
		(select) => select('lazy-blocks/block-data').getSelectedControlId(),
		[]
	);
	const {
		addControl,
		removeControl,
		updateControlData,
		updateBlockData,
		selectControl,
	} = useDispatch('lazy-blocks/block-data');

	// The canvas is a document of its own and would take the pointer away.
	const isDragging = Boolean(drag);
	useEffect(() => {
		document.body.classList.toggle('lzb-is-dragging', isDragging);
		return () => document.body.classList.remove('lzb-is-dragging');
	}, [isDragging]);

	useEffect(() => {
		const id = returningControl.current;
		// React in the debug mode of WordPress first renders into a panel that it throws away.
		if (!root.current.isConnected) return;
		returningControl.current = null;
		if (id)
			root.current
				.querySelector(
					`[data-control-id="${CSS.escape(id)}"] .lzb-block-builder-controls-item-label`
				)
				?.focus();
	}, [returningControl]);

	const parentOfSelected = controls[selected]?.child_of;
	useEffect(() => {
		if (parentOfSelected)
			setClosed((previous) => ({
				...previous,
				[parentOfSelected]: false,
			}));
	}, [parentOfSelected, selected]);

	const ids = Object.keys(controls);
	const groups = CONTROL_GROUPS.map((group) => {
		let isInPanel = false;
		const rows = ids
			.filter(
				(id) =>
					!controls[id].child_of &&
					getControlGroup(controls[id]) === group
			)
			.map((id) => {
				// A Pro panel holds the controls after it, up to its end or the next panel.
				const isPanel = controls[id].type === 'panel';
				if (isPanel) isInPanel = isPanelStart(controls[id]);
				return { id, isInPanel: isInPanel && !isPanel };
			});
		return { ...group, rows };
	}).filter(({ isRare, rows }) => !isRare || rows.length);

	function getChildren(id) {
		return ids.filter((key) => controls[key].child_of === id);
	}

	// A panel moves with its controls and the control that ends it.
	function getPanelContent(id) {
		if (!isPanelStart(controls[id])) return [];
		const group = getControlGroup(controls[id]);
		// Authors also see a control of both places in the panel.
		const after = ids
			.slice(ids.indexOf(id) + 1)
			.filter(
				(key) =>
					!controls[key].child_of &&
					(getControlGroup(controls[key]) === group ||
						(controls[key].placement === 'both' &&
							group.data.placement === 'inspector' &&
							getInspectorGroup(controls[key]) === group.key))
			);
		const end = after.findIndex((key) => controls[key].type === 'panel');
		if (end === -1) return after;
		return after.slice(
			0,
			isPanelStart(controls[after[end]]) ? end : end + 1
		);
	}

	const panelContent =
		drag && controls[drag.id] ? getPanelContent(drag.id) : [];
	const isOpen = (id) =>
		controls[id]?.type === 'repeater' && !closed[id] && drag?.id !== id;
	const visible = groups.map((group) => ({
		...group,
		rows: group.rows
			.filter(({ id }) => !panelContent.includes(id))
			.flatMap((row) => [
				row,
				...(isOpen(row.id)
					? getChildren(row.id).map((id) => ({ id, isChild: true }))
					: []),
			]),
	}));
	const rowIds = visible.flatMap(({ key, rows }) => [
		`group:${key}`,
		...rows.map(({ id }) => id),
	]);
	const sensors = useSortableSensors(rowIds);

	function getTarget(event) {
		return getDropTarget(event, {
			controls,
			groups: visible,
			isOpen,
			isRTL: isRTL(),
			isAllowed: (id, group) =>
				[id, ...getPanelContent(id)].every((key) =>
					isGroupAllowed(controls[key], group)
				),
		});
	}

	function onDragMove(event) {
		const target = getTarget(event);
		if (
			drag?.target?.after === target?.after &&
			drag?.target?.parent === target?.parent
		)
			return;
		setDrag({ id: event.active.id, target });
		if (event.activatorEvent.type !== 'keydown') return;
		speak(
			target
				? sprintf(
						// translators: %1$s: repeater or group of controls, %2$d: position in it.
						__('%1$s, position %2$d.', 'lazy-blocks'),
						target.parent
							? getName(controls[target.parent])
							: target.group.title,
						target.position
					)
				: __('The control cannot stand here.', 'lazy-blocks'),
			'assertive'
		);
	}

	function onDragEnd(event) {
		const { active, activatorEvent } = event;
		const target = getTarget(event);
		setDrag(null);
		if (target && !target.isSame) {
			updateBlockData({
				controls: moveControl(
					controls,
					active.id,
					getPanelContent(active.id),
					target
				),
			});
		}
		if (activatorEvent.type !== 'keydown') return;
		requestAnimationFrame(() =>
			root.current
				?.querySelector(
					`[data-control-id="${CSS.escape(active.id)}"] .lzb-drag-handle`
				)
				?.focus({ preventScroll: true })
		);
	}

	function getDropClass(id) {
		if (drag?.target?.after !== id) return '';
		return drag.target.parent
			? 'is-drop-after is-drop-child'
			: 'is-drop-after';
	}

	function focusBefore(id) {
		const before = rowIds
			.slice(0, rowIds.indexOf(id))
			.findLast((key) => controls[key]);
		return (
			root.current?.querySelector(
				`[data-control-id="${CSS.escape(before || '')}"] .lzb-block-builder-controls-item-label`
			) || root.current?.querySelector('.lzb-controls-list-add button')
		);
	}

	function renderRow({ id, isInPanel, isChild }) {
		const control = controls[id];
		const isRepeater = control.type === 'repeater';

		return (
			<Row
				key={id}
				isSelected={selected === id}
				className={classnames(
					isInPanel || isChild ? 'is-inside' : '',
					getDropClass(id)
				)}
			>
				<ControlItem
					id={id}
					data={control}
					controls={controls}
					isListRow
					canUndo
					isSelected={selected === id}
					selectControl={selectControl}
					onSelect={onSelect}
					addControl={addControl}
					removeControl={() => removeControl(id)}
					getRemovalFocus={() => focusBefore(id)}
					updateData={(changes) => updateControlData(id, changes)}
					renderActions={
						isRepeater
							? () => (
									<div className="lzb-controls-list-actions">
										<Button
											className="lzb-controls-list-chevron"
											icon={chevronDown}
											aria-expanded={!closed[id]}
											label={
												closed[id]
													? __(
															'Show child controls',
															'lazy-blocks'
														)
													: __(
															'Hide child controls',
															'lazy-blocks'
														)
											}
											onClick={(event) => {
												event.stopPropagation();
												setClosed({
													...closed,
													[id]: !closed[id],
												});
											}}
										/>
										<AddControl
											label={sprintf(
												// translators: %s: group of controls or a repeater.
												__(
													'Add control to %s',
													'lazy-blocks'
												),
												getName(control)
											)}
											data={{
												child_of: id,
												placement: control.placement,
											}}
										/>
									</div>
								)
							: undefined
					}
				/>
			</Row>
		);
	}

	return (
		<div ref={root} className="lzb-block-builder-controls">
			<DndContext
				sensors={sensors}
				collisionDetection={(args) =>
					closestRow(args, root.current.closest('.lzb-controls-list'))
				}
				autoScroll={{ threshold: { x: 0, y: 0.08 } }}
				measuring={{
					droppable: { strategy: MeasuringStrategy.Always },
				}}
				accessibility={{
					restoreFocus: false,
					announcements: {
						onDragStart: ({ active }) =>
							sprintf(
								// translators: %s: control label.
								__('Picked up %s.', 'lazy-blocks'),
								getName(controls[active.id])
							),
						onDragOver: () => undefined,
						onDragEnd: ({ active }) =>
							sprintf(
								// translators: %s: control label.
								__('Dropped %s.', 'lazy-blocks'),
								getName(controls[active.id])
							),
						onDragCancel: () => __('Move canceled.', 'lazy-blocks'),
					},
				}}
				onDragStart={({ active }) => setDrag({ id: active.id })}
				onDragMove={onDragMove}
				onDragOver={onDragMove}
				onDragCancel={() => setDrag(null)}
				onDragEnd={onDragEnd}
			>
				<SortableContext items={rowIds} strategy={() => null}>
					{visible.map((group) => {
						const { key, title, rows } = group;
						const isEmpty = key === 'settings' && !rows.length;
						const place = { child_of: '', ...group.data };

						return (
							<section key={key} aria-label={title}>
								<GroupHeader
									id={`group:${key}`}
									title={title}
									className={getDropClass(`group:${key}`)}
								>
									{!isEmpty ? (
										<AddControl
											data={place}
											label={sprintf(
												// translators: %s: group of controls or a repeater.
												__(
													'Add control to %s',
													'lazy-blocks'
												),
												title
											)}
										/>
									) : null}
								</GroupHeader>
								{rows.map(renderRow)}
								{isEmpty ? (
									<AddControl
										data={place}
										label={__('Add control', 'lazy-blocks')}
										isWide
									/>
								) : null}
							</section>
						);
					})}
				</SortableContext>
				<DragOverlay dropAnimation={null}>
					{drag && controls[drag.id] ? (
						<div className="lzb-controls-list-dragged">
							{getName(controls[drag.id])}
						</div>
					) : null}
				</DragOverlay>
			</DndContext>
		</div>
	);
}
