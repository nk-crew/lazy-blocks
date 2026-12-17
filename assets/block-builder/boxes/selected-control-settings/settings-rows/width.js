/**
 * WordPress dependencies.
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import {
	ToggleGroupControl,
	ToggleGroupControlOption,
} from '../../../../components/toggle-group-control';

export default function WidthRow(props) {
	const { updateData, data } = props;

	const widths = {
		25: __('25%', 'lazy-blocks'),
		50: __('50%', 'lazy-blocks'),
		75: __('75%', 'lazy-blocks'),
		100: __('100%', 'lazy-blocks'),
	};

	return (
		<ToggleGroupControl
			label={__('Width', 'lazy-blocks')}
			value={data.width || '100'}
			onChange={(value) => updateData({ width: value })}
			isBlock
			__nextHasNoMarginBottom
		>
			{Object.keys(widths).map((w) => (
				<ToggleGroupControlOption key={w} value={w} label={widths[w]} />
			))}
		</ToggleGroupControl>
	);
}
