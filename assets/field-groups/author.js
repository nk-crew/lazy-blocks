import { Button, Notice, PanelBody } from '@wordpress/components';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { Fragment, useCallback, useEffect } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import GroupFields, { fieldAddress, visibleField } from './fields';
import { chosenIcon, panelIcon } from './panel-editor';
import { authorPanelName, childPanels, fieldsAt } from './panels.mjs';
import {
	ConditionalPluginSidebar,
	PluginDocumentSettingPanel,
	PluginPostPublishPanel,
	PluginPostStatusInfo,
	PluginPrePublishPanel,
	pluginName,
	sidebarScope,
} from './slots';

const { groups, taxonomy } = window.lazyblocksFieldGroups;
const title = __('Custom Fields', 'lazy-blocks');
const documentLocations = ['document', 'pre_publish', 'post_publish'];

// Publication fields stay editable in Post settings when the publish panel is skipped.
function inDocumentPanel(field) {
	return (
		!!field.field_group_panel_id &&
		documentLocations.includes(field.location)
	);
}

export default function Author() {
	const { postId, postType, meta, savedMeta, terms, error } = useSelect(
		(select) => {
			const editor = select('core/editor');
			const postId = editor.getCurrentPostId();
			const postType = editor.getCurrentPostType();
			const core = select('core');
			return {
				postId,
				postType,
				meta: editor.getEditedPostAttribute('meta') || {},
				savedMeta: editor.getCurrentPost()?.meta || {},
				terms: Object.fromEntries(
					taxonomy.map(({ name, field }) => [
						name,
						editor.getEditedPostAttribute(field) || [],
					])
				),
				error: core.getLastEntitySaveError(
					'postType',
					postType,
					postId
				),
			};
		},
		[]
	);
	const registry = useRegistry();
	const { createErrorNotice, removeNotice } = useDispatch('core/notices');
	const { editEntityRecord } = useDispatch('core');
	const editor = useDispatch('core/editor');
	const editPost = useDispatch('core/edit-post');
	const { enableComplementaryArea } = useDispatch('core/interface');
	const errors =
		error?.code === 'lzb_field_group_required'
			? error.data?.fields || []
			: [];

	function update(key, value) {
		editEntityRecord('postType', postType, postId, {
			meta: { [key]: Number.isNaN(value) ? null : value },
		});
	}

	const focusField = useCallback(
		({ group, id }) => {
			const definition = groups.find((item) => item.id === group);
			const field = definition?.controls.find((item) => item.id === id);
			const panelId =
				field && inDocumentPanel(field)
					? field.field_group_panel_id
					: null;
			const name = `${pluginName}/${authorPanelName(group, panelId)}`;
			const togglePanel =
				editor.toggleEditorPanelOpened ||
				editPost.toggleEditorPanelOpened;
			const enablePanel =
				editor.toggleEditorPanelEnabled ||
				editPost.toggleEditorPanelEnabled;
			const settings = registry.select('core/editor').isEditorPanelEnabled
				? registry.select('core/editor')
				: registry.select('core/edit-post');
			if (settings.isEditorPanelEnabled?.(name) === false)
				enablePanel(name);
			(editor.closePublishSidebar || editPost.closePublishSidebar)?.();
			enableComplementaryArea(sidebarScope, 'edit-post/document');
			if (settings.isEditorPanelOpened?.(name) === false)
				togglePanel(name);
			requestAnimationFrame(() => {
				const target = document.getElementById(
					fieldAddress({ id: group }, { id })
				);
				target?.scrollIntoView({ block: 'nearest' });
				(
					target?.querySelector('input, textarea, select, button') ||
					target
				)?.focus();
			});
		},
		[editor, editPost, enableComplementaryArea, registry]
	);

	useEffect(() => {
		const noticeId = 'lzb-required-custom-fields';
		if (error?.code !== 'lzb_field_group_required') {
			removeNotice(noticeId);
			return;
		}
		createErrorNotice(error.message, {
			id: noticeId,
			actions: (error.data?.fields || []).map((field) => ({
				label: field.label,
				onClick: () => focusField(field),
			})),
		});
	}, [error, createErrorNotice, removeNotice, focusField]);

	function renderFields(group, fields, readOnly = false) {
		return (
			<GroupFields
				group={group}
				fields={fields}
				values={readOnly ? savedMeta : meta}
				terms={terms}
				update={update}
				readOnly={readOnly}
				errors={
					readOnly
						? []
						: errors.filter((error) => error.group === group.id)
				}
			/>
		);
	}

	function visibleFields(fields, group) {
		return fields.some((field) => visibleField(field, group, meta, terms));
	}

	function documentFields(group, fields) {
		return fields.map((field) => (
			<div id={fieldAddress(group, field)} key={field.id} tabIndex={-1}>
				{renderFields(group, [field])}
			</div>
		));
	}

	const sidebarGroups = groups.filter((group) =>
		visibleFields(fieldsAt(group, 'sidebar'), group)
	);
	const icon = panelIcon('plugins');

	return (
		<>
			{errors.length > 0 && (
				<PluginPostStatusInfo className="lzb-field-group-summary">
					<Notice status="error" isDismissible={false}>
						{__(
							'Open a required field to continue publishing.',
							'lazy-blocks'
						)}
						<ul>
							{errors.map((error) => (
								<li key={error.id}>
									<Button
										variant="link"
										onClick={() => focusField(error)}
									>
										{error.label}
									</Button>
								</li>
							))}
						</ul>
					</Notice>
				</PluginPostStatusInfo>
			)}
			{groups.map((group) => {
				const label = decodeEntities(group.title);
				const summary = fieldsAt(group, 'summary');
				const before = fieldsAt(group, 'pre_publish');
				const after = fieldsAt(group, 'post_publish');
				const fallbackFields = group.controls.filter(
					(field) =>
						!inDocumentPanel(field) &&
						(documentLocations.includes(field.location) ||
							errors.some(
								(error) =>
									error.group === group.id &&
									error.id === field.id
							))
				);
				return (
					<div key={group.id} hidden>
						{fallbackFields.length > 0 && (
							<PluginDocumentSettingPanel
								name={authorPanelName(group.id)}
								className="lzb-field-group-document"
								title={label}
							>
								{documentFields(group, fallbackFields)}
							</PluginDocumentSettingPanel>
						)}
						{(group.panels || []).map((panel) => {
							if (panel.parent) return null;
							const fields = fieldsAt(
								group,
								panel.location,
								panel.id
							);
							const children = childPanels(group, panel.id)
								.map((child) => ({
									child,
									fields: fieldsAt(
										group,
										'sidebar',
										child.id
									),
								}))
								.filter((item) => item.fields.length);
							if (!fields.length && !children.length) return null;
							const name = authorPanelName(group.id, panel.id);
							const panelTitle = decodeEntities(panel.title);
							if (documentLocations.includes(panel.location)) {
								const Publication = {
									pre_publish: PluginPrePublishPanel,
									post_publish: PluginPostPublishPanel,
								}[panel.location];
								return (
									<Fragment key={panel.id}>
										<PluginDocumentSettingPanel
											name={name}
											title={panelTitle}
											className="lzb-field-group-document"
										>
											{documentFields(group, fields)}
										</PluginDocumentSettingPanel>
										{Publication && (
											<Publication
												title={panelTitle}
												icon={panelIcon(panel.icon)}
												initialOpen
											>
												{renderFields(
													group,
													fields,
													panel.location ===
														'post_publish'
												)}
											</Publication>
										)}
									</Fragment>
								);
							}
							return (
								<ConditionalPluginSidebar
									key={panel.id}
									name={name}
									title={panelTitle}
									icon={panelIcon(panel.icon)}
									visible={
										visibleFields(fields, group) ||
										children.some((item) =>
											visibleFields(item.fields, group)
										)
									}
								>
									{visibleFields(fields, group) && (
										<PanelBody>
											{renderFields(group, fields)}
										</PanelBody>
									)}
									{children.map(
										({ child, fields: childFields }) =>
											visibleFields(
												childFields,
												group
											) && (
												<PanelBody
													key={child.id}
													title={decodeEntities(
														child.title
													)}
													icon={chosenIcon(
														child.icon
													)}
													initialOpen
												>
													{renderFields(
														group,
														childFields
													)}
												</PanelBody>
											)
									)}
								</ConditionalPluginSidebar>
							);
						})}
						{summary.length > 0 && (
							<PluginPostStatusInfo className="lzb-field-group-summary">
								{renderFields(group, summary)}
							</PluginPostStatusInfo>
						)}
						{before.length > 0 && (
							<PluginPrePublishPanel
								title={label}
								icon={icon}
								initialOpen
							>
								{renderFields(group, before)}
							</PluginPrePublishPanel>
						)}
						{after.length > 0 && (
							<PluginPostPublishPanel
								title={label}
								icon={icon}
								initialOpen
							>
								{renderFields(group, after, true)}
							</PluginPostPublishPanel>
						)}
					</div>
				);
			})}
			<ConditionalPluginSidebar
				name="custom-fields"
				title={title}
				icon={icon}
				visible={sidebarGroups.length > 0}
			>
				{sidebarGroups.map((group) => (
					<PanelBody
						key={group.id}
						title={decodeEntities(group.title)}
						initialOpen
					>
						{renderFields(group, fieldsAt(group, 'sidebar'))}
					</PanelBody>
				))}
			</ConditionalPluginSidebar>
		</>
	);
}
