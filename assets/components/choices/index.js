import './editor.scss';

/**
 * External dependencies.
 */

import { verticalListSortingStrategy } from '@dnd-kit/sortable';
import { BaseControl, TextControl } from '@wordpress/components';
import { usePrevious } from '@wordpress/compose';

/**
 * WordPress dependencies.
 */
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { arrayMoveImmutable } from 'array-move';

/**
 * Internal dependencies.
 */
import AddButton from '../add-button';
import DragHandle from '../drag-handle';
import RemoveButton from '../remove-button';
import SortableList, { SortableItem } from '../sortable-list';

function Choice({ id, values, focusInput, updateChoice, removeChoice }) {
	return (
		<SortableItem
			id={id}
			className="lzb-block-builder-controls-item-settings-choices-item"
			draggingClassName="lzb-block-builder-controls-item-settings-choices-item-dragging"
		>
			{(sortable) => (
				<>
					<DragHandle
						label={__('Reorder choice', 'lazy-blocks')}
						sortable={sortable}
					/>
					<div className="lzb-choices-fields">
						{values.map((opt, i) => (
							<TextControl
								key={opt.name}
								aria-label={opt.label}
								placeholder={opt.label}
								value={opt.value}
								onChange={(value) =>
									updateChoice({ [opt.name]: value })
								}
								// eslint-disable-next-line jsx-a11y/no-autofocus
								autoFocus={focusInput && i === 0}
							/>
						))}
					</div>
					<RemoveButton
						label={__('Remove choice', 'lazy-blocks')}
						onClick={removeChoice}
					/>
				</>
			)}
		</SortableItem>
	);
}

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
		labelAddChoice = __('Add choice', 'lazy-blocks'),
		id = 'lzb-component-choices',
		help,
	} = props;

	const prevValueLength = usePrevious(value && value.length);
	const addButton = useRef(null);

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
					<SortableList
						className="lzb-block-builder-controls-item-settings-choices-items"
						ids={items.map((item) => item.id)}
						strategy={verticalListSortingStrategy}
						onMove={(choiceId, overId) =>
							resortChoice(choiceId - 1, overId - 1)
						}
					>
						{items.map((item, i) => (
							<Choice
								key={item.id}
								{...item}
								focusInput={
									focusNewChoice && i + 1 === value.length
								}
							/>
						))}
					</SortableList>
				) : null}
				<AddButton ref={addButton} onClick={addChoice}>
					{labelAddChoice}
				</AddButton>
			</div>
		</BaseControl>
	);
}
