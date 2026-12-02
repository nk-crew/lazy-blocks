import { arrayMove } from '@dnd-kit/sortable';
import {
	Button,
	CheckboxControl,
	MenuGroup,
	MenuItem,
	Notice,
	PanelBody,
	SelectControl,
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
import { __, sprintf } from '@wordpress/i18n';
import { v4 as uuid } from 'uuid';
import InspectorBack from '../block-builder/block/inspector-back';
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
import getCheckedDefault from '../utils/get-checked-default';
import getControlTypeData from '../utils/get-control-type-data';
import GroupFields, { renderableFields } from './fields';
import {
	PluginDocumentSettingPanel,
	PluginPostStatusInfo,
	PluginSidebar,
	PluginSidebarMoreMenuItem,
} from './slots';

const {
	catalog,
	codeConflict,
	definition,
	error,
	metaKey,
	placements,
	postTypes,
	schemas,
} = window.lazyblocksFieldGroups;

const customFields = __('Custom Fields', 'lazy-blocks');
const publicationPanels = __('Publish panels', 'lazy-blocks');
const controlTitle = __('Control', 'lazy-blocks');
const documentPanel = 'lazyblocks-field-groups/document';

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
				<h1>{__('A Field Guide to Tides', 'lazy-blocks')}</h1>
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
	onDelete,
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
	const locationSettings = (
		<PanelBody>
			<SelectControl
				label={__('Placement', 'lazy-blocks')}
				options={Object.entries(placements).map(([value, label]) => ({
					value,
					label,
					disabled:
						!typePlacements?.includes(value) ||
						(value === 'summary' && field.multiple === 'true'),
				}))}
				value={field.location}
				onChange={(location) => onChange({ location })}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
		</PanelBody>
	);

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
			<div className="lzb-field-group-inspector-navigation">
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
						locationLabel={placements[field.location]}
						locationSettings={locationSettings}
					/>
					<PanelBody
						title={__('Storage', 'lazy-blocks')}
						initialOpen={!locked}
					>
						<ToggleControl
							label={__(
								'Connect to an existing registered key',
								'lazy-blocks'
							)}
							checked={field.existing_meta === true}
							onChange={(existing_meta) =>
								onChange({ existing_meta })
							}
							__nextHasNoMarginBottom
							help={
								field.existing_meta
									? __(
											'The existing key must expose the same value type through REST.',
											'lazy-blocks'
										)
									: __(
											'A new key can be read through the REST API when the post is public.',
											'lazy-blocks'
										)
							}
						/>
					</PanelBody>
					<PanelBody>
						<Button
							variant="tertiary"
							isDestructive
							onClick={onDelete}
						>
							{__('Remove control', 'lazy-blocks')}
						</Button>
					</PanelBody>
				</>
			) : (
				<PanelBody>
					<Notice status="warning" isDismissible={false}>
						{__(
							'This control is unavailable in your current edition of Lazy Blocks. Its definition is saved.',
							'lazy-blocks'
						)}
					</Notice>
				</PanelBody>
			)}
		</div>
	);
}

