import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import slugify from 'slugify';

import getControlTypeData from '../../../../utils/get-control-type-data';
import { InspectorCardTitle } from '../../../block/inspector-card';
import { getLabelUpdate } from '../../controls/control-types';

export default function LabelRow(props) {
	const { updateData, data, id, locked } = props;

	function generateUniqueName() {
		const { name = '' } = data;

		if (!label || name) {
			return;
		}

		updateData({
			name: slugify(label, {
				replacement: '-',
				lower: true,
				remove: /[^\w\s$0-9-*+~.$(_)#&|'"!:;@/\\]/g,
			}),
		});
	}

	const { placeholder, alongside_text: alongsideText } = data;
	const label = decodeEntities(data.label || '');

	const controlTypeData = getControlTypeData(data.type);
	const allowNameUpdate = controlTypeData.restrictions.name_settings;

	return (
		<InspectorCardTitle
			id="lazyblocks-settings-row-label"
			aria-label={__('Label', 'lazy-blocks')}
			placeholder={
				placeholder || alongsideText || __('(no label)', 'lazy-blocks')
			}
			value={label}
			onChange={(value) =>
				updateData(getLabelUpdate(locked ? null : id, data, value))
			}
			onBlur={allowNameUpdate && !locked ? generateUniqueName : undefined}
		/>
	);
}
