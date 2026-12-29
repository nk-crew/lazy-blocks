import {
	Button,
	CheckboxControl,
	Dropdown,
	MenuGroup,
	MenuItem,
	Notice,
} from '@wordpress/components';
import { createPortal, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import AddButton from '../components/add-button';
import { plus } from '../components/wordpress-icons';
import PlacePicture from './place-picture';

function useCanvas() {
	const [canvas, setCanvas] = useState(null);

	useEffect(() => {
		const findCanvas = () => {
			const root = document.querySelector(
				'.editor-visual-editor, .edit-post-visual-editor'
			);
			if (!root) return false;
			setCanvas(root);
			return true;
		};
		if (findCanvas()) return;
		const observer = new MutationObserver(() => {
			if (findCanvas()) observer.disconnect();
		});
		observer.observe(document.body, { childList: true, subtree: true });
		return () => observer.disconnect();
	}, []);

	return canvas;
}

// Parts of the right sidebar that hold the fields of a place.
export const placeParts = {
	summary: '.lzb-field-group-summary',
	document: '.lzb-field-group-document',
	sidebar: '.lzb-field-group-sidebar',
	pre_publish: '.lzb-field-group-publication-sidebar',
	post_publish: '.lzb-field-group-publication-sidebar',
};

let tints = [];

// Scrolls to a place and tints it for a moment, also when it is already on the screen. A sidebar
// that was closed renders a few frames later.
function pointAt(kind, frames = 20) {
	const parts = [...document.querySelectorAll(placeParts[kind])];
	if (!parts.length) {
		if (frames) requestAnimationFrame(() => pointAt(kind, frames - 1));
		return;
	}
	const isCalm = window.matchMedia(
		'(prefers-reduced-motion: reduce)'
	).matches;
	const behavior = isCalm ? 'auto' : 'smooth';
	const area = parts[0].closest('.interface-complementary-area');
	if (kind === 'summary' || kind === 'document') {
		const fits =
			kind === 'summary' && parts[0].offsetHeight < area.clientHeight;
		parts[0].scrollIntoView({ block: fits ? 'center' : 'start', behavior });
	} else {
		area.scrollTo({ top: 0, behavior });
	}
	const tint = 'rgba(var(--wp-admin-theme-color--rgb), 0.16)';
	for (const old of tints) old.cancel();
	tints = parts.map((part) =>
		part.animate(
			[
				{ backgroundColor: tint },
				// Fades to the color of the place, which a pointer over the card tints too.
				{ backgroundColor: tint, offset: 0.4 },
			],
			{
				duration: 1200,
				easing: isCalm ? 'steps(1, end)' : 'ease-out',
				// Above the fields, which have a background of their own.
				pseudoElement: '::after',
			}
		)
	);
}

function AddMenu({ targets, onAddSidebar, isWide }) {
	return (
		<Dropdown
			className={
				isWide
					? 'lzb-field-group-canvas__add is-wide'
					: 'lzb-field-group-canvas__add'
			}
			popoverProps={{ placement: isWide ? 'bottom' : 'bottom-end' }}
			renderToggle={({ isOpen, onToggle }) => {
				const props = {
					'aria-expanded': isOpen,
					'aria-haspopup': 'true',
					onClick: onToggle,
				};
				return isWide ? (
					<AddButton {...props}>
						{__('Add field', 'lazy-blocks')}
					</AddButton>
				) : (
					<Button
						icon={plus}
						label={__('Add field', 'lazy-blocks')}
						{...props}
					/>
				);
			}}
			renderContent={({ onClose }) => (
				<div className="lzb-field-group-canvas__targets">
					<MenuGroup label={__('Add a field to', 'lazy-blocks')}>
						{targets.map(({ key, icon, label, open }) => (
							<MenuItem
								key={key}
								icon={icon}
								iconPosition="left"
								onClick={() => {
									onClose();
									open();
								}}
							>
								{label}
							</MenuItem>
						))}
					</MenuGroup>
					<MenuGroup>
						<MenuItem
							icon={plus}
							iconPosition="left"
							onClick={() => {
								onClose();
								onAddSidebar();
							}}
						>
							{__('New plugin sidebar', 'lazy-blocks')}
						</MenuItem>
					</MenuGroup>
				</div>
			)}
		/>
	);
}

function Place({ place }) {
	const { icon, title, description, count, current, open, kind } = place;
	return (
		<li>
			<button
				type="button"
				className="lzb-field-group-canvas__place"
				data-kind={kind}
				aria-current={current ? 'true' : undefined}
				onClick={() => {
					open();
					requestAnimationFrame(() => pointAt(kind));
				}}
			>
				<PlacePicture kind={kind} icon={icon} />
				<span className="lzb-field-group-canvas__place-title">
					{title}
				</span>
				<span className="lzb-field-group-canvas__place-description">
					{description}
				</span>
				<span className="lzb-field-group-canvas__place-count">
					{count
						? sprintf(
								// translators: %d: number of fields.
								_n(
									'%d field',
									'%d fields',
									count,
									'lazy-blocks'
								),
								count
							)
						: __('Empty', 'lazy-blocks')}
				</span>
			</button>
		</li>
	);
}

export default function GroupCanvas({
	title,
	onTitle,
	group,
	postTypes,
	onPostType,
	places,
	targets,
	onAddSidebar,
	readOnly,
	error,
}) {
	const canvas = useCanvas();
	if (!canvas) return null;

	const types = [
		...new Set([...Object.keys(postTypes), ...group.post_types]),
	];
	const isEmpty = !places.some(({ count }) => count);
	const addMenu = { targets, onAddSidebar };

	return createPortal(
		<div className="lzb-field-group-canvas">
			{error && (
				<Notice status="warning" isDismissible={false}>
					{error}
				</Notice>
			)}
			{readOnly ? (
				<h1 className="lzb-field-group-canvas__title">{title}</h1>
			) : (
				<input
					type="text"
					className="lzb-field-group-canvas__title"
					aria-label={__('Field group title', 'lazy-blocks')}
					placeholder={__('Add title', 'lazy-blocks')}
					value={title}
					onChange={(event) => onTitle(event.target.value)}
				/>
			)}
			{!readOnly && (
				<fieldset className="lzb-field-group-canvas__section">
					<legend className="lzb-field-group-canvas__heading">
						{__('Post types', 'lazy-blocks')}
					</legend>
					<div className="lzb-field-group-canvas__choices">
						{types.map((type) => {
							const { label, missing } = postTypes[type] || {
								label: type,
								missing: [
									__('Registered post type', 'lazy-blocks'),
								],
							};
							return (
								<CheckboxControl
									key={type}
									label={label}
									__nextHasNoMarginBottom
									checked={group.post_types.includes(type)}
									help={
										missing.length
											? sprintf(
													// translators: %s: required post type capabilities.
													__(
														'Unavailable. Requires %s.',
														'lazy-blocks'
													),
													missing.join(', ')
												)
											: undefined
									}
									onChange={(checked) =>
										onPostType(type, checked)
									}
								/>
							);
						})}
					</div>
				</fieldset>
			)}
			{places.length > 0 && (
				<section
					className="lzb-field-group-canvas__section"
					aria-labelledby="lzb-field-group-places"
				>
					<div className="lzb-field-group-canvas__heading">
						<h2 id="lzb-field-group-places">
							{__('Where fields appear', 'lazy-blocks')}
						</h2>
						{!isEmpty && <AddMenu {...addMenu} />}
					</div>
					<ul className="lzb-field-group-canvas__list">
						{places.map((place) => (
							<Place key={place.key} place={place} />
						))}
					</ul>
					{isEmpty && <AddMenu {...addMenu} isWide />}
				</section>
			)}
		</div>,
		canvas
	);
}
