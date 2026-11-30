import apiFetch from '@wordpress/api-fetch';
import { dispatch, select } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

export const fileEditor = window.lazyblocksBlockBuilderData.file_editor;
let persisted;

function changedFields(data) {
	return Object.fromEntries(
		Object.entries(data).filter(
			([key, value]) =>
				JSON.stringify(value) !== JSON.stringify(persisted[key])
		)
	);
}

export function hasFileBlockSettingsChanges(data) {
	return Object.keys(changedFields(data)).some((key) => key !== 'title');
}

if (fileEditor) {
	const {
		bundle,
		content,
		author,
		id: postId,
		route: postRoute,
	} = fileEditor;
	const autosavesRoute = `${postRoute}/autosaves`;
	const path = `/lazy-blocks/v1/file-blocks/${bundle.data.slug}`;

	// WordPress rebuilds the editor URL from the post ID and drops extra query parameters.
	const editorUrl = new URL(window.location.href);
	const replaceState = window.history.replaceState.bind(window.history);
	window.history.replaceState = (state, title, url) => {
		if (url) {
			const next = new URL(url, editorUrl);
			if (
				next.origin === editorUrl.origin &&
				next.pathname === editorUrl.pathname &&
				next.searchParams.get('post') === String(postId)
			) {
				next.searchParams.set('post_type', 'lazyblocks');
				next.searchParams.set('lazyblocks_file', bundle.data.slug);
				url = next.href;
			}
		}
		return replaceState(state, title, url);
	};

	let revision = bundle.revision;
	persisted = {
		...bundle.data,
		controls: { ...bundle.data.controls },
	};
	const getBlockData = () => select('lazy-blocks/block-data').getBlockData();

	function record() {
		return {
			id: postId,
			type: 'lazyblocks',
			status: 'publish',
			slug: persisted.slug.split('/').pop(),
			title: { raw: persisted.title },
			content: { raw: content, block_version: 1 },
			excerpt: { raw: '' },
			author,
			meta: {},
			_links: {
				'wp:action-publish': [{ href: postRoute }],
			},
		};
	}

	function reply(options, data) {
		return options.parse === false
			? new Response(JSON.stringify(data), {
					headers: {
						'Content-Type': 'application/json',
						Allow: bundle.can_write
							? 'GET, POST, PUT, PATCH'
							: 'GET',
					},
				})
			: data;
	}

	apiFetch.use(async (options, next) => {
		const route = options.path?.split('?')[0];
		if (route === autosavesRoute) {
			return reply(options, []);
		}
		if (route !== postRoute) {
			return next(options);
		}
		if (!options.method || ['GET', 'OPTIONS'].includes(options.method)) {
			return reply(options, record());
		}
		if (
			!['POST', 'PUT', 'PATCH'].includes(options.method) ||
			!bundle.can_write
		) {
			throw {
				message: __('This block folder is read-only.', 'lazy-blocks'),
			};
		}

		const data = getBlockData();
		const changed = {
			...data,
			title: options.data?.title ?? persisted.title,
		};
		const submitted = changedFields(changed);
		if ('code_output_method' in submitted) {
			submitted.code_frontend_html = data.code_frontend_html;
			submitted.code_editor_html = data.code_editor_html;
		}

		if (Object.keys(submitted).length) {
			const saved = await apiFetch({
				path,
				method: 'POST',
				data: { data: submitted, revision },
			});
			revision = saved.revision;
			persisted = { ...saved.data, controls: { ...saved.data.controls } };
			if (getBlockData() === data) {
				dispatch('lazy-blocks/block-data').setBlockData(persisted);
			}
		}

		return reply(options, record());
	});
}
