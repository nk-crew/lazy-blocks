/* eslint-disable react/jsx-one-expression-per-line */
/**
 * WordPress dependencies.
 */

import {
	Button,
	CheckboxControl,
	DropdownMenu,
	Path,
	SVG,
	TextareaControl,
} from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal Dependencies
 */
import Copied from '../../components/copied';
import ImportForm from './import-form';

const { navigator, lazyblocksToolsData: data } = window;
const chevronDown = (
	<SVG
		viewBox="0 0 24 24"
		style={{ fill: 'none' }}
		stroke="currentColor"
		strokeWidth="1.5"
		aria-hidden="true"
	>
		<Path d="M7 11L12 15L17 11" />
	</SVG>
);

/**
 * Component
 */
export default function Templates() {
	const [showBlocksPHP, setShowBlocksPHP] = useState(false);
	const [showTemplatesPHP, setShowTemplatesPHP] = useState(false);
	const [disabledBlocks, setDisabledBlocks] = useState({});
	const [disabledTemplates, setDisabledTemplates] = useState({});
	const [copiedBlocks, setCopiedBlocks] = useState(false);
	const [copiedTemplates, setCopiedTemplates] = useState(false);

	const showStates = {
		showBlocksPHP,
		showTemplatesPHP,
	};
	const disabledStates = {
		disabledBlocks,
		disabledTemplates,
	};
	const copiedStates = {
		copiedBlocks,
		copiedTemplates,
	};

	const copiedTimeouts = useRef({});

	function getDownloadUrl(type = 'blocks', format = 'json') {
		const typeLabel = type.charAt(0).toUpperCase() + type.slice(1);
		let url = window.location.href;

		// Add export nonce for CSRF protection
		if (data.export_nonce) {
			url += `&lazyblocks_export_nonce=${data.export_nonce}`;
		}

		if (format === 'zip') {
			url += '&lazyblocks_export_format=zip';
		}

		data[type].forEach((item) => {
			if (!disabledStates[`disabled${typeLabel}`][item.data.id]) {
				const key = item.data.file_backed ? 'files' : type;
				url += `&lazyblocks_export_${key}[]=${encodeURIComponent(item.data.id)}`;
			}
		});

		return url;
	}

	/**
	 * Get blocks/templates PHP string code depending on checked post types.
	 *
	 * @param {string} type - blocks or templates.
	 *
	 * @return {string} code.
	 */
	function getPHPStringCode(type = 'blocks') {
		const typeLabel = type.charAt(0).toUpperCase() + type.slice(1);

		let result = '';

		data[type].forEach((item) => {
			if (!disabledStates[`disabled${typeLabel}`][item.data.id]) {
				result += item.php_string_code;
			}
		});

		if (result) {
			result = `add_action( 'lzb/init', function() {\n${result}\n} );`;
		}

		return result;
	}

	function copyPHPStringCode(type = 'blocks') {
		const typeLabel = type.charAt(0).toUpperCase() + type.slice(1);

		navigator.clipboard.writeText(getPHPStringCode(type)).then(() => {
			if (typeLabel === 'Blocks') {
				setCopiedBlocks(true);
			} else if (typeLabel === 'Templates') {
				setCopiedTemplates(true);
			}

			clearTimeout(copiedTimeouts.current[typeLabel]);

			copiedTimeouts.current[typeLabel] = setTimeout(() => {
				if (typeLabel === 'Blocks') {
					setCopiedBlocks(false);
				} else if (typeLabel === 'Templates') {
					setCopiedTemplates(false);
				}
			}, 350);
		});
	}

	function renderExportContent(type = 'blocks') {
		const typeLabel = type.charAt(0).toUpperCase() + type.slice(1);
		const disabledCount = Object.keys(
			disabledStates[`disabled${typeLabel}`]
		).length;
		const nothingSelected = disabledCount === data[type].length;
		const includesFiles = data[type].some(
			(item) =>
				item.data.file_backed &&
				!disabledStates[`disabled${typeLabel}`][item.data.id]
		);

		return (
			<>
				<fieldset className="lzb-export-selection">
					<legend className="screen-reader-text">
						{type === 'blocks'
							? __('Blocks to export', 'lazy-blocks')
							: __('Templates to export', 'lazy-blocks')}
					</legend>
					<div className="lzb-export-select-all">
						<CheckboxControl
							label={__('Select all', 'lazy-blocks')}
							checked={disabledCount === 0}
							indeterminate={
								disabledCount > 0 && !nothingSelected
							}
							onChange={() => {
								const disabled = disabledCount
									? {}
									: Object.fromEntries(
											data[type].map(({ data: item }) => [
												item.id,
												true,
											])
										);
								if (type === 'blocks') {
									setDisabledBlocks(disabled);
								} else {
									setDisabledTemplates(disabled);
								}
							}}
						/>
					</div>
					{data[type].map(({ data: item }) => (
						<CheckboxControl
							key={item.id}
							label={
								<>
									{type === 'blocks' && item.icon ? (
										/^dashicons/.test(item.icon) ? (
											<span
												className={`lzb-export-icon ${item.icon}`}
												aria-hidden="true"
											/>
										) : (
											<span
												className="lzb-export-icon"
												aria-hidden="true"
												dangerouslySetInnerHTML={{
													__html: item.icon,
												}}
											/>
										)
									) : null}
									<span>
										{item.title ||
											__('(no title)', 'lazy-blocks')}
									</span>
								</>
							}
							checked={
								!disabledStates[`disabled${typeLabel}`][item.id]
							}
							onChange={(isSelected) => {
								const updateSelection =
									type === 'blocks'
										? setDisabledBlocks
										: setDisabledTemplates;
								updateSelection((previous) => {
									const disabled = { ...previous };
									if (isSelected) {
										delete disabled[item.id];
									} else {
										disabled[item.id] = true;
									}
									return disabled;
								});
							}}
						/>
					))}
				</fieldset>

				{showStates[`show${typeLabel}PHP`] ? (
					<>
						<div className="lzb-export-textarea">
							<TextareaControl
								className="lzb-export-code"
								readOnly
								value={getPHPStringCode(type)}
								__next40pxDefaultSize
							/>
						</div>
						<div className="lzb-export-buttons">
							<button
								className="button"
								type="button"
								onClick={() => {
									copyPHPStringCode(type);
								}}
							>
								{__('Copy to Clipboard', 'lazy-blocks')}
								{copiedStates[`copied${typeLabel}`] ? (
									<Copied />
								) : (
									''
								)}
							</button>
						</div>
					</>
				) : (
					<div className="lzb-export-buttons">
						{type === 'blocks' ? (
							<>
								<div className="lzb-export-split">
									<Button
										variant="primary"
										__next40pxDefaultSize
										disabled={nothingSelected}
										href={
											nothingSelected
												? undefined
												: getDownloadUrl(type, 'zip')
										}
									>
										{__('Export Block', 'lazy-blocks')}
									</Button>
									<DropdownMenu
										icon={chevronDown}
										label={__(
											'More export formats',
											'lazy-blocks'
										)}
										toggleProps={{
											variant: 'primary',
											__next40pxDefaultSize: true,
											disabled: nothingSelected,
										}}
										controls={[
											{
												title: __(
													'Export JSON',
													'lazy-blocks'
												),
												isDisabled: includesFiles,
												onClick: () =>
													window.location.assign(
														getDownloadUrl(type)
													),
											},
											{
												title: __(
													'Generate PHP',
													'lazy-blocks'
												),
												isDisabled: includesFiles,
												onClick: () =>
													setShowBlocksPHP(true),
											},
										]}
									/>
								</div>
								{includesFiles ? (
									<p className="description">
										{__(
											'ZIP includes file blocks. JSON and PHP are available for Site blocks.',
											'lazy-blocks'
										)}
									</p>
								) : null}
							</>
						) : (
							<>
								<a
									className="button button-primary"
									aria-disabled={nothingSelected}
									href={
										nothingSelected
											? undefined
											: getDownloadUrl(type)
									}
								>
									{__('Export JSON', 'lazy-blocks')}
								</a>
								<button
									type="button"
									className="button"
									onClick={() => setShowTemplatesPHP(true)}
									disabled={nothingSelected}
								>
									{__('Generate PHP', 'lazy-blocks')}
								</button>
							</>
						)}
					</div>
				)}
			</>
		);
	}

	return (
		<div className="metabox-holder lzb-tools-grid">
			<div>
				<section className="postbox">
					<h2 className="hndle">
						{__('Export Blocks', 'lazy-blocks')}
					</h2>
					<div className="inside">
						{data.blocks.length ? (
							renderExportContent('blocks')
						) : (
							<p>
								{__(
									'There are no blocks to export.',
									'lazy-blocks'
								)}
							</p>
						)}
					</div>
				</section>
				{data.templates.length ? (
					<section className="postbox">
						<h2 className="hndle">
							{__('Export Templates', 'lazy-blocks')}
						</h2>
						<div className="inside">
							{renderExportContent('templates')}
						</div>
					</section>
				) : null}
			</div>
			<section className="postbox">
				<h2 className="hndle">{__('Import', 'lazy-blocks')}</h2>
				<div className="inside">
					<ImportForm
						themes={data.themes}
						initialDestination={data.destination}
						nonce={data.nonce}
					/>
				</div>
			</section>
		</div>
	);
}
