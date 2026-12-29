import { select, useDispatch, useSelect } from '@wordpress/data';
import * as editPost from '@wordpress/edit-post';
import * as editor from '@wordpress/editor';
import { useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export const pluginName = 'lazyblocks-field-groups';

export const PluginDocumentSettingPanel =
	editor.PluginDocumentSettingPanel || editPost.PluginDocumentSettingPanel;
export const PluginPostStatusInfo =
	editor.PluginPostStatusInfo || editPost.PluginPostStatusInfo;
export const PluginSidebar = editor.PluginSidebar || editPost.PluginSidebar;
export const sidebarScope = editor.PluginSidebar ? 'core' : 'core/edit-post';
export const PluginSidebarMoreMenuItem =
	editor.PluginSidebarMoreMenuItem || editPost.PluginSidebarMoreMenuItem;
export const PluginPrePublishPanel =
	editor.PluginPrePublishPanel || editPost.PluginPrePublishPanel;
export const PluginPostPublishPanel =
	editor.PluginPostPublishPanel || editPost.PluginPostPublishPanel;

export function ConditionalPluginSidebar({
	visible = true,
	children,
	...props
}) {
	const { name, title, icon } = props;
	const identifier = `${pluginName}/${name}`;
	const active = useSelect(
		(select) =>
			select('core/interface').getActiveComplementaryArea(
				sidebarScope
			) === identifier,
		[identifier]
	);
	const { disableComplementaryArea, enableComplementaryArea } =
		useDispatch('core/interface');
	const content = useRef(null);
	const previous = useRef(identifier);

	// A stored or undone draft keeps its slot under a new name and stays open.
	useLayoutEffect(() => {
		const before = previous.current;
		previous.current = identifier;
		if (
			before !== identifier &&
			select('core/interface').getActiveComplementaryArea(
				sidebarScope
			) === before
		) {
			enableComplementaryArea(sidebarScope, identifier);
		}
	}, [enableComplementaryArea, identifier]);

	useLayoutEffect(() => {
		if (visible || !active) return;
		const sidebar = content.current?.closest(
			'.editor-sidebar, .edit-post-sidebar'
		);
		const hadFocus = sidebar?.contains(document.activeElement);
		disableComplementaryArea(sidebarScope);
		if (hadFocus) {
			requestAnimationFrame(() => {
				const settings = `button[aria-label="${CSS.escape(__('Settings'))}"]`;
				document
					.querySelector(
						`.editor-header ${settings}, .edit-post-header ${settings}`
					)
					?.focus();
			});
		}
	}, [active, disableComplementaryArea, visible]);

	if (!visible && !active) return null;
	return (
		<>
			{visible && (
				<PluginSidebarMoreMenuItem target={name} icon={icon}>
					{title}
				</PluginSidebarMoreMenuItem>
			)}
			<PluginSidebar {...props} className="lzb-field-group-sidebar">
				<div ref={content}>{children}</div>
			</PluginSidebar>
		</>
	);
}
