/**
 * External dependencies.
 */

import { verticalListSortingStrategy } from '@dnd-kit/sortable';
/**
 * WordPress dependencies.
 */
import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useEffect, useMemo, useReducer, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import AddButton from '../../assets/components/add-button';
import BaseControl from '../../assets/components/base-control';
import DragHandle from '../../assets/components/drag-handle';
import SortableList, {
	SortableItem,
} from '../../assets/components/sortable-list';
import {
	chevronDown,
	moreVertical,
} from '../../assets/components/wordpress-icons';
import cleanHtml from '../../assets/utils/clean-html';
import updateRowExpansion, { isRowExpanded } from './row-expansion';

function RowMenu({ index, count, controlData, onDuplicate, onMove, onRemove }) {
	const { rows_min: min, rows_max: max } = controlData;

	return (
		<DropdownMenu
			className="lzb-gutenberg-repeater-btn-menu"
			icon={moreVertical}
			label={__('Row options', 'lazy-blocks')}
			popoverProps={{
				placement: 'bottom-end',
				className: 'lzb-gutenberg-repeater-menu',
			}}
		>
			{({ onClose }) => {
				const run = (action) => () => {
					onClose();
					action();
				};

				return (
					<>
						<MenuGroup>
							{!max || count < max ? (
								<MenuItem onClick={run(onDuplicate)}>
									{__('Duplicate', 'lazy-blocks')}
								</MenuItem>
							) : null}
							<MenuItem
								disabled={index === 0}
								onClick={run(() => onMove(index - 1))}
							>
								{__('Move up', 'lazy-blocks')}
							</MenuItem>
							<MenuItem
								disabled={index === count - 1}
								onClick={run(() => onMove(index + 1))}
							>
								{__('Move down', 'lazy-blocks')}
							</MenuItem>
						</MenuGroup>
						{!min || count > min ? (
							<MenuGroup>
								<MenuItem isDestructive onClick={run(onRemove)}>
									{__('Remove', 'lazy-blocks')}
								</MenuItem>
							</MenuGroup>
						) : null}
					</>
				);
			}}
		</DropdownMenu>
	);
}

function RepeaterItem({ title, active, onToggle, renderContent, ...menu }) {
	const html = useMemo(() => cleanHtml(title), [title]);
	const text = (
		<span
			className="lzb-gutenberg-repeater-btn-title"
			// eslint-disable-next-line react/no-danger
			dangerouslySetInnerHTML={{ __html: html }}
		/>
	);

	return (
		<SortableItem
			id={menu.index + 1}
			className="lzb-gutenberg-repeater-item"
			draggingClassName="lzb-gutenberg-repeater-item-dragging"
		>
			{(sortable) => (
				<>
					<div className="lzb-gutenberg-repeater-item-header">
						<DragHandle
							className="lzb-gutenberg-repeater-btn-drag"
							label={__('Reorder row', 'lazy-blocks')}
							sortable={sortable}
						/>
						{onToggle ? (
							<Button
								className="lzb-gutenberg-repeater-btn"
								aria-expanded={active}
								onClick={onToggle}
							>
								{text}
								<span className="lzb-gutenberg-repeater-btn-arrow">
									{chevronDown}
								</span>
							</Button>
						) : (
							<div className="lzb-gutenberg-repeater-btn">
								{text}
							</div>
						)}
						<RowMenu {...menu} />
					</div>
					{active ? (
						<div className="lzb-gutenberg-repeater-item-content">
							{renderContent()}
						</div>
					) : null}
				</>
			)}
		</SortableItem>
	);
}

export default function RepeaterControl(props) {
	const {
		count = 0,
		controlData,
		frameProps,
		renderRow = () => {},
		addRow = () => {},
		duplicateRow = () => {},
		removeRow = () => {},
		resortRow = () => {},
		getInnerControls = () => {},
	} = props;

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
	const isCollapsible = controlData.rows_collapsible === 'true';

	// The keys of the rows are their positions, so the focus has to follow the row.
	const root = useRef();
	function focusRow(index) {
		requestAnimationFrame(() => {
			const buttons = [
				...root.current.querySelectorAll(
					'.lzb-gutenberg-repeater-btn-menu button, .lzb-gutenberg-repeater-options-add'
				),
			].filter(
				(button) =>
					button.closest('.lzb-gutenberg-repeater') === root.current
			);
			buttons[index]?.focus();
		});
	}

	function moveRow(from, to) {
		resortRow(from, to);
		dispatchExpansion({ type: 'move', index: from, to });
	}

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

	const rows = [];
	for (let index = 0; index < count; index += 1) {
		rows.push(
			<RepeaterItem
				key={index}
				index={index}
				title={getRowTitle(index)}
				active={isRowExpanded(expansion, index)}
				count={count}
				controlData={controlData}
				onToggle={
					isCollapsible
						? () => dispatchExpansion({ type: 'toggle-row', index })
						: null
				}
				onMove={(to) => {
					moveRow(index, to);
					focusRow(to);
				}}
				onRemove={() => {
					expectedCount.current = count - 1;
					removeRow(index);
					dispatchExpansion({ type: 'remove', index });
					focusRow(index);
				}}
				onDuplicate={() => {
					expectedCount.current = count + 1;
					duplicateRow(index);
					dispatchExpansion({ type: 'duplicate', index });
					focusRow(index + 1);
				}}
				renderContent={() => renderRow(index)}
			/>
		);
	}

	return (
		<BaseControl
			{...frameProps}
			action={
				isCollapsible && count > 1 ? (
					<Button
						variant="link"
						onClick={() =>
							dispatchExpansion({ type: 'toggle-all' })
						}
					>
						{allExpanded
							? __('Collapse all', 'lazy-blocks')
							: __('Expand all', 'lazy-blocks')}
					</Button>
				) : null
			}
		>
			<div ref={root} className="lzb-gutenberg-repeater">
				{count ? (
					<SortableList
						className="lzb-gutenberg-repeater-items"
						ids={rows.map((_row, index) => index + 1)}
						strategy={verticalListSortingStrategy}
						onMove={(id, overId) => moveRow(id - 1, overId - 1)}
					>
						{rows}
					</SortableList>
				) : null}
				<AddButton
					className="lzb-gutenberg-repeater-options-add"
					disabled={
						!!controlData.rows_max && count >= controlData.rows_max
					}
					onClick={() => {
						expectedCount.current = count + 1;
						addRow();
						dispatchExpansion({ type: 'append', index: count });
					}}
				>
					{controlData.rows_add_button_label ||
						__('Add row', 'lazy-blocks')}
				</AddButton>
			</div>
		</BaseControl>
	);
}
