import * as actions from './actions';

export function* getBlockData() {
	const { post_id: postId, file_block: fileBlock } =
		window.lazyblocksBlockBuilderData;
	if (fileBlock) {
		return;
	}

	const query = `/lazy-blocks/v1/get-block-data/?post_id=${postId}`;
	const data = yield actions.apiFetch({ path: query });

	return actions.setBlockData(data);
}
