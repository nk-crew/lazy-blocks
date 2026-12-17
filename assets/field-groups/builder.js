import { arrayMove } from '@dnd-kit/sortable';
import {
	MenuGroup,
	MenuItem,
	Notice,
	PanelBody,
	Path,
	RadioControl,
	SVG,
	ToggleControl,
} from '@wordpress/components';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { escapeHTML } from '@wordpress/escape-html';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { v4 as uuid } from 'uuid';
import InspectorBack from '../block-builder/block/inspector-back';
import SettingRow from '../block-builder/block/inspector-setting-row';
import BuilderTabs from '../block-builder/block/tabs';
import {
	ControlAppender,
	focusControlLabel,
} from '../block-builder/boxes/controls/add-control';
import {
	ControlItem,
	RenderedControlPreview,
} from '../block-builder/boxes/controls/control';
import {
	getNewControlData,
	markNewControl,
} from '../block-builder/boxes/controls/control-types';
import { ControlSettingsInspector } from '../block-builder/boxes/selected-control-settings';
import SortableList from '../components/sortable-list';
import {
	check,
	drawerRight,
	postList,
	scheduled,
} from '../components/wordpress-icons';
import getCheckedDefault from '../utils/get-checked-default';
import getControlTypeData from '../utils/get-control-type-data';
import GroupCanvas from './canvas';
import GroupFields, {
	FieldValue,
	renderableFields,
	visibleField,
} from './fields';
import {
	AddPanel,
	chosenIcon,
	HeaderActions,
	MoveControl,
	PanelActions,
	PanelSettings,
	panelHeader,
	panelIcon,
	panelType,
	sidebarHeader,
} from './panel-editor';
import {
	addPanel,
	adoptLegacy,
	appendPanel,
	canPlace,
	childPanels,
	fieldsAt,
	moveField,
	movePanel,
	newPanelTitle,
	panelLocations,
	panelsAt,
	placePanel,
	removePanel,
} from './panels.mjs';
import {
	ConditionalPluginSidebar,
	PluginDocumentSettingPanel,
	PluginPostStatusInfo,
	PluginSidebar,
	PluginSidebarMoreMenuItem,
	pluginName as plugin,
	sidebarScope,
} from './slots';

const {
	catalog: registeredPlacements,
	codeConflict,
	definition,
	error,
	metaKey,
	placements,
	postTypes,
	schemas,
} = window.lazyblocksFieldGroups;

const catalog = Object.assign(Object.create(null), registeredPlacements);
const customFields = __('Custom Fields', 'lazy-blocks');
const publicationPanels = __('Publish panels', 'lazy-blocks');
const controlTitle = __('Control', 'lazy-blocks');
const addSidebarLabel = __('Add plugin sidebar', 'lazy-blocks');
const publishTabs = ['pre_publish', 'post_publish'].map((name) => ({
	name,
	title: placements[name],
}));
const placeIcons = {
	document: drawerRight,
	summary: postList,
	pre_publish: scheduled,
	post_publish: check,
};

function documentPanelName(panel) {
	if (panel.legacy) return 'document';
	return panel.id ? `panel-${panel.id}` : 'panel-new';
}

function sidebarName(panel) {
	return panel.legacy ? 'custom-fields' : `panel-${panel.id}`;
}

function isReadOnly(field) {
	return getControlTypeData(field?.type)?.restrictions?.read_only_settings;
}

function allowedTypes(location) {
	return Object.keys(catalog).filter((type) =>
		catalog[type].includes(location)
	);
}

function previewDefault(field) {
	const value = field.default;
	if (
		['checkbox', 'toggle'].includes(field.type) &&
		field.multiple !== 'true'
	) {
		return getCheckedDefault(field);
	}
	if (field.multiple === 'true' || field.type === 'gallery') {
		return typeof value === 'string'
			? value.split(',').filter(Boolean)
			: value || [];
	}
	return value ?? '';
}

