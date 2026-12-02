/**
 * WordPress dependencies.
 */

import { Notice, PanelBody, TextControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

function checkNameSlug(slug) {
	return /^[A-Za-z0-9-_]*$/.test(slug);
}

export default function NameRow(props) {
	const [isNameValid, setIsNameValid] = useState(true);

	const { updateData, data, fieldGroup, locked } = props;

	const { name = '' } = data;

	useEffect(() => {
		const isValid = checkNameSlug(name);

		if (isValid !== isNameValid) {
			setIsNameValid(isValid);
		}
	}, [isNameValid, name]);

	return (
		<PanelBody>
			<TextControl
				label={
					fieldGroup
						? __('Meta key', 'lazy-blocks')
						: __('Name', 'lazy-blocks')
				}
				readOnly={locked}
				value={name}
				onChange={(value) => updateData({ name: value })}
			/>
			{!isNameValid ? (
				<Notice
					status="error"
					isDismissible={false}
					className="lzb-block-builder-notice"
				>
					{__(
						'Control name must include only alphanumeric characters, dashes or underscores. Example: my-control-name',
						'lazy-blocks'
					)}
				</Notice>
			) : (
				''
			)}
		</PanelBody>
	);
}
