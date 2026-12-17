import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';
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

const definitionPanels = {
	'editor-behavior': __('Editor behavior', 'lazy-blocks'),
	code: __('Code', 'lazy-blocks'),
};

function supportValue(data, support) {
	const current = data[support.key] ?? support.defaultValue;
	if (current === 'true') return true;
	if (current === 'false') return false;
	return current;
}

/**
 * Hint for the strip above the block card.
 *
 * @param {Object} data Block data.
 *
 * @return {string} Text, empty when there is nothing to say.
 */
export function getSupportsHint(data) {
	const hasStyles = coreSupports.some(
		(support) =>
			(support.section || 'styles') === 'styles' &&
			isEnabled(supportValue(data, support))
	);

	return hasStyles &&
		data.code_output_method !== 'template' &&
		data.code_frontend_html &&
		!/<\w+[^>]*\s+useBlockProps[^>]*>/.test(data.code_frontend_html)
		? __(
				'Style supports use a wrapper. Add useBlockProps to the root element of your template to apply styles directly to it.',
				'lazy-blocks'
			)
		: '';
}

export default function SupportsSettings({
	data,
	updateData,
	section,
	includeGhostKit,
}) {
	const supports = coreSupports.filter(
		(support) => (support.section || 'styles') === section
	);
	const value = (support) => supportValue(data, support);
	if (!supports.length) return null;

	if (definitionPanels[section]) {
		const toggles = supports.map((support) => (
			<ToggleControl
				key={support.key}
				label={support.label}
				help={support.help}
				checked={isEnabled(value(support))}
				onChange={(checked) => updateData({ [support.key]: checked })}
				__nextHasNoMarginBottom
			/>
		));

		return (
			<PanelBody title={definitionPanels[section]}>
				<div className="lzb-block-builder-control-group">{toggles}</div>
			</PanelBody>
		);
	}

	const ghostKit = includeGhostKit ? advancedGhostKitSupports : [];
	const menuSupports = [...supports, ...ghostKit];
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
	const advancedFields = section === 'advanced' ? enabled : [];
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
			{advancedFields.map((support) => (
				<SupportPanel
					key={support.key}
					label={support.label}
					supports={[support]}
					data={data}
					updateData={updateData}
				>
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
				</SupportPanel>
			))}
			{section === 'styles' ? (
				<NativeSupportPreview
					configuration={configuration}
					groups={groups}
					data={data}
					updateData={updateData}
				/>
			) : null}
		</section>
	);
}
