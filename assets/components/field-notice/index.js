import './editor.scss';

import { Notice } from '@wordpress/components';

/**
 * Message about the value of one field. It stays right under the help of the field.
 *
 * @param {Object} props          Component props.
 * @param {string} props.id       Id for the `errorId` of the field frame.
 * @param {string} props.status   Notice status.
 * @param {Object} props.children Message.
 */
export default function FieldNotice({ id, status = 'error', children }) {
	return (
		<div id={id} className="lzb-field-notice">
			<Notice status={status} isDismissible={false}>
				{children}
			</Notice>
		</div>
	);
}
