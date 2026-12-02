import { arrayMove } from '@dnd-kit/sortable';
import {
	Button,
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
	useCallback,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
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
import { plus, scheduled } from '../components/wordpress-icons';
import getCheckedDefault from '../utils/get-checked-default';
import getControlTypeData from '../utils/get-control-type-data';
import GroupFields, {
	FieldValue,
	renderableFields,
	visibleField,
} from './fields';
import PanelEditor, {
	MoveControl,
	PanelActions,
	panelIcon,
} from './panel-editor';
import { canPlace, fieldsAt, moveField, removePanel } from './panels.mjs';
import PublicationPreview, { sampleTitle } from './publication-preview';
import {
	PluginDocumentSettingPanel,
	PluginPostStatusInfo,
	PluginSidebar,
	PluginSidebarMoreMenuItem,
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
const pluginPanels = __('Plugin panels', 'lazy-blocks');
const publicationPanels = __('Publish panels', 'lazy-blocks');
const controlTitle = __('Control', 'lazy-blocks');
const plugin = 'lazyblocks-field-groups';
const panelLocations = ['document', 'sidebar'];
const documentPanelName = (id) => (id ? `panel-${id}` : 'document');
const publishTabs = ['pre_publish', 'post_publish'].map((name) => ({
	name,
	title: placements[name],
}));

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
				types={allowedTypes(location)}
				onAdd={(type) => onAdd(location, panelId, type)}
			/>
		</div>
	);
}

