import {
	Button,
	DropdownMenu,
	Icon,
	MenuGroup,
	MenuItem,
	Modal,
	RadioControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { escapeHTML } from '@wordpress/escape-html';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import { getPlugin } from '@wordpress/plugins';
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

const icons = {
	plugins: { label: __('Plugin', 'lazy-blocks') },
	document: { label: __('Document', 'lazy-blocks'), icon: document },
	category: { label: __('Category', 'lazy-blocks'), icon: category },
	check: { label: __('Check', 'lazy-blocks'), icon: check },
	settings: { label: __('Settings', 'lazy-blocks'), icon: settings },
	sidebar: { label: __('Sidebar', 'lazy-blocks'), icon: sidebar },
	star: { label: __('Star', 'lazy-blocks'), icon: star },
};

export function panelIcon(name) {
	return (
		(Object.hasOwn(icons, name) && icons[name].icon) ||
		getPlugin(pluginName).icon
	);
}

export default function PanelEditor({
	panel,
	count,
	onClose,
	onSave,
	onRemove,
}) {
	const [title, setTitle] = useState(decodeEntities(panel.title));
	const [icon, setIcon] = useState(panel.icon);
	const name = title.trim();
	const addLabel =
		panel.location === 'sidebar'
			? __('Add plugin panel', 'lazy-blocks')
			: __('Add panel', 'lazy-blocks');

	return (
		<Modal
			title={panel.id ? __('Panel settings', 'lazy-blocks') : addLabel}
			onRequestClose={onClose}
			className="lzb-field-group-panel-modal"
		>
			<form
				className="lzb-field-group-panel-form"
				onSubmit={(event) => {
					event.preventDefault();
					if (name)
						onSave({ ...panel, title: escapeHTML(name), icon });
				}}
			>
				<TextControl
					label={__('Panel title', 'lazy-blocks')}
					value={title}
					onChange={setTitle}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
				{panel.location === 'sidebar' && (
					<RadioControl
						label={__('Icon', 'lazy-blocks')}
						selected={Object.hasOwn(icons, icon) ? icon : 'plugins'}
						onChange={setIcon}
						options={Object.entries(icons).map(
							([value, { label }]) => ({
								value,
								label: (
									<span className="lzb-field-group-icon-option">
										<Icon
											icon={panelIcon(value)}
											size={20}
										/>
										{label}
									</span>
								),
							})
						)}
					/>
				)}
				{panel.id && count > 0 && (
					<p className="lzb-field-group-panel-help">
						{__(
							'Move the controls to another location to remove this panel.',
							'lazy-blocks'
						)}
					</p>
				)}
				<div className="lzb-field-group-panel-actions">
					{panel.id && (
						<Button
							variant="tertiary"
							isDestructive
							disabled={count > 0}
							onClick={onRemove}
						>
							{__('Remove panel', 'lazy-blocks')}
						</Button>
					)}
					<Button variant="secondary" onClick={onClose}>
						{__('Cancel', 'lazy-blocks')}
					</Button>
					<Button type="submit" variant="primary" disabled={!name}>
						{panel.id ? __('Save panel', 'lazy-blocks') : addLabel}
					</Button>
				</div>
			</form>
		</Modal>
	);
}

export function PanelActions({ hasFields, onEdit, onMove }) {
	const trigger = useRef(null);
	return (
		<DropdownMenu
			icon={moreVertical}
			label={__('Panel actions', 'lazy-blocks')}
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
							{__('Panel settings', 'lazy-blocks')}
						</MenuItem>
						{hasFields && (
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
				</>
			)}
		</DropdownMenu>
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
