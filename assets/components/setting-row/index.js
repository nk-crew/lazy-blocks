import {
	Button,
	Dropdown,
	__experimentalHStack as HStack,
} from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { InspectorPopoverContent } from '../../block-builder/block/inspector-popover';
import { besideSidebar } from '../popover-props';

/**
 * Row with a setting and its value that opens the setting beside the sidebar.
 *
 * @param {Object}          props              Component props.
 * @param {string}          props.label        Name of the setting.
 * @param {string}          props.value        Value in words.
 * @param {string}          props.buttonLabel  Accessible name, when the row does not change a value.
 * @param {string}          props.contentClass Class of the popover.
 * @param {Object|Function} props.children     Setting, or a function that gets `onClose`.
 */
export default function SettingRow({
	label,
	value,
	buttonLabel,
	contentClass = '',
	children,
}) {
	const [anchor, setAnchor] = useState(null);
	const toggle = useRef(null);

	return (
		<div ref={setAnchor} className="lzb-hybrid-row">
			<Dropdown
				contentClassName={`lzb-hybrid-popover ${contentClass}`}
				popoverProps={{ ...besideSidebar, anchor }}
				renderToggle={({ isOpen, onToggle }) => (
					<Button
						ref={toggle}
						variant="tertiary"
						size="compact"
						className="lzb-hybrid-row-button"
						aria-label={
							buttonLabel ||
							sprintf(
								// translators: %1$s: setting, %2$s: its value.
								__('Change %1$s: %2$s', 'lazy-blocks'),
								label,
								value
							)
						}
						aria-haspopup="dialog"
						aria-expanded={isOpen}
						title={value}
						onClick={onToggle}
						onKeyDown={(event) => {
							if (!isOpen || event.key !== 'Escape') return;
							event.preventDefault();
							event.stopPropagation();
							onToggle();
						}}
					>
						<HStack
							as="span"
							className="editor-post-panel__row lzb-hybrid-row-columns"
						>
							<span className="editor-post-panel__row-label">
								{label}
							</span>
							<span className="editor-post-panel__row-control lzb-hybrid-row-value">
								{value}
							</span>
						</HStack>
					</Button>
				)}
				renderContent={({ onClose }) => (
					<InspectorPopoverContent
						toggle={toggle}
						onClose={onClose}
						label={label}
					>
						<div
							onKeyDownCapture={(event) => {
								if (event.key !== 'Escape') return;
								requestAnimationFrame(() => {
									const button = toggle.current;
									if (
										button?.getAttribute(
											'aria-expanded'
										) === 'false'
									) {
										button.focus({ preventScroll: true });
									}
								});
							}}
						>
							{typeof children === 'function' ? (
								children(onClose)
							) : (
								<div className="lzb-hybrid-dialog lzb-block-builder-control-group">
									{children}
								</div>
							)}
						</div>
					</InspectorPopoverContent>
				)}
			/>
		</div>
	);
}
