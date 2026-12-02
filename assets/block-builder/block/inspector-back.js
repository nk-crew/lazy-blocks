import { Button } from '@wordpress/components';
import { arrowLeft } from '../../components/wordpress-icons';

export default function InspectorBack({ buttonRef, onClick, children }) {
	return (
		<Button
			className="lzb-block-builder-inspector-back"
			ref={buttonRef}
			icon={arrowLeft}
			onClick={onClick}
		>
			{children}
		</Button>
	);
}
