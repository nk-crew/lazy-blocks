/**
 * WordPress dependencies.
 */

import { ExternalLink, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function SaveInMetaRow(props) {
	const { updateData, data } = props;

	return data.save_in_meta === 'true' ? (
		<div>
			<p className="lzb-hybrid-meta-description">
				{__(
					'Stores this control’s value in a custom field on the post.',
					'lazy-blocks'
				)}{' '}
				<ExternalLink href="https://www.lazyblocks.com/docs/examples/display-custom-fields-meta/">
					{__('How to use', 'lazy-blocks')}
				</ExternalLink>
			</p>
			<TextControl
				label={__('Meta custom name (optional)', 'lazy-blocks')}
				value={data.save_in_meta_name}
				onChange={(value) => updateData({ save_in_meta_name: value })}
				placeholder={data.name}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
		</div>
	) : null;
}
