import { Icon } from '@wordpress/components';

// A small copy of the post editor. One unit is about one pixel of a card in a wide window. The
// blue area is the place of the fields, and it is as wide as the panels of WordPress.
const LEFT = 164;
const WIDTH = 72;

const box = (className, x, y, width, height, rx = 2) => (
	<rect {...{ className, x, y, width, height, rx }} />
);
const text = (tone, x, y, width, size = 4) =>
	box(`is-${tone}`, x, y - size / 2, width, size, size / 2);
const row = (y, width) => (
	<>
		{text('light', LEFT, y, 18)}
		{text('gray', LEFT + 32, y, width)}
	</>
);
const input = (y, height = 14) =>
	box('is-input', LEFT + 0.5, y + 0.5, WIDTH - 1, height - 1);
const place = (y, height) => box('is-place', 150, y, 100, height, 0);
const panel = (y, height) => (
	<>
		{place(y, height)}
		{text('accent', LEFT, y + 13, 26)}
		<path
			className="is-chevron is-open"
			d={`M229 ${y + 14.75}l3.5-3.5 3.5 3.5`}
		/>
	</>
);
const save = box('is-light', 214, 6, 24, 12);

const pictures = {
	document: (
		<>
			{save}
			{row(38, 34)}
			{row(50, 24)}
			{panel(62, 88)}
			{input(87)}
			{input(107)}
			{input(127)}
			<path
				className="is-edge"
				d="M0 24.5H250M150.5 24V150M150 61.5H250"
			/>
		</>
	),
	summary: (
		<>
			{save}
			{row(38, 34)}
			{row(50, 24)}
			{place(60, 22)}
			{text('accent', LEFT, 71, 18)}
			{box('is-accent', LEFT + 32, 66, 18, 10, 5)}
			<circle className="is-white" cx={LEFT + 45} cy="71" r="3" />
			{text('light', LEFT, 108, 30)}
			<path className="is-chevron" d="M229 106.25l3.5 3.5 3.5-3.5" />
			<path
				className="is-edge"
				d="M0 24.5H250M150.5 24V150M150 93.5H250"
			/>
		</>
	),
	// The pressed button of the sidebar is under the icon, which lies over the picture.
	sidebar: (
		<>
			{save}
			{box('is-dark', 190, 3.5, 17, 17)}
			{place(24, 126)}
			{text('accent', LEFT, 37, 34)}
			{input(62)}
			{input(82)}
			{input(102, 34)}
			<path
				className="is-edge"
				d="M0 24.5H250M150.5 24V150M150 49.5H250"
			/>
		</>
	),
	pre_publish: (
		<>
			{box('is-outline', 158.5, 6.5, 37, 11)}
			{box('is-accent', 204, 6, 38, 12)}
			{text('gray', LEFT, 38, 44)}
			{text('light', LEFT, 49, WIDTH)}
			{panel(62, 48)}
			{input(87)}
			<path
				className="is-edge"
				d="M0 24.5H250M150.5 0V150M150 61.5H250M150 109.5H250"
			/>
		</>
	),
	post_publish: (
		<>
			<circle className="is-success" cx="200" cy="43" r="9" />
			<path className="is-tick" d="M196.2 43.4l2.7 2.7 4.9-5.4" />
			{panel(62, 48)}
			{input(87)}
			<path
				className="is-edge"
				d="M0 24.5H250M150.5 0V150M150 61.5H250M150 109.5H250"
			/>
		</>
	),
};

export default function PlacePicture({ kind, icon }) {
	return (
		<span className="lzb-field-group-canvas__picture" aria-hidden="true">
			<svg viewBox="0 0 250 150">
				{text('gray', 27, 51, 50, 7)}
				{text('light', 27, 71, 96)}
				{text('light', 27, 83, 96)}
				{text('light', 27, 95, 58)}
				{pictures[kind]}
			</svg>
			{kind === 'sidebar' && (
				<span className="lzb-field-group-canvas__picture-icon">
					<Icon icon={icon} />
				</span>
			)}
		</span>
	);
}
