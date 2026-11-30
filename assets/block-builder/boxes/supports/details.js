import { CheckboxControl, ToggleControl } from '@wordpress/components';
import { useLayoutEffect, useRef } from '@wordpress/element';
import { isEnabled } from './options';

export function getInitialValue(support) {
	if (Array.isArray(support.initial) || !support.options)
		return support.initial;
	return Object.fromEntries(
		Object.keys(support.options).map((name) => [
			name,
			Boolean(support.initial[name]),
		])
	);
}

export default function SupportDetails({
	support,
	data,
	updateData,
	autoFocus,
}) {
	const root = useRef(null);
	useLayoutEffect(() => {
		if (autoFocus) root.current?.querySelector('input')?.focus();
	}, [autoFocus]);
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
		<div ref={root} className="lzb-support-details">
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
							<CheckboxControl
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