function Settings({
	id,
	group,
	field,
	locked,
	onChange,
	destinations,
	returnToField,
	autoFocus,
	backButton,
}) {
	useLayoutEffect(() => {
		const frame = requestAnimationFrame(() => {
			if (autoFocus) focusControlLabel();
			else backButton.current?.focus();
		});
		return () => cancelAnimationFrame(frame);
	}, [field.id, autoFocus]);

	const typePlacements = catalog[field.type];
	const readOnly = isReadOnly(field);

	const types = allowedTypes(field.location).filter(
		(type) =>
			!locked ||
			type === field.type ||
			(field.multiple !== 'true' &&
				JSON.stringify(schemas[type]) ===
					JSON.stringify(schemas[field.type]))
	);
	const location = field.field_group_panel_id
		? `panel:${field.field_group_panel_id}`
		: field.location;
	const locationSettings = (
		<RadioControl
			label={__('Placement', 'lazy-blocks')}
			hideLabelFromVision
			options={destinations
				.filter((destination) =>
					canPlace(field, destination.location, catalog)
				)
				.map(({ value, label }) => ({ value, label }))}
			selected={location}
			onChange={(value) => {
				const destination = destinations.find(
					(item) => item.value === value
				);
				onChange({
					location: destination.location,
					field_group_panel_id: destination.panelId,
				});
			}}
		/>
	);

	const locationLabel = destinations.find(
		({ value }) => value === location
	)?.label;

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
					returnToField();
				}
			}}
		>
			{typePlacements ? (
				<>
					<ControlSettingsInspector
						id={id}
						data={field}
						updateData={onChange}
						fieldGroup={group}
						locked={locked}
						allowedTypes={types}
						locationLabel={locationLabel}
						locationSettings={readOnly ? null : locationSettings}
					/>
					<PanelBody
						title={__('Storage', 'lazy-blocks')}
						initialOpen={!locked}
					>
						<ToggleControl
							label={__('Use existing meta key', 'lazy-blocks')}
							checked={field.existing_meta === true}
							disabled={readOnly}
							onChange={(existing_meta) =>
								onChange({ existing_meta })
							}
							__nextHasNoMarginBottom
							help={
								field.existing_meta
									? __(
											'Use a registered key that exposes the same value type in REST.',
											'lazy-blocks'
										)
									: __(
											'A new key is readable in REST when the post is public.',
											'lazy-blocks'
										)
							}
						/>
					</PanelBody>
				</>
			) : (
				<PanelBody>
					<div className="lzb-block-builder-control-group">
						<Notice status="warning" isDismissible={false}>
							{__(
								'This control is unavailable in your current edition of Lazy Blocks. Its definition is saved.',
								'lazy-blocks'
							)}
						</Notice>
						<SettingRow
							label={__('Placement', 'lazy-blocks')}
							value={locationLabel}
						>
							{locationSettings}
						</SettingRow>
					</div>
				</PanelBody>
			)}
		</div>
	);
}

function ControlList({
	controls,
	location,
	panelId,
	onSelect,
	onMove,
	onAdd,
	onRemove,
	getRemovalFocus,
}) {
	const data = {
		controls: renderableFields(
			controls.map((field) =>
				catalog[field.type] ? field : { ...field, type: 'undefined' }
			)
		),
	};
	const values = Object.fromEntries(
		controls.map((field) => [field.name, previewDefault(field)])
	);
	const canAddPanel = panelLocations.includes(location);

	return (
		<div
			className="lzb-block-builder-controls lzb-block-builder-controls-inspector lzb-field-group-placement"
			data-location={location}
			data-panel-id={panelId || undefined}
		>
			{controls.length > 0 && (
				<SortableList
					className="lzb-block-builder-controls-items"
					ids={controls.map(({ id }) => id)}
					onMove={onMove}
				>
					{controls.map((field, index) => (
						<div
							className="lzb-block-builder-controls-item-wrap"
							key={field.id}
						>
							<ControlItem
								id={field.id}
								data={data.controls[field.id]}
								showName
								onSelect={onSelect}
								removeControl={() => onRemove(field.id)}
								getRemovalFocus={getRemovalFocus}
								preview={
									location === 'post_publish' &&
									catalog[field.type] ? (
										<FieldValue
											field={field}
											value={values[field.name]}
										/>
									) : (
										<RenderedControlPreview
											control={data.controls[field.id]}
											controlId={field.id}
											lazyBlockData={data}
											placement="inspector"
											attributes={values}
											isBuilderPreview
											isFieldGroup
											setAttributes={() => {}}
										/>
									)
								}
								renderMenu={(onClose) => (
									<MenuGroup>
										<MenuItem
											disabled={index === 0}
											onClick={() => {
												onMove(
													field.id,
													controls[index - 1].id
												);
												onClose();
											}}
										>
											{__('Move up', 'lazy-blocks')}
										</MenuItem>
										<MenuItem
											disabled={
												index === controls.length - 1
											}
											onClick={() => {
												onMove(
													field.id,
													controls[index + 1].id
												);
												onClose();
											}}
										>
											{__('Move down', 'lazy-blocks')}
										</MenuItem>
									</MenuGroup>
								)}
							/>
						</div>
					))}
				</SortableList>
			)}
			<ControlAppender
				fieldGroup
				types={[
					...allowedTypes(location),
					...(canAddPanel ? [panelType.name] : []),
				]}
				extraTypes={canAddPanel ? [panelType] : []}
				onAdd={onAdd}
			/>
		</div>
	);
}

// The class marks the toolbar button, which WordPress renders without one.
const addSidebarIcon = (
	<SVG
		viewBox="0 0 24 24"
		fill="currentColor"
		className="lzb-field-group-add-sidebar-icon"
	>
		<Path d="M11 12.5V17.5H12.5V12.5H17.5V11H12.5V6H11V11H6V12.5H11Z" />
	</SVG>
);

// A toolbar button that adds a plugin sidebar when it is pressed.
function AddSidebarButton({ onAdd }) {
	const identifier = `${plugin}/add-sidebar`;
	const active = useSelect(
		(select) =>
			select('core/interface').getActiveComplementaryArea(
				sidebarScope
			) === identifier,
		[]
	);
	// A restored preference can reopen this area on load; only a press adds one.
	const wasActive = useRef(active);
	useEffect(() => {
		const pressed = active && !wasActive.current;
		wasActive.current = active;
		if (pressed) onAdd();
	});

	return (
		<>
			<PluginSidebarMoreMenuItem
				target="add-sidebar"
				icon={addSidebarIcon}
			>
				{addSidebarLabel}
			</PluginSidebarMoreMenuItem>
			<PluginSidebar
				name="add-sidebar"
				title={addSidebarLabel}
				icon={addSidebarIcon}
				className="lzb-field-group-add-sidebar"
			/>
		</>
	);
}

