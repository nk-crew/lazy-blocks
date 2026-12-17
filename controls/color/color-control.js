/**
 * WordPress dependencies.
 */
import { Button, Dropdown, VisuallyHidden } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import classnames from 'classnames/dedupe';

/**
 * Internal dependencies.
 */
import { besideSidebar } from '../../assets/components/popover-props';
import ColorPalette, { useColors } from './color-palette';

/**
 * Read a color into what a person compares: its name in the palette, its code and its opacity.
 *
 * @param {string} value  Saved color.
 * @param {Array}  groups Palettes of the site.
 *
 * @return {Object} `{ name, code, opacity }`.
 */
function describeColor(value, groups) {
	const match = groups
		.flatMap(({ colors }) => colors || [])
		.find(({ color }) => color?.toLowerCase() === value.toLowerCase());
	const [, code, alpha] = /^(#[0-9a-f]{6})([0-9a-f]{2})$/i.exec(value) || [];

	return {
		name: match?.name,
		code: code || value,
		opacity: alpha ? Math.round((parseInt(alpha, 16) / 255) * 100) : 100,
	};
}

function ColorControl(props) {
	const {
		field = {},
		value,
		label = '',
		alpha = false,
		palette = true,
		onChange = () => {},
	} = props;

	const colors = useColors();
	const { name, code, opacity } = describeColor(
		String(value || ''),
		palette ? colors : []
	);

	let detail = name && !label ? code : '';
	if (opacity < 100) {
		detail = sprintf(
			// translators: %d: opacity of a color.
			__('%d%%', 'lazy-blocks'),
			opacity
		);
	}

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
						className={classnames(
							'lazyblocks-control-color-toggle-indicator',
							value ? 'has-color' : ''
						)}
						style={value ? { color: value } : undefined}
					/>
					<span
						id={field.id && `${field.id}-value`}
						className="lazyblocks-control-color-toggle-text"
					>
						{label ? (
							<span className="lazyblocks-control-color-toggle-label">
								{label}
							</span>
						) : null}
						{value ? (
							<>
								<span
									className="lazyblocks-control-color-toggle-value"
									dir={name ? undefined : 'ltr'}
								>
									{name || code}
								</span>{' '}
								{detail ? (
									<span
										className="lazyblocks-control-color-toggle-detail"
										dir="ltr"
									>
										{detail}
									</span>
								) : null}
							</>
						) : label ? (
							<VisuallyHidden as="span">
								{__('No color', 'lazy-blocks')}
							</VisuallyHidden>
						) : (
							<span className="lazyblocks-control-color-toggle-detail">
								{__('Select color', 'lazy-blocks')}
							</span>
						)}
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
