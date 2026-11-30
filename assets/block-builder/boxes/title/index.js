/**
 * Styles.
 */
import './editor.scss';

import { useEffect, useRef } from '@wordpress/element';
/**
 * WordPress dependencies.
 */
import { __ } from '@wordpress/i18n';
/**
 * External dependencies.
 */
import slugify from 'slugify';

const REGEXP_NEWLINES = /[\r\n]+/g;

export default function TitleSettings(props) {
	const textareaRef = useRef();

	const {
		data,
		updateData,
		title: postTitle,
		onTitleChange: setPostTitle,
	} = props;
	const { slug } = data;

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

	// Set automatic height.
	useEffect(() => {
		if (textareaRef.current) {
			// We need to reset the height momentarily to get the correct scrollHeight for the textarea
			textareaRef.current.style.height = '0px';
			const scrollHeight = textareaRef.current.scrollHeight;

			// We then set the height directly, outside of the render loop
			// Trying to set this with state or a ref will product an incorrect value.
			textareaRef.current.style.height = `${scrollHeight}px`;
		}
	}, [textareaRef, postTitle]);

	return (
		<div className="lzb-block-builder-title">
			<textarea
				ref={textareaRef}
				placeholder={__('Block Name', 'lazy-blocks')}
				value={postTitle}
				onChange={(e) => {
					setPostTitle(e.target.value.replace(REGEXP_NEWLINES, ' '));
				}}
				onBlur={() => maybeAddSlug()}
			/>
		</div>
	);
}
