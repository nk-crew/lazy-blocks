import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Modal,
	RadioControl,
	SelectControl,
	SVG,
} from '@wordpress/components';
import {
	createPortal,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { escapeHTML } from '@wordpress/escape-html';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import { getPlugin } from '@wordpress/plugins';
import IconSetting from '../block-builder/block/icon-setting';
import InspectorBack from '../block-builder/block/inspector-back';
import InspectorCard, {
	InspectorCardTitle,
} from '../block-builder/block/inspector-card';
import SettingRow from '../block-builder/block/inspector-setting-row';
import { focusControlLabel } from '../block-builder/boxes/controls/add-control';
import {
	category,
	check,
	document,
	moreVertical,
	settings,
	sidebar,
	star,
} from '../components/wordpress-icons';
import { pluginName } from './slots';

export const panelType = {
	name: 'panel',
	label: __('Panel', 'lazy-blocks'),
	category: 'layout',
	icon: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M3 18.5H21V20H3V18.5Z" fill="currentColor"/><path d="M3 4H21V5.5H3V4Z" fill="currentColor"/><path d="M4 8.75H20C20.1381 8.75 20.25 8.86193 20.25 9V15C20.25 15.1381 20.1381 15.25 20 15.25H4C3.86193 15.25 3.75 15.1381 3.75 15V9C3.75 8.86193 3.86193 8.75 4 8.75Z" stroke="currentColor" stroke-width="1.5"/></svg>',
};

export const iconLocations = ['sidebar', 'pre_publish', 'post_publish'];

const legacyIcons = { document, category, check, settings, sidebar, star };
const markupIcons = new Map();

export function isIconMarkup(icon) {
	return typeof icon === 'string' && icon.startsWith('<svg');
}

function markupIcon(markup) {
	if (!markupIcons.has(markup)) {
		// The HTML parser restores SVG attribute case that sanitizing lowered.
		const svg = new window.DOMParser().parseFromString(markup, 'text/html')
			.body.firstElementChild;
		let icon = null;
		if (svg?.nodeName === 'svg') {
			const props = {};
			for (const { name, value } of svg.attributes) {
				if (
					!['xmlns', 'width', 'height', 'class', 'style'].includes(
						name
					) &&
					!name.startsWith('on')
				) {
					props[
						name.replace(/-([a-z])/g, (_, c) => c.toUpperCase())
					] = value;
				}
			}
			icon = (
				<SVG
					{...props}
					// The definition registry sanitizes stored markup.
					dangerouslySetInnerHTML={{ __html: svg.innerHTML }}
				/>
			);
		}
		markupIcons.set(markup, icon);
	}
	return markupIcons.get(markup);
}

export function panelIcon(icon) {
	return (
		(isIconMarkup(icon) && markupIcon(icon)) ||
		(Object.hasOwn(legacyIcons, icon) && legacyIcons[icon]) ||
		getPlugin(pluginName).icon
	);
}

// The icon of a panel inside a sidebar, which shows none until one is chosen.
export function chosenIcon(icon) {
	return icon && icon !== 'plugins' ? panelIcon(icon) : undefined;
}

export function HeaderActions({ locate, location, panelId, children }) {
	const anchor = useRef(null);
	const [host, setHost] = useState(null);

	useLayoutEffect(() => {
		const target = locate(anchor.current);
		if (!target) return;
		const node = anchor.current.ownerDocument.createElement('div');
		node.className = 'lzb-field-group-header-actions';
		node.dataset.location = location;
		node.dataset.panelId = panelId || '';
		target.after(node);
		setHost(node);
		return () => {
			node.remove();
			setHost(null);
		};
	}, [locate, location, panelId]);

	return (
		<>
			<span
				ref={anchor}
				className="lzb-field-group-panel-anchor"
				data-location={location}
				hidden
			/>
			{host &&
				createPortal(
					// biome-ignore lint/a11y/useKeyWithClickEvents: React bubbles portal clicks to the panel toggle; keys reach the menu buttons.
					<div onClick={(event) => event.stopPropagation()}>
						{children}
					</div>,
					host
				)}
		</>
	);
}

export const panelHeader = (node) =>
	node?.closest('.components-panel__body-toggle');

export const sidebarHeader = (node) =>
	node
		?.closest('.interface-complementary-area')
		?.querySelector(
			'.interface-complementary-area-header__title, .interface-complementary-area-header > strong'
		);

export function PanelActions({
	kind = 'panel',
	canMove,
	canRemove,
	onEdit,
	onMove,
	onRemove,
	onReorder,
	canReorder,
}) {
	const trigger = useRef(null);
	const sidebar = kind === 'sidebar';
	const order = onReorder && [
		[
			-1,
			sidebar
				? __('Move left', 'lazy-blocks')
				: __('Move up', 'lazy-blocks'),
		],
		[
			1,
			sidebar
				? __('Move right', 'lazy-blocks')
				: __('Move down', 'lazy-blocks'),
		],
	];
	return (
		<DropdownMenu
			icon={moreVertical}
			label={
				sidebar
					? __('Sidebar actions', 'lazy-blocks')
					: __('Panel actions', 'lazy-blocks')
			}
			className="lzb-field-group-panel-menu"
			toggleProps={{ size: 'small', ref: trigger }}
			popoverProps={{ placement: 'bottom-end' }}
		>
			{({ onClose }) => (
				<>
					<MenuGroup>
						<MenuItem
							onClick={() => {
								onClose();
								onEdit(trigger.current);
							}}
						>
							{sidebar
								? __('Sidebar settings', 'lazy-blocks')
								: __('Panel settings', 'lazy-blocks')}
						</MenuItem>
						{canMove && (
							<MenuItem
								onClick={() => {
									onClose();
									onMove(trigger.current);
								}}
							>
								{__(
									'Move an existing control here',
									'lazy-blocks'
								)}
							</MenuItem>
						)}
					</MenuGroup>
					{order && (
						<MenuGroup>
							{order.map(([offset, label]) => (
								<MenuItem
									key={offset}
									disabled={!canReorder(offset)}
									onClick={() => {
										onClose();
										onReorder(offset);
									}}
								>
									{label}
								</MenuItem>
							))}
						</MenuGroup>
					)}
					{onRemove && (
						<MenuGroup>
							<MenuItem
								isDestructive
								disabled={!canRemove}
								info={
									canRemove
										? undefined
										: __(
												'Move its controls and panels to remove it.',
												'lazy-blocks'
											)
								}
								onClick={() => {
									onClose();
									onRemove();
								}}
							>
								{sidebar
									? __('Remove sidebar', 'lazy-blocks')
									: __('Remove panel', 'lazy-blocks')}
							</MenuItem>
						</MenuGroup>
					)}
				</>
			)}
		</DropdownMenu>
	);
}

// Dashed button that adds a panel at the end of a placement or sidebar.
export function AddPanel({ label = __('Add panel', 'lazy-blocks'), onAdd }) {
	return (
		<div className="lzb-block-builder-controls-inspector lzb-field-group-add-panel">
			<div className="lzb-inspector-controls-add">
				<Button
					className="lzb-block-builder-inspector-appender"
					onClick={onAdd}
				>
					{label}
				</Button>
			</div>
		</div>
	);
}

export function PanelSettings({
	panel,
	destinations,
	onChange,
	onPlace,
	returnToPanel,
	autoFocus,
}) {
	const backButton = useRef(null);
	useLayoutEffect(() => {
		const frame = requestAnimationFrame(() => {
			if (autoFocus) focusControlLabel();
			else backButton.current?.focus();
		});
		return () => cancelAnimationFrame(frame);
	}, [panel.id, autoFocus]);

	const placement = panel.parent ? `sidebar:${panel.parent}` : panel.location;
	const location = destinations.find(({ value }) => value === placement);

	return (
		<div
			className="lzb-block-builder-inspector"
			onKeyDown={(event) => {
				if (
					event.key === 'Escape' &&
					!event.defaultPrevented &&
					event.currentTarget.contains(event.target)
				) {
					event.stopPropagation();
					returnToPanel();
				}
			}}
		>
			<div className="lzb-block-builder-inspector-header">
				<InspectorBack buttonRef={backButton} onClick={returnToPanel}>
					{__('Back to placement', 'lazy-blocks')}
				</InspectorBack>
			</div>
			<div className="lzb-block-builder-controls-item-settings">
				<section
					aria-label={__('Settings', 'lazy-blocks')}
					className="lzb-hybrid-definition"
				>
					<InspectorCard
						icon={
							iconLocations.includes(panel.location) ? (
								<IconSetting
									value={
										isIconMarkup(panel.icon)
											? panel.icon
											: ''
									}
									preview={panelIcon(panel.icon)}
									onChange={(icon) => onChange({ icon })}
								/>
							) : (
								<span
									aria-hidden="true"
									dangerouslySetInnerHTML={{
										__html: panelType.icon,
									}}
								/>
							)
						}
						title={
							<InspectorCardTitle
								id="lazyblocks-settings-row-label"
								aria-label={__('Title', 'lazy-blocks')}
								placeholder={__('(no title)', 'lazy-blocks')}
								value={decodeEntities(panel.title)}
								onChange={(title) =>
									onChange({ title: escapeHTML(title) })
								}
								onBlur={() => {
									if (!panel.title.trim()) {
										onChange({ title: panelType.label });
									}
								}}
							/>
						}
					/>
					<div className="lzb-hybrid-summary">
						<SettingRow
							label={__('Placement', 'lazy-blocks')}
							value={location?.label}
						>
							<RadioControl
								label={__('Placement', 'lazy-blocks')}
								hideLabelFromVision
								options={destinations.map(
									({ value, label }) => ({
										value,
										label,
									})
								)}
								selected={placement}
								onChange={(value) =>
									onPlace(
										destinations.find(
											(item) => item.value === value
										)
									)
								}
							/>
						</SettingRow>
					</div>
				</section>
			</div>
		</div>
	);
}

export function MoveControl({ fields, onClose, onMove }) {
	const [selected, setSelected] = useState('');
	return (
		<Modal
			title={__('Move an existing control here', 'lazy-blocks')}
			onRequestClose={onClose}
			className="lzb-field-group-panel-modal"
		>
			<div className="lzb-field-group-panel-form">
				<SelectControl
					label={__('Control', 'lazy-blocks')}
					value={selected}
					onChange={setSelected}
					options={[
						{
							label: __('Select a control', 'lazy-blocks'),
							value: '',
						},
						...fields.map(({ id, label, name }) => ({
							value: id,
							label: label
								? `${decodeEntities(label)} (${name})`
								: name,
						})),
					]}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
				<div className="lzb-field-group-panel-actions">
					<Button variant="secondary" onClick={onClose}>
						{__('Cancel', 'lazy-blocks')}
					</Button>
					<Button
						variant="primary"
						disabled={!selected}
						onClick={() => onMove(selected)}
					>
						{__('Move control', 'lazy-blocks')}
					</Button>
				</div>
			</div>
		</Modal>
	);
}
