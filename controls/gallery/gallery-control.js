/**
 * WordPress dependencies.
 */

import { useSelect } from '@wordpress/data';
import { _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import MediaField from '../../assets/components/media-field';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

const ALLOWED_MEDIA_TYPES = ['image'];

// Only the visible images are requested, so this is reached with large preview
// grids only. The REST API limits the `per_page` argument to 100 items.
const MAX_IMAGES_PER_REQUEST = 100;

// The control is just a preview, the gallery itself is edited in the media
// modal, so we render a limited grid and count the rest in the last item.
export const DEFAULT_PREVIEW_ROWS = 4;
export const MAX_PREVIEW_ROWS = 20;
export const MAX_PREVIEW_COLUMNS = 20;

// Used when the columns count is calculated from the control width.
const MIN_COLUMN_WIDTH = 62;
const MIN_AUTO_COLUMNS = 2;
const MAX_AUTO_COLUMNS = 8;

const ITEM_GAP = 10;

// Preview items are tiny, so there is no need to load anything sharper than
// a retina item.
const PREVIEW_PIXEL_RATIO = 2;

/**
 * Parse a setting which limits the preview grid.
 *
 * @param {string|number} value - raw setting value.
 * @param {number}        max   - highest allowed value.
 *
 * @return {number} - sanitized value, 0 when the setting is not set.
 */
function parseLimit(value, max) {
	const parsed = parseInt(value, 10);

	if (Number.isNaN(parsed) || parsed < 1) {
		return 0;
	}

	return Math.min(parsed, max);
}

/**
 * Calculate the number of preview columns which fit the given container width.
 *
 * @param {number} width - container width in pixels.
 *
 * @return {number} - columns count.
 */
function getAutoColumnsCount(width) {
	return Math.min(
		MAX_AUTO_COLUMNS,
		Math.max(
			MIN_AUTO_COLUMNS,
			Math.floor((width + ITEM_GAP) / MIN_COLUMN_WIDTH)
		)
	);
}

/**
 * Find the smallest registered image size which still looks sharp in a preview
 * item, so the control never downloads a full size image.
 *
 * @param {Object} mediaImg - attachment record.
 * @param {number} itemWidth - rendered preview item width in pixels.
 *
 * @return {string} - image URL.
 */
function getPreviewImageUrl(mediaImg, itemWidth) {
	const sizes =
		mediaImg.media_details && mediaImg.media_details.sizes
			? Object.values(mediaImg.media_details.sizes).filter(
					(size) => size && size.source_url && size.width
				)
			: [];

	if (!sizes.length) {
		return mediaImg.source_url;
	}

	const targetWidth = itemWidth * PREVIEW_PIXEL_RATIO;
	const covering = sizes.filter((size) => size.width >= targetWidth);

	const picked = covering.length
		? covering.reduce((a, b) => (a.width < b.width ? a : b))
		: sizes.reduce((a, b) => (a.width > b.width ? a : b));

	return picked.source_url;
}

function GalleryGrid({ images, rows, columns, width }) {
	const limit = columns * rows;
	const hasHidden = images.length > limit;

	// The last item is replaced with the "+N" counter.
	const visible = images.slice(0, hasHidden ? limit - 1 : limit);
	const hiddenCount = images.length - visible.length;
	const itemWidth = (width + ITEM_GAP) / columns - ITEM_GAP;

	// Images may be stored without an ID (added by URL),
	// such images can't be requested from the media library.
	const ids = [...new Set(visible.map((image) => image.id).filter(Boolean))];

	const requests = useSelect(
		(select) => {
			const { getEntityRecords } = select('core');
			const result = [];

			for (let i = 0; i < ids.length; i += MAX_IMAGES_PER_REQUEST) {
				const include = ids.slice(i, i + MAX_IMAGES_PER_REQUEST);

				result.push(
					getEntityRecords('postType', 'attachment', {
						include,
						per_page: include.length,
					})
				);
			}

			return result;
		},
		[ids.join()]
	);
	const records = new Map(
		requests.flatMap((list) => list || []).map((item) => [item.id, item])
	);

	return (
		<span
			className="lzb-gallery-grid"
			style={{ '--lzb-gallery-columns': columns }}
		>
			{visible.map((image) => {
				const record = records.get(image.id);
				const url = record
					? getPreviewImageUrl(record, itemWidth)
					: !image.id && image.url;

				return (
					<span
						className="lzb-gallery-grid__item"
						key={image.id || image.url}
					>
						{url ? <img src={url} alt="" /> : null}
					</span>
				);
			})}
			{hiddenCount > 0 ? (
				<span
					className="lzb-gallery-grid__item"
					dir="ltr"
					title={sprintf(
						/* translators: %d: number of images which are not displayed in the preview. */
						_n(
							'%d more image',
							'%d more images',
							hiddenCount,
							'lazy-blocks'
						),
						hiddenCount
					)}
				>
					+{hiddenCount}
				</span>
			) : null}
		</span>
	);
}

export default function GalleryControl({
	value,
	previewRows,
	previewColumns,
	controlProps,
	onChange,
}) {
	const images = value?.length ? value : [];
	const rows =
		parseLimit(previewRows, MAX_PREVIEW_ROWS) || DEFAULT_PREVIEW_ROWS;

	return (
		<BaseControl {...useBlockControlProps(controlProps)}>
			<MediaField
				type="gallery"
				items={images}
				// Nothing is drawn until the field is measured, which happens before the
				// browser paints. It also keeps the request to the visible images.
				renderPreview={(width) =>
					width ? (
						<GalleryGrid
							images={images}
							rows={rows}
							columns={
								parseLimit(
									previewColumns,
									MAX_PREVIEW_COLUMNS
								) || getAutoColumnsCount(width)
							}
							width={width}
						/>
					) : null
				}
				allowedTypes={ALLOWED_MEDIA_TYPES}
				accept="image/*"
				onSelect={onChange}
				onRemove={() => onChange([])}
			/>
		</BaseControl>
	);
}
