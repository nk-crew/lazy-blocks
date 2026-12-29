/**
 * WordPress dependencies.
 */
import { useSelect } from '@wordpress/data';

/**
 * Internal dependencies.
 */
import MediaField from '../../assets/components/media-field';

const ALLOWED_MEDIA_TYPES = ['image'];

export default function ImageControl({
	value,
	previewSize,
	allowInsertFromURL,
	onChange,
}) {
	const items = value && Object.keys(value).length ? [value] : [];
	// WordPress 6.4 puts the ID into the address of its request as it is.
	const id = Number(items[0]?.id) || 0;

	const { record, isLoading } = useSelect(
		(select) => {
			const query = ['postType', 'attachment', id];
			const { getEntityRecord, hasFinishedResolution } = select('core');
			const result = id ? getEntityRecord(...query) : null;

			return {
				record: result,
				isLoading:
					!!id &&
					!result &&
					!hasFinishedResolution('getEntityRecord', query),
			};
		},
		[id]
	);
	const sizes = record?.media_details?.sizes || {};
	// The original may be huge, so it waits until it is known that there is nothing smaller.
	const full = isLoading ? '' : record?.source_url || items[0]?.url;

	function renderPreview(width) {
		// Medium is the default and too small for a wide field.
		const size =
			(previewSize !== 'medium' && sizes[previewSize]) ||
			Object.values(sizes)
				.sort((a, b) => a.width - b.width)
				.find((item) => item.width >= width);
		const url = size?.source_url || full;

		return (
			<div className="lzb-media-field__large">
				{url ? (
					<img
						src={url}
						alt={record?.alt_text || items[0].alt || ''}
					/>
				) : null}
			</div>
		);
	}

	return (
		<MediaField
			type="image"
			items={items}
			thumbnail={
				sizes.thumbnail?.source_url ||
				items[0]?.sizes?.thumbnail?.url ||
				full
			}
			renderPreview={renderPreview}
			allowedTypes={ALLOWED_MEDIA_TYPES}
			accept="image/*"
			onSelect={onChange}
			onSelectURL={allowInsertFromURL ? (url) => onChange({ url }) : null}
			onRemove={() => onChange('')}
		/>
	);
}
