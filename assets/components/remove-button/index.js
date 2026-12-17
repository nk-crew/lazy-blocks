import './editor.scss';

import { Button } from '@wordpress/components';
import classnames from 'classnames/dedupe';
import { trash } from '../wordpress-icons';

/**
 * Button that removes an item from a list.
 *
 * @param {Object} props Props of `Button`.
 */
export default function RemoveButton({ className, ...props }) {
	return (
		<Button
			className={classnames('lzb-remove-button', className)}
			size="small"
			icon={trash}
			{...props}
		/>
	);
}
