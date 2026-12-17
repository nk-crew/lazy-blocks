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

	useLayoutEffect(() => {
		const list = root.current?.querySelector('[role="tablist"]');
		if (!list) return;

		function positionIndicator() {
			const selected = list.querySelector('[aria-selected="true"]');
			if (!selected) return;
			const side =
				window.getComputedStyle(list).direction === 'rtl'
					? 'right'
					: 'left';
			const offset =
				selected.getBoundingClientRect()[side] -
				list.getBoundingClientRect()[side] +
				list.scrollLeft;
			list.style.setProperty('--lzb-tab-offset', `${offset}px`);
			list.style.setProperty(
				'--lzb-tab-width',
				`${selected.offsetWidth}px`
			);
		}

		positionIndicator();
		const selection = new MutationObserver(positionIndicator);
		selection.observe(list, {
			attributes: true,
			attributeFilter: ['aria-selected'],
			subtree: true,
		});
		const size = new ResizeObserver(positionIndicator);
		size.observe(list);
		for (const tab of list.children) size.observe(tab);
		return () => {
			selection.disconnect();
			size.disconnect();
		};
	}, [hidden, tabs.length]);

	return (
		<div
			ref={root}
			className={`lzb-builder-tabs ${className || ''}`}
			hidden={hidden}
		>
			<TabPanel tabs={tabs} initialTabName={active} onSelect={onSelect}>
				{children}
			</TabPanel>
		</div>
	);
}
