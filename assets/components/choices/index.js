import './editor.scss';

/**
 * External dependencies.
 */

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
	useSortable,
	verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { BaseControl, Button, TextControl } from '@wordpress/components';
import { usePrevious } from '@wordpress/compose';

/**
 * WordPress dependencies.
 */
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { arrayMoveImmutable } from 'array-move';
import classnames from 'classnames/dedupe';

/**
 * Internal dependencies.
 */
import CustomPointerSensor from '../../utils/dnd-kit-custom-pointer-sensor';

const SortableItem = (props) => {
	const { id, values, focusInput } = props;

	const {
		attributes,
		listeners,
		setNodeRef,
		setActivatorNodeRef,
		transform,
		transition,
		isDragging,
		isSorting,
	} = useSortable({
		id,
	});

	const style = {
		transform: CSS.Translate.toString(transform),
		transition: isSorting ? transition : '',
	};

	return (
		<div
			className={classnames(
				'lzb-block-builder-controls-item-settings-choices-item',
				isDragging
					? 'lzb-block-builder-controls-item-settings-choices-item-dragging'
					: ''
			)}
			ref={setNodeRef}
			style={style}
		>
			<button
				type="button"
				className="lzb-block-builder-controls-item-settings-choices-item-handler"
				ref={setActivatorNodeRef}
				aria-label={__('Reorder choice', 'lazy-blocks')}
				{...attributes}
				{...listeners}
				onKeyDown={(event) => {
					if (isDragging && event.key === 'Escape') {
						event.preventDefault();
					}
					listeners?.onKeyDown?.(event);
				}}
			>
				<svg
					width="24"
					height="24"
					viewBox="0 0 24 24"
					fill="none"
					xmlns="http://www.w3.org/2000/svg"
				>
					<path
						d="M10 4.99976H8V6.99976H10V4.99976Z"
						fill="currentColor"
					/>
					<path
						d="M10 10.9998H8V12.9998H10V10.9998Z"
						fill="currentColor"
					/>
					<path
						d="M10 16.9998H8V18.9998H10V16.9998Z"
						fill="currentColor"
					/>
					<path
						d="M16 4.99976H14V6.99976H16V4.99976Z"
						fill="currentColor"
					/>
					<path
						d="M16 10.9998H14V12.9998H16V10.9998Z"
						fill="currentColor"
					/>
					<path
						d="M16 16.9998H14V18.9998H16V16.9998Z"
						fill="currentColor"
					/>
				</svg>
			</button>
			<div className="lzb-choices-fields">
				{values.map((opt, i) => {
					return (
						<TextControl
							key={opt.name}
							aria-label={opt.label}
							placeholder={opt.label}
							value={opt.value}
							onChange={(value) =>
								props.updateChoice({ [opt.name]: value })
							}
							// eslint-disable-next-line jsx-a11y/no-autofocus
							autoFocus={focusInput && i === 0}
						/>
					);
				})}
			</div>
			<button
				type="button"
				aria-label={__('Remove choice', 'lazy-blocks')}
				className="lzb-block-builder-controls-item-settings-choices-item-remove"
				onClick={() => props.removeChoice()}
			>
				<svg
					width="24"
					height="24"
					viewBox="0 0 24 24"
					fill="none"
					xmlns="http://www.w3.org/2000/svg"
				>
					<path
						d="M6.33734 7.1706C6.23299 6.4793 6.76826 5.85717 7.4674 5.85717H16.5326C17.2317 5.85717 17.767 6.4793 17.6627 7.17061L15.9807 18.3134C15.8963 18.8724 15.416 19.2857 14.8507 19.2857H9.14934C8.58403 19.2857 8.10365 18.8724 8.01928 18.3134L6.33734 7.1706Z"
						stroke="currentColor"
						strokeWidth="1.71429"
					/>
					<rect
						x="4"
						y="5"
						width="16"
						height="2"
						fill="currentColor"
					/>
					<path
						d="M14.2857 5C14.2857 5 13.2624 5 12 5C10.7376 5 9.71428 5 9.71428 5C9.71428 3.73763 10.7376 2.71429 12 2.71429C13.2624 2.71429 14.2857 3.73763 14.2857 5Z"
						fill="currentColor"
					/>
				</svg>
			</button>
		</div>
	);
};

