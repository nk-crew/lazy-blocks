/**
 * Styles.
 */
import './editor.scss';

import { Button, TextControl } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { useDispatch, useSelect, select as wpSelect } from '@wordpress/data';
/**
 * WordPress dependencies.
 */
import { useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
/**
 * External dependencies.
 */
import classnames from 'classnames/dedupe';
import slugify from 'slugify';

/**
 * Internal dependencies.
 */
import IconSetting from '../../block/icon-setting';
import { templates } from './templates';

const { is_pro: isPro } = window.lazyblocksBlockBuilderData;

export default function Wizard({ onClose }) {
	// Filtered on every render and not at the module level, because the scripts
	// adding their own templates may run after this one.
	const wizardTemplates = applyFilters(
		'lzb.constructor.wizard.templates',
		templates
	);

	// A filter may replace the whole collection, so nothing here can rely on a
	// specific preset being present.
	const firstTemplate = Object.keys(wizardTemplates)[0] || '';
	const firstTemplateData = wizardTemplates[firstTemplate] || {};

	const [template, setTemplate] = useState(firstTemplate);
	const [icon, setIcon] = useState(firstTemplateData.blockIcon);
	/* translators: %s: Block preset name. */
	const presetTitle = __('%s Block', 'lazy-blocks');
	const [title, setTitle] = useState(
		firstTemplate ? sprintf(presetTitle, firstTemplateData.title) : ''
	);
	const [slug, setSlug] = useState(
		firstTemplate ? `${firstTemplate}-block` : ''
	);
	const {
		updateBlockData,
		addControl,
		clearSelectedControl,
		updateTitle,
		resetHistory,
	} = useDispatch('lazy-blocks/block-data');

	const { postType } = useSelect((select) => {
		const { getCurrentPostType } = select('core/editor');

		return {
			postType: getCurrentPostType(),
		};
	}, []);

	const [, setPostTitle] = useEntityProp('postType', postType, 'title');

	function generateSlug(val) {
		const newSlug = slugify(val, {
			replacement: '-',
			lower: true,
			remove: /[^\w\s$0-9-*+~.$(_)#&|'"!:;@/\\]/g,
		});

		setSlug(newSlug || `${template}-block`);
	}

	async function addControlWithId(data) {
		await addControl(data);

		// Get block data to find the ID of the repeater
		const blockData = wpSelect('lazy-blocks/block-data').getBlockData();

		let addedBlockId = null;
		Object.keys(blockData.controls)
			.reverse()
			.forEach((id) => {
				if (blockData.controls[id].name === data.name) {
					addedBlockId = id;
				}
			});

		return addedBlockId;
	}

	/**
	 * Process and add controls with proper parent-child relationships
	 *
	 * @param {Array} controls - Array of control objects
	 *
	 * @return {Promise<void>}
	 */
	async function processControls(controls) {
		// Map to store control names to their IDs once added
		const controlIdMap = {};

		// First, add all parent controls (non-child controls)
		const parentControls = Object.values(controls).filter(
			(control) => !control.child_of
		);

		// Add each parent control and track its ID
		for (const control of parentControls) {
			const controlId = await addControlWithId(control);

			if (controlId) {
				controlIdMap[control.name] = controlId;
			}
		}

		// Add all child controls with the correct parent ID.
		const childControls = Object.values(controls).filter(
			(control) => control.child_of
		);

		for (const control of childControls) {
			const parentId = controlIdMap[control.child_of];

			if (parentId) {
				// Add the child control with the correct parent ID
				addControl({
					...control,
					child_of: parentId,
				});
			} else {
				// eslint-disable-next-line no-console
				console.warn(
					`Parent control "${control.child_of}" not found for "${control.name}"`
				);
			}
		}
	}

	function skipSetup() {
		updateBlockData({
			code_single_output: true,
			code_output_method: 'php',
		});
		resetHistory();
		onClose();
	}

	function selectTemplate(name) {
		const { blockIcon, title: templateTitle } = wizardTemplates[name];

		// A title that is typed by hand stays.
		if (title === sprintf(presetTitle, wizardTemplates[template]?.title)) {
			setTitle(sprintf(presetTitle, templateTitle));
			setSlug(`${name}-block`);
		}
		setTemplate(name);
		setIcon(blockIcon);
	}

	async function finishSetup() {
		// Every preset may be filtered out, and then only the block is set up.
		const templateData = wizardTemplates[template];
		const newData = {
			icon,
			slug,
			category: templateData?.category || 'text',
			keywords: templateData?.keywords,
			description: templateData?.description,
			styles: templateData?.styles || [],
			code_single_output: true,
		};

		setPostTitle(title);

		if (templateData) {
			const finalStyles = templateData.style.replace(
				/__BLOCK_CLASSNAME__/g,
				`.wp-block-lazyblock-${slug}`
			);

			if (isPro) {
				newData.code_frontend_html = templateData.template;
				newData.style_block = finalStyles;
			} else {
				newData.code_frontend_html = `${templateData.template}

{{!
	These inline styles created for example only.
	We recommend you purchase the Pro plugin and use Style editor instead
	for best practices and for better performance.
}}
<style>
${finalStyles}
</style>`;
			}

			await processControls(templateData.controls);
			clearSelectedControl();
		}

		updateBlockData(newData);
		// The block starts here, so undo does not take its setup apart.
		updateTitle(title);
		resetHistory();
		onClose();
	}

	return (
		<form
			className="lzb-block-builder-wizard"
			onSubmit={(event) => {
				event.preventDefault();
				finishSetup();
			}}
		>
			<div className="lzb-block-builder-wizard-step-title">
				<IconSetting value={icon} onChange={setIcon} toolbar />
				<div>
					<TextControl
						label={__('Title', 'lazy-blocks')}
						value={title}
						onChange={(val) => {
							setTitle(val);
							generateSlug(val);
						}}
						autoFocus
						onFocus={(event) => event.target.select()}
					/>
					<span>{slug ? `lazyblock/${slug}` : ''}</span>
				</div>
			</div>

			{firstTemplate ? (
				<div
					className="lzb-block-builder-wizard-step-templates"
					role="group"
					aria-labelledby="lzb-block-builder-wizard-templates"
				>
					<div id="lzb-block-builder-wizard-templates">
						{__('Start from', 'lazy-blocks')}
					</div>
					{Object.keys(wizardTemplates).map((name) => (
						<Button
							key={name}
							aria-pressed={template === name}
							onClick={() => selectTemplate(name)}
							className={classnames(
								'lzb-block-builder-wizard-template',
								template === name &&
									'lzb-block-builder-wizard-template-active'
							)}
						>
							{wizardTemplates[name].icon}
							<span>{wizardTemplates[name].title}</span>
						</Button>
					))}
				</div>
			) : null}

			<div className="lzb-block-builder-wizard__actions">
				<Button variant="primary" type="submit" __next40pxDefaultSize>
					{__('Create block', 'lazy-blocks')}
				</Button>
				<Button variant="link" onClick={skipSetup}>
					{__('Skip Setup Wizard', 'lazy-blocks')}
				</Button>
			</div>
		</form>
	);
}
