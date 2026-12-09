/**
 * Styles.
 */
import './editor.scss';

/**
 * WordPress dependencies.
 */

import { RichText } from '@wordpress/block-editor';
import {
	BaseControl,
	Button,
	Notice,
	PanelBody,
	SelectControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { escapeHTML } from '@wordpress/escape-html';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { create, getTextContent } from '@wordpress/rich-text';

/**
 * Internal dependencies.
 */
import BlockSlugControl from '../../../components/block-slug';
import Select from '../../../components/select';
import { isValidSlug } from '../../../utils/block-slug';
import IconSetting from '../../block/icon-setting';
import InspectorCard, { InspectorCardTitle } from '../../block/inspector-card';
import SettingRow from '../../block/inspector-setting-row';
import { fileEditor } from '../../file-editor';
import useTitleSettings from '../title';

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

export function renderBlockIconSetting(data, updateData, toolbar = false) {
	return applyFilters(
		'lzb.constructor.general-settings.icon',
		<IconSetting
			value={data.icon}
			onChange={(value) => updateData({ icon: value })}
			toolbar={toolbar}
		/>,
		{ data, updateData }
	);
}

export function BlockCard({ data, updateData, editing, onEdit, actions }) {
	const { title, setTitle, maybeAddSlug } = useTitleSettings(
		data,
		updateData
	);
	const settingsData = { data, updateData };
	const icon = renderBlockIconSetting(data, updateData);
	const description = applyFilters(
		'lzb.constructor.general-settings.description',
		<RichText
			tagName="p"
			className="block-editor-block-card__description"
			aria-label={__('Description', 'lazy-blocks')}
			placeholder={__('Add a description', 'lazy-blocks')}
			allowedFormats={[]}
			disableLineBreaks
			value={escapeHTML(data.description || '')}
			onChange={(html) =>
				updateData({ description: getTextContent(create({ html })) })
			}
		/>,
		settingsData
	);

	return (
		<InspectorCard
			icon={icon}
			title={
				<InspectorCardTitle
					aria-label={__('Title', 'lazy-blocks')}
					placeholder={__('(no title)', 'lazy-blocks')}
					value={title}
					onChange={setTitle}
					onBlur={maybeAddSlug}
				/>
			}
			description={description}
			actions={actions}
		>
			<Button
				className="lzb-block-builder-edit-toggle"
				variant="secondary"
				onClick={onEdit}
			>
				{editing
					? __('Exit block editing', 'lazy-blocks')
					: __('Edit block', 'lazy-blocks')}
			</Button>
		</InspectorCard>
	);
}

export default function GeneralSettings({ data, updateData }) {
	const { slug, category, keywords } = data;
	const published = useSelect(
		(select) =>
			select('core/editor').getCurrentPostAttribute('status') ===
			'publish',
		[]
	);
	const categoryLabel = useSelect(
		(select) =>
			select('core/blocks')
				.getCategories()
				.find(({ slug: key }) => key === category)?.title,
		[category]
	);
	const themes = fileEditor?.themes || [];
	const existingFile = fileEditor && !themes.length;

	const settingsData = { data, updateData };

	const settingsSlug = applyFilters(
		'lzb.constructor.general-settings.slug',
		<SlugSettingsControl
			value={slug}
			onChange={(value) => updateData({ slug: value })}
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

	const destination = themes.find(
		({ value }) => value === data.theme_destination
	);

	return (
		<PanelBody title={__('General', 'lazy-blocks')}>
			<div className="lzb-hybrid-summary">
				{settingsCategory ? (
					<SettingRow
						label={__('Category', 'lazy-blocks')}
						value={
							categoryLabel ||
							category ||
							__('Select category', 'lazy-blocks')
						}
					>
						{settingsCategory}
					</SettingRow>
				) : null}
				{existingFile ? (
					<div className="lzb-hybrid-static">
						<span>{__('Slug', 'lazy-blocks')}</span>
						<code>{slug}</code>
					</div>
				) : null}
				{!existingFile && settingsSlug ? (
					<SettingRow
						label={__('Slug', 'lazy-blocks')}
						value={slug || __('Set slug', 'lazy-blocks')}
					>
						{settingsSlug}
						{published && !fileEditor ? (
							<Notice
								status="warning"
								isDismissible={false}
								className="lzb-block-builder-notice"
							>
								{__(
									'Changing the slug or namespace can make this block unavailable in content that already uses it.',
									'lazy-blocks'
								)}
							</Notice>
						) : null}
					</SettingRow>
				) : null}
				{settingsKeywords ? (
					<SettingRow
						label={__('Keywords', 'lazy-blocks')}
						value={
							keywords?.split(',').join(', ') ||
							__('Add keywords', 'lazy-blocks')
						}
					>
						{settingsKeywords}
					</SettingRow>
				) : null}
				{themes.length ? (
					<SettingRow
						label={__('Save block in', 'lazy-blocks')}
						value={
							destination?.label ||
							__('Choose a theme', 'lazy-blocks')
						}
					>
						<SelectControl
							label={__('Save block in', 'lazy-blocks')}
							value={data.theme_destination}
							options={themes}
							onChange={(theme_destination) =>
								updateData({ theme_destination })
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					</SettingRow>
				) : null}
			</div>
		</PanelBody>
	);
}
