/**
 * Styles
 */
import './editor.scss';

/**
 * External dependencies
 */
import { closestCenter, DndContext } from '@dnd-kit/core';
import { restrictToParentElement } from '@dnd-kit/modifiers';
import { SortableContext, useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { useRefEffect } from '@wordpress/compose';
import { isRTL } from '@wordpress/i18n';
import { arrayMoveImmutable } from 'array-move';
import selectStyles from 'gutenberg-react-select-styles';
import ReactSelect, { components } from 'react-select';
import AsyncSelect from 'react-select/async';
import CreatableSelect from 'react-select/creatable';
/**
 * Internal dependencies
 */
import {
	getSortableAnnouncements,
	useDragKeys,
	useSortableSensors,
} from '../sortable-list';
import StyleProvider from './style-provider';

// The package sets the sides by hand, which a right-to-left language does not mirror.
const defaultStyles = {
	...selectStyles,
	valueContainer: (styles, state) => {
		const { paddingLeft, paddingRight, ...result } =
			selectStyles.valueContainer(styles, state);
		return {
			...result,
			paddingInlineStart: paddingLeft,
			paddingInlineEnd: paddingRight,
		};
	},
	dropdownIndicator: (styles, state) => {
		const { paddingRight, ...result } = selectStyles.dropdownIndicator(
			styles,
			state
		);
		return { ...result, paddingInlineEnd: paddingRight };
	},
	multiValue: (styles, state) => ({
		...selectStyles.multiValue(styles, state),
		maxWidth: '100%',
		margin: 0,
		marginBlock: 4,
		marginInlineEnd: 4,
	}),
};

// The label and the description of the field frame. react-select has no prop for the description.
function Input(props) {
	const { 'aria-describedby': own, selectProps } = props;

	return (
		<components.Input
			{...props}
			aria-describedby={
				[own, selectProps['aria-describedby']]
					.filter(Boolean)
					.join(' ') || undefined
			}
		/>
	);
}

function stopEvent(event) {
	event.preventDefault();
	event.stopPropagation();
}

function SortableMultiValue(props) {
	const { attributes, listeners, setNodeRef, transform, transition } =
		useSortable({ id: props.data.value });
	const ref = useDragKeys(setNodeRef);

	return (
		<div
			style={{
				maxWidth: '100%',
				transform: CSS.Translate.toString(transform),
				transition,
			}}
			ref={ref}
			{...attributes}
			{...listeners}
		>
			<components.MultiValue
				{...props}
				innerProps={{ ...props.innerProps, onMouseDown: stopEvent }}
			/>
		</div>
	);
}

function Container(props) {
	const { innerProps } = props;

	// The canvas moves the focus to the next field on these keys, before React gets the event.
	const ref = useRefEffect((node) => {
		function preventDefault(event) {
			if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
				event.preventDefault();
			}
		}

		node.addEventListener('keydown', preventDefault);
		return () => node.removeEventListener('keydown', preventDefault);
	}, []);

	return (
		<components.SelectContainer
			{...props}
			innerProps={{
				...innerProps,
				ref,
				onKeyDown: (event) => {
					// The keys that move a picked item would also open the list of options.
					if (
						!event.target.closest(
							'[aria-roledescription="sortable"]'
						)
					) {
						innerProps.onKeyDown(event);
					}
				},
			}}
		/>
	);
}

const nothing = () => null;

export default function Select(props) {
	const { id, value, onChange, styles = {}, isSortable = true } = props;

	let ThisSelect = ReactSelect;

	if (props.isAsync) {
		ThisSelect = AsyncSelect;
	} else if (props.isCreatable) {
		ThisSelect = CreatableSelect;
	}

	const isMulti = props.isMulti || props.isTags;
	const ids = isMulti && value?.length ? value.map((item) => item.value) : [];

	// Set activation distance to prevent conflict with remove button.
	const sensors = useSortableSensors(ids, {
		activationConstraint: { distance: 4 },
	});

	const select = (
		<StyleProvider>
			<ThisSelect
				menuPlacement="auto"
				className="lazyblocks-component-select"
				isRtl={isRTL()}
				{...props}
				id={undefined}
				// A label points to the field, not to the box around it.
				inputId={props.inputId || id}
				isMulti={isMulti}
				styles={{ ...defaultStyles, ...styles }}
				components={{
					Input,
					SelectContainer: Container,
					...props.components,
					...(props.isTags
						? {
								DropdownIndicator: nothing,
								IndicatorSeparator: nothing,
								ClearIndicator: nothing,
								Menu: nothing,
							}
						: {}),
					...(isMulti && isSortable
						? { MultiValue: SortableMultiValue }
						: {}),
				}}
			/>
		</StyleProvider>
	);

	if (!isMulti || !isSortable) return select;

	return (
		<DndContext
			modifiers={[restrictToParentElement]}
			collisionDetection={closestCenter}
			sensors={sensors}
			accessibility={{ announcements: getSortableAnnouncements(ids) }}
			onDragEnd={({ active, over }) => {
				if (over && active.id !== over.id) {
					onChange(
						arrayMoveImmutable(
							value,
							ids.indexOf(active.id),
							ids.indexOf(over.id)
						)
					);
				}
			}}
		>
			<SortableContext items={ids}>{select}</SortableContext>
		</DndContext>
	);
}
