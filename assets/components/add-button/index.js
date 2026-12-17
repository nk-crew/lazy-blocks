import './editor.scss';

import { Button } from '@wordpress/components';
import { forwardRef } from '@wordpress/element';
import classnames from 'classnames/dedupe';

/**
 * Dashed button that ends a list and adds an item to it.
 *
 * @param {Object} props Props of `Button`.
 */
export default forwardRef(function AddButton({ className, ...props }, ref) {
	return (
		<Button
			ref={ref}
			className={classnames('lzb-add-button', className)}
			{...props}
		/>
	);
});
