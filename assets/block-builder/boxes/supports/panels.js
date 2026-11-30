import { MenuGroup, MenuItem, NavigableMenu } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import InspectorPopover, {
	InspectorPanel,
} from '../../block/inspector-popover';
import { plusIcon } from '../controls/add-control';
import SupportDetails from './details';

export function SupportMenu({
	items,
	label,
	onAdd,
	onReset,
	data,
	updateData,
}) {
	const [selected, setSelected] = useState(null);

	return (
		<InspectorPanel
			label={label}
			action={
				<InspectorPopover
					label={sprintf(__('Add %s', 'lazy-blocks'), label)}
					icon={plusIcon}
					className="lzb-inspector-panel-action"
					onToggle={(open) => {
						if (!open) setSelected(null);
					}}
				>
					{(onClose) =>
						selected ? (
							<>
								<h2 className="lzb-inspector-popover-title">
									{selected.label}
								</h2>
								<SupportDetails
									support={selected}
									autoFocus
									data={data}
									updateData={updateData}
								/>
							</>
						) : (
							<NavigableMenu role="menu" aria-label={label}>
								<MenuGroup label={label}>
									{[...items]
										.sort((a, b) =>
											a.label.localeCompare(b.label)
										)
										.map((support) => (
											<MenuItem
												key={support.key}
												onClick={() => {
													onAdd(support);
													setSelected(support);
												}}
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
						)
					}
				</InspectorPopover>
			}
		/>
	);
}

export function SupportPanel({ label, supports, data, updateData, children }) {
	const root = useRef(null);

	function updatePanel(changes) {
		const document = root.current.ownerDocument;
		const focused = document.activeElement;
		const menu = root.current
			.closest('section')
			?.querySelector('.lzb-inspector-panel-action button');
		updateData(changes);
		requestAnimationFrame(() => {
			if (focused?.isConnected) return;
			if (root.current?.isConnected) {
				root.current.querySelector('.lzb-support-toggle')?.focus();
			} else {
				menu?.focus();
			}
		});
	}

	return (
		<div className="lzb-support-native-panel" ref={root}>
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
			>
				{() => (
					<>
						<h2 className="lzb-inspector-popover-title">{label}</h2>
						{supports.map((support) => (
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
