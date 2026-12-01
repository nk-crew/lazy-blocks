import {
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToolsPanel,
	Button,
	Dropdown,
	ToolsPanel as StableToolsPanel,
} from '@wordpress/components';
import { useEffect, useMemo, useRef } from '@wordpress/element';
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

export function useInspectorAnchor(toggle) {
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

	return {
		anchor,
		placement: rtl ? 'right-start' : 'left-start',
		offset: 16,
		flip: true,
		shift: true,
	};
}

export function InspectorPopoverContent({ toggle, onClose, label, children }) {
	const content = useRef(null);
	const insidePointerEvents = useRef(new WeakSet());
	useEffect(() => {
		const document = content.current.ownerDocument;
		function dismiss(event) {
			const boundary =
				content.current?.closest('.components-popover') ||
				content.current;
			if (
				!insidePointerEvents.current.has(event) &&
				!boundary?.contains(event.target) &&
				!toggle.current?.contains(event.target)
			)
				onClose();
		}
		const window = document.defaultView;
		function dismissFrame() {
			const target = document.activeElement;
			if (target?.tagName === 'IFRAME') dismiss({ target });
		}
		document.addEventListener('pointerdown', dismiss);
		window.addEventListener('blur', dismissFrame);
		return () => {
			document.removeEventListener('pointerdown', dismiss);
			window.removeEventListener('blur', dismissFrame);
		};
	}, [onClose, toggle]);

	return (
		<div
			ref={content}
			className="lzb-inspector-popover-content"
			role="dialog"
			aria-label={label}
			onPointerDownCapture={(event) => {
				// Nested portal events still travel through this React subtree.
				insidePointerEvents.current.add(event.nativeEvent);
			}}
			onKeyDown={(event) => {
				if (event.key !== 'Escape' || event.defaultPrevented) return;
				event.preventDefault();
				event.stopPropagation();
				onClose();
			}}
		>
			{children}
		</div>
	);
}

export default function InspectorPopover({
	label,
	children,
	icon,
	className,
	toggleClassName,
	buttonText,
	contentClassName,
	onToggle,
}) {
	const toggle = useRef(null);
	const popoverProps = useInspectorAnchor(toggle);

	return (
		<Dropdown
			className={className}
			contentClassName={`lzb-inspector-popover ${contentClassName || ''}`}
			popoverProps={popoverProps}
			onToggle={onToggle}
			renderToggle={({ isOpen, onToggle: togglePopover }) => (
				<Button
					ref={toggle}
					size={buttonText ? undefined : 'small'}
					__next40pxDefaultSize={!!buttonText}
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
				>
					{buttonText}
				</Button>
			)}
			renderContent={({ onClose }) => (
				<InspectorPopoverContent
					label={label}
					toggle={toggle}
					onClose={onClose}
				>
					{children(onClose)}
				</InspectorPopoverContent>
			)}
		/>
	);
}
