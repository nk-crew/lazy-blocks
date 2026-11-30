/**
 * Styles.
 */
import './editor.scss';

import {
	closestCenter,
	DndContext,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import { SortableContext } from '@dnd-kit/sortable';
import { useDispatch } from '@wordpress/data';
/**
 * WordPress dependencies.
 */
import { __ } from '@wordpress/i18n';
import CustomPointerSensor from '../../../utils/dnd-kit-custom-pointer-sensor';
/**
 * Internal dependencies.
 */
import AddControl, { ControlsEmptyState } from './add-control';
import Control from './control';
import DeselectActiveControlOnClickOutside from './deselect-active-on-click-outside';

export function isControlInPlacement(control, placement) {
	const current = control.placement || 'content';
	return (
		current === placement ||
		(current === 'both' && ['content', 'inspector'].includes(placement))
	);
}

export function getInspectorGroup(control) {
	return !control.group || control.group === 'default'
		? 'settings'
		: control.group;
}

export default function ControlsSettings({
	data,
	placement = 'content',
	group,
	renderPreview,
	onSelect,
	expandedRepeaters,
	onRepeaterToggle,
}) {
	const sensors = useSensors(useSensor(CustomPointerSensor));

	const {
		addControl: dispatchAddControl,
		removeControl,
		resortControl,
		updateControlData,
	} = useDispatch('lazy-blocks/block-data');

	function addControl(attributes, resortId) {
		dispatchAddControl(
			{
				...attributes,
			},
			resortId
		);
	}

	function printControls(childOf = '', placement = '') {
		const { controls = {} } = data;

		const items = [];

		Object.keys(controls).forEach((id) => {
			const controlData = controls[id];
			if (childOf !== (controlData.child_of || '')) return;
			if (!childOf && !isControlInPlacement(controlData, placement))
				return;
			if (!childOf && group && getInspectorGroup(controlData) !== group)
				return;

			items.push({
				addControl(newControlData, resortId) {
					addControl(newControlData, resortId);
				},
				removeControl(optionalId = false) {
					const controlIdToRemove = optionalId || id;

					// Find all child controls that need to be removed
					const childControlsToRemove = [];
					Object.keys(controls).forEach((controlId) => {
						if (
							controls[controlId].child_of === controlIdToRemove
						) {
							childControlsToRemove.push(controlId);
						}
					});

					// Remove child controls first (call the actual removeControl dispatch function)
					childControlsToRemove.forEach((childId) => {
						removeControl(childId);
					});

					// Then remove the parent control
					removeControl(controlIdToRemove);
				},
				updateData(newData, optionalId = false) {
					updateControlData(optionalId || id, newData);
				},
				printControls,
				data: controlData,
				id,
				controls,
			});
		});

		if (!childOf && !items.length) {
			return <ControlsEmptyState placement={placement} group={group} />;
		}

		return (
			<>
				<DndContext
					sensors={sensors}
					collisionDetection={closestCenter}
					onDragEnd={(event) => {
						const { active, over } = event;

						if (over && active.id !== over.id) {
							resortControl(active.id, over.id);
						}
					}}
				>
					<div className="lzb-block-builder-controls-items">
						<SortableContext items={items.map(({ id }) => id)}>
							{items.map((value) => {
								return (
									<div
										key={`lzb-block-builder-controls-items-sortable-${value.id}`}
										className="lzb-block-builder-controls-item-wrap"
										style={
											placement !== 'inspector'
												? {
														width: `${value.data.width}%`,
													}
												: null
										}
									>
										<Control
											{...value}
											onSelect={onSelect}
											repeaterExpanded={
												expandedRepeaters?.[value.id]
											}
											onRepeaterToggle={onRepeaterToggle}
											preview={
												!childOf &&
												renderPreview?.(
													value.id,
													value.data
												)
											}
										/>
									</div>
								);
							})}
						</SortableContext>
					</div>
				</DndContext>
				<AddControl
					placement={placement || 'content'}
					group={group}
					childOf={childOf}
					label={
						childOf
							? __('Add child control', 'lazy-blocks')
							: __('Add control', 'lazy-blocks')
					}
				/>
			</>
		);
	}

	return (
		<div
			className={`lzb-block-builder-controls lzb-block-builder-controls-${placement}`}
		>
			{placement !== 'inspector' ? (
				<DeselectActiveControlOnClickOutside />
			) : null}
			{printControls('', placement)}
		</div>
	);
}
