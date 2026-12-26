import './editor.scss';

import apiFetch from '@wordpress/api-fetch';
import { transformStyles } from '@wordpress/block-editor';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { cloneDeep } from 'lodash';
import getCheckedDefault from '../../../utils/get-checked-default';
import PreviewToolbar from './toolbar';

function getPreviewDefault(control) {
	const { type, default: value } = control;
	if (
		(type === 'checkbox' || type === 'select') &&
		control.multiple === 'true'
	) {
		if (Array.isArray(value)) return value;
		return typeof value === 'string' && value && value !== '0'
			? value.split(',')
			: [];
	}
	if (type === 'checkbox' || type === 'toggle') {
		return getCheckedDefault(control);
	}
	if (['number', 'range'].includes(type) && value) return Number(value);
	return value ?? '';
}

export function getPreviewSampleSchema(controls, id) {
	const controlSchema = (controlId) => {
		const { name, type, multiple } = controls[controlId];
		const schema = [controlId, name, type, multiple === 'true'];
		if (type === 'repeater') {
			schema.push(
				Object.keys(controls)
					.filter((key) => controls[key].child_of === controlId)
					.sort()
					.map(controlSchema)
			);
		}
		return schema;
	};
	return JSON.stringify(controlSchema(id));
}

function matchesPreviewSample(controls, id, sample) {
	const control = controls?.[id];
	return (
		sample &&
		control?.name &&
		!control.child_of &&
		sample.schema === getPreviewSampleSchema(controls, id)
	);
}

export function retainPreviewSamples(controls, samples) {
	const entries = Object.entries(samples);
	const retained = entries.filter(([id, sample]) =>
		matchesPreviewSample(controls, id, sample)
	);
	return retained.length === entries.length
		? samples
		: Object.fromEntries(retained);
}

export function getPreviewValues(controls = {}, samples = {}) {
	return Object.fromEntries(
		Object.entries(controls || {})
			.filter(([, control]) => control.name && !control.child_of)
			.map(([id, control]) => [
				control.name,
				cloneDeep(
					matchesPreviewSample(controls, id, samples[id])
						? samples[id].value
						: getPreviewDefault(control)
				),
			])
	);
}

function PreviewFrame({ html, styles }) {
	const cleanup = useRef(null);
	const links = window.lazyblocksBlockBuilderData.preview_styles
		.map((href) => `<link rel="stylesheet" href="${href}">`)
		.join('');
	const source = `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
		${links}
		<style>${styles.replace(/<\/style/gi, '<\\/style')}
		html,body{height:auto;min-height:0;margin:0}body{display:flow-root;background:transparent}</style>
		<body class="editor-styles-wrapper">${html}</body>`;

	useEffect(() => () => cleanup.current?.(), []);

	return (
		<iframe
			tabIndex={-1}
			srcDoc={source}
			title={__('Block preview', 'lazy-blocks')}
			onLoad={({ currentTarget: frame }) => {
				cleanup.current?.();
				const body = frame.contentDocument?.body;
				if (!body) return;
				const view = frame.ownerDocument.defaultView;
				frame.style.height = '100vh';
				const resize = () => {
					const viewportHeight = frame.clientHeight;
					const contentHeight = body.getBoundingClientRect().height;
					const fittedHeight = Math.ceil(contentHeight);
					if (viewportHeight === fittedHeight) return;
					frame.style.height = `${fittedHeight}px`;
					const fittedViewport = frame.clientHeight;
					if (fittedViewport <= viewportHeight) return;

					const remainingHeight =
						body.getBoundingClientRect().height - fittedViewport;
					if (remainingHeight < contentHeight - viewportHeight)
						return;

					// Probe over an editor viewport to distinguish CSS rounding from persistent feedback.
					const editorViewport = view.innerHeight;
					frame.style.height = `${fittedViewport + editorViewport}px`;
					const probeViewport = frame.clientHeight;
					if (
						body.getBoundingClientRect().height - probeViewport >=
						remainingHeight
					) {
						frame.style.height = '100vh';
						observer.disconnect();
					} else {
						frame.style.height = `${fittedHeight}px`;
					}
				};
				const observer = new ResizeObserver(resize);
				const fitViewport = () => {
					observer.observe(body);
					resize();
				};
				view.addEventListener('resize', fitViewport);
				cleanup.current = () => {
					observer.disconnect();
					view.removeEventListener('resize', fitViewport);
				};
				fitViewport();
			}}
		/>
	);
}

export default function CodePreview({
	data,
	attributes,
	context,
	styleVariation,
	fileBacked = false,
	updateData,
	testing,
	testButton,
	onTest,
	output,
	setOutput,
}) {
	const [retry, setRetry] = useState(0);
	const themeStyles = useSelect(
		(select) => select('core/editor').getEditorSettings()?.styles,
		[]
	);
	const canvasStyles = useMemo(
		() =>
			themeStyles
				? transformStyles(
						// WordPress 6.6 throws for the SVG filters, which have no CSS.
						themeStyles.filter(({ css }) => css),
						'.editor-styles-wrapper'
					).join('\n')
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
					data: {
						context,
						attributes,
						block: data,
						styleVariation,
						file_block: fileBacked ? data.slug : undefined,
					},
					signal: request.signal,
				});
				if (!request.signal.aborted) {
					if (!result.error) setOutput({ html: result.response });
					else if (
						result.error_code === 'lazy_block_no_render_callback'
					)
						setOutput({});
					else setOutput({ error: result.response });
				}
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
	}, [
		data,
		attributes,
		context,
		retry,
		styleVariation,
		fileBacked,
		setOutput,
	]);

	return (
		<div className="lzb-block-builder-code-preview">
			<PreviewToolbar
				data={data}
				updateData={updateData}
				testing={testing}
				testButton={testButton}
				onTest={onTest}
			/>
			<div
				className="lzb-block-builder-preview-output"
				aria-busy={Boolean(output.loading)}
			>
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