function ControlList({ controls, location, onSelect, onMove, onAdd }) {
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
								preview={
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
				onAdd={(type) => onAdd(location, type)}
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
	} = useDispatch('core/editor');
	const { toggleEditorPanelOpened: toggleLegacyPanel } =
		useDispatch('core/edit-post');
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

	const group = data
		? JSON.parse(data)
		: {
				id: groupId,
				version: 1,
				title,
				active: false,
				post_types: ['post'],
				controls: [],
			};
	const controls = group.controls;
	const selected = controls.find(({ id }) => id === selectedId);
	const locked = persisted
		? JSON.parse(persisted).controls.some(({ id }) => id === selectedId)
		: false;
	const label = title || placements.document;

	useEffect(() => {
		if (editorOpened.current) return;
		editorOpened.current = true;
		if (window.innerWidth > 782) {
			enableComplementaryArea('core', 'edit-post/document');
		}
	}, [enableComplementaryArea]);
	useEffect(() => {
		if (!codeConflict) return;
		lockPostSaving('lzb-php-field-group');
		return () => unlockPostSaving('lzb-php-field-group');
	}, [lockPostSaving, unlockPostSaving]);

	function updateGroup(changes, nextTitle = title) {
		editPost({
			meta: {
				[metaKey]: JSON.stringify({
					...group,
					...changes,
					title: nextTitle,
				}),
			},
			...(nextTitle !== title ? { title: nextTitle } : {}),
		});
	}

	function openControl(id, isNew = false) {
		setSelectedId(id);
		setNewId(isNew ? id : null);
		enableComplementaryArea('core', 'lazyblocks-field-groups/control');
	}

	function addControl(location, type) {
		const id = uuid();
		const field = getNewControlData(type, controls, { id, location });
		markNewControl(id);
		updateGroup({ controls: [...controls, field] });
		openControl(id, true);
	}

	function move(location, id, otherId) {
		const fields = controls.filter((field) => field.location === location);
		const next = arrayMove(
			fields,
			fields.findIndex((field) => field.id === id),
			fields.findIndex((field) => field.id === otherId)
		);
		let index = 0;
		updateGroup({
			controls: controls.map((field) =>
				field.location === location ? next[index++] : field
			),
		});
	}

	function returnToField(field, removed = false) {
		let area = 'edit-post/document';
		if (field.location === 'sidebar') {
			area = 'lazyblocks-field-groups/custom-fields';
		} else if (['pre_publish', 'post_publish'].includes(field.location)) {
			area = 'lazyblocks-field-groups/publish-panels';
		}
		setSelectedId(null);
		setNewId(null);
		enableComplementaryArea('core', area);
		if (
			field.location === 'document' &&
			getPanelSettings().isEditorPanelOpened?.(documentPanel) === false
		) {
			toggleDocumentPanel(documentPanel);
		}
		requestAnimationFrame(() => {
			const placement = document.querySelector(
				`.lzb-field-group-placement[data-location="${field.location}"]`
			);
			const button = placement?.querySelector(
				removed
					? '.lzb-block-builder-inspector-appender'
					: `[data-control-id="${CSS.escape(field.id)}"] .lzb-block-builder-controls-item-label`
			);
			button?.scrollIntoView({ block: 'nearest' });
			button?.focus({ preventScroll: true });
		});
	}

	function updateField(changes) {
		const update =
			changes.type && changes.type !== selected.type
				? {
						...getControlTypeData(changes.type).attributes,
						id: selected.id,
						name: selected.name,
						label: selected.label,
						help: selected.help,
						location: selected.location,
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

	function placementContent(location) {
		const fields = controls.filter((field) => field.location === location);

		if (preview) {
			const available = controls.filter((field) => catalog[field.type]);
			const values = Object.fromEntries(
				available.map((field) => [
					field.name,
					Object.hasOwn(sample, field.id)
						? sample[field.id]
						: previewDefault(field),
				])
			);
			return (
				<GroupFields
					group={{ ...group, controls: available }}
					fields={fields.filter((field) => catalog[field.type])}
					values={values}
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
				onSelect={(id) => openControl(id)}
				onMove={(id, otherId) => move(location, id, otherId)}
				onAdd={addControl}
			/>
		);
	}

	function locationExists(location) {
		return (
			!preview ||
			controls.some(
				(field) => field.location === location && catalog[field.type]
			)
		);
	}

	return (
		<>
			<PostExample />
			<PluginDocumentSettingPanel
				name="field-group"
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
					{locationExists('summary') && (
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
					{locationExists('sidebar') && (
						<>
							<PluginSidebarMoreMenuItem
								target="custom-fields"
								icon="feedback"
							>
								{customFields}
							</PluginSidebarMoreMenuItem>
							<PluginSidebar
								name="custom-fields"
								className="lzb-field-group-custom-fields"
								title={customFields}
								icon="feedback"
							>
								<PanelBody title={label}>
									{placementContent('sidebar')}
								</PanelBody>
							</PluginSidebar>
						</>
					)}
					{(locationExists('pre_publish') ||
						locationExists('post_publish')) && (
						<>
							<PluginSidebarMoreMenuItem
								target="publish-panels"
								icon="calendar-alt"
							>
								{publicationPanels}
							</PluginSidebarMoreMenuItem>
							<PluginSidebar
								name="publish-panels"
								title={publicationPanels}
								icon="calendar-alt"
							>
								{['pre_publish', 'post_publish']
									.filter(locationExists)
									.map((location) => (
										<PanelBody
											key={location}
											title={placements[location]}
											initialOpen
										>
											{placementContent(location)}
										</PanelBody>
									))}
							</PluginSidebar>
						</>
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
								onDelete={() => {
									updateGroup({
										controls: controls.filter(
											(field) => field.id !== selectedId
										),
									});
									returnToField(selected, true);
								}}
							/>
						)}
					</PluginSidebar>
				</>
			)}
		</>
	);
}
