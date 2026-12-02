/* eslint-disable camelcase */
/**
 * WordPress dependencies.
 */
// eslint-disable-next-line import/no-extraneous-dependencies

import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import {
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Path,
	SVG,
} from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { create, getTextContent } from '@wordpress/rich-text';
/**
 * External dependencies.
 */
import classnames from 'classnames/dedupe';
import { merge } from 'lodash';
/**
 * Internal dependencies.
 */
import BaseControl from '../../../components/base-control';
import RenderControls from '../../../components/render-controls';
import { moreVertical } from '../../../components/wordpress-icons';
import getControlTypeData from '../../../utils/get-control-type-data';
import { getLabelUpdate } from './control-types';

const { navigator } = window;

const copyIcon = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path
			fillRule="evenodd"
			clipRule="evenodd"
			d="M5 4.5h11a.5.5 0 0 1 .5.5v11a.5.5 0 0 1-.5.5H5a.5.5 0 0 1-.5-.5V5a.5.5 0 0 1 .5-.5ZM3 5a2 2 0 0 1 2-2h11a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5Zm17 3v10.75c0 .69-.56 1.25-1.25 1.25H6v1.5h12.75a2.75 2.75 0 0 0 2.75-2.75V8H20Z"
		/>
	</SVG>
);

const checkIcon = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M16.7 7.1l-6.3 8.5-3.3-2.5-.9 1.2 4.5 3.4L17.9 8z" />
	</SVG>
);

/**
 * Control name that copies itself on click. The copy icon shows on hover and
 * turns into a check for a second after the copy.
 *
 * @param {Object} props
 * @param {string} props.name Control name.
 */
function CopyName({ name }) {
	const [copied, setCopied] = useState(false);
	const timeout = useRef();

	const ref = useCopyToClipboard(name, () => {
		setCopied(true);
		clearTimeout(timeout.current);
		timeout.current = setTimeout(() => setCopied(false), 1000);
	});

	useEffect(() => () => clearTimeout(timeout.current), []);

	return (
		<button
			ref={ref}
			type="button"
			title={name}
			className={classnames(
				'lzb-block-builder-controls-item-name',
				copied ? 'is-copied' : ''
			)}
			aria-label={
				copied
					? __('Copied', 'lazy-blocks')
					: // translators: %s: control name.
						sprintf(__('Copy name %s', 'lazy-blocks'), name)
			}
		>
			<span className="lzb-block-builder-controls-item-name-text">
				{name}
			</span>
			<span
				className="lzb-block-builder-controls-item-name-icon"
				aria-hidden="true"
			>
				{copied ? checkIcon : copyIcon}
			</span>
		</button>
	);
}

/**
 * Moves the focus to the label of the previous or next control in the list
 * and selects that control.
 *
 * @param {HTMLElement} label     Focused control label.
 * @param {number}      direction 1 for the next control, -1 for the previous.
 */
function focusSiblingControl(label, direction) {
	const labels = [
		...label
			.closest('.lzb-block-builder-controls')
			.querySelectorAll('.lzb-block-builder-controls-item-label'),
	];
	const next = labels[labels.indexOf(label) + direction];

	if (next) {
		next.click();
		setTimeout(() => {
			if (label === label.ownerDocument.activeElement) next.focus();
		});
	}
}

export default function Control(props) {
	const { id } = props;
	const isSelected = useSelect(
		(select) =>
			select('lazy-blocks/block-data').getSelectedControlId() === id,
		[id]
	);
	const { selectControl } = useDispatch('lazy-blocks/block-data');
	return (
		<ControlItem
			{...props}
			isSelected={isSelected}
			selectControl={selectControl}
		/>
	);
}

export function RenderedControlPreview({ control, ...props }) {
	return (
		<RenderControls
			{...props}
			controlFallback={(label) => (
				<BaseControl
					label={
						control.label ? (
							label
						) : (
							<>
								{control.name ||
									getControlTypeData(control.type).label}
								{label}
							</>
						)
					}
				/>
			)}
		/>
	);
}