export default function Builder() {
	const [groupId] = useState(() => definition?.id || uuid());
	const [selectedId, setSelectedId] = useState(null);
	const [newId, setNewId] = useState(null);
	const [preview, setPreview] = useState(false);
	const [sample, setSample] = useState({});
	const [publication, setPublication] = useState('pre_publish');
	const [panelDialog, setPanelDialog] = useState(null);
	const originalLocation = useRef(null);
	const panelTrigger = useRef(null);
	const closePanelDialog = useCallback((focus = panelTrigger.current) => {
		setPanelDialog(null);
		requestAnimationFrame(() => {
			const target =
				typeof focus === 'string'
					? document.querySelector(focus)
					: focus;
			target?.focus();
		});
	}, []);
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
	const selected = controls.find(({ id }) => id === selectedId);
	const locked = persisted
		? JSON.parse(persisted).controls.some(({ id }) => id === selectedId)
		: false;
	const label = title || placements.document;

	useEffect(() => {
		const panel = panelDialog?.panel;
		if (panel?.id && !group.panels?.some(({ id }) => id === panel.id)) {
			closePanelDialog(`[data-add-panel="${panel.location}"]`);
		}
	}, [closePanelDialog, group.panels, panelDialog]);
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
			for (const panel of panels.filter(
				(item) => item.location === location
			)) {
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

	function updateGroup(changes, nextTitle = title) {
		const current = registry
			.select('core/editor')
			.getEditedPostAttribute('meta')?.[metaKey];
		const latest = current ? JSON.parse(current) : initialGroup;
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

	function openControl(id, isNew = false) {
		const field = controls.find((control) => control.id === id);
		originalLocation.current = !field?.field_group_panel_id
			? field?.location
			: null;
		setSelectedId(id);
		setNewId(isNew ? id : null);
		enableComplementaryArea(sidebarScope, `${plugin}/control`);
	}

	function addControl(location, panelId, type) {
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
		openControl(id, true);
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

	function returnToField(field) {
		const { location, field_group_panel_id: panelId } = field;
		let area = 'edit-post/document';
		if (location === 'sidebar') {
			area = `${plugin}/plugin-panels`;
		} else if (['pre_publish', 'post_publish'].includes(location)) {
			area = `${plugin}/publish-panels`;
			setPublication(location);
		}
		setSelectedId(null);
		setNewId(null);
		originalLocation.current = null;
		enableComplementaryArea(sidebarScope, area);
		if (location === 'document')
			openDocumentPanel(documentPanelName(panelId));
		focusPlacement(location, panelId, field.id);
	}

	function showPanelDialog(panel, mode, trigger) {
		panelTrigger.current = trigger;
		setPanelDialog({ panel, mode });
	}

	function savePanel(panel) {
		const id = panel.id || uuid();
		updateGroup((latest) => ({
			panels: panel.id
				? latest.panels?.map((item) => (item.id === id ? panel : item))
				: [...(latest.panels || []), { ...panel, id }],
		}));
		if (panel.id) {
			closePanelDialog();
			return;
		}
		closePanelDialog(null);
		if (panel.location === 'document')
			openDocumentPanel(documentPanelName(id));
		focusPlacement(panel.location, id);
	}

	function moveIntoPanel(id, panel) {
		updateGroup((latest) => ({
			controls: moveField(latest, id, panel.location, panel.id),
		}));
		closePanelDialog(null);
		focusPlacement(panel.location, panel.id, id);
	}

	function addPanelButton(location) {
		return (
			<Button
				data-add-panel={location}
				variant="secondary"
				icon={plus}
				__next40pxDefaultSize
				onClick={(event) =>
					showPanelDialog(
						{ location, title: '', icon: 'plugins' },
						'settings',
						event.currentTarget
					)
				}
			>
				{location === 'sidebar'
					? __('Add plugin panel', 'lazy-blocks')
					: __('Add panel', 'lazy-blocks')}
			</Button>
		);
	}

	function movableFields(panel) {
		return controls.filter(
			(field) =>
				field.field_group_panel_id !== panel.id &&
				canPlace(field, panel.location, catalog)
		);
	}

	function panelContent(panel) {
		return (
			<>
				{!preview && (
					<PanelActions
						hasFields={movableFields(panel).length > 0}
						onEdit={(trigger) =>
							showPanelDialog(panel, 'settings', trigger)
						}
						onMove={(trigger) =>
							showPanelDialog(panel, 'move', trigger)
						}
					/>
				)}
				{placementContent(panel.location, panel.id)}
			</>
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

	function placementContent(location, panelId = null) {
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
					document.querySelector(`[data-add-panel="${location}"]`) ||
					document.querySelector(
						'.lzb-field-group-definition .components-panel__body-toggle'
					)
				}
				onAdd={addControl}
			/>
		);
	}

	function locationExists(location, panelId = null) {
		return fieldsAt(group, location, panelId).some(
			(field) =>
				!preview ||
				(catalog[field.type] &&
					(location !== 'sidebar' ||
						visibleField(field, previewGroup, previewValues, {})))
		);
	}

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
									const { label, missing } = postTypes[
										type
									] || {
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
											label={label}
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
					{!preview && !codeConflict && addPanelButton('document')}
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
					{(!preview || locationExists('summary')) && (
						<PluginPostStatusInfo className="lzb-field-group-summary">
							{placementContent('summary')}
						</PluginPostStatusInfo>
					)}
					{locationExists('document') && (
						<PluginDocumentSettingPanel
							name="document"
							title={label}
						>
							{placementContent('document')}
						</PluginDocumentSettingPanel>
					)}
					{panels
						.filter(
							({ id, location }) =>
								location === 'document' &&
								(!preview || locationExists(location, id))
						)
						.map((panel) => (
							<PluginDocumentSettingPanel
								key={panel.id}
								name={documentPanelName(panel.id)}
								title={decodeEntities(panel.title)}
							>
								{panelContent(panel)}
							</PluginDocumentSettingPanel>
						))}
					{(!preview || locationExists('sidebar')) && (
						<>
							<PluginSidebarMoreMenuItem
								target="plugin-panels"
								icon={panelIcon('plugins')}
							>
								{preview ? customFields : pluginPanels}
							</PluginSidebarMoreMenuItem>
							<PluginSidebar
								name="plugin-panels"
								className="lzb-field-group-custom-fields"
								title={preview ? customFields : pluginPanels}
								icon={panelIcon('plugins')}
							>
								{locationExists('sidebar') && (
									<PanelBody title={label}>
										{placementContent('sidebar')}
									</PanelBody>
								)}
								{!preview && (
									<>
										{panels
											.filter(
												({ location }) =>
													location === 'sidebar'
											)
											.map((panel) => (
												<PanelBody
													key={panel.id}
													title={decodeEntities(
														panel.title
													)}
													icon={panelIcon(panel.icon)}
												>
													{panelContent(panel)}
												</PanelBody>
											))}
										<PanelBody>
											{addPanelButton('sidebar')}
										</PanelBody>
									</>
								)}
							</PluginSidebar>
						</>
					)}
					{preview &&
						panels
							.filter(
								({ id, location }) =>
									location === 'sidebar' &&
									locationExists(location, id)
							)
							.map((panel) => (
								<div key={panel.id} hidden>
									<PluginSidebarMoreMenuItem
										target={`panel-${panel.id}`}
										icon={panelIcon(panel.icon)}
									>
										{decodeEntities(panel.title)}
									</PluginSidebarMoreMenuItem>
									<PluginSidebar
										name={`panel-${panel.id}`}
										title={decodeEntities(panel.title)}
										icon={panelIcon(panel.icon)}
									>
										<PanelBody>
											{panelContent(panel)}
										</PanelBody>
									</PluginSidebar>
								</div>
							))}
					{(!preview ||
						publishTabs.some(({ name }) =>
							locationExists(name)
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
										<PublicationPreview
											after={name === 'post_publish'}
										>
											{(!preview ||
												locationExists(name)) && (
												<PanelBody
													initialOpen
													title={label}
													icon={panelIcon('plugins')}
												>
													{placementContent(name)}
												</PanelBody>
											)}
										</PublicationPreview>
									)}
								</BuilderTabs>
							</PluginSidebar>
						</>
					)}
					{panelDialog?.mode === 'settings' && (
						<PanelEditor
							panel={panelDialog.panel}
							count={
								fieldsAt(
									group,
									panelDialog.panel.location,
									panelDialog.panel.id
								).length
							}
							onSave={savePanel}
							onClose={() => closePanelDialog()}
							onRemove={() => {
								updateGroup((latest) => ({
									panels: removePanel(
										latest,
										panelDialog.panel.id
									),
								}));
								closePanelDialog(
									`[data-add-panel="${panelDialog.panel.location}"]`
								);
							}}
						/>
					)}
					{panelDialog?.mode === 'move' && (
						<MoveControl
							fields={movableFields(panelDialog.panel)}
							onClose={() => closePanelDialog()}
							onMove={(id) =>
								moveIntoPanel(id, panelDialog.panel)
							}
						/>
					)}
					{/* Gutenberg closes a mobile sidebar if it first mounts active. */}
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
								autoFocus={newId === selected.id}
								returnToField={() => returnToField(selected)}
								destinations={destinations}
							/>
						)}
					</PluginSidebar>
				</>
			)}
		</>
	);
}
