/* eslint-disable react/jsx-one-expression-per-line */
/**
 * WordPress dependencies.
 */

import {
	BaseControl,
	CheckboxControl,
	DropdownMenu,
	SelectControl,
	TextareaControl,
} from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal Dependencies
 */
import Copied from '../../components/copied';

const { navigator, lazyblocksToolsData: data } = window;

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
	const [destination, setDestination] = useState(
		data.themes?.some((theme) => theme.value === data.destination)
			? data.destination
			: 'site'
	);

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
				<div className="lzb-export-select-items">
					<BaseControl>
						<CheckboxControl
							label={__('Select all', 'lazy-blocks')}
							indeterminate={
								disabledCount > 0 && !nothingSelected
							}
							checked={
								Object.keys(
									disabledStates[`disabled${typeLabel}`]
								).length === 0
							}
							onChange={() => {
								const newDisabled = {};

								// disable all
								if (
									Object.keys(
										disabledStates[`disabled${typeLabel}`]
									).length === 0
								) {
									data[type].forEach((item) => {
										newDisabled[item.data.id] = true;
									});
								}

								if (typeLabel === 'Blocks') {
									setDisabledBlocks(newDisabled);
								} else if (typeLabel === 'Templates') {
									setDisabledTemplates(newDisabled);
								}
							}}
						/>
						{data[type].map((item) => {
							const isSelected =
								!disabledStates[`disabled${typeLabel}`][
									item.data.id
								];

							return (
								<CheckboxControl
									key={item.data.id}
									label={
										<>
											{type === 'blocks' ? (
												<>
													{item.data.icon &&
													/^dashicons/.test(
														item.data.icon
													) ? (
														<span
															className={
																item.data.icon
															}
														/>
													) : (
														''
													)}
													{item.data.icon &&
													!/^dashicons/.test(
														item.data.icon
													) ? (
														// eslint-disable-next-line react/no-danger
														<span
															dangerouslySetInnerHTML={{
																__html: item
																	.data.icon,
															}}
														/>
													) : (
														''
													)}{' '}
												</>
											) : (
												''
											)}
											{item.data.title}
										</>
									}
									checked={isSelected}
									onChange={() => {
										const newDisabled = {
											// eslint-disable-next-line react/no-access-state-in-setstate
											...disabledStates[
												`disabled${typeLabel}`
											],
										};

										if (
											isSelected &&
											!newDisabled[item.data.id]
										) {
											newDisabled[item.data.id] = true;
										} else if (
											!isSelected &&
											typeof newDisabled[item.data.id] !==
												'undefined'
										) {
											delete newDisabled[item.data.id];
										}

										if (typeLabel === 'Blocks') {
											setDisabledBlocks(newDisabled);
										} else if (typeLabel === 'Templates') {
											setDisabledTemplates(newDisabled);
										}
									}}
								/>
							);
						})}
					</BaseControl>
				</div>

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
							{/* biome-ignore lint/a11y/useButtonType: intentional opt-out kept from ESLint. */}
							<button
								className="button"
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
									<a
										className="button button-primary"
										aria-disabled={nothingSelected}
										href={
											nothingSelected
												? undefined
												: getDownloadUrl(type, 'zip')
										}
									>
										{__('Export Block', 'lazy-blocks')}
									</a>
									<DropdownMenu
										icon={
											<span
												className="dashicons dashicons-arrow-down-alt2"
												aria-hidden="true"
											/>
										}
										label={__(
											'More export formats',
											'lazy-blocks'
										)}
										toggleProps={{
											disabled:
												nothingSelected ||
												includesFiles,
										}}
										controls={[
											{
												title: __(
													'Export JSON',
													'lazy-blocks'
												),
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
		<div className="metabox-holder">
			<div className="postbox-container">
				<div id="normal-sortables">
					<div className="postbox-container">
						<div className="postbox">
							<h2 className="hndle">
								<span>
									{__('Export Blocks', 'lazy-blocks')}
								</span>
							</h2>
							{data.blocks && data.blocks.length ? (
								<div className="inside">
									<p>
										{__(
											'Select the blocks to include in a ZIP archive.',
											'lazy-blocks'
										)}
									</p>

									{renderExportContent('blocks')}
								</div>
							) : (
								<div className="inside">
									<p>
										{__('There are no blocks to export.')}
									</p>
								</div>
							)}
						</div>
						{data.templates && data.templates.length ? (
							<div className="postbox">
								<h2 className="hndle">
									<span>
										{__('Export Templates', 'lazy-blocks')}
									</span>
								</h2>
								<div className="inside">
									<p>
										{__(
											'Select the templates you would like to export and then select your export method. Use the download button to export to a .json file which you can then import to another Lazy Blocks installation. Use the generate button to export to PHP code which you can place in your theme.'
										)}
									</p>

									{renderExportContent('templates')}
								</div>
							</div>
						) : null}
					</div>
					<div className="postbox-container">
						<div className="postbox">
							<h2 className="hndle">
								<span>{__('Import', 'lazy-blocks')}</span>
							</h2>
							<div className="inside">
								<form
									method="post"
									encType="multipart/form-data"
								>
									<div className="lzb-export-select-items">
										<label htmlFor="lzb-import-file">
											{__('Block file', 'lazy-blocks')}
										</label>
										<input
											id="lzb-import-file"
											type="file"
											name="lzb_tools_import_json"
											accept=".zip,.json"
											aria-describedby="lzb-import-file-formats"
											required
										/>
										<p
											className="description"
											id="lzb-import-file-formats"
										>
											{__(
												'Choose a Lazy Blocks ZIP or JSON file.',
												'lazy-blocks'
											)}
										</p>
										<SelectControl
											label={__(
												'Save blocks in',
												'lazy-blocks'
											)}
											name="lzb_import_destination"
											value={destination}
											options={[
												{
													value: 'site',
													label: __(
														'Site',
														'lazy-blocks'
													),
												},
												...(data.themes || []),
											]}
											onChange={setDestination}
											help={
												destination === 'site'
													? __(
															'Blocks stay on this site when you change themes.',
															'lazy-blocks'
														)
													: __(
															'The files are saved in the selected theme’s blocks folder.',
															'lazy-blocks'
														)
											}
										/>
									</div>

									<input
										type="hidden"
										name="lzb_tools_import_nonce"
										value={data.nonce}
									/>

									<div className="lzb-export-buttons">
										{/* biome-ignore lint/a11y/useButtonType: the implicit "submit" type is what posts the import form. */}
										<button className="button button-primary">
											{__('Import Block', 'lazy-blocks')}
										</button>
									</div>
								</form>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	);
}
