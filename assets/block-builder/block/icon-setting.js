import { Button, Path, SVG, ToolbarButton } from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import IconPicker from '../../components/icon-picker';
import {
	InspectorPopoverContent,
	useInspectorAnchor,
} from './inspector-popover';

const defaultBlockIcon = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M19 8h-1V6h-5v2h-2V6H6v2H5c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-8c0-1.1-.9-2-2-2zm.5 10c0 .3-.2.5-.5.5H5c-.3 0-.5-.2-.5-.5v-8c0-.3.2-.5.5-.5h14c.3 0 .5.2.5.5v8z" />
	</SVG>
);

export function BlockIcon({ value, defaultIcon = defaultBlockIcon }) {
	if (/^dashicons/.test(value)) {
		return <span className={`dashicons ${value}`} />;
	}
	if (value) {
		// eslint-disable-next-line react/no-danger
		return <span dangerouslySetInnerHTML={{ __html: value }} />;
	}
	return defaultIcon;
}

export default function IconSetting({
	value,
	onChange,
	toolbar = false,
	preview,
	defaultIcon,
}) {
	const toggle = useRef(null);
	const anchor = useInspectorAnchor(toggle);
	const label = __('Change icon', 'lazy-blocks');
	const Trigger = toolbar ? ToolbarButton : Button;

	return (
		<IconPicker.Dropdown
			compact
			className="lazyblocks-component-icon-picker-wrapper"
			value={value}
			onChange={onChange}
			popoverProps={{
				...(toolbar
					? {
							placement: 'bottom-start',
							shift: true,
							focusOnMount: 'firstElement',
						}
					: anchor),
				className:
					'lzb-block-builder-block-icon-picker lzb-hybrid-icon-picker',
			}}
			renderContent={(picker, onClose) => (
				<InspectorPopoverContent
					label={label}
					toggle={toggle}
					onClose={onClose}
				>
					{picker}
				</InspectorPopoverContent>
			)}
			renderToggle={({ isOpen, onToggle }) => (
				<Trigger
					ref={toggle}
					size={toolbar ? undefined : 'small'}
					className="lzb-block-builder-block-card-icon"
					label={label}
					showTooltip
					aria-expanded={isOpen}
					onClick={onToggle}
				>
					<BlockIcon
						value={value}
						defaultIcon={preview || defaultIcon}
					/>
				</Trigger>
			)}
		/>
	);
}
