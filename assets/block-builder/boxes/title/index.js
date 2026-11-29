import { TextControl } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import slugify from 'slugify';

export default function TitleSettings(props) {
	const { data, updateData } = props;
	const { slug } = data;

	const { postType } = useSelect((select) => {
		const { getCurrentPostType } = select('core/editor');

		return {
			postType: getCurrentPostType(),
		};
	}, []);

	const [postTitle, setPostTitle] = useEntityProp(
		'postType',
		postType,
		'title'
	);

	function maybeAddSlug() {
		if (slug || !postTitle) {
			return;
		}

		const newSlug = slugify(postTitle, {
			replacement: '-',
			lower: true,
			remove: /[^\w\s$0-9-*+~.$(_)#&|'"!:;@/\\]/g,
		});

		updateData({
			slug: newSlug,
		});
	}

	return (
		<TextControl
			label={__('Title', 'lazy-blocks')}
			value={postTitle || ''}
			onChange={setPostTitle}
			onBlur={maybeAddSlug}
			__nextHasNoMarginBottom
			__next40pxDefaultSize
		/>
	);
}
