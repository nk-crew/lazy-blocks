import {
	__experimentalToolsPanel as ExperimentalToolsPanel,
	__experimentalToolsPanelItem as ExperimentalToolsPanelItem,
	ToolsPanel as StableToolsPanel,
	ToolsPanelItem as StableToolsPanelItem,
} from '@wordpress/components';
import { useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const ToolsPanel = StableToolsPanel || ExperimentalToolsPanel;
const ToolsPanelItem = StableToolsPanelItem || ExperimentalToolsPanelItem;

function differs(value, fallback) {
	if (value === undefined || value === null) return false;
	if (Array.isArray(fallback))
		return JSON.stringify(value) !== JSON.stringify(fallback);
	if (fallback === 'true' || fallback === 'false')
		return String(value) !== fallback;
	return value !== fallback;
}

function hasOverride(data, initial) {
	return Object.entries(initial).some(([key, fallback]) =>
		differs(data[key], fallback)
	);
}

export function OptionsPanel({ controlId, updateData, children }) {
	return (
		<ToolsPanel
			key={controlId}
			label={__('Options & values', 'lazy-blocks')}
			className="lzb-hybrid-options-panel"
			resetAll={(filters) => {
				const changes = filters.reduce(
					(values, reset) => reset(values) ?? values,
					{}
				);
				if (Object.keys(changes).length) updateData(changes);
			}}
		>
			<section className="lzb-block-builder-control-group lzb-hybrid-option-fields">
				{children}
			</section>
		</ToolsPanel>
	);
}

export default function OptionalSetting({
	label,
	initial,
	data,
	updateData,
	enabled = true,
	isShownByDefault = false,
	onSelect,
	children,
}) {
	const latest = useRef({ data, initial });
	useLayoutEffect(() => {
		latest.current = { data, initial };
	}, [data, initial]);

	if (!enabled) return children;

	const hasValue = () => hasOverride(data, initial);
	return (
		<ToolsPanelItem
			label={label}
			isShownByDefault={isShownByDefault}
			onSelect={onSelect}
			hasValue={hasValue}
			onDeselect={() => {
				if (hasValue()) updateData(initial);
			}}
			resetAllFilter={(values) => {
				// Older WordPress versions retain the initial reset callback.
				const current = latest.current;
				return hasOverride(current.data, current.initial)
					? { ...values, ...current.initial }
					: values;
			}}
			className="lzb-block-builder-control-group lzb-hybrid-optional"
		>
			{children}
		</ToolsPanelItem>
	);
}
