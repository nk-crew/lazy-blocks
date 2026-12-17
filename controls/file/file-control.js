/**
 * Internal dependencies.
 */
import MediaField from '../../assets/components/media-field';

const { allowed_mime_types: wpAllowedMimeTypes } =
	window.lazyblocksBlockBuilderData || window.lazyblocksGutenberg;

export default function FileControl({ value, allowedMimeTypes, onChange }) {
	// Without a choice every type WordPress accepts is allowed.
	const names = (
		allowedMimeTypes?.length
			? allowedMimeTypes
			: Object.keys(wpAllowedMimeTypes)
	).filter((name) => wpAllowedMimeTypes[name]);

	return (
		<MediaField
			type="file"
			items={value && Object.keys(value).length ? [value] : []}
			allowedTypes={names.map((name) => wpAllowedMimeTypes[name])}
			// A name holds extensions, such as `jpg|jpeg|jpe`.
			accept={names
				.flatMap((name) => name.split('|'))
				.map((extension) => `.${extension}`)
				.join(',')}
			onSelect={onChange}
			onRemove={() => onChange('')}
		/>
	);
}
