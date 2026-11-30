import {
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToolsPanel,
	Button,
	Dropdown,
	ToolsPanel as StableToolsPanel,
} from '@wordpress/components';
import { useMemo, useRef } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';

const ToolsPanel = StableToolsPanel || __experimentalToolsPanel;

export function InspectorPanel({ label, children, action, className }) {
	return (
		<div className={`lzb-inspector-panel ${className || ''}`}>
			<ToolsPanel label={label}>{children}</ToolsPanel>
			{action}
		</div>
	);
}

export default function InspectorPopover({
	label,
	children,
	icon,
	className,
	toggleClassName,
	contentClassName,
	onToggle,
}) {
	const toggle = useRef(null);
	const rtl = isRTL();
	const anchor = useMemo(
		() => ({
			get contextElement() {
				return toggle.current;
			},
			getBoundingClientRect() {
				const button = toggle.current;
				if (!button) return new DOMRect();
				const rect = button.getBoundingClientRect();
				const sidebar = button.closest(
					'.editor-sidebar, .edit-post-sidebar'
				);
				const bounds = sidebar?.getBoundingClientRect() || rect;
				return new DOMRect(
					rtl ? bounds.right : bounds.left,
					rect.top,
					0,
					rect.height
				);
			},
		}),
		[rtl]
	);

	return (
		<Dropdown
			className={className}
			contentClassName={`lzb-inspector-popover ${contentClassName || ''}`}
			popoverProps={{
				anchor,
				placement: rtl ? 'right-start' : 'left-start',
				offset: 16,
				flip: true,
				shift: true,
			}}
			onToggle={onToggle}
			renderToggle={({ isOpen, onToggle: togglePopover }) => (
				<Button
					ref={toggle}
					size="small"
					icon={icon}
					className={toggleClassName}
					label={label}
					showTooltip={!!icon}
					aria-expanded={isOpen}
					aria-haspopup="dialog"
					onClick={togglePopover}
					onKeyDown={(event) => {
						const activates =
							event.key === 'Enter' || event.key === ' ';
						const dismisses = event.key === 'Escape' && isOpen;
						if (!activates && !dismisses) return;
						event.preventDefault();
						event.stopPropagation();
						if (!event.repeat) togglePopover();
					}}
				/>
			)}
			renderContent={({ onClose }) => (
				<div
					className="lzb-inspector-popover-content"
					role="dialog"
					aria-label={label}
					onKeyDown={(event) => {
						if (event.key !== 'Escape' || event.defaultPrevented)
							return;
						event.preventDefault();
						event.stopPropagation();
						onClose();
					}}
				>
					{children(onClose)}
				</div>
			)}
		/>
	);
}
