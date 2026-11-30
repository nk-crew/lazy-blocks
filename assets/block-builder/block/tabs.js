import { TabPanel } from '@wordpress/components';
import { useLayoutEffect, useRef } from '@wordpress/element';

export default function BuilderTabs({
	active,
	children,
	className,
	label,
	hidden,
	synchronize,
	onSelect,
	tabs,
}) {
	const root = useRef(null);

	useLayoutEffect(() => {
		const list = root.current?.querySelector('[role="tablist"]');
		if (!list) return;
		list.setAttribute('aria-label', label);

		const button =
			list.querySelectorAll('[role="tab"]')[
				tabs.findIndex(({ name }) => name === active)
			];
		if (button?.getAttribute('aria-selected') === 'false') button.click();
	}, [active, hidden, label, synchronize, tabs]);

	return (
		<div ref={root} className={className} hidden={hidden}>
			<TabPanel tabs={tabs} initialTabName={active} onSelect={onSelect}>
				{children}
			</TabPanel>
		</div>
	);
}
