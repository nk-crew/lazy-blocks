/**
 * External dependencies.
 */

/**
 * WordPress dependencies.
 */
import { Button, Dropdown, VisuallyHidden } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import classnames from 'classnames/dedupe';

/**
 * Internal dependencies.
 */
import { besideSidebar } from '../../assets/components/popover-props';
import ColorPalette from './color-palette';

function ColorControl(props) {
	const {
		field = {},
		value,
		label = '',
		alpha = false,
		palette = true,
		onChange = () => {},
	} = props;

	return (
		<Dropdown
			className="lazyblocks-control-color-picker__dropdown"
			contentClassName="lazyblocks-control-color-picker__dropdown-content"
			popoverProps={besideSidebar}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					{...field}
					aria-labelledby={
						field['aria-labelledby'] &&
						`${field['aria-labelledby']} ${field.id}-value`
					}
					aria-expanded={isOpen}
					className={classnames(
						'lazyblocks-control-color-toggle',
						isOpen ? 'lazyblocks-control-color-toggle-active' : ''
					)}
					onClick={onToggle}
				>
					<span
						className="lazyblocks-control-color-toggle-indicator"
						style={{ background: value || '' }}
					/>
					<span
						id={field.id && `${field.id}-value`}
						className="lazyblocks-control-color-toggle-label"
					>
						{label}
						<VisuallyHidden as="span">
							{value || __('No color', 'lazy-blocks')}
						</VisuallyHidden>
					</span>
				</Button>
			)}
			renderContent={() => (
				<div className="lazyblocks-control-color-picker">
					<ColorPalette
						value={value}
						alpha={alpha}
						palette={palette}
						onChange={(val) => {
							onChange(val);
						}}
					/>
				</div>
			)}
		/>
	);
}

export default ColorControl;
