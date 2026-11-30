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
	Path,
	SelectControl,
	SVG,
	ToolbarButton,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useRef } from '@wordpress/element';
import { escapeHTML } from '@wordpress/escape-html';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { create, getTextContent } from '@wordpress/rich-text';

/**
 * Internal dependencies.
 */
import BlockSlugControl from '../../../components/block-slug';
import IconPicker from '../../../components/icon-picker';
import Select from '../../../components/select';
import { isValidSlug } from '../../../utils/block-slug';
import {
	InspectorPopoverContent,
	useInspectorAnchor,
} from '../../block/inspector-popover';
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

const defaultBlockIcon = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M19 8h-1V6h-5v2h-2V6H6v2H5c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-8c0-1.1-.9-2-2-2zm.5 10c0 .3-.2.5-.5.5H5c-.3 0-.5-.2-.5-.5v-8c0-.3.2-.5.5-.5h14c.3 0 .5.2.5.5v8z" />
	</SVG>
);

const IconSettingsControl = ({ value, onChange, toolbar = false }) => {
	const toggle = useRef(null);
	const anchor = useInspectorAnchor(toggle);
	const label = __('Change icon', 'lazy-blocks');
	const Trigger = toolbar ? ToolbarButton : Button;
	let preview = defaultBlockIcon;

	if (/^dashicons/.test(value)) {
		preview = <span className={`dashicons ${value}`} />;
	} else if (value) {
		// eslint-disable-next-line react/no-danger
		preview = <span dangerouslySetInnerHTML={{ __html: value }} />;
	}

	return (
		<IconPicker.Dropdown
			compact
			className="lazyblocks-component-icon-picker-wrapper"
			value={value}
			onChange={onChange}
			popoverProps={{
				...(toolbar
					? {
							placement: 'bottom-start',
							shift: true,
							focusOnMount: 'firstElement',
						}
					: anchor),
				className:
					'lzb-block-builder-block-icon-picker lzb-hybrid-icon-picker',
			}}
			renderContent={(picker, onClose) => (
				<InspectorPopoverContent
					label={label}
					toggle={toggle}
					onClose={onClose}
				>
					{picker}
				</InspectorPopoverContent>
			)}
			renderToggle={({ isOpen, onToggle }) => (
				<Trigger
					ref={toggle}
					size={toolbar ? undefined : 'small'}
					className="lzb-block-builder-block-card-icon"
					label={label}
					showTooltip
					aria-expanded={isOpen}
					onClick={onToggle}
				>
					{preview}
				</Trigger>
			)}
		/>
	);
};

export function renderBlockIconSetting(data, updateData, toolbar = false) {
	return applyFilters(
		'lzb.constructor.general-settings.icon',
		<IconSettingsControl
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
		<div className="block-editor-block-card lzb-block-builder-block-summary">
			<div className="lzb-block-builder-block-card-header">
				<span className="block-editor-block-icon">{icon}</span>
				<RichText
					tagName="h2"
					className="block-editor-block-card__title lzb-block-builder-block-heading"
					aria-label={__('Title', 'lazy-blocks')}
					placeholder={__('(no title)', 'lazy-blocks')}
					allowedFormats={[]}
					disableLineBreaks
					value={escapeHTML(title || '')}
					onChange={(html) =>
						setTitle(getTextContent(create({ html })))
					}
					onBlur={maybeAddSlug}
				/>
				{actions}
			</div>
			{description}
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

export default function GeneralSettings({ data, updateData }) {
	const { slug, category, keywords } = data;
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
			<div className="lzb-block-builder-control-group">
				{settingsCategory}
				<div className="lzb-hybrid-summary">
					{existingFile ? (
						<div className="lzb-hybrid-static">
							<span>{__('Slug', 'lazy-blocks')}</span>
							<code>{slug}</code>
						</div>
					) : null}
					{(
						existingFile
							? settingsKeywords
							: settingsSlug || settingsKeywords
					) ? (
						<SettingRow
							heading={
								existingFile
									? undefined
									: __('Registration', 'lazy-blocks')
							}
							label={
								existingFile
									? __('Keywords', 'lazy-blocks')
									: __('Registration', 'lazy-blocks')
							}
							value={
								existingFile
									? keywords ||
										__('Add keywords', 'lazy-blocks')
									: slug || __('Set slug', 'lazy-blocks')
							}
						>
							{existingFile ? null : settingsSlug}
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
			</div>
		</PanelBody>
	);
}
