import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	createRoot,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { BlockBuilder } from './block/edit';

function normalize(response) {
	return {
		...response,
		data: { ...response.data, controls: { ...response.data.controls } },
	};
}

function FileEditor({ slug }) {
	const [bundle, setBundle] = useState(null);
	const [error, setError] = useState(null);
	const [saving, setSaving] = useState(false);
	const [saved, setSaved] = useState(false);
	const builder = useRef(null);
	const { setBlockData, updateBlockData } = useDispatch(
		'lazy-blocks/block-data'
	);
	const data = useSelect(
		(select) => select('lazy-blocks/block-data').getBlockData(),
		[]
	);
	const path = `/lazy-blocks/v1/file-blocks/${slug}`;

	useEffect(() => {
		let active = true;
		apiFetch({ path })
			.then((response) => {
				if (active) {
					const opened = normalize(response);
					setBundle(opened);
					setBlockData(opened.data);
				}
			})
			.catch((failure) => {
				if (active) {
					setError(failure.message);
				}
			});

		return () => {
			active = false;
		};
	}, [path, setBlockData]);

	const changes =
		bundle && data
			? Object.fromEntries(
					Object.entries(data).filter(
						([key, value]) =>
							JSON.stringify(value) !==
							JSON.stringify(bundle.data[key])
					)
				)
			: {};
	const dirty = Object.keys(changes).length > 0;
	const readOnly = !bundle?.can_write || saving;

	useLayoutEffect(() => {
		if (builder.current) {
			builder.current.inert = readOnly;
		}
	}, [readOnly, bundle]);

	useEffect(() => {
		if (!dirty) {
			return;
		}
		const preventLosingChanges = (event) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener('beforeunload', preventLosingChanges);
		return () =>
			window.removeEventListener('beforeunload', preventLosingChanges);
	}, [dirty]);

	async function save() {
		setSaving(true);
		setError(null);
		setSaved(false);
		try {
			if ('code_output_method' in changes) {
				changes.code_frontend_html = data.code_frontend_html;
				changes.code_editor_html = data.code_editor_html;
			}
			const response = await apiFetch({
				path,
				method: 'POST',
				data: { data: changes, revision: bundle.revision },
			});
			const updated = normalize(response);
			setBundle(updated);
			setBlockData(updated.data);
			setSaved(true);
		} catch (failure) {
			setError(failure.message);
		} finally {
			setSaving(false);
		}
	}

	if (!bundle) {
		return error ? (
			<Notice status="error" isDismissible={false}>
				{error}
			</Notice>
		) : (
			<Spinner />
		);
	}

	return (
		<>
			<div className="lzb-file-builder-toolbar">
				<div>
					<h1>{__('Edit File Block', 'lazy-blocks')}</h1>
					<p>
						{bundle.source} ·{' '}
						<code>{bundle.folder}/lazy-block.json</code>
					</p>
				</div>
				<Button
					variant="primary"
					disabled={!bundle.can_write || !dirty || saving}
					isBusy={saving}
					onClick={save}
				>
					{__('Save files', 'lazy-blocks')}
				</Button>
			</div>
			{!bundle.can_write ? (
				<Notice status="warning" isDismissible={false}>
					{__(
						'This block folder is read-only. Check your file editing permissions and the block name.',
						'lazy-blocks'
					)}
				</Notice>
			) : null}
			{error ? (
				<Notice status="error" isDismissible={false}>
					{error}
				</Notice>
			) : null}
			{saved && !dirty ? (
				<Notice status="success" isDismissible={false}>
					{__('Block files saved.', 'lazy-blocks')}
				</Notice>
			) : null}
			<div ref={builder}>
				<BlockBuilder
					fileBacked
					title={data?.title}
					onTitleChange={(title) => updateBlockData({ title })}
				/>
			</div>
		</>
	);
}

const target = document.getElementById('lazyblocks-file-builder');
if (target) {
	createRoot(target).render(
		<FileEditor slug={window.lazyblocksBlockBuilderData.file_block} />
	);
}