export default function Choices(props) {
	const {
		value = [],
		onChange,
		options = [
			{
				name: 'label',
				label: __('Label', 'lazy-blocks'),
			},
			{
				name: 'value',
				label: __('Value', 'lazy-blocks'),
			},
		],
		label = __('Choices', 'lazy-blocks'),
		labelAddChoice = __('+ Add Choice', 'lazy-blocks'),
		id = 'lzb-component-choices',
		help,
	} = props;

	const prevValueLength = usePrevious(value && value.length);
	const addButton = useRef(null);
	const list = useRef(null);

	const sensors = useSensors(
		useSensor(CustomPointerSensor),
		useSensor(KeyboardSensor, {
			coordinateGetter: sortableKeyboardCoordinates,
		})
	);

	function addChoice() {
		const defaults = {};

		options.forEach((val) => {
			defaults[val.name] = val.defaults ?? '';
		});

		onChange([...value, defaults]);
	}

	function removeChoice(i) {
		if (i === value.length - 1) {
			addButton.current?.focus({ preventScroll: true });
		}
		onChange(value.filter((_, index) => index !== i));
	}

	function updateChoice(i, newData) {
		if (value[i]) {
			onChange(
				value.map((choice, index) =>
					index === i ? { ...choice, ...newData } : choice
				)
			);
		}
	}

	function resortChoice(oldIndex, newIndex) {
		const newChoices = arrayMoveImmutable(value, oldIndex, newIndex);

		onChange(newChoices);
	}

	const items = [];
	let focusNewChoice = false;

	if (value && value.length) {
		value.forEach((choice, i) => {
			const values = [];

			options.forEach((opt) => {
				values.push({
					name: opt.name,
					label: opt.label,
					value: choice[opt.name] ?? '',
				});
			});

			items.push({
				id: i + 1,
				values,
				removeChoice() {
					removeChoice(i);
				},
				updateChoice(newData) {
					updateChoice(i, newData);
				},
			});
		});

		// Focus newly added choice input.
		if (prevValueLength < value.length) {
			focusNewChoice = true;
		}
	}

	return (
		<BaseControl id={id} label={label} help={help}>
			<div className="lzb-block-builder-controls-item-settings-choices">
				{items.length ? (
					<div
						className="lzb-block-builder-controls-item-settings-choices-items"
						ref={list}
					>
						<DndContext
							accessibility={{ restoreFocus: false }}
							sensors={sensors}
							collisionDetection={closestCenter}
							onDragEnd={(event) => {
								const { active, over, activatorEvent } = event;

								if (over && active.id !== over.id) {
									resortChoice(active.id - 1, over.id - 1);
									if (activatorEvent.type === 'keydown') {
										list.current
											?.querySelectorAll(
												'.lzb-block-builder-controls-item-settings-choices-item-handler'
											)
											[over.id - 1]?.focus({
												preventScroll: true,
											});
									}
								}
							}}
						>
							<SortableContext
								items={items}
								strategy={verticalListSortingStrategy}
							>
								{items.map((item, i) => {
									return (
										<SortableItem
											key={`lzb-block-builder-controls-item-settings-choices-item-${item.id}`}
											{...item}
											focusInput={
												i + 1 === value.length
													? focusNewChoice
													: false
											}
										/>
									);
								})}
							</SortableContext>
						</DndContext>
					</div>
				) : null}
				<div>
					<Button
						ref={addButton}
						onClick={() => addChoice()}
						variant="secondary"
						size="small"
					>
						{labelAddChoice}
					</Button>
				</div>
			</div>
		</BaseControl>
	);
}
