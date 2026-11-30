import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Notice,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { plusIcon } from '../controls/add-control';
import NativeSupportPreview from './native-preview';
import { coreSupports, isEnabled } from './options';

const experimentalTypography = new Set([
	'fontFamily',
	'textDecoration',
	'fontStyle',
	'fontWeight',
	'letterSpacing',
	'textTransform',
	'writingMode',
]);

function getInitialValue(support) {
	if (Array.isArray(support.initial) || !support.options)
		return support.initial;
	return Object.fromEntries(
		Object.keys(support.options).map((name) => [
			name,
			Boolean(support.initial[name]),
		])
	);
}

export function SupportDetails({ support, data, updateData }) {
	const {
		key,
		label,
		options,
		help,
		needsClassName,
		legacyKey,
		off,
		defaultValue,
	} = support;
	const value =
		(legacyKey && isEnabled(data[legacyKey]) ? true : data[key]) ??
		defaultValue;
	const enabled = isEnabled(value);
	const configured =
		value && typeof value === 'object' ? value : getInitialValue(support);

	function save(next) {
		updateData({
			[key]: next,
			...(legacyKey ? { [legacyKey]: false } : {}),
			...(needsClassName && isEnabled(next)
				? { supports_classname: true }
				: {}),
		});
	}

	return (
		<div className="lzb-support-details">
			<ToggleControl
				label={label}
				help={help}
				checked={enabled}
				onChange={(checked) =>
					save(checked ? getInitialValue(support) : off)
				}
			/>
			{enabled && options
				? Object.entries(options).map(([name, optionLabel]) => {
						const isList = Array.isArray(configured);
						return (
							<ToggleControl
								key={name}
								label={optionLabel}
								checked={
									isList
										? configured.includes(name)
										: Boolean(configured[name])
								}
								onChange={(checked) => {
									if (isList) {
										const next = checked
											? [...configured, name]
											: configured.filter(
													(entry) => entry !== name
												);
										save(next.length ? next : off);
										return;
									}
									const next = {
										...configured,
										[name]: checked,
									};
									save(
										Object.values(next).some(Boolean)
											? next
											: off
									);
								}}
							/>
						);
					})
				: null}
		</div>
	);
}

export function SupportMenu({ items, label, onConfigure, onReset }) {
	return (
		<header className="lzb-support-header">
			<h3>{label}</h3>
			<DropdownMenu
				icon={plusIcon}
				label={sprintf(__('Add %s', 'lazy-blocks'), label)}
			>
				{({ onClose }) => (
					<MenuGroup>
						{[...items]
							.sort((a, b) => a.label.localeCompare(b.label))
							.map((support) => (
								<MenuItem
									key={support.key}
									onClick={(event) => {
										onClose();
										onConfigure(
											support,
											event.detail === 0
										);
									}}
								>
									{support.label}
								</MenuItem>
							))}
						{onReset ? (
							<MenuItem
								onClick={() => {
									onReset();
									onClose();
								}}
							>
								{__('Reset to defaults', 'lazy-blocks')}
							</MenuItem>
						) : null}
					</MenuGroup>
				)}
			</DropdownMenu>
		</header>
	);
}

export function SupportRow({ support, onConfigure }) {
	return (
		<Button
			className="lzb-support-row"
			data-support-key={support.key}
			onClick={(event) => onConfigure(support, event.detail === 0)}
		>
			{sprintf(__('Configure %s', 'lazy-blocks'), support.label)}
		</Button>
	);
}

export default function SupportsSettings({
	data,
	updateData,
	section,
	onConfigure,
}) {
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
			support.name === 'typography' && typeof current === 'object'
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
				onConfigure={(support, keyboard) => {
					if (!isEnabled(value(support)))
						updateData({ [support.key]: getInitialValue(support) });
					onConfigure(support, keyboard);
				}}
			/>
			{visibleRows.map((support) => (
				<SupportRow
					key={support.key}
					support={support}
					onConfigure={onConfigure}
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
						onConfigure={onConfigure}
					/>
				</>
			) : null}
		</section>
	);
}