export default function Builder() {
	const [groupId] = useState(() => definition?.id || uuid());
	const [selection, setSelection] = useState(null);
	const [preview, setPreview] = useState(false);
	const [sample, setSample] = useState({});
	const [publication, setPublication] = useState('pre_publish');
	const [moveDialog, setMoveDialog] = useState(null);
	const [openedPlace, setOpenedPlace] = useState(null);
	const activeArea = useSelect(
		(select) =>
			select('core/interface').getActiveComplementaryArea(sidebarScope),
		[]
	);
	const originalLocation = useRef(null);
	const { data, title, persisted } = useSelect((select) => {
		const editor = select('core/editor');
		const post = editor.getCurrentPost();
		return {
			data: editor.getEditedPostAttribute('meta')?.[metaKey],
			title: editor.getEditedPostAttribute('title') || '',
			persisted: post?.meta?.[metaKey],
		};
	}, []);
	const {
		editPost,
		lockPostSaving,
		unlockPostSaving,
		toggleEditorPanelOpened,
		toggleEditorPanelEnabled,
	} = useDispatch('core/editor');
	const {
		toggleEditorPanelOpened: toggleLegacyPanel,
		toggleEditorPanelEnabled: toggleLegacyPanelEnabled,
	} = useDispatch('core/edit-post');
	const registry = useRegistry();
	const { enableComplementaryArea } = useDispatch('core/interface');
	const editorOpened = useRef(false);
	const toggleDocumentPanel = toggleEditorPanelOpened || toggleLegacyPanel;

	function getPanelSettings() {
		const editor = registry.select('core/editor');
		return editor.isEditorPanelOpened
			? editor
			: registry.select('core/edit-post');
	}

	const initialGroup = {
		id: groupId,
		version: 1,
		title,
		active: false,
		post_types: ['post'],
		controls: [],
	};
	const group = data ? JSON.parse(data) : initialGroup;
	const controls = group.controls;
	const panels = group.panels || [];
	const selected =
		selection?.type === 'control' &&
		controls.find(({ id }) => id === selection.id);
	const selectedPanel =
		selection?.type === 'panel' &&
		panels.find(({ id }) => id === selection.id);
	const locked =
		selected && persisted
			? JSON.parse(persisted).controls.some(
					({ id }) => id === selected.id
				)
			: false;
	const label = title || placements.document;
	const backButton = useRef(null);

	function placeLabel(location) {
		if (location === 'document') return label;
		return location === 'sidebar' ? customFields : placements[location];
	}

	useEffect(() => {
		if (
			moveDialog?.panel.id &&
			!panels.some(({ id }) => id === moveDialog.panel.id)
		) {
			setMoveDialog(null);
		}
	}, [moveDialog, panels]);

	function panelById(id) {
		return id ? panels.find((panel) => panel.id === id) : undefined;
	}

	function containerLabel(panel) {
		const parent = panel.parent && panelById(panel.parent);
		return parent
			? decodeEntities(parent.title)
			: placements[panel.location];
	}

	const destinations = Object.entries(placements).flatMap(
		([location, placementLabel]) => {
			const options = [];
			if (
				!panelLocations.includes(location) ||
				fieldsAt(group, location).length ||
				originalLocation.current === location
			) {
				options.push({
					value: location,
					label:
						location === 'sidebar' ? customFields : placementLabel,
					location,
					panelId: null,
				});
			}
			const ordered = panelsAt(group, location).flatMap((panel) => [
				panel,
				...childPanels(group, panel.id),
			]);
			for (const panel of ordered) {
				options.push({
					value: `panel:${panel.id}`,
					label: sprintf(
						// translators: 1: editor placement or sidebar, 2: panel title.
						__('%1$s · %2$s', 'lazy-blocks'),
						containerLabel(panel),
						decodeEntities(panel.title)
					),
					location,
					panelId: panel.id,
				});
			}
			return options;
		}
	);

	useEffect(() => {
		if (editorOpened.current) return;
		editorOpened.current = true;
		if (window.innerWidth > 782) {
			enableComplementaryArea(sidebarScope, 'edit-post/document');
		}
	}, [enableComplementaryArea]);
	// The Add panel button has no header to open its panel with.
	useEffect(() => {
		if (!codeConflict) openDocumentPanel('add-panel');
	}, []);
	useEffect(() => {
		if (!codeConflict) return;
		lockPostSaving('lzb-php-field-group');
		return () => unlockPostSaving('lzb-php-field-group');
	}, [lockPostSaving, unlockPostSaving]);

	function latestGroup() {
		const current = registry
			.select('core/editor')
			.getEditedPostAttribute('meta')?.[metaKey];
		return current ? JSON.parse(current) : initialGroup;
	}

	function updateGroup(changes, nextTitle = title) {
		const latest = latestGroup();
		const patch = typeof changes === 'function' ? changes(latest) : changes;
		editPost({
			meta: {
				[metaKey]: JSON.stringify({
					...latest,
					...patch,
					title: nextTitle,
				}),
			},
			...(nextTitle !== title ? { title: nextTitle } : {}),
		});
	}

	function openInspector(next) {
		setSelection(next);
		enableComplementaryArea(sidebarScope, `${plugin}/control`);
	}

	function openControl(id, isNew = false) {
		const field = controls.find((control) => control.id === id);
		originalLocation.current = !field?.field_group_panel_id
			? field?.location
			: null;
		openInspector({ type: 'control', id, isNew });
	}

	// A draft panel is stored once something is added to it.
	function storePanel(panel) {
		if (panel.id) return panel.id;
		const id = uuid();
		updateGroup((latest) => {
			const stored = { id, location: panel.location };
			if (!panel.legacy) {
				stored.title = escapeHTML(panel.title);
				return { panels: addPanel(latest, stored) };
			}
			stored.title = escapeHTML(
				panel.location === 'sidebar' ? customFields : label
			);
			return adoptLegacy(latest, stored);
		});
		if (panel.location === 'sidebar') {
			enableComplementaryArea(sidebarScope, `${plugin}/panel-${id}`);
		} else if (panel.location === 'document') {
			openDocumentPanel(`panel-${id}`);
		}
		return id;
	}

	function createPanel(panel, place) {
		const id = uuid();
		updateGroup((latest) => ({
			panels: place(latest, {
				...panel,
				id,
				title: newPanelTitle(
					latest,
					panel.location === 'sidebar' && !panel.parent
						? placements.sidebar
						: panelType.label
				),
			}),
		}));
		openInspector({ type: 'panel', id, isNew: true });
	}

	function addControl(location, panel, type) {
		if (type === panelType.name) {
			if (location === 'sidebar') {
				const parent = panel.parent || storePanel(panel);
				createPanel({ location, parent }, (latest, stored) =>
					addPanel(latest, stored, panel.parent ? panel.id : null)
				);
			} else {
				createPanel({ location }, (latest, stored) =>
					addPanel(latest, stored, panel?.id ?? null)
				);
			}
			return;
		}
		const panelId = panel && !panel.legacy ? storePanel(panel) : null;
		const id = uuid();
		markNewControl(id);
		updateGroup((latest) => ({
			controls: [
				...latest.controls,
				getNewControlData(type, latest.controls, {
					id,
					location,
					...(panelId ? { field_group_panel_id: panelId } : {}),
				}),
			],
		}));
		originalLocation.current = panelId ? null : location;
		openInspector({ type: 'control', id, isNew: true });
	}

	function appendNewPanel(location, parent = null) {
		createPanel(parent ? { location, parent } : { location }, appendPanel);
	}

	function move(location, panelId, id, otherId) {
		updateGroup((latest) => {
			const fields = fieldsAt(latest, location, panelId);
			const from = fields.findIndex((field) => field.id === id);
			const to = fields.findIndex((field) => field.id === otherId);
			if (from < 0 || to < 0) return {};
			const ordered = arrayMove(fields, from, to);
			const ids = new Set(fields.map((field) => field.id));
			let index = 0;
			return {
				controls: latest.controls.map((field) =>
					ids.has(field.id) ? ordered[index++] : field
				),
			};
		});
	}

	function openDocumentPanel(name) {
		const panelName = `${plugin}/${name}`;
		const settings = getPanelSettings();
		if (settings.isEditorPanelEnabled?.(panelName) === false) {
			(toggleEditorPanelEnabled || toggleLegacyPanelEnabled)(panelName);
		}
		if (settings.isEditorPanelOpened?.(panelName) === false) {
			toggleDocumentPanel(panelName);
		}
	}

	function showLocation(location, panelId) {
		let area = 'edit-post/document';
		if (location === 'sidebar') {
			const panel = panelId && panelById(panelId);
			area = `${plugin}/${
				panel ? `panel-${panel.parent || panel.id}` : 'custom-fields'
			}`;
		} else if (['pre_publish', 'post_publish'].includes(location)) {
			area = `${plugin}/publish-panels`;
			setPublication(location);
		}
		enableComplementaryArea(sidebarScope, area);
		if (location === 'document') {
			openDocumentPanel(
				panelId
					? `panel-${panelId}`
					: documentPanelName({
							legacy: fieldsAt(latestGroup(), location).length,
						})
			);
		}
	}

	function focusPlacement(location, panelId, id) {
		requestAnimationFrame(() => {
			const panel = panelId
				? `[data-panel-id="${CSS.escape(panelId)}"]`
				: ':not([data-panel-id])';
			const placement = document.querySelector(
				`.lzb-field-group-placement[data-location="${location}"]${panel}`
			);
			const target = placement?.querySelector(
				id
					? `[data-control-id="${CSS.escape(id)}"] .lzb-block-builder-controls-item-label`
					: '.lzb-block-builder-inspector-appender'
			);
			target?.scrollIntoView({ block: 'nearest' });
			target?.focus({ preventScroll: true });
		});
	}

	// The header menu renders one commit after its panel, so wait for it.
	function focusPanelMenu(location, panelId) {
		const menu = `.lzb-field-group-header-actions[data-location="${location}"][data-panel-id="${CSS.escape(panelId || '')}"] button`;
		let frames = 10;
		function attempt() {
			const target =
				document.querySelector(menu) ||
				(--frames > 0
					? null
					: document.querySelector(
							`.lzb-field-group-placement[data-location="${location}"] .lzb-block-builder-inspector-appender`
						) ||
						document.querySelector(
							'.lzb-field-group-canvas__title'
						));
			if (target) target.focus();
			else if (frames > 0) requestAnimationFrame(attempt);
		}
		requestAnimationFrame(attempt);
	}

	function returnToField(field) {
		const { location, field_group_panel_id: panelId } = field;
		setSelection(null);
		originalLocation.current = null;
		showLocation(location, panelId);
		focusPlacement(location, panelId, field.id);
	}

	function returnToPanel(panel, isNew) {
		setSelection(null);
		showLocation(panel.location, panel.id);
		if (isNew) focusPlacement(panel.location, panel.id);
		else focusPanelMenu(panel.location, panel.id);
	}

	function updatePanel(id, changes) {
		updateGroup((latest) => ({
			panels: latest.panels.map((panel) =>
				panel.id === id ? { ...panel, ...changes } : panel
			),
		}));
	}

	function siblingsOf(panel) {
		return panelsAt(group, panel.location, panel.parent ?? null);
	}

	function deletePanel(panel) {
		const siblings = siblingsOf(panel);
		const index = siblings.findIndex(({ id }) => id === panel.id);
		const next = siblings[index - 1] || siblings[index + 1];
		updateGroup((latest) => ({ panels: removePanel(latest, panel.id) }));
		if (panel.location === 'sidebar' && !panel.parent) {
			const name = next
				? `panel-${next.id}`
				: fieldsAt(group, 'sidebar').length && 'custom-fields';
			enableComplementaryArea(
				sidebarScope,
				name ? `${plugin}/${name}` : 'edit-post/document'
			);
			if (!name) {
				focusPanelMenu('sidebar', null);
				return;
			}
		}
		focusPanelMenu(panel.location, next?.id || panel.parent);
	}

	function reorderPanel(panel, offset) {
		updateGroup((latest) => ({
			panels: movePanel(latest, panel.id, offset),
		}));
		if (panel.location === 'sidebar' && !panel.parent) {
			enableComplementaryArea(
				sidebarScope,
				`${plugin}/panel-${panel.id}`
			);
		}
		focusPanelMenu(panel.location, panel.id);
	}

	function movableFields(panel) {
		return controls.filter(
			(field) =>
				!isReadOnly(field) &&
				!(
					field.location === panel.location &&
					(field.field_group_panel_id ?? null) === (panel.id ?? null)
				) &&
				canPlace(field, panel.location, catalog)
		);
	}

	function moveIntoPanel(id, panel) {
		const panelId = storePanel(panel);
		updateGroup((latest) => ({
			controls: moveField(latest, id, panel.location, panelId),
		}));
		setMoveDialog(null);
		showLocation(panel.location, panelId);
		focusPlacement(panel.location, panelId, id);
	}

	function panelActions(panel) {
		if (preview) return null;
		const empty =
			!fieldsAt(group, panel.location, panel.id).length &&
			!(panel.id && childPanels(group, panel.id).length);
		const sidebar = panel.location === 'sidebar' && !panel.parent;
		const siblings = panel.id ? siblingsOf(panel) : [];
		const index = siblings.findIndex(({ id }) => id === panel.id);
		return (
			<PanelActions
				kind={sidebar ? 'sidebar' : 'panel'}
				canMove={movableFields(panel).length > 0}
				canRemove={empty}
				onEdit={() =>
					openInspector({
						type: 'panel',
						id: storePanel(panel),
						isNew: false,
					})
				}
				onMove={() => setMoveDialog({ panel })}
				onRemove={panel.id ? () => deletePanel(panel) : null}
				onReorder={
					siblings.length > 1
						? (offset) => reorderPanel(panel, offset)
						: null
				}
				canReorder={(offset) => !!siblings[index + offset]}
			/>
		);
	}

	function headerActions(panel, locate) {
		const actions = panelActions(panel);
		return (
			actions && (
				<HeaderActions
					locate={locate}
					location={panel.location}
					panelId={panel.id}
				>
					{actions}
				</HeaderActions>
			)
		);
	}

	function updateField(changes) {
		if (isReadOnly(selected)) return;
		if (changes.location) {
			updateGroup((latest) => ({
				controls: moveField(
					latest,
					selected.id,
					changes.location,
					changes.field_group_panel_id
				),
			}));
			return;
		}
		const update =
			changes.type && changes.type !== selected.type
				? {
						...getControlTypeData(changes.type).attributes,
						id: selected.id,
						name: selected.name,
						label: selected.label,
						help: selected.help,
						location: selected.location,
						field_group_panel_id: selected.field_group_panel_id,
						existing_meta: selected.existing_meta,
						...changes,
					}
				: { ...selected, ...changes };
		updateGroup({
			controls: controls.map((field) =>
				field.id === selected.id ? update : field
			),
		});
	}

	function addSidebar() {
		createPanel({ location: 'sidebar' }, appendPanel);
	}

	const available = preview
		? controls.filter((field) => catalog[field.type])
		: [];
	const previewGroup = { ...group, controls: available };
	const previewValues = Object.fromEntries(
		available.map((field) => [
			field.name,
			Object.hasOwn(sample, field.id)
				? sample[field.id]
				: previewDefault(field),
		])
	);

	function hasFields(location, panelId = null) {
		return fieldsAt(group, location, panelId).some(
			(field) =>
				!preview ||
				(catalog[field.type] &&
					(location !== 'sidebar' ||
						visibleField(field, previewGroup, previewValues, {})))
		);
	}

	function isVisible(panel) {
		return (
			!preview ||
			hasFields(panel.location, panel.id || null) ||
			(!!panel.id &&
				childPanels(group, panel.id).some((child) =>
					hasFields(child.location, child.id)
				))
		);
	}

	// Legacy controls without a panel keep their group-titled panel.
	function hostsAt(location, keepHidden = false) {
		const legacy = fieldsAt(group, location).length
			? [{ legacy: true, location, title: label }]
			: [];
		const hosts = [...legacy, ...panelsAt(group, location)];
		if (!hosts.length && location !== 'sidebar') {
			hosts.push({
				id: null,
				location,
				title: newPanelTitle(group, panelType.label),
			});
		}
		return preview && !keepHidden
			? hosts.filter((panel) => isVisible(panel))
			: hosts;
	}

	function fieldCount(location, panel) {
		if (!panel) return fieldsAt(group, location).length;
		return [panel, ...childPanels(group, panel.id)].reduce(
			(count, item) => count + fieldsAt(group, location, item.id).length,
			0
		);
	}

	function placementContent(location, panel = null) {
		const panelId = panel?.id || null;
		const fields = fieldsAt(group, location, panelId);

		if (preview) {
			return (
				<GroupFields
					group={previewGroup}
					fields={fields.filter((field) => catalog[field.type])}
					values={previewValues}
					update={(key, value) => {
						const field = fields.find(({ name }) => name === key);
						setSample((values) => ({
							...values,
							[field.id]: value,
						}));
					}}
					readOnly={location === 'post_publish'}
					terms={{}}
				/>
			);
		}

		return (
			<ControlList
				controls={fields}
				location={location}
				panelId={panelId}
				onSelect={(id) => openControl(id)}
				onMove={(id, otherId) => move(location, panelId, id, otherId)}
				onRemove={(id) =>
					updateGroup((latest) => ({
						controls: latest.controls.filter(
							(field) => field.id !== id || isReadOnly(field)
						),
					}))
				}
				getRemovalFocus={() =>
					document
						.querySelector(
							`.lzb-field-group-panel-anchor[data-location="${location}"]`
						)
						?.closest('.components-panel__body-toggle') ||
					document.querySelector('.lzb-field-group-canvas__title')
				}
				onAdd={(type) => addControl(location, panel, type)}
			/>
		);
	}

	function panelTitle(panel) {
		const text = panel.legacy ? panel.title : decodeEntities(panel.title);
		return (
			<>
				{text}
				{headerActions(panel, panelHeader)}
			</>
		);
	}

	function sidebarProps(panel) {
		if (panel.legacy) {
			return {
				name: 'custom-fields',
				title: customFields,
				icon: panelIcon('plugins'),
			};
		}
		return {
			name: sidebarName(panel),
			title: decodeEntities(panel.title),
			icon: panelIcon(panel.icon),
		};
	}

	function placementOptions(panel) {
		const options = [];
		const fields = fieldsAt(group, panel.location, panel.id);
		const fits = (location) =>
			location === panel.location ||
			fields.every(
				(field) =>
					!isReadOnly(field) && canPlace(field, location, catalog)
			);
		const nested = childPanels(group, panel.id).length > 0;
		for (const location of panelLocations) {
			if (nested && location !== 'sidebar') continue;
			if (!fits(location)) continue;
			options.push({
				value: location,
				label: placements[location],
				location,
				parent: null,
			});
			if (location !== 'sidebar' || nested) continue;
			for (const sidebar of panelsAt(group, 'sidebar')) {
				if (sidebar.id === panel.id) continue;
				options.push({
					value: `sidebar:${sidebar.id}`,
					label: sprintf(
						// translators: %s: plugin sidebar title.
						__('Inside %s', 'lazy-blocks'),
						decodeEntities(sidebar.title)
					),
					location,
					parent: sidebar.id,
				});
			}
		}
		return options;
	}

	const sidebars = hostsAt('sidebar', true);
	const sidebarOrder = sidebars.map((panel) => panel.id || 'legacy').join();
	const publishHosts = Object.fromEntries(
		publishTabs.map(({ name }) => [name, hostsAt(name)])
	);
	const documentHosts = hostsAt('document');

	const places = codeConflict
		? []
		: [
				{
					key: 'document',
					title: placements.document,
					hosts: hostsAt('document', true),
				},
				{ key: 'summary', title: placements.summary, hosts: [] },
				...sidebars.map((panel) => ({
					key: panel.id || 'custom-fields',
					location: 'sidebar',
					panel,
				})),
				...publishTabs.map(({ name, title: tabTitle }) => ({
					key: name,
					title: tabTitle,
					hosts: hostsAt(name, true),
				})),
			].map(
				({ key, title: placeTitle, hosts, location = key, panel }) => {
					if (panel) {
						const props = sidebarProps(panel);
						const children = panel.id
							? childPanels(group, panel.id)
							: [];
						return {
							key,
							icon: props.icon,
							title: props.title,
							description: [
								placements.sidebar,
								...children.map((child) =>
									decodeEntities(child.title)
								),
							].join(' · '),
							count: fieldCount(
								location,
								panel.legacy ? null : panel
							),
							active:
								openedPlace === key &&
								activeArea === `${plugin}/${props.name}`,
							open: () => {
								setPreview(false);
								setOpenedPlace(key);
								showLocation(location, panel.id);
							},
						};
					}
					const stored = hosts.filter(
						(host) => host.id || host.legacy
					);
					return {
						key,
						icon: placeIcons[key],
						title: placeTitle,
						description:
							key === 'summary'
								? __(
										'Below the status and publish date',
										'lazy-blocks'
									)
								: stored
										.map((host) =>
											host.legacy
												? host.title
												: decodeEntities(host.title)
										)
										.join(' · ') ||
									__('No panels yet', 'lazy-blocks'),
						count: controls.filter(
							(field) => field.location === key
						).length,
						active:
							openedPlace === key &&
							(publishTabs.some(({ name }) => name === key)
								? activeArea === `${plugin}/publish-panels` &&
									publication === key
								: activeArea === 'edit-post/document'),
						open: () => {
							setPreview(false);
							setOpenedPlace(key);
							showLocation(key, stored[0]?.id);
						},
					};
				}
			);

	// The inspector header returns to the place that holds the selection.
	let back = null;
	if (selected && !preview) {
		const panel = panelById(selected.field_group_panel_id);
		back = {
			label: panel
				? decodeEntities(panel.title)
				: placeLabel(selected.location),
			onClick: () => returnToField(selected),
		};
	} else if (selectedPanel && !preview) {
		const parent = panelById(selectedPanel.parent);
		back = {
			label: decodeEntities(
				(parent || selectedPanel).location === 'sidebar'
					? (parent || selectedPanel).title
					: placements[selectedPanel.location]
			),
			onClick: () => returnToPanel(selectedPanel, selection.isNew),
		};
	}

	// Opens a place and its type picker for a new field.
	function addFieldTo(location, panel) {
		setPreview(false);
		showLocation(location, panel?.id);
		const scope = panel?.id
			? `[data-panel-id="${CSS.escape(panel.id)}"]`
			: ':not([data-panel-id])';
		let frames = 20;
		function attempt() {
			const button = document.querySelector(
				`.lzb-field-group-placement[data-location="${location}"]${scope} .lzb-block-builder-inspector-appender`
			);
			if (button) {
				button.scrollIntoView({ block: 'nearest' });
				button.click();
			} else if (--frames > 0) requestAnimationFrame(attempt);
		}
		requestAnimationFrame(attempt);
	}

	function hostTitle(host) {
		return host.legacy ? host.title : decodeEntities(host.title);
	}

	const addTargets = codeConflict
		? []
		: [
				...hostsAt('document', true).map((host) => ({
					location: 'document',
					host,
					label: `${placements.document} · ${hostTitle(host)}`,
					icon: placeIcons.document,
				})),
				{
					location: 'summary',
					host: null,
					label: placements.summary,
					icon: placeIcons.summary,
				},
				...sidebars.flatMap((sidebar) => {
					const props = sidebarProps(sidebar);
					return [
						{
							location: 'sidebar',
							host: sidebar,
							label: props.title,
							icon: props.icon,
						},
						...(sidebar.id
							? childPanels(group, sidebar.id)
							: []
						).map((child) => ({
							location: 'sidebar',
							host: child,
							label: `${props.title} · ${hostTitle(child)}`,
							icon: props.icon,
						})),
					];
				}),
				...publishTabs.flatMap(({ name, title: tabTitle }) =>
					hostsAt(name, true).map((host) => ({
						location: name,
						host,
						label: `${tabTitle} · ${hostTitle(host)}`,
						icon: placeIcons[name],
					}))
				),
			].map(({ location, host, label: targetLabel, icon }, index) => ({
				key: `${location}-${host?.id || index}`,
				label: targetLabel,
				icon,
				open: () => addFieldTo(location, host?.legacy ? null : host),
			}));

	return (
		<>
			<GroupCanvas
				title={title}
				onTitle={(nextTitle) => updateGroup({}, nextTitle)}
				group={group}
				postTypes={postTypes}
				onPostType={(type, checked) =>
					updateGroup({
						post_types: checked
							? [...group.post_types, type]
							: group.post_types.filter((item) => item !== type),
					})
				}
				preview={preview}
				onPreview={setPreview}
				places={places}
				onAddSidebar={preview ? null : addSidebar}
				targets={addTargets}
				readOnly={codeConflict}
				error={error}
			/>
			{!codeConflict && (
				<>
					{/* Gutenberg closes a mobile sidebar if it first mounts active. Sidebars
					    that come and go mount after it, so it keeps its state. */}
					<PluginSidebar
						name="control"
						title={controlTitle}
						isPinnable={false}
						className="lzb-field-group-inspector"
						header={
							back && (
								<InspectorBack
									buttonRef={backButton}
									onClick={back.onClick}
									onKeyDown={(event) => {
										if (event.key === 'Escape') {
											event.stopPropagation();
											back.onClick();
										}
									}}
								>
									{back.label}
								</InspectorBack>
							)
						}
					>
						{selected && !preview && (
							<Settings
								key={selected.id}
								id={selected.id}
								group={group}
								field={selected}
								locked={locked}
								onChange={updateField}
								autoFocus={selection.isNew}
								returnToField={() => returnToField(selected)}
								destinations={destinations}
								backButton={backButton}
							/>
						)}
						{selectedPanel && !preview && (
							<PanelSettings
								key={selectedPanel.id}
								panel={selectedPanel}
								destinations={placementOptions(selectedPanel)}
								autoFocus={selection.isNew}
								backButton={backButton}
								onChange={(changes) =>
									updatePanel(selectedPanel.id, changes)
								}
								onPlace={({ location, parent }) =>
									updateGroup((latest) =>
										placePanel(
											latest,
											selectedPanel.id,
											location,
											parent
										)
									)
								}
								returnToPanel={() =>
									returnToPanel(
										selectedPanel,
										selection.isNew
									)
								}
							/>
						)}
					</PluginSidebar>
					{(!preview ||
						publishTabs.some(
							({ name }) => publishHosts[name].length
						)) && (
						<>
							<PluginSidebarMoreMenuItem
								target="publish-panels"
								icon={scheduled}
							>
								{publicationPanels}
							</PluginSidebarMoreMenuItem>
							<PluginSidebar
								name="publish-panels"
								title={publicationPanels}
								icon={scheduled}
								className="lzb-field-group-publication-sidebar"
							>
								<BuilderTabs
									active={publication}
									label={publicationPanels}
									onSelect={setPublication}
									tabs={publishTabs}
								>
									{({ name }) => (
										<>
											{publishHosts[name].map((panel) => (
												<PanelBody
													key={panel.id || 'new'}
													initialOpen
													title={panelTitle(panel)}
													icon={panelIcon(
														panel.legacy
															? 'plugins'
															: panel.icon
													)}
												>
													{placementContent(
														name,
														panel
													)}
												</PanelBody>
											))}
											{!preview && (
												<AddPanel
													onAdd={() =>
														appendNewPanel(name)
													}
												/>
											)}
										</>
									)}
								</BuilderTabs>
							</PluginSidebar>
						</>
					)}
					{(!preview || hasFields('summary')) && (
						<PluginPostStatusInfo className="lzb-field-group-summary">
							{placementContent('summary')}
						</PluginPostStatusInfo>
					)}
					{documentHosts.map((panel, index) => (
						<PluginDocumentSettingPanel
							// Positional keys keep a stored draft in its slot.
							key={index}
							name={documentPanelName(panel)}
							title={panelTitle(panel)}
						>
							{placementContent('document', panel)}
						</PluginDocumentSettingPanel>
					))}
					{!preview && (
						<PluginDocumentSettingPanel
							// A new key after each added panel keeps this button last.
							key={`add-${documentHosts.length}`}
							name="add-panel"
							className="lzb-field-group-add-panel-host"
						>
							<AddPanel
								onAdd={() => appendNewPanel('document')}
							/>
						</PluginDocumentSettingPanel>
					)}
					{sidebars.map((panel, index) => {
						const children = panel.id
							? childPanels(group, panel.id)
							: [];
						const shown = preview
							? children.filter((child) => isVisible(child))
							: children;
						return (
							<ConditionalPluginSidebar
								// Reordered sidebars remount to take their new toolbar slots.
								key={`${sidebarOrder}:${index}`}
								{...sidebarProps(panel)}
								visible={isVisible(panel)}
							>
								{headerActions(panel, sidebarHeader)}
								{(!preview ||
									hasFields('sidebar', panel.id || null)) && (
									<PanelBody>
										{placementContent('sidebar', panel)}
									</PanelBody>
								)}
								{shown.map((child) => (
									<PanelBody
										key={child.id}
										initialOpen
										title={panelTitle(child)}
										icon={chosenIcon(child.icon)}
									>
										{placementContent('sidebar', child)}
									</PanelBody>
								))}
								{!preview && (
									<AddPanel
										onAdd={() =>
											appendNewPanel(
												'sidebar',
												storePanel(panel)
											)
										}
									/>
								)}
							</ConditionalPluginSidebar>
						);
					})}
					{!preview && (
						// Registers again after the sidebars so it stays after them.
						<AddSidebarButton
							key={sidebarOrder}
							onAdd={addSidebar}
						/>
					)}
					{moveDialog && (
						<MoveControl
							fields={movableFields(moveDialog.panel)}
							onClose={() => {
								setMoveDialog(null);
								requestAnimationFrame(() =>
									focusPanelMenu(
										moveDialog.panel.location,
										moveDialog.panel.id
									)
								);
							}}
							onMove={(id) => moveIntoPanel(id, moveDialog.panel)}
						/>
					)}
				</>
			)}
		</>
	);
}
