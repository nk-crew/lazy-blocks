import { Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { getInitialValue } from './details';
import NativeSupportPreview from './native-preview';
import { coreSupports, isEnabled } from './options';
import { SupportMenu, SupportPanel } from './panels';

const experimentalTypography = new Set([
	'fontFamily',
	'textDecoration',
	'fontStyle',
	'fontWeight',
	'letterSpacing',
	'textTransform',
	'writingMode',
]);

export default function SupportsSettings({ data, updateData, section }) {
	const supports = coreSupports.filter(
		({ panel }) => Boolean(panel) === (section === 'styles')
	);
	const value = (support) => {
		const current = data[support.key] ?? support.defaultValue;
		if (current === 'true') return true;
		if (current === 'false') return false;
		return current;
	};
	const changed = (support) => {
		const current = value(support);
		const fallback = support.defaultValue;
		if (Array.isArray(fallback)) {
			return (
				JSON.stringify(
					Array.isArray(current) ? [...current].sort() : []
				) !== JSON.stringify([...fallback].sort())
			);
		}
		return current !== fallback;
	};
	const enabled = supports.filter((support) => isEnabled(value(support)));
	const visibleRows = section === 'styles' ? [] : supports.filter(changed);
	const groups = {};
	const configuration = {};

	for (const support of enabled) {
		if (!support.panel) continue;
		const current = value(support);
		groups[support.panel] ??= [];
		groups[support.panel].push(support);
		configuration[support.wpKey || support.name] =
			support.name === 'typography' &&
			typeof current === 'object' &&
			!Array.isArray(current)
				? Object.fromEntries(
						Object.entries(current).map(([key, flag]) => [
							experimentalTypography.has(key)
								? `__experimental${key[0].toUpperCase()}${key.slice(1)}`
								: key,
							flag,
						])
					)
				: current;
	}

	return (
		<section className="lzb-block-builder-supports">
			<SupportMenu
				data={data}
				updateData={updateData}
				items={supports}
				label={__('Supports', 'lazy-blocks')}
				onReset={
					supports.some(changed)
						? () =>
								updateData(
									Object.fromEntries(
										supports.map(
											({ key, defaultValue }) => [
												key,
												defaultValue,
											]
										)
									)
								)
						: undefined
				}
				onAdd={(support) => {
					if (!isEnabled(value(support)))
						updateData({ [support.key]: getInitialValue(support) });
				}}
			/>
			{visibleRows.map((support) => (
				<SupportPanel
					key={support.key}
					label={support.label}
					supports={[support]}
					data={data}
					updateData={updateData}
				/>
			))}
			{Object.keys(groups).length ? (
				<>
					{data.code_output_method !== 'template' &&
					data.code_frontend_html &&
					!/<\w+[^>]*\s+useBlockProps[^>]*>/.test(
						data.code_frontend_html
					) ? (
						<Notice
							className="lzb-block-builder-supports-hint"
							status="info"
							isDismissible={false}
						>
							{__(
								'Style supports use a wrapper. Add useBlockProps to the root element of your template to apply styles directly to it.',
								'lazy-blocks'
							)}
						</Notice>
					) : null}
					<NativeSupportPreview
						configuration={configuration}
						groups={groups}
						data={data}
						updateData={updateData}
					/>
				</>
			) : null}
		</section>
	);
}
