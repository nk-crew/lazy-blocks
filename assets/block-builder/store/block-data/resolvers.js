import * as actions from './actions';

export function* getBlockData() {
	const { post_id: postId, file_editor: fileEditor } =
		window.lazyblocksBlockBuilderData;
	if (fileEditor) {
		const { data } = fileEditor.bundle;
		return actions.setBlockData({
			...data,
			controls: { ...data.controls },
			...(fileEditor.themes?.length
				? { theme_destination: fileEditor.themes[0].value }
				: {}),
		});
	}

	const query = `/lazy-blocks/v1/get-block-data/?post_id=${postId}`;
	const data = yield actions.apiFetch({ path: query });

	return actions.setBlockData(data);
}
