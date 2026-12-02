import { Button, Notice, PanelBody } from '@wordpress/components';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { useCallback, useEffect } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import GroupFields, { fieldAddress, visibleField } from './fields';
import {
	PluginDocumentSettingPanel,
	PluginPostPublishPanel,
	PluginPostStatusInfo,
	PluginPrePublishPanel,
	PluginSidebar,
	PluginSidebarMoreMenuItem,
} from './slots';

const { groups, taxonomy } = window.lazyblocksFieldGroups;
const title = __('Custom Fields', 'lazy-blocks');
const icon = 'feedback';

function fieldsAt(group, location) {
	return group.controls.filter((field) => field.location === location);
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
			const name = `lazyblocks-field-groups/group-${group}`;
			const togglePanel =
				editor.toggleEditorPanelOpened ||
				editPost.toggleEditorPanelOpened;
			const enablePanel =
				editor.toggleEditorPanelEnabled ||
				editPost.toggleEditorPanelEnabled;
			const openDocumentSidebar =
				editor.openGeneralSidebar || editPost.openGeneralSidebar;
			const settings = registry.select('core/editor').isEditorPanelEnabled
				? registry.select('core/editor')
				: registry.select('core/edit-post');
			if (settings.isEditorPanelEnabled?.(name) === false)
				enablePanel(name);
			(editor.closePublishSidebar || editPost.closePublishSidebar)?.();
			openDocumentSidebar?.('edit-post/document');
			enableComplementaryArea('core', 'edit-post/document');
			requestAnimationFrame(() => {
				const target = document.getElementById(
					fieldAddress({ id: group }, { id })
				);
				if (!target) {
					togglePanel(name);
				}
				requestAnimationFrame(() => {
					const field = document.getElementById(
						fieldAddress({ id: group }, { id })
					);
					field?.scrollIntoView({ block: 'nearest' });
					(
						field?.querySelector(
							'input, textarea, select, button'
						) || field
					)?.focus();
				});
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

	const sidebarGroups = groups.filter((group) =>
		fieldsAt(group, 'sidebar').some((field) =>
			visibleField(field, group, meta, terms)
		)
	);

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
				const documentFields = group.controls.filter(
					(field) =>
						['document', 'pre_publish', 'post_publish'].includes(
							field.location
						) ||
						errors.some(
							(error) =>
								error.group === group.id &&
								error.id === field.id
						)
				);
				return (
					<div key={group.id} hidden>
						{documentFields.length > 0 && (
							<PluginDocumentSettingPanel
								name={`group-${group.id}`}
								className="lzb-field-group-document"
								title={label}
							>
								{documentFields.map((field) => (
									<div
										id={fieldAddress(group, field)}
										key={field.id}
										tabIndex={-1}
									>
										{renderFields(group, [field])}
									</div>
								))}
							</PluginDocumentSettingPanel>
						)}
						{summary.length > 0 && (
							<PluginPostStatusInfo className="lzb-field-group-summary">
								{renderFields(group, summary)}
							</PluginPostStatusInfo>
						)}
						{before.length > 0 && (
							<PluginPrePublishPanel title={label} initialOpen>
								{renderFields(group, before)}
							</PluginPrePublishPanel>
						)}
						{after.length > 0 && (
							<PluginPostPublishPanel title={label} initialOpen>
								{renderFields(group, after, true)}
							</PluginPostPublishPanel>
						)}
					</div>
				);
			})}
			{sidebarGroups.length > 0 && (
				<>
					<PluginSidebarMoreMenuItem
						target="custom-fields"
						icon={icon}
					>
						{title}
					</PluginSidebarMoreMenuItem>
					<PluginSidebar
						name="custom-fields"
						title={title}
						icon={icon}
					>
						{sidebarGroups.map((group) => (
							<PanelBody
								key={group.id}
								title={decodeEntities(group.title)}
								initialOpen
							>
								{renderFields(
									group,
									fieldsAt(group, 'sidebar')
								)}
							</PanelBody>
						))}
					</PluginSidebar>
				</>
			)}
		</>
	);
}
