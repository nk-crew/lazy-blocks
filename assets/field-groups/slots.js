import * as editPost from '@wordpress/edit-post';
import * as editor from '@wordpress/editor';

export const PluginDocumentSettingPanel =
	editor.PluginDocumentSettingPanel || editPost.PluginDocumentSettingPanel;
export const PluginPostStatusInfo =
	editor.PluginPostStatusInfo || editPost.PluginPostStatusInfo;
export const PluginSidebar = editor.PluginSidebar || editPost.PluginSidebar;
export const PluginSidebarMoreMenuItem =
	editor.PluginSidebarMoreMenuItem || editPost.PluginSidebarMoreMenuItem;
export const PluginPrePublishPanel =
	editor.PluginPrePublishPanel || editPost.PluginPrePublishPanel;
export const PluginPostPublishPanel =
	editor.PluginPostPublishPanel || editPost.PluginPostPublishPanel;
