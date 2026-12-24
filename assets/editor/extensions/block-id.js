/**
 * External dependencies.
 */

import { getBlockType } from '@wordpress/blocks';
import { createHigherOrderComponent, useThrottle } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useRef } from '@wordpress/element';
/**
 * WordPress dependencies.
 */
import { addFilter } from '@wordpress/hooks';
import shorthash from 'shorthash';

// Blocks that show content stored elsewhere, so that every copy of one shows
// the same stored blocks under client ids of its own.
const SHARED_CONTENT_BLOCKS = ['core/block', 'core/template-part'];

// Client ids of the blocks that already checked their ID.
const mountedBlocks = new Set();

/**
 * The synced pattern or template part a block is stored in.
 *
 * @param {Object} blockEditor Selectors of the block editor store.
 * @param {string} clientId    Block client id.
 *
 * @return {Object|null} Key of the stored content, the block that shows it and
 *                       the name of that block.
 */
function getSharedContent(blockEditor, clientId) {
	const [copy] = blockEditor.getBlockParentsByBlockName(
		clientId,
		SHARED_CONTENT_BLOCKS,
		true
	);

	if (!copy) {
		return null;
	}

	const { ref, slug, theme } = blockEditor.getBlockAttributes(copy);

	return {
		key: ref ? `${ref}` : `${theme}//${slug}`,
		copy,
		name: blockEditor.getBlockName(copy),
	};
}

/**
 * Check if the ID belongs to another block. The same block in another copy of
 * a synced pattern or a template part is not another one, it shares the ID.
 *
 * Of two blocks that appear together, the second one is the duplicate.
 *
 * @param {Object} blockEditor Selectors of the block editor store.
 * @param {string} clientId    Block client id.
 * @param {string} blockId     ID of the block.
 *
 * @return {boolean} Whether the block needs an ID of its own.
 */
function isDuplicateID(blockEditor, clientId, blockId) {
	const shared = getSharedContent(blockEditor, clientId);

	const ids = blockEditor.getClientIdsWithDescendants();
	const index = ids.indexOf(clientId);

	return ids.some((otherId, otherIndex) => {
		if (
			otherId === clientId ||
			(otherIndex > index && !mountedBlocks.has(otherId)) ||
			blockEditor.getBlockAttributes(otherId)?.blockId !== blockId
		) {
			return false;
		}

		const other = getSharedContent(blockEditor, otherId);

		if (shared && shared.key === other?.key) {
			return shared.copy === other.copy;
		}

		// The editor saves no change made inside a synced pattern on a page,
		// so a new ID there would only differ from the published one.
		return shared?.name !== 'core/block';
	});
}

function useBlockID(props) {
	const { attributes, clientId, name } = props;
	const blockSettings = getBlockType(name);
	const didMountRef = useRef(false);

	const blockEditor = useSelect('core/block-editor', []);

	const { updateBlockAttributes } = useDispatch('core/block-editor');

	const onUpdate = useCallback(
		(checkDuplicates) => {
			const { blockId } = attributes;

			if (
				!clientId ||
				typeof blockId === 'undefined' ||
				(blockId &&
					// prevent unique ID duplication after block duplicated.
					!(
						checkDuplicates &&
						isDuplicateID(blockEditor, clientId, blockId)
					))
			) {
				return;
			}

			const ID = shorthash.unique(clientId);

			if (ID !== blockId) {
				/**
				 * IMPORTANT!
				 * We can't use `setAttributes` here because it is not working correctly
				 * when we duplicate multiple blocks at once. `updateBlockAttributes` resolves this issue.
				 *
				 * @see https://github.com/nk-crew/lazy-blocks/issues/32#issuecomment-2681280713
				 */
				updateBlockAttributes(clientId, {
					blockId: ID,
					blockUniqueClass: `${name.replace('/', '-')}-${ID}`,
				});
			}
		},
		[attributes, clientId, blockEditor, name, updateBlockAttributes]
	);

	const onUpdateThrottle = useThrottle(onUpdate, 60);

	useEffect(() => {
		if (!blockSettings.lazyblock) {
			return;
		}

		// Did update.
		if (didMountRef.current) {
			onUpdateThrottle();

			// Did mount.
		} else {
			didMountRef.current = true;

			onUpdate(true);
		}
	}, [blockSettings, attributes, onUpdate, onUpdateThrottle]);

	useEffect(() => {
		mountedBlocks.add(clientId);

		return () => mountedBlocks.delete(clientId);
	}, [clientId]);
}

/**
 * Override the default edit UI to include a new block inspector control for
 * assigning the custom styles if needed.
 *
 * @param {Function} BlockEdit Original component.
 *
 * @return {string} Wrapped component.
 */
const withBlockId = createHigherOrderComponent(
	(BlockEdit) => (props) => {
		useBlockID(props);

		return <BlockEdit {...props} />;
	},
	'withBlockId'
);

addFilter('editor.BlockEdit', 'lazyblocks/blockId', withBlockId);
