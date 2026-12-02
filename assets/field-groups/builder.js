import { arrayMove } from '@dnd-kit/sortable';
import {
	CheckboxControl,
	MenuGroup,
	MenuItem,
	Notice,
	PanelBody,
	RadioControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import {
	createPortal,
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
import SortableControls from '../block-builder/boxes/controls/sortable-controls';
import { ControlSettingsInspector } from '../block-builder/boxes/selected-control-settings';
import { scheduled } from '../components/wordpress-icons';
import getCheckedDefault from '../utils/get-checked-default';
import getControlTypeData from '../utils/get-control-type-data';
import GroupFields, {
	FieldValue,
	renderableFields,
	visibleField,
} from './fields';
import {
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
	canPlace,
	fieldsAt,
	moveField,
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
const sampleTitle = __('A Field Guide to Tides', 'lazy-blocks');
const publishTabs = ['pre_publish', 'post_publish'].map((name) => ({
	name,
	title: placements[name],
}));

function documentPanelName(panel) {
	if (panel.legacy) return 'document';
	return panel.id ? `panel-${panel.id}` : 'panel-new';
}

function sidebarName(location, panelId) {
	if (panelId) return `panel-${panelId}`;
	return location === 'sidebar' ? 'custom-fields' : null;
}

function PostExample() {
	const [canvas, setCanvas] = useState(null);

	useEffect(() => {
		const findCanvas = () => {
			const root = document.querySelector(
				'.editor-visual-editor, .edit-post-visual-editor'
			);
			if (!root) return false;
			setCanvas(root);
			return true;
		};
		if (findCanvas()) return;
		const observer = new MutationObserver(() => {
			if (findCanvas()) observer.disconnect();
		});
		observer.observe(document.body, { childList: true, subtree: true });
		return () => observer.disconnect();
	}, []);

	return (
		canvas &&
		createPortal(
			<article className="lzb-field-group-sample">
				<h1>{sampleTitle}</h1>
				<p>
					{__(
						'A handbook for reading the shoreline, from the first exposed sandbank to the last pool at high tide.',
						'lazy-blocks'
					)}
				</p>
			</article>,
			canvas
		)
	);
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
}) {
	const backButton = useRef(null);
	useLayoutEffect(() => {
		const frame = requestAnimationFrame(() => {
			if (autoFocus) focusControlLabel();
			else backButton.current?.focus();
		});
		return () => cancelAnimationFrame(frame);
	}, [field.id, autoFocus]);

	const typePlacements = catalog[field.type];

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
			<div className="lzb-block-builder-inspector-header">
				<InspectorBack buttonRef={backButton} onClick={returnToField}>
					{__('Back to placement', 'lazy-blocks')}
				</InspectorBack>
			</div>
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
						locationSettings={locationSettings}
					/>
					<PanelBody
						title={__('Storage', 'lazy-blocks')}
						initialOpen={!locked}
					>
						<ToggleControl
							label={__('Use existing meta key', 'lazy-blocks')}
							checked={field.existing_meta === true}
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
				<SortableControls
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
				</SortableControls>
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

export default function Builder() {
	const [groupId] = useState(() => definition?.id || uuid());
	const [selection, setSelection] = useState(null);
	const [preview, setPreview] = useState(false);
	const [sample, setSample] = useState({});
	const [publication, setPublication] = useState('pre_publish');
	const [moveDialog, setMoveDialog] = useState(null);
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

	useEffect(() => {
		if (
			moveDialog?.panel.id &&
			!panels.some(({ id }) => id === moveDialog.panel.id)
		) {
			setMoveDialog(null);
		}
	}, [moveDialog, panels]);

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
					label: placementLabel,
					location,
					panelId: null,
				});
			}
			for (const panel of panelsAt(group, location)) {
				options.push({
					value: `panel:${panel.id}`,
					label: sprintf(
						// translators: 1: editor placement, 2: panel title.
						__('%1$s · %2$s', 'lazy-blocks'),
						placementLabel,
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

	function addControl(location, panel, type) {
		if (type === panelType.name) {
			const id = uuid();
			updateGroup((latest) => ({
				panels: addPanel(
					latest,
					{
						id,
						location,
						title: newPanelTitle(latest, panelType.label),
					},
					panel?.id ?? null
				),
			}));
			openInspector({ type: 'panel', id, isNew: true });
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
			area = `${plugin}/${sidebarName(location, panelId) || 'panel-new'}`;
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
							`.lzb-field-group-placement[data-location="${location}"]:not([data-panel-id]) .lzb-block-builder-inspector-appender`
						) ||
						document.querySelector(
							'.lzb-field-group-definition .components-panel__body-toggle'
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

	function deletePanel(panel) {
		const siblings = panelsAt(group, panel.location);
		const index = siblings.findIndex(({ id }) => id === panel.id);
		const next = siblings[index - 1] || siblings[index + 1];
		updateGroup((latest) => ({ panels: removePanel(latest, panel.id) }));
		if (panel.location === 'sidebar') {
			const name =
				sidebarName('sidebar', next?.id) ||
				(fieldsAt(group, 'sidebar').length
					? 'custom-fields'
					: 'panel-new');
			enableComplementaryArea(sidebarScope, `${plugin}/${name}`);
		}
		focusPanelMenu(panel.location, next?.id);
	}

	function movableFields(panel) {
		return controls.filter(
			(field) =>
				!(
					field.location === panel.location &&
					(field.field_group_panel_id ?? null) === (panel.id ?? null)
				) && canPlace(field, panel.location, catalog)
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
		const empty = !fieldsAt(group, panel.location, panel.id).length;
		return (
			<PanelActions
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

	// Legacy controls without a panel keep their group-titled panel.
	function hostsAt(location, keepHidden = false) {
		const legacy = fieldsAt(group, location).length
			? [{ legacy: true, location, title: label }]
			: [];
		const hosts = [...legacy, ...panelsAt(group, location)];
		if (!hosts.length) {
			hosts.push({
				id: null,
				location,
				title:
					location === 'sidebar'
						? placements.sidebar
						: newPanelTitle(group, panelType.label),
			});
		}
		return preview && !keepHidden
			? hosts.filter((panel) => isVisible(panel))
			: hosts;
	}

	function isVisible(panel) {
		return !preview || hasFields(panel.location, panel.id || null);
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
							(field) => field.id !== id
						),
					}))
				}
				getRemovalFocus={() =>
					document
						.querySelector(
							`.lzb-field-group-panel-anchor[data-location="${location}"]`
						)
						?.closest('.components-panel__body-toggle') ||
					document.querySelector(
						'.lzb-field-group-definition .components-panel__body-toggle'
					)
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
			name: panel.id ? `panel-${panel.id}` : 'panel-new',
			title: decodeEntities(panel.title),
			icon: panelIcon(panel.icon),
		};
	}

	const selectedPanelPlacements = selectedPanel
		? panelLocations
				.filter(
					(location) =>
						location === selectedPanel.location ||
						fieldsAt(
							group,
							selectedPanel.location,
							selectedPanel.id
						).every((field) => canPlace(field, location, catalog))
				)
				.map((location) => ({
					value: location,
					label: placements[location],
				}))
		: [];
	const publishHosts = Object.fromEntries(
		publishTabs.map(({ name }) => [name, hostsAt(name)])
	);

	return (
		<>
			<PostExample />
			<PluginDocumentSettingPanel
				name="field-group"
				className="lzb-field-group-definition"
				title={__('Field group', 'lazy-blocks')}
			>
				<div className="lzb-field-group-settings">
					{!preview && !codeConflict && (
						<>
							<TextControl
								label={__('Title', 'lazy-blocks')}
								value={title}
								onChange={(nextTitle) =>
									updateGroup({}, nextTitle)
								}
								__next40pxDefaultSize
								__nextHasNoMarginBottom
							/>
							<fieldset className="lzb-field-group-post-types">
								<legend>
									{__('Post types', 'lazy-blocks')}
								</legend>
								{[
									...new Set([
										...Object.keys(postTypes),
										...group.post_types,
									]),
								].map((type) => {
									const { label: typeLabel, missing } =
										postTypes[type] || {
											label: type,
											missing: [
												__(
													'Registered post type',
													'lazy-blocks'
												),
											],
										};
									return (
										<CheckboxControl
											key={type}
											label={typeLabel}
											__nextHasNoMarginBottom
											checked={group.post_types.includes(
												type
											)}
											help={
												missing.length
													? sprintf(
															// translators: %s: required post type capabilities.
															__(
																'Unavailable. Requires %s.',
																'lazy-blocks'
															),
															missing.join(', ')
														)
													: undefined
											}
											onChange={(checked) =>
												updateGroup({
													post_types: checked
														? [
																...group.post_types,
																type,
															]
														: group.post_types.filter(
																(item) =>
																	item !==
																	type
															),
												})
											}
										/>
									);
								})}
							</fieldset>
						</>
					)}
					{error && (
						<Notice status="warning" isDismissible={false}>
							{error}
						</Notice>
					)}
					{!codeConflict && (
						<ToggleControl
							label={__('Author preview', 'lazy-blocks')}
							checked={preview}
							onChange={setPreview}
							__nextHasNoMarginBottom
						/>
					)}
				</div>
			</PluginDocumentSettingPanel>
			{!codeConflict && (
				<>
					{/* Gutenberg closes a mobile sidebar if it first mounts active. Sidebars
					    that come and go mount after it, so it keeps its state. */}
					<PluginSidebar
						name="control"
						title={controlTitle}
						isPinnable={false}
						className="lzb-field-group-inspector"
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
							/>
						)}
						{selectedPanel && !preview && (
							<PanelSettings
								key={selectedPanel.id}
								panel={selectedPanel}
								destinations={selectedPanelPlacements}
								autoFocus={selection.isNew}
								onChange={(changes) =>
									updatePanel(selectedPanel.id, changes)
								}
								onPlace={(location) =>
									updateGroup((latest) =>
										placePanel(
											latest,
											selectedPanel.id,
											location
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
									{({ name }) =>
										publishHosts[name].map((panel) => (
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
												{placementContent(name, panel)}
											</PanelBody>
										))
									}
								</BuilderTabs>
							</PluginSidebar>
						</>
					)}
					{(!preview || hasFields('summary')) && (
						<PluginPostStatusInfo className="lzb-field-group-summary">
							{placementContent('summary')}
						</PluginPostStatusInfo>
					)}
					{hostsAt('document').map((panel, index) => (
						<PluginDocumentSettingPanel
							// Positional keys keep a stored draft in its slot.
							key={index}
							name={documentPanelName(panel)}
							title={panelTitle(panel)}
						>
							{placementContent('document', panel)}
						</PluginDocumentSettingPanel>
					))}
					{hostsAt('sidebar', true).map((panel, index) => {
						const props = sidebarProps(panel);
						return (
							<ConditionalPluginSidebar
								// Positional keys keep a stored draft in its toolbar slot.
								key={index}
								{...props}
								visible={isVisible(panel)}
							>
								{headerActions(panel, sidebarHeader)}
								<PanelBody>
									{placementContent('sidebar', panel)}
								</PanelBody>
							</ConditionalPluginSidebar>
						);
					})}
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
