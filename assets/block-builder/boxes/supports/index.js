import { Notice, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { advancedGhostKitSupports } from '../supports-ghost-kit';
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

export default function SupportsSettings({
	data,
	updateData,
	section,
	includeGhostKit,
}) {
	const supports = coreSupports.filter(
		(support) =>
			(support.section || (support.panel ? 'styles' : 'settings')) ===
			section
	);
	const ghostKit = includeGhostKit ? advancedGhostKitSupports : [];
	const menuSupports = [...supports, ...ghostKit];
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
	const rowSupports = supports.filter((support) => !support.panel);
	const groups = {};
	const configuration = {};

	for (const support of supports) {
		if (!support.panel) continue;
		const current = value(support);
		groups[support.panel] ??= [];
		if (!isEnabled(current)) continue;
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
		<section
			className={`lzb-block-builder-supports lzb-block-builder-supports--${section}`}
		>
			<SupportMenu
				items={supports}
				additionalGroup={
					ghostKit.length
						? {
								label: __('Ghost Kit', 'lazy-blocks'),
								items: ghostKit,
							}
						: undefined
				}
				label={
					section === 'advanced'
						? __('Advanced', 'lazy-blocks')
						: __('Supports', 'lazy-blocks')
				}
				isChecked={(support) => isEnabled(value(support))}
				onReset={
					menuSupports.some(changed)
						? () =>
								updateData(
									Object.fromEntries(
										menuSupports.map(
											({ key, defaultValue }) => [
												key,
												defaultValue,
											]
										)
									)
								)
						: undefined
				}
				onToggleSupport={(support) =>
					updateData({
						[support.key]: isEnabled(value(support))
							? support.off
							: getInitialValue(support),
					})
				}
			/>
			{rowSupports.map((support) => (
				<SupportPanel
					key={support.key}
					label={support.label}
					supports={
						(
							section === 'advanced'
								? isEnabled(value(support))
								: changed(support)
						)
							? [support]
							: []
					}
					data={data}
					updateData={updateData}
				>
					{section === 'advanced' && isEnabled(value(support)) ? (
						<TextControl
							label={support.label}
							help={
								support.name === 'anchor'
									? __(
											'Enter a word or two without spaces to make a unique web address just for this block.',
											'lazy-blocks'
										)
									: __(
											'Separate multiple classes with spaces.',
											'lazy-blocks'
										)
							}
							value=""
							readOnly
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					) : null}
				</SupportPanel>
			))}
			{section === 'styles' ? (
				<>
					{enabled.length > 0 &&
					data.code_output_method !== 'template' &&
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
