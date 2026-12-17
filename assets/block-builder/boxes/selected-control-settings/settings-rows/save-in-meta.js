/**
 * WordPress dependencies.
 */

import {
	ExternalLink,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function SaveInMetaRow(props) {
	const { updateData, data } = props;

	const enabled = data.save_in_meta === 'true';

	return (
		<div className="lzb-block-builder-control-group">
			<ToggleControl
				label={__('Save in post meta', 'lazy-blocks')}
				help={
					<>
						{__(
							'Stores this control’s value in a custom field on the post.',
							'lazy-blocks'
						)}{' '}
						<ExternalLink href="https://www.lazyblocks.com/docs/save-in-meta-h70el">
							{__('How to use', 'lazy-blocks')}
						</ExternalLink>
					</>
				}
				checked={enabled}
				onChange={(value) =>
					updateData({ save_in_meta: value ? 'true' : 'false' })
				}
				__nextHasNoMarginBottom
			/>
			{enabled ? (
				<TextControl
					label={__('Meta custom name (optional)', 'lazy-blocks')}
					value={data.save_in_meta_name}
					onChange={(value) =>
						updateData({ save_in_meta_name: value })
					}
					placeholder={data.name}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			) : null}
		</div>
	);
}
