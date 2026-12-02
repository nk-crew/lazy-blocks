import { Button, Path, SVG } from '@wordpress/components';

const backIcon = (
	<SVG viewBox="0 0 24 24">
		<Path d="m14.5 6-6 6 6 6 1-1-5-5 5-5z" />
	</SVG>
);

export default function InspectorBack({ buttonRef, onClick, children }) {
	return (
		<Button
			className="lzb-block-builder-inspector-back"
			ref={buttonRef}
			icon={backIcon}
			onClick={onClick}
		>
			{children}
		</Button>
	);
}
