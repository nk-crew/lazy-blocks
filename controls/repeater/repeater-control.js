/**
 * External dependencies.
 */

import {
	closestCenter,
	DndContext,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import {
	SortableContext,
	useSortable,
	verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Button, Tooltip } from '@wordpress/components';
import { withInstanceId } from '@wordpress/compose';
import { useEffect, useReducer, useRef } from '@wordpress/element';
/**
 * WordPress dependencies.
 */
import { __ } from '@wordpress/i18n';
import classnames from 'classnames/dedupe';

/**
 * Internal dependencies
 */
import CustomPointerSensor from '../../assets/utils/dnd-kit-custom-pointer-sensor';
import updateRowExpansion, { isRowExpanded } from './row-expansion';

const RepeaterItem = (props) => {
	const {
		attributes,
		listeners,
		setNodeRef,
		transform,
		transition,
		isDragging,
		isSorting,
	} = useSortable({
		id: props.id,
	});

	const duplicateLabel = __('Duplicate row', 'lazy-blocks');
	const removeLabel = __('Remove row', 'lazy-blocks');
	const style = {
		transform: CSS.Translate.toString(transform),
		transition: isSorting ? transition : '',
	};

	return (
		<div
			className={classnames(
				'lzb-gutenberg-repeater-item',
				isDragging ? 'lzb-gutenberg-repeater-item-dragging' : ''
			)}
			ref={setNodeRef}
			style={style}
		>
			<div
				className={`lzb-gutenberg-repeater-btn${
					props.active ? ' lzb-gutenberg-repeater-btn-active' : ''
				}`}
				onClick={props.onToggle}
				onKeyDown={(e) => {
					// Keys pressed on the nested drag/duplicate/remove buttons are theirs.
					if (
						e.target === e.currentTarget &&
						(e.key === 'Enter' || e.key === ' ')
					) {
						props.onToggle(e);
					}
				}}
				role="button"
				tabIndex={0}
			>
				<Button
					className="lzb-gutenberg-repeater-btn-drag"
					role="button"
					{...attributes}
					{...listeners}
					aria-label={__('Reorder row', 'lazy-blocks')}
				>
					<svg
						width="18"
						height="18"
						xmlns="http://www.w3.org/2000/svg"
						viewBox="0 0 18 18"
						role="img"
						aria-hidden="true"
						focusable="false"
					>
						<path d="M5 4h2V2H5v2zm6-2v2h2V2h-2zm-6 8h2V8H5v2zm6 0h2V8h-2v2zm-6 6h2v-2H5v2zm6 0h2v-2h-2v2z" />
					</svg>
				</Button>
				<div
					className="lzb-gutenberg-repeater-btn-title"
					// eslint-disable-next-line react/no-danger
					dangerouslySetInnerHTML={{ __html: props.title }}
				/>
				{!props.controlData.rows_max ||
				props.count < props.controlData.rows_max ? (
					<button
						type="button"
						aria-label={duplicateLabel}
						title={duplicateLabel}
						className="lzb-gutenberg-repeater-btn-duplicate"
						onClick={props.onDuplicate}
					>
						<svg
							xmlns="http://www.w3.org/2000/svg"
							width="24"
							height="24"
							viewBox="0 0 24 24"
							fill="none"
							stroke="currentColor"
							strokeWidth="2"
							strokeLinecap="round"
							strokeLinejoin="round"
						>
							<rect
								width="14"
								height="14"
								x="8"
								y="8"
								rx="2"
								ry="2"
							/>
							<path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" />
						</svg>
					</button>
				) : null}
				{!props.controlData.rows_min ||
				props.count > props.controlData.rows_min ? (
					<button
						type="button"
						aria-label={removeLabel}
						title={removeLabel}
						className="lzb-gutenberg-repeater-btn-remove"
						onClick={props.onRemove}
					>
						<svg
							xmlns="http://www.w3.org/2000/svg"
							width="24"
							height="24"
							viewBox="0 0 24 24"
							fill="none"
							stroke="currentColor"
							strokeWidth="2"
							strokeLinecap="round"
							strokeLinejoin="round"
						>
							<path d="M3 6h18" />
							<path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6" />
							<path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2" />
							<line x1="10" x2="10" y1="11" y2="17" />
							<line x1="14" x2="14" y1="11" y2="17" />
						</svg>
					</button>
				) : null}
				<div className="lzb-gutenberg-repeater-btn-arrow">
					<svg
						width="24"
						height="24"
						viewBox="0 0 24 24"
						xmlns="http://www.w3.org/2000/svg"
						role="img"
						aria-hidden="true"
						focusable="false"
					>
						<path d="M17.5 11.6L12 16l-5.5-4.4.9-1.2L12 14l4.5-3.6 1 1.2z" />
					</svg>
				</div>
			</div>
			{props.active ? props.renderContent() : ''}
		</div>
	);
};

function RepeaterControl(props) {
	const {
		count = 0,
		controlData,
		renderRow = () => {},
		addRow = () => {},
		duplicateRow = () => {},
		removeRow = () => {},
		resortRow = () => {},
		getInnerControls = () => {},
	} = props;

	const sensors = useSensors(useSensor(CustomPointerSensor));

	const [expansion, dispatchExpansion] = useReducer(
		updateRowExpansion,
		controlData.rows_collapsible === 'false' ||
			controlData.rows_collapsed === 'false'
			? new Set()
			: -1
	);
	const expectedCount = useRef(count);
	useEffect(() => {
		if (expectedCount.current !== count) {
			expectedCount.current = count;
			dispatchExpansion({ type: 'external-count-change' });
		}
	}, [count]);
	const allExpanded = expansion instanceof Set && !expansion.size;

	function getRowTitle(i) {
		const valObjectVariants = [
			'alt',
			'url',
			'title',
			'caption',
			'description',
			'id',
			'link',
		];
		let title = controlData.rows_label || __('Row {{#}}', 'lazy-blocks');

		// add row number.
		title = title.replace(/{{#}}/g, i + 1);

		const innerControls = getInnerControls(i);

		// add inner controls values.
		if (innerControls) {
			Object.keys(innerControls).forEach((k) => {
				const { data } = innerControls[k];

				let val = innerControls[k].val || '';

				// Prepare object value variants.
				if (typeof val === 'object') {
					valObjectVariants.forEach((tag) => {
						title = title.replace(
							new RegExp(`{{${data.name}.${tag}}}`, 'g'),
							val[tag] || ''
						);
					});
				}

				// Add support for image control tag displaying.
				if (data.type === 'image' && val.url) {
					val = `<img src="${val.url}" loading="lazy" />`;
				}

				// In case if value is object - display nothing.
				if (typeof val === 'object') {
					val = '';
				}

				title = title.replace(new RegExp(`{{${data.name}}}`, 'g'), val);
			});
		}

		return title;
	}

	// Mount.
	useEffect(() => {
		// add rows to meet Minimum requirements
		if (
			controlData.rows_min &&
			controlData.rows_min > 0 &&
			controlData.rows_min > count
		) {
			const needToAdd = controlData.rows_min - count;

			for (let i = 0; i < needToAdd; i += 1) {
				addRow();
			}
		}
	});

	const items = [];
	for (let i = 0; i < count; i += 1) {
		const active = isRowExpanded(expansion, i);

		items.push({
			id: i + 1,
			title: getRowTitle(i),
			active,
			count,
			controlData,
			onToggle: (e) => {
				e.preventDefault();
				e.stopPropagation();

				if (controlData.rows_collapsible === 'true') {
					dispatchExpansion({ type: 'toggle-row', index: i });
				}
			},
			onRemove: (e) => {
				e.preventDefault();
				e.stopPropagation();

				expectedCount.current = count - 1;
				removeRow(i);
				dispatchExpansion({ type: 'remove', index: i });
			},
			onDuplicate: (e) => {
				e.preventDefault();
				e.stopPropagation();

				expectedCount.current = count + 1;
				duplicateRow(i);

				dispatchExpansion({ type: 'duplicate', index: i });
			},
			renderContent: () => (
				<div className="lzb-gutenberg-repeater-item-content">
					{renderRow(i)}
				</div>
			),
		});
	}

	return (
		<div className="lzb-gutenberg-repeater">
			<DndContext
				sensors={sensors}
				collisionDetection={closestCenter}
				onDragEnd={(event) => {
					const { active, over } = event;

					if (over && active.id !== over.id) {
						resortRow(active.id - 1, over.id - 1);
						dispatchExpansion({
							type: 'move',
							index: active.id - 1,
							to: over.id - 1,
						});
					}
				}}
			>
				{items.length ? (
					<div className="lzb-gutenberg-repeater-items">
						<SortableContext
							items={items}
							strategy={verticalListSortingStrategy}
						>
							{items.map((value) => (
								<RepeaterItem
									key={`lzb-block-builder-controls-items-sortable-${value.id}`}
									{...value}
								/>
							))}
						</SortableContext>
					</div>
				) : null}
			</DndContext>
			<div
				role="group"
				aria-label={__('Repeater actions', 'lazy-blocks')}
				className="components-button-group lzb-gutenberg-repeater-options"
			>
				<Button
					variant="secondary"
					size="compact"
					className="lzb-gutenberg-repeater-options-add"
					disabled={
						controlData.rows_max && count >= controlData.rows_max
					}
					onClick={() => {
						expectedCount.current = count + 1;
						addRow();

						dispatchExpansion({
							type: 'append',
							index: items.length,
						});
					}}
				>
					{controlData.rows_add_button_label ||
						__('+ Add Row', 'lazy-blocks')}
				</Button>
				{controlData.rows_collapsible === 'true' &&
				items.length &&
				items.length > 1 ? (
					<Tooltip text={__('Toggle all rows', 'lazy-blocks')}>
						<Button
							variant={allExpanded ? 'primary' : ''}
							size="compact"
							className="lzb-gutenberg-repeater-options-expand"
							aria-label={__('Toggle all rows', 'lazy-blocks')}
							aria-pressed={allExpanded}
							onClick={() =>
								dispatchExpansion({ type: 'toggle-all' })
							}
						>
							<svg
								xmlns="http://www.w3.org/2000/svg"
								width="24"
								height="24"
								viewBox="0 0 24 24"
								fill="none"
								stroke="currentColor"
								strokeWidth="2"
								strokeLinecap="round"
								strokeLinejoin="round"
							>
								<path d="m7 15 5 5 5-5" />
								<path d="m7 9 5-5 5 5" />
							</svg>
						</Button>
					</Tooltip>
				) : (
					''
				)}
			</div>
		</div>
	);
}

export default withInstanceId(RepeaterControl);
