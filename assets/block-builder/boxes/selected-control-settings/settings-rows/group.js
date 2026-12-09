/**
 * WordPress dependencies.
 */

import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function GroupRow(props) {
	const { updateData, data } = props;
	const groupValue =
		!data.group || data.group === 'default' ? 'settings' : data.group;

	return (
		<SelectControl
			id="lazyblocks-settings-row-group"
			label={__('Group', 'lazy-blocks')}
			value={groupValue}
			options={[
				{ label: __('Settings', 'lazy-blocks'), value: 'settings' },
				{ label: __('Content', 'lazy-blocks'), value: 'content' },
				{ label: __('List View', 'lazy-blocks'), value: 'list' },
				{ label: __('Styles', 'lazy-blocks'), value: 'styles' },
				{ label: __('Advanced', 'lazy-blocks'), value: 'advanced' },
			]}
			onChange={(value) =>
				updateData({
					group: value,
				})
			}
			__nextHasNoMarginBottom
		/>
	);
}
