/**
 * WordPress dependencies.
 */

import { Notice, PanelBody, TextControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import reservedAttributes from '../../../../utils/reserved-block-attributes';

const reservedBlockAttributes = new Set([
	...reservedAttributes,
	'ghostkitSpacings',
	'ghostkitSR',
]);

export default function NameRow(props) {
	const { updateData, data, id, fieldGroup, locked } = props;
	const { name = '', child_of: parent = '' } = data;
	const isValid = /^[A-Za-z0-9-_]*$/.test(name);
	const duplicate = useSelect(
		(select) => {
			if (fieldGroup || !name) return false;
			const { controls = {} } = select(
				'lazy-blocks/block-data'
			).getBlockData();
			return Object.entries(controls).some(
				([otherId, control]) =>
					id !== otherId &&
					control.name === name &&
					(control.child_of || '') === parent
			);
		},
		[fieldGroup, id, name, parent]
	);
	let message;
	if (!isValid) {
		message = __(
			'Control name must include only alphanumeric characters, dashes or underscores. Example: my-control-name',
			'lazy-blocks'
		);
	} else if (!fieldGroup && !parent && reservedBlockAttributes.has(name)) {
		message = __(
			'This name is reserved for block settings. Choose a different name.',
			'lazy-blocks'
		);
	} else if (duplicate) {
		message = __(
			'Another control already uses this name here. Choose a different name.',
			'lazy-blocks'
		);
	}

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
			{message && (
				<Notice
					status={isValid ? 'warning' : 'error'}
					isDismissible={false}
					className="lzb-block-builder-notice"
				>
					{message}
				</Notice>
			)}
		</PanelBody>
	);
}
