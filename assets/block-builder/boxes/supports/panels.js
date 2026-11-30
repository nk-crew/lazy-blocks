import { MenuGroup, MenuItem, NavigableMenu } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { checkIcon } from '../../block/icons';
import InspectorPopover, {
	InspectorPanel,
} from '../../block/inspector-popover';
import { plusIcon } from '../controls/add-control';
import SupportDetails from './details';

export function SupportMenu({
	items,
	label,
	onToggleSupport,
	onReset,
	isChecked,
}) {
	return (
		<InspectorPanel
			label={label}
			action={
				<InspectorPopover
					label={sprintf(__('Add %s', 'lazy-blocks'), label)}
					icon={plusIcon}
					className="lzb-inspector-panel-action"
				>
					{(onClose) => (
						<NavigableMenu role="menu" aria-label={label}>
							<MenuGroup label={label}>
								{[...items]
									.sort((a, b) =>
										a.label.localeCompare(b.label)
									)
									.map((support) => (
										<MenuItem
											key={support.key}
											role="menuitemcheckbox"
											isSelected={isChecked(support)}
											icon={
												isChecked(support)
													? checkIcon
													: null
											}
											onClick={() =>
												onToggleSupport(support)
											}
										>
											{support.label}
										</MenuItem>
									))}
							</MenuGroup>
							<MenuGroup>
								<MenuItem
									variant="tertiary"
									disabled={!onReset}
									onClick={() => {
										onReset();
										onClose();
									}}
								>
									{__('Reset all', 'lazy-blocks')}
								</MenuItem>
							</MenuGroup>
						</NavigableMenu>
					)}
				</InspectorPopover>
			}
		/>
	);
}

export function SupportPanel({ label, supports, data, updateData, children }) {
	const [shownSupports, setShownSupports] = useState(null);
	const root = useRef(null);

	function updatePanel(changes) {
		const document = root.current.ownerDocument;
		const focused = document.activeElement;
		const offsets = [];
		for (
			let ancestor = root.current.parentElement;
			ancestor;
			ancestor = ancestor.parentElement
		) {
			if (ancestor.scrollTop)
				offsets.push([ancestor, ancestor.scrollTop]);
			if (ancestor.matches('.interface-interface-skeleton__sidebar'))
				break;
		}
		updateData(changes);
		requestAnimationFrame(() => {
			for (const [ancestor, top] of offsets) ancestor.scrollTop = top;
			if (!focused?.isConnected)
				root.current
					?.querySelector('.lzb-support-toggle')
					?.focus({ preventScroll: true });
		});
	}

	if (!supports.length && !shownSupports) return null;

	return (
		<div
			className={`lzb-support-native-panel${supports.some(({ panel }) => panel === 'layout') ? ' lzb-support-native-layout' : ''}`}
			ref={root}
		>
			{children ? (
				<div
					className="lzb-support-rendered"
					ref={(element) => {
						if (element) element.inert = true;
					}}
					aria-hidden="true"
				>
					{children}
				</div>
			) : null}
			<InspectorPanel className="lzb-support-fallback" label={label} />
			<InspectorPopover
				label={sprintf(__('Configure %s', 'lazy-blocks'), label)}
				className="lzb-support-entry-trigger"
				toggleClassName="lzb-support-toggle"
				onToggle={(open) => setShownSupports(open ? supports : null)}
			>
				{() => (
					<>
						{shownSupports?.length > 1 ? (
							<h2 className="lzb-inspector-popover-title">
								{label}
							</h2>
						) : null}
						{shownSupports?.map((support) => (
							<SupportDetails
								key={support.key}
								support={support}
								data={data}
								updateData={updatePanel}
							/>
						))}
					</>
				)}
			</InspectorPopover>
		</div>
	);
}
