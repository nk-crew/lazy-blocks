import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import slugify from 'slugify';

export default function useTitleSettings(data, updateData) {
	const postType = useSelect(
		(select) => select('core/editor').getCurrentPostType(),
		[]
	);
	const [title, setTitle] = useEntityProp('postType', postType, 'title');

	function maybeAddSlug() {
		if (data.slug || !title) return;

		updateData({
			slug: slugify(title, {
				replacement: '-',
				lower: true,
				remove: /[^\w\s$0-9-*+~.$(_)#&|'"!:;@/\\]/g,
			}),
		});
	}

	return { title, setTitle, maybeAddSlug };
}
