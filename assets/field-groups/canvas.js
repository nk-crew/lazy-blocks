import {
	CheckboxControl,
	Dropdown,
	Icon,
	MenuGroup,
	MenuItem,
	Notice,
	ToggleControl,
} from '@wordpress/components';
import { createPortal, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import AddButton from '../components/add-button';
import { chevronRight, plus } from '../components/wordpress-icons';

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

function SampleArticle() {
	return (
		<article className="lzb-field-group-sample">
			<h1>{__('A Field Guide to Tides', 'lazy-blocks')}</h1>
			<p>
				{__(
					'A handbook for reading the shoreline, from the first exposed sandbank to the last pool at high tide.',
					'lazy-blocks'
				)}
			</p>
		</article>
	);
}

function PostTypes({ postTypes, selected, onChange }) {
	const types = [...new Set([...Object.keys(postTypes), ...selected])];
	return (
		<fieldset className="lzb-field-group-canvas__types">
			<legend className="lzb-field-group-canvas__heading">
				{__('Post types', 'lazy-blocks')}
			</legend>
			<p className="lzb-field-group-canvas__help">
				{__(
					'Authors see these fields while editing the selected post types.',
					'lazy-blocks'
				)}
			</p>
			<div className="lzb-field-group-canvas__choices">
				{types.map((type) => {
					const { label, missing } = postTypes[type] || {
						label: type,
						missing: [__('Registered post type', 'lazy-blocks')],
					};
					return (
						<CheckboxControl
							key={type}
							label={label}
							__nextHasNoMarginBottom
							checked={selected.includes(type)}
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
							onChange={(checked) => onChange(type, checked)}
						/>
					);
				})}
			</div>
		</fieldset>
	);
}

function Places({ places, targets, onAddSidebar }) {
	return (
		<section
			className="lzb-field-group-canvas__places"
			aria-labelledby="lzb-field-group-places"
		>
			<h2
				id="lzb-field-group-places"
				className="lzb-field-group-canvas__heading"
			>
				{__('Where fields appear', 'lazy-blocks')}
			</h2>
			<p className="lzb-field-group-canvas__help">
				{__(
					'Open a place to add fields and panels to it.',
					'lazy-blocks'
				)}
			</p>
			<ul className="lzb-field-group-canvas__list">
				{places.map((place) => (
					<li key={place.key}>
						<button
							type="button"
							className="lzb-field-group-canvas__place"
							aria-current={place.active ? 'true' : undefined}
							onClick={place.open}
						>
							<span className="lzb-field-group-canvas__place-icon">
								<Icon icon={place.icon} />
							</span>
							<span className="lzb-field-group-canvas__place-text">
								<span className="lzb-field-group-canvas__place-title">
									{place.title}
								</span>
								<span className="lzb-field-group-canvas__place-description">
									{place.description}
								</span>
							</span>
							<span className="lzb-field-group-canvas__place-count">
								{place.count
									? sprintf(
											// translators: %d: number of fields.
											_n(
												'%d field',
												'%d fields',
												place.count,
												'lazy-blocks'
											),
											place.count
										)
									: __('Empty', 'lazy-blocks')}
							</span>
							<Icon
								icon={chevronRight}
								className="lzb-field-group-canvas__place-arrow"
							/>
						</button>
					</li>
				))}
			</ul>
			{onAddSidebar && (
				<Dropdown
					className="lzb-block-builder-controls-inspector lzb-field-group-canvas__add"
					popoverProps={{ placement: 'bottom-start' }}
					renderToggle={({ isOpen, onToggle }) => (
						<AddButton
							className="lzb-block-builder-inspector-appender"
							aria-expanded={isOpen}
							aria-haspopup="true"
							onClick={onToggle}
						>
							{__('Add field', 'lazy-blocks')}
						</AddButton>
					)}
					renderContent={({ onClose }) => (
						<div className="lzb-field-group-canvas__targets">
							<MenuGroup
								label={__('Add a field to', 'lazy-blocks')}
							>
								{targets.map((target) => (
									<MenuItem
										key={target.key}
										icon={target.icon}
										iconPosition="left"
										onClick={() => {
											onClose();
											target.open();
										}}
									>
										{target.label}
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
			)}
		</section>
	);
}

export default function GroupCanvas({
	title,
	onTitle,
	group,
	postTypes,
	onPostType,
	preview,
	onPreview,
	places,
	onAddSidebar,
	targets,
	readOnly,
	error,
}) {
	const canvas = useCanvas();
	if (!canvas) return null;

	return createPortal(
		<div className="lzb-field-group-canvas">
			<div className="lzb-field-group-canvas__bar">
				<span className="lzb-field-group-canvas__eyebrow">
					{__('Field group', 'lazy-blocks')}
				</span>
				{!readOnly && (
					<ToggleControl
						label={__('Author preview', 'lazy-blocks')}
						checked={preview}
						onChange={onPreview}
						__nextHasNoMarginBottom
					/>
				)}
			</div>
			{error && (
				<Notice status="warning" isDismissible={false}>
					{error}
				</Notice>
			)}
			{preview ? (
				<SampleArticle />
			) : (
				<div className="lzb-field-group-canvas__settings">
					{readOnly ? (
						<h1 className="lzb-field-group-canvas__title">
							{title}
						</h1>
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
						<PostTypes
							postTypes={postTypes}
							selected={group.post_types}
							onChange={onPostType}
						/>
					)}
					{places.length > 0 && (
						<Places
							places={places}
							targets={targets}
							onAddSidebar={onAddSidebar}
						/>
					)}
				</div>
			)}
		</div>,
		canvas
	);
}
