/**
 * Styles.
 */
import './editor.scss';

/**
 * WordPress dependencies.
 */

import {
	BaseControl,
	Button,
	Notice,
	PanelBody,
	Path,
	SVG,
	TextareaControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { RawHTML } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BlockSlugControl from '../../../components/block-slug';
import IconPicker from '../../../components/icon-picker';
import Select from '../../../components/select';
import { isValidSlug } from '../../../utils/block-slug';

export const SlugSettingsControl = ({ value, onChange }) => {
	const isSlugValid = !value || isValidSlug(value);

	return (
		<>
			<BlockSlugControl
				label={__('Slug', 'lazy-blocks')}
				value={value}
				onChange={onChange}
			/>
			{!isSlugValid && (
				<Notice
					status="error"
					isDismissible={false}
					className="lzb-block-builder-notice"
				>
					{__(
						'Block slug must include only lowercase alphanumeric characters or dashes, and start with a letter. Example: lazyblock/my-custom-block',
						'lazy-blocks'
					)}
				</Notice>
			)}
		</>
	);
};

export const CategorySettingsControl = ({ value, onChange }) => {
	const { categories } = useSelect(
		(select) => ({
			categories: select('core/blocks').getCategories(),
		}),
		[]
	);

	let thereIsSelectedCat = false;
	const categoriesOpts = categories.map((cat) => {
		if (cat.slug === value) {
			thereIsSelectedCat = true;
		}
		return {
			value: cat.slug,
			label: cat.title,
		};
	});
	if (!thereIsSelectedCat) {
		categoriesOpts.push({
			value,
			label: value,
		});
	}

	return (
		<BaseControl
			id="lazyblocks-boxes-general-category"
			label={__('Category', 'lazy-blocks')}
		>
			<Select
				id="lazyblocks-boxes-general-category"
				isCreatable
				placeholder={__('Select category', 'lazy-blocks')}
				value={categoriesOpts.filter(
					(option) => option.value === value
				)}
				options={categoriesOpts}
				onChange={(val) => onChange(val.value)}
			/>
		</BaseControl>
	);
};

export const KeywordsSettingsControl = ({ value, onChange }) => {
	return (
		<BaseControl
			id="lazyblocks-boxes-general-keywords"
			label={__('Keywords', 'lazy-blocks')}
			help={__(
				'Make it easier to discover a block with keyword aliases',
				'lazy-blocks'
			)}
		>
			<Select
				id="lazyblocks-boxes-general-keywords"
				isCreatable
				isTags
				placeholder={__('Type keyword and push Enter', 'lazy-blocks')}
				value={(() => {
					if (value) {
						const result = value.split(',').map((val) => ({
							value: val,
							label: val,
						}));
						return result;
					}
					return [];
				})()}
				onChange={(val) => {
					let result = '';

					if (val) {
						val.forEach((optionData) => {
							if (optionData) {
								if (result) {
									result += ',';
								}

								result += optionData.value;
							}
						});
					}

					onChange(result);
				}}
			/>
		</BaseControl>
	);
};

const defaultBlockIcon = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M19 8h-1V6h-5v2h-2V6H6v2H5c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-8c0-1.1-.9-2-2-2zm.5 10c0 .3-.2.5-.5.5H5c-.3 0-.5-.2-.5-.5v-8c0-.3.2-.5.5-.5h14c.3 0 .5.2.5.5v8z" />
	</SVG>
);

export const IconSettingsControl = ({ value, onChange }) => {
	let preview = defaultBlockIcon;

	if (/^dashicons/.test(value)) {
		preview = <span className={`dashicons ${value}`} />;
	} else if (value) {
		// eslint-disable-next-line react/no-danger
		preview = <span dangerouslySetInnerHTML={{ __html: value }} />;
	}

	return (
		<IconPicker.Dropdown
			className="lazyblocks-component-icon-picker-wrapper"
			value={value}
			onChange={onChange}
			// Same placement as the color and typography popovers of the block inspector.
			popoverProps={{
				placement: 'left-start',
				offset: 36,
				shift: true,
				className: 'lzb-block-builder-block-icon-picker',
			}}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					className="lzb-block-builder-block-card-icon"
					label={__('Change icon', 'lazy-blocks')}
					showTooltip
					aria-expanded={isOpen}
					onClick={onToggle}
				>
					{preview}
				</Button>
			)}
		/>
	);
};

export function BlockCard({ data, title, editing, onEdit, actions }) {
	let icon = defaultBlockIcon;
	if (data.icon?.startsWith('dashicons')) {
		icon = <span className={`dashicons ${data.icon}`} />;
	} else if (data.icon) {
		icon = <RawHTML>{data.icon}</RawHTML>;
	}

	return (
		<div className="block-editor-block-card lzb-block-builder-block-summary">
			<div className="lzb-block-builder-block-card-header">
				<h2 className="block-editor-block-card__title lzb-block-builder-block-heading">
					<span
						aria-hidden="true"
						className="block-editor-block-icon"
					>
						{icon}
					</span>
					<span className="block-editor-block-card__name">
						{title || __('(no title)', 'lazy-blocks')}
					</span>
				</h2>
				{actions}
			</div>
			{data.description ? (
				<p className="block-editor-block-card__description">
					{data.description}
				</p>
			) : null}
			<Button
				className="lzb-block-builder-edit-toggle"
				variant="secondary"
				onClick={onEdit}
			>
				{editing
					? __('Exit block editing', 'lazy-blocks')
					: __('Edit block', 'lazy-blocks')}
			</Button>
		</div>
	);
}

export default function GeneralSettings({ data, updateData, title }) {
	const { slug, icon, category, description, keywords } = data;

	const settingsData = { data, updateData };

	const settingsSlug = applyFilters(
		'lzb.constructor.general-settings.slug',
		<SlugSettingsControl
			value={slug}
			onChange={(value) => updateData({ slug: value })}
		/>,
		settingsData
	);

	const settingsIcon = applyFilters(
		`lzb.constructor.general-settings.icon`,
		<IconSettingsControl
			value={icon}
			onChange={(value) => updateData({ icon: value })}
		/>,
		settingsData
	);

	const settingsCategory = applyFilters(
		`lzb.constructor.general-settings.category`,
		<CategorySettingsControl
			value={category}
			onChange={(val) => updateData({ category: val })}
		/>,
		settingsData
	);

	const settingsKeywords = applyFilters(
		`lzb.constructor.general-settings.keywords`,
		<KeywordsSettingsControl
			value={keywords}
			onChange={(val) => updateData({ keywords: val })}
		/>,
		settingsData
	);

	const settingsDescription = applyFilters(
		`lzb.constructor.general-settings.description`,
		<TextareaControl
			label={__('Description', 'lazy-blocks')}
			value={description}
			onChange={(value) => updateData({ description: value })}
			__nextHasNoMarginBottom
		/>,
		settingsData
	);

	return (
		<PanelBody title={__('General', 'lazy-blocks')}>
			<div className="lzb-block-builder-control-group">
				{title}
				{settingsSlug}
				{settingsIcon ? (
					<div className="lzb-block-builder-icon-field">
						<span>{__('Icon', 'lazy-blocks')}</span>
						{settingsIcon}
					</div>
				) : null}
				{settingsCategory}
				{settingsKeywords}
				{settingsDescription}
			</div>
		</PanelBody>
	);
}
