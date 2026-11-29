import './editor.scss';

import apiFetch from '@wordpress/api-fetch';
import { transformStyles } from '@wordpress/block-editor';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { cloneDeep } from 'lodash';

export function getPreviewValues(controls = {}, samples = {}) {
	return Object.fromEntries(
		Object.values(controls || {})
			.filter((control) => control.name && !control.child_of)
			.map((control) => {
				let value = control.default;
				if (control.type === 'toggle')
					value = control.checked === 'true';
				if (['number', 'range'].includes(control.type) && value)
					value = Number(value);
				return [
					control.name,
					cloneDeep(
						Object.hasOwn(samples, control.name)
							? samples[control.name]
							: (value ?? '')
					),
				];
			})
	);
}

function PreviewFrame({ html, styles }) {
	const observer = useRef(null);
	const links = window.lazyblocksBlockBuilderData.preview_styles
		.map((href) => `<link rel="stylesheet" href="${href}">`)
		.join('');
	const source = `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
		${links}
		<style>${styles.replace(/<\/style/gi, '<\\/style')}
		html,body{height:auto;min-height:0;margin:0}body{display:flow-root;background:transparent}</style>
		<body class="editor-styles-wrapper">${html}</body>`;

	useEffect(() => () => observer.current?.disconnect(), []);

	return (
		<iframe
			srcDoc={source}
			title={__('Block preview', 'lazy-blocks')}
			sandbox="allow-same-origin"
			onLoad={({ currentTarget: frame }) => {
				observer.current?.disconnect();
				const body = frame.contentDocument?.body;
				if (!body) return;
				const resize = () => {
					frame.style.height = `${Math.ceil(body.getBoundingClientRect().height)}px`;
				};
				resize();
				observer.current = new ResizeObserver(resize);
				observer.current.observe(body);
			}}
		/>
	);
}

export default function CodePreview({
	data,
	attributes,
	context,
	testing,
	testButton,
	onToggleTesting,
}) {
	const [output, setOutput] = useState({ loading: true });
	const [retry, setRetry] = useState(0);
	const themeStyles = useSelect(
		(select) => select('core/editor').getEditorSettings()?.styles,
		[]
	);
	const canvasStyles = useMemo(
		() =>
			themeStyles
				? transformStyles(themeStyles, '.editor-styles-wrapper').join(
						'\n'
					)
				: '',
		[themeStyles]
	);
	useEffect(() => {
		if (!data.slug) {
			setOutput({});
			return;
		}
		const request = new AbortController();
		setOutput((previous) => ({ ...previous, loading: true }));
		const timer = setTimeout(async () => {
			try {
				const result = await apiFetch({
					path: '/lazy-blocks/v1/block-builder-preview',
					method: 'POST',
					data: { context, attributes, block: data },
					signal: request.signal,
				});
				if (!request.signal.aborted)
					setOutput({ html: result.response });
			} catch (error) {
				if (request.signal.aborted) return;
				setOutput(
					error.error_code === 'lazy_block_no_render_callback'
						? {}
						: {
								error:
									error.message ||
									__(
										'Could not render the block preview.',
										'lazy-blocks'
									),
							}
				);
			}
		}, 250);
		return () => {
			clearTimeout(timer);
			request.abort();
		};
	}, [data, attributes, context, retry]);

	return (
		<div className="lzb-block-builder-code-preview">
			<div className="lzb-block-builder-preview-tools">
				<span>
					{context === 'editor'
						? __('Editor output', 'lazy-blocks')
						: __('Front-end output', 'lazy-blocks')}
				</span>
				<Button
					ref={testButton}
					variant={testing ? 'primary' : 'secondary'}
					onClick={onToggleTesting}
					disabled={!Object.keys(data.controls).length}
				>
					{testing
						? __('Done testing', 'lazy-blocks')
						: __('Test values', 'lazy-blocks')}
				</Button>
			</div>
			<div aria-busy={Boolean(output.loading)}>
				{output.html ? (
					<PreviewFrame html={output.html} styles={canvasStyles} />
				) : null}
				{!output.html && output.loading ? <Spinner /> : null}
				{output.error && !output.loading ? (
					<Notice status="error" isDismissible={false}>
						{output.error.split('\n')[0]}
						<Button
							variant="secondary"
							onClick={() => setRetry((value) => value + 1)}
						>
							{__('Retry preview', 'lazy-blocks')}
						</Button>
					</Notice>
				) : null}
				{!output.html && !output.loading && !output.error ? (
					<p>
						{__(
							'Add block code to see its output here.',
							'lazy-blocks'
						)}
					</p>
				) : null}
			</div>
		</div>
	);
}