export function ControlItem(props) {
	const {
		data,
		id,
		addControl,
		removeControl,
		updateData,
		controls,
		preview,
		onSelect,
		isSelected,
		selectControl,
		renderMenu,
		showName,
	} = props;

	const {
		attributes,
		listeners,
		setActivatorNodeRef,
		setNodeRef,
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

	const [isRenaming, setIsRenaming] = useState(false);
	const menuButton = useRef(null);

	function selectItem(event) {
		const target =
			event.currentTarget.querySelector(
				'.lzb-block-builder-controls-item-label'
			) || event.currentTarget;
		onSelect?.(id, target);
		selectControl?.(id);
	}

	function confirmRemoval(onClose) {
		onClose();
		if (
			!window.confirm(
				__('Do you really want to remove control?', 'lazy-blocks')
			)
		) {
			menuButton.current?.focus();
			return;
		}

		const row = menuButton.current?.closest(
			'.lzb-block-builder-controls-item-wrap'
		);
		const list = row?.closest('.lzb-block-builder-controls');
		const sibling = row?.nextElementSibling || row?.previousElementSibling;
		removeControl();
		requestAnimationFrame(() => {
			const target =
				(sibling?.isConnected &&
					sibling.querySelector(
						'.lzb-block-builder-controls-item-label'
					)) ||
				(list?.isConnected &&
					list.querySelector(
						'.lzb-block-builder-inspector-appender, .lzb-block-builder-controls-item-appender'
					)) ||
				row?.ownerDocument.querySelector(
					`[data-add-panel="${list?.dataset.location}"]`
				);
			target?.focus();
		});
	}

	const {
		label: storedLabel,
		name,
		placeholder,
		alongside_text,
		save_in_meta,
		save_in_meta_name,
		type,
		required,
	} = data;

	const label = decodeEntities(storedLabel || '');
	const controlTypeData = getControlTypeData(type);
	const controlLabel =
		(storedLabel && getTextContent(create({ html: storedLabel })).trim()) ||
		name ||
		controlTypeData.label;

	let controlName = name;
	if (save_in_meta === 'true') {
		controlName = save_in_meta_name || name;
	}

	if (!showName && !controlTypeData.restrictions.name_settings) {
		controlName = '';
	}

	let isUseOnce = false;

	// restrict once per block.
	if (
		!isUseOnce &&
		controlTypeData &&
		controlTypeData.restrictions.once &&
		controls
	) {
		Object.keys(controls).forEach((i) => {
			if (controlTypeData.name === controls[i].type) {
				isUseOnce = true;
			}
		});
	}

	let controlsItemAttributes = {
		className: classnames(
			'lzb-block-builder-controls-item',
			preview ? 'lzb-block-builder-controls-item-preview' : '',
			controlTypeData.name === 'undefined'
				? 'lzb-block-builder-controls-item-undefined'
				: '',
			isSelected ? 'lzb-block-builder-controls-item-selected' : '',
			isDragging ? 'lzb-block-builder-controls-item-dragging' : ''
		),
		onClick: (event) => {
			if (
				event.currentTarget.contains(event.target) &&
				!event.target.closest(
					'.lzb-block-builder-controls-item-buttons, .lzb-block-builder-controls-item-handler, .lzb-block-builder-controls-item-preview > .lzb-block-builder-controls-item-name'
				)
			) {
				selectItem(event);
			}
		},
		role: 'none',
		'data-control-type': data.type,
		'data-control-name': data.name,
		'data-control-id': id,
		'data-control-label': data.type,
		ref: setNodeRef,
		style,
	};
	controlsItemAttributes = applyFilters(
		`lzb.constructor.controls.${type}.item-attributes`,
		controlsItemAttributes,
		props
	);
	controlsItemAttributes = applyFilters(
		'lzb.constructor.controls.item-attributes',
		controlsItemAttributes,
		props
	);

	// Item with filter
	let controlsItem = (
		<div {...controlsItemAttributes}>
			<div className="lzb-block-builder-controls-item-icon">
				{!preview ? (
					<span
						dangerouslySetInnerHTML={{
							__html: controlTypeData.icon,
						}}
					/>
				) : null}
				<button
					type="button"
					className="lzb-block-builder-controls-item-handler"
					ref={setActivatorNodeRef}
					aria-label={sprintf(
						// translators: %s: control label or key.
						__('Reorder %s', 'lazy-blocks'),
						showName && controlName ? controlName : controlLabel
					)}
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
			</div>
			{preview ? (
				<div className="lzb-block-builder-inspector-field">
					<div
						ref={(node) => {
							if (node) node.inert = true;
						}}
						aria-hidden="true"
					>
						{preview}
					</div>
					<button
						type="button"
						className="lzb-block-builder-controls-item-label"
						aria-description={showName ? controlName : undefined}
						aria-label={sprintf(
							// translators: %s: control label.
							__('Edit %s', 'lazy-blocks'),
							controlLabel
						)}
						onKeyDown={(event) => {
							if (
								event.key === 'ArrowDown' ||
								event.key === 'ArrowUp'
							) {
								event.preventDefault();
								focusSiblingControl(
									event.currentTarget,
									event.key === 'ArrowDown' ? 1 : -1
								);
							}
						}}
					/>
				</div>
			) : isRenaming ? (
				<input
					type="text"
					className="lzb-block-builder-controls-item-rename"
					aria-label={__('Control label', 'lazy-blocks')}
					defaultValue={label}
					// biome-ignore lint/a11y/noAutofocus: the field appears after a double click on the label.
					autoFocus
					onFocus={(e) => e.target.select()}
					onBlur={(e) => {
						if (
							!e.target.dataset.cancel &&
							e.target.value !== label
						) {
							updateData(
								getLabelUpdate(id, data, e.target.value)
							);
						}
						setIsRenaming(false);
					}}
					onKeyDown={(e) => {
						e.stopPropagation();

						if (e.key === 'Escape') {
							e.target.dataset.cancel = 'true';
						}
						if (e.key === 'Enter' || e.key === 'Escape') {
							e.preventDefault();
							e.target.blur();
						}
					}}
				/>
			) : (
				<div
					className="lzb-block-builder-controls-item-label"
					role="button"
					tabIndex={0}
					aria-pressed={isSelected}
					onKeyDown={(e) => {
						if (e.key === 'Enter' || e.key === ' ') {
							e.preventDefault();
							selectItem(e);
						} else if (
							e.key === 'ArrowDown' ||
							e.key === 'ArrowUp'
						) {
							e.preventDefault();
							focusSiblingControl(
								e.currentTarget,
								e.key === 'ArrowDown' ? 1 : -1
							);
						}
					}}
					onDoubleClick={() => {
						if (controlTypeData.restrictions.label_settings) {
							setIsRenaming(true);
						}
					}}
				>
					{controlTypeData.restrictions.label_settings ? (
						<>
							{label || placeholder || alongside_text || (
								<span className="lzb-block-builder-controls-item-label-no">
									{__('(no label)', 'lazy-blocks')}
								</span>
							)}
							{required === 'true' ? (
								<span className="required">*</span>
							) : (
								''
							)}
						</>
					) : (
						<>&nbsp;</>
					)}
				</div>
			)}
			{controlName && !isRenaming && (!preview || showName) ? (
				<CopyName name={controlName} />
			) : null}
			<div className="lzb-block-builder-controls-item-buttons">
				<DropdownMenu
					icon={moreVertical}
					label={__('Control actions', 'lazy-blocks')}
					toggleProps={{ size: 'small', ref: menuButton }}
					popoverProps={{ placement: 'bottom-end' }}
				>
					{({ onClose }) => (
						<>
							{renderMenu ? (
								renderMenu(onClose)
							) : (
								<MenuGroup>
									{!isUseOnce && (
										<MenuItem
											onClick={() => {
												const newData = merge({}, data);

												newData.label += ` ${__('(copy)', 'lazy-blocks')}`;
												newData.name += '-copy';

												addControl(newData, id);
												onClose();
											}}
										>
											{__('Duplicate', 'lazy-blocks')}
										</MenuItem>
									)}
									{!data.child_of && controlName && (
										<MenuItem
											onClick={() => {
												navigator.clipboard.writeText(
													controlName
												);
												onClose();
											}}
										>
											{__('Copy name', 'lazy-blocks')}
										</MenuItem>
									)}
								</MenuGroup>
							)}
							{removeControl && (
								<MenuGroup>
									<MenuItem
										isDestructive
										onClick={() => confirmRemoval(onClose)}
									>
										{__('Remove', 'lazy-blocks')}
									</MenuItem>
								</MenuGroup>
							)}
						</>
					)}
				</DropdownMenu>
			</div>
		</div>
	);

	controlsItem = applyFilters(
		`lzb.constructor.controls.${type}.item`,
		controlsItem,
		props
	);
	controlsItem = applyFilters(
		'lzb.constructor.controls.item',
		controlsItem,
		props
	);

	return controlsItem;
}
