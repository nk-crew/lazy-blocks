/**
 * WordPress dependencies.
 */

import apiFetch from '@wordpress/api-fetch';
import { createBlock } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef } from '@wordpress/element';
import { doAction } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

import { fileEditor, hasFileBlockSettingsChanges } from '../file-editor';

export default function UpdateEditor() {
	const {
		isSavingPost,
		isAutosavingPost,
		selectedBlock,
		selectedBlockClientId,
		activeSidebar,
		editorSettings,
		editorMode,
		blocks,
		editorBlocks,
		postId,
		postType,
		blockData,
	} = useSelect((select) => {
		const {
			isSavingPost: checkIsSavingPost,
			isAutosavingPost: checkIsAutosavingPost,
			getCurrentPostId,
			getCurrentPostType,
			getEditorBlocks,
			getEditorSettings,
		} = select('core/editor');

		const { getSelectedBlock, getSelectedBlockClientId, getBlocks } =
			select('core/block-editor');

		// core/editor has getEditorMode since WP 6.5, core/edit-post keeps a deprecated copy.
		const { getEditorMode } = select('core/editor').getEditorMode
			? select('core/editor')
			: select('core/edit-post');

		const { getBlockData } = select('lazy-blocks/block-data');

		return {
			isSavingPost: checkIsSavingPost(),
			isAutosavingPost: checkIsAutosavingPost(),
			selectedBlock: getSelectedBlock(),
			selectedBlockClientId: getSelectedBlockClientId(),
			activeSidebar:
				select('core/interface').getActiveComplementaryArea('core'),
			editorSettings: getEditorSettings(),
			editorMode: getEditorMode(),
			blocks: getBlocks(),
			editorBlocks: getEditorBlocks(),
			postId: getCurrentPostId(),
			postType: getCurrentPostType(),
			blockData: getBlockData(),
		};
	}, []);

	const { selectBlock } = useDispatch('core/block-editor');
	const { enableComplementaryArea } = useDispatch('core/interface');
	const { editEntityRecord } = useDispatch('core');
	const editorDispatch = useDispatch('core/editor');
	const editPostDispatch = useDispatch('core/edit-post');
	const { editPost, lockPostSaving, lockPostAutosaving } = editorDispatch;

	const switchEditorMode =
		editorDispatch.switchEditorMode || editPostDispatch.switchEditorMode;
	const { createErrorNotice, createWarningNotice, removeNotice } =
		useDispatch('core/notices');
	useEffect(() => {
		if (fileEditor) {
			lockPostAutosaving('lazy-blocks-file');
			if (!fileEditor.bundle.can_write) {
				lockPostSaving('lazy-blocks-file');
				createErrorNotice(
					fileEditor.bundle.read_only_message ||
						__('This block folder is read-only.', 'lazy-blocks'),
					{
						id: 'lazy-blocks-file-read-only',
						isDismissible: false,
					}
				);
			}
		}
	}, [createErrorNotice, lockPostSaving, lockPostAutosaving]);

	/**
	 * Force change gutenberg edit mode to Visual.
	 */
	useEffect(() => {
		if (editorSettings.richEditingEnabled && editorMode === 'text') {
			switchEditorMode('visual');
		}
	}, [editorSettings, editorMode, switchEditorMode]);

	/**
	 * Add default block to post if doesn't exist.
	 */
	const wasMainBlockSelected = useRef(false);
	useEffect(() => {
		const isValidList =
			editorBlocks.length === 1 &&
			editorBlocks[0] &&
			editorBlocks[0].name === 'lzb-block-builder/main';

		if (!isValidList) {
			wasMainBlockSelected.current = false;
			editEntityRecord(
				'postType',
				postType,
				postId,
				{ blocks: [createBlock('lzb-block-builder/main')] },
				{ undoIgnore: true }
			);
		}
	}, [editorBlocks, postType, postId, editEntityRecord]);

	useEffect(() => {
		const showingDocumentSidebar = activeSidebar === 'edit-post/document';
		const showingSettings =
			showingDocumentSidebar || activeSidebar === 'edit-post/block';
		const builder = blocks.find(
			({ name }) => name === 'lzb-block-builder/main'
		);
		if (!builder) return;

		if (selectedBlock?.name !== builder.name) {
			if (
				wasMainBlockSelected.current &&
				!selectedBlockClientId &&
				!showingSettings
			)
				return;
			// A null initial position keeps focus in the code editor or content.
			selectBlock(builder.clientId, null);
		}
		wasMainBlockSelected.current = true;

		if (showingDocumentSidebar) {
			enableComplementaryArea('core', 'edit-post/block');
		}
	}, [
		activeSidebar,
		blocks,
		enableComplementaryArea,
		selectedBlock,
		selectedBlockClientId,
		selectBlock,
	]);

	/**
	 * Check if post meta data edited and allow to update the post.
	 */
	const defaultBlockData = useRef(false);
	const editorRefreshTimeout = useRef(false);
	useEffect(() => {
		if (!blockData || !Object.keys(blockData).length) {
			return;
		}

		if (fileEditor) {
			if (
				!isSavingPost &&
				fileEditor.bundle.can_write &&
				hasFileBlockSettingsChanges(blockData)
			) {
				editPost({ edited: new Date() }, { undoIgnore: true });
			}
			return;
		}

		if (isSavingPost || isAutosavingPost || !defaultBlockData.current) {
			defaultBlockData.current = JSON.stringify(blockData);
			return;
		}

		clearTimeout(editorRefreshTimeout.current);
		editorRefreshTimeout.current = setTimeout(() => {
			if (defaultBlockData.current !== JSON.stringify(blockData)) {
				editPost({ edited: new Date() }, { undoIgnore: true });
			}
		}, 150);
	}, [isSavingPost, isAutosavingPost, blockData, editPost]);

	/**
	 * Save meta data on post save.
	 */
	const wasSavingPost = useRef(false);
	const wasAutosavingPost = useRef(false);
	const lastSaveRequest = useRef(0);
	useEffect(() => {
		const shouldUpdate =
			wasSavingPost.current &&
			!isSavingPost &&
			!wasAutosavingPost.current;

		// Save current state for next inspection.
		wasSavingPost.current = isSavingPost;
		wasAutosavingPost.current = isAutosavingPost;

		if (shouldUpdate && !fileEditor) {
			lastSaveRequest.current += 1;
			const saveRequest = lastSaveRequest.current;

			apiFetch({
				path: '/lazy-blocks/v1/update-block-data/',
				method: 'POST',
				data: {
					data: blockData,
					post_id: postId,
				},
			})
				.then((response) => {
					// An older request must not hide the error of a newer one.
					if (saveRequest === lastSaveRequest.current) {
						removeNotice('lzb-update-block-data');
						if (response?.warning) {
							createWarningNotice(response.warning, {
								id: 'lzb-update-block-code',
								isDismissible: true,
							});
						} else {
							removeNotice('lzb-update-block-code');
						}
					}
				})
				.catch((response) => {
					if (saveRequest !== lastSaveRequest.current) {
						return;
					}

					// A post save in progress sends the settings again when it ends.
					if (!wasSavingPost.current || wasAutosavingPost.current) {
						editPost({ edited: new Date() }, { undoIgnore: true });
					}

					createErrorNotice(
						response?.message ||
							__(
								'Block settings could not be saved.',
								'lazy-blocks'
							),
						{
							id: 'lzb-update-block-data',
							isDismissible: true,
						}
					);
				});
		}

		doAction('lzb.constructor.post-change', {
			isSavingPost,
			isAutosavingPost,
			shouldUpdate: shouldUpdate && !fileEditor,
			blockData,
			postId,
		});
	}, [
		isSavingPost,
		isAutosavingPost,
		postId,
		blockData,
		editPost,
		createErrorNotice,
		createWarningNotice,
		removeNotice,
	]);

	return null;
}

registerPlugin('lazy-blocks-block-builder', {
	render: UpdateEditor,
});
