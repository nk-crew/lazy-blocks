/* eslint-disable no-param-reassign */
/**
 * External dependencies.
 */

import {
	BlockControls,
	InspectorControls,
	useBlockProps,
} from '@wordpress/block-editor';
import { ToolbarButton } from '@wordpress/components';
import { useThrottle } from '@wordpress/compose';
import { useEntityProp } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
/**
 * WordPress dependencies.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useShortcut } from '@wordpress/keyboard-shortcuts';
import classnames from 'classnames/dedupe';

/**
 * Internal dependencies.
 */
import PreviewServerCallback from '../../../components/preview-server-callback';
import RenderControls from '../../../components/render-controls';
import checkControlValidity from '../../../utils/check-control-validity';
import getControlValue from '../../../utils/get-control-value';
import reservedAttributes from '../../../utils/reserved-block-attributes';

let options = window.lazyblocksGutenberg;
if (!options || !options.blocks || !options.blocks.length) {
	options = {
		post_type: 'post',
		blocks: [],
		controls: {},
	};
}

const DEFAULT_GROUP = 'settings';
const LEGACY_DEFAULT_GROUP = 'default';
const INSPECTOR_GROUPS = [
	DEFAULT_GROUP,
	'content',
	'list',
	'styles',
	'advanced',
];

function normalizeControlGroup(group = LEGACY_DEFAULT_GROUP) {
	if (group === DEFAULT_GROUP) {
		return LEGACY_DEFAULT_GROUP;
	}

	return group;
}

// WordPress greys these buttons out while saving is locked, but does not say why.
const SAVE_BUTTONS =
	'.editor-post-save-draft, .editor-post-publish-button__button';

const blocksWithErrors = {};

export default function BlockEdit(props) {
	const { lazyBlockData, clientId, isSelected, attributes, context } = props;

	const isFirstLoad = useRef(true);
	const isMounted = useRef(true);
	const isSavingLocked = useRef(false);

	// Saving is locked from the start, but the messages wait if the component
	// mounts with a selected state, as this indicates we've just inserted the
	// block and don't want to alarm the user. They appear once the block loses
	// the selection or the user tries to save.
	const [allowErrorNotice, setAllowErrorNotice] = useState(!isSelected);
	const [invalidControlsCount, setInvalidControlsCount] = useState(0);

	// Unknown until the preview is rendered once.
	const [hasInnerBlocksArea, setHasInnerBlocksArea] = useState(null);

	const { innerBlockSelected, postType, isPreviewMode } = useSelect(
		(select) => {
			const { hasSelectedInnerBlock, getSettings } =
				select('core/block-editor');

			// This select is not available in the Widgets editor, so we have to check it.
			const { getCurrentPostType } = select('core/editor') || {};

			return {
				innerBlockSelected: hasSelectedInnerBlock(clientId, true),
				postType: getCurrentPostType && getCurrentPostType(),
				isPreviewMode: getSettings().isPreviewMode,
			};
		},
		[clientId]
	);

	const [meta, setMeta] = useEntityProp('postType', postType, 'meta');

	const isLazyBlockSelected = isSelected || innerBlockSelected;

	useEffect(() => {
		if (!allowErrorNotice && !isSelected) {
			setAllowErrorNotice(true);
		}
	}, [allowErrorNotice, isSelected]);

	const hasHiddenErrors = !allowErrorNotice && invalidControlsCount > 0;

	useEffect(() => {
		if (!hasHiddenErrors) return;

		function onClick({ target }) {
			if (target.closest?.(SAVE_BUTTONS)) {
				setAllowErrorNotice(true);
			}
		}

		// The buttons stop the event themselves while they are disabled.
		document.addEventListener('click', onClick, true);

		return () => document.removeEventListener('click', onClick, true);
	}, [hasHiddenErrors]);

	useShortcut('core/editor/save', () => setAllowErrorNotice(true), {
		isDisabled: !hasHiddenErrors,
	});

	const {
		lockPostSaving: lockPostSavingDispatch,
		unlockPostSaving: unlockPostSavingDispatch,
	} = useDispatch('core/editor') || {};
	const { createErrorNotice, removeNotice } =
		useDispatch('core/notices') || {};

	function updateEditorErrorNotice(errorsCount) {
		if (!createErrorNotice || !removeNotice) {
			return;
		}

		if (errorsCount) {
			blocksWithErrors[clientId] = errorsCount;
		} else {
			delete blocksWithErrors[clientId];
		}

		if (Object.keys(blocksWithErrors).length) {
			createErrorNotice(
				__(
					'Some blocks on this page require attention before you can save.',
					'lazy-blocks'
				),
				{
					id: 'lzb-validation',
					isDismissible: true,
				}
			);
		} else {
			removeNotice('lzb-validation');
		}
	}
	function lockPostSaving(errorsCount) {
		// We should check this because of Widget screen does not have this feature
		// https://github.com/WordPress/gutenberg/issues/33756
		if (lockPostSavingDispatch) {
			lockPostSavingDispatch(`lazyblock-${clientId}`);
			isSavingLocked.current = true;
			setInvalidControlsCount(errorsCount);

			if (allowErrorNotice) {
				updateEditorErrorNotice(errorsCount);
			}
		}
	}
	function unlockPostSaving() {
		// We should check this because of Widget screen does not have this feature
		// https://github.com/WordPress/gutenberg/issues/33756
		if (unlockPostSavingDispatch) {
			unlockPostSavingDispatch(`lazyblock-${clientId}`);
			isSavingLocked.current = false;
			setInvalidControlsCount(0);
			updateEditorErrorNotice(0);
		}
	}

	function isVisible(control, childIndex = false) {
		return (
			(childIndex !== false || control.placement !== 'nowhere') &&
			applyFilters('lzb.editor.control.is-visible', true, control, {
				attributes,
				meta,
				lazyBlockData,
				childIndex,
			})
		);
	}

	/**
	 * Lock post saving if some visible controls are not valid.
	 */
	function maybeLockPostSaving() {
		if (!isMounted.current || isPreviewMode) {
			return;
		}

		let shouldLock = 0;
		Object.values(lazyBlockData.controls).forEach((control) => {
			if (control.child_of) {
				const parent = lazyBlockData.controls[control.child_of];
				if (!parent || !isVisible(parent)) return;

				const rows = getControlValue(
					attributes,
					meta,
					lazyBlockData,
					parent
				);
				if (!Array.isArray(rows)) return;

				rows.forEach((row, childIndex) => {
					if (
						isVisible(control, childIndex) &&
						checkControlValidity(
							getControlValue(
								attributes,
								meta,
								lazyBlockData,
								control,
								childIndex
							),
							control
						)
					) {
						shouldLock += 1;
					}
				});
			} else if (
				isVisible(control) &&
				checkControlValidity(
					getControlValue(attributes, meta, lazyBlockData, control),
					control
				)
			) {
				shouldLock += 1;
			}
		});

		if (shouldLock > 0) {
			lockPostSaving(shouldLock);
		} else if (isSavingLocked.current) {
			unlockPostSaving();
		}
	}

	const maybeLockPostSavingThrottle = useThrottle(maybeLockPostSaving, 500);

	useEffect(() => {
		// Run throttle when attributes changed.
		if (!isFirstLoad.current) {
			maybeLockPostSavingThrottle();
		}
	}, [attributes, meta, allowErrorNotice, maybeLockPostSavingThrottle]);

	useEffect(() => {
		isFirstLoad.current = false;
		isMounted.current = true;

		// Attempt to lock the post once the component is mounted.
		maybeLockPostSaving();

		// Unlock once component unmounted (mostly when block removed).
		return () => {
			isMounted.current = false;

			unlockPostSaving();
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, []);

	const { blockUniqueClass = '' } = attributes;

	const className = classnames(
		'lazyblock',
		invalidControlsCount > 0 && !isSelected && 'lzb-invalid',
		blockUniqueClass
	);

	const attsForRender = {};
	const controlsHasGroup = INSPECTOR_GROUPS.reduce((result, group) => {
		result[group] = group === DEFAULT_GROUP;
		return result;
	}, {});
	let hasContentControls = false;

	// prepare data for preview.
	Object.keys(lazyBlockData.controls).forEach((k) => {
		if (!lazyBlockData.controls[k].child_of) {
			attsForRender[lazyBlockData.controls[k].name] = getControlValue(
				attributes,
				meta,
				lazyBlockData,
				lazyBlockData.controls[k]
			);
		}

		if (lazyBlockData.controls[k].placement !== 'content') {
			const group =
				lazyBlockData.controls[k].group || LEGACY_DEFAULT_GROUP;

			switch (group) {
				case LEGACY_DEFAULT_GROUP:
				case DEFAULT_GROUP:
					controlsHasGroup[DEFAULT_GROUP] = true;
					break;
				case 'content':
				case 'list':
				case 'styles':
				case 'advanced':
					controlsHasGroup[group] = true;
					break;
			}
		}

		if (!lazyBlockData.controls[k].child_of) {
			hasContentControls =
				hasContentControls ||
				lazyBlockData.controls[k].placement === 'content' ||
				lazyBlockData.controls[k].placement === 'both';
		}
	});

	reservedAttributes.forEach((attr) => {
		attsForRender[attr] = attributes[attr];
	});

	// Allow 3rd-party code to add attributes, which are not registered as controls.
	const filteredAttsForRender = applyFilters(
		'lzb.editor.BlockEdit.attributesForRender',
		attsForRender,
		{ attributes, meta, lazyBlockData, props }
	);

	// show code preview
	let showPreview = true;

	switch (lazyBlockData.code.show_preview) {
		case 'selected':
			showPreview = isLazyBlockSelected;
			break;
		case 'unselected':
			// Nested blocks are added and edited inside the preview.
			showPreview = !isLazyBlockSelected || hasInnerBlocksArea === true;
			break;
		case 'never':
			showPreview = false;
			break;
		// no default
	}

	// A new block is selected, so its preview was never loaded. Load it to learn whether
	// it has an area for nested blocks.
	const checkPreview =
		lazyBlockData.code.show_preview === 'unselected' &&
		hasInnerBlocksArea === null;

	const blockControlsRender = lazyBlockData.edit_url ? (
		<BlockControls group="other">
			<ToolbarButton
				icon={
					<svg
						width="24"
						height="24"
						viewBox="0 0 24 24"
						fill="none"
						xmlns="http://www.w3.org/2000/svg"
					>
						<path
							fillRule="evenodd"
							clipRule="evenodd"
							d="M10.2894 4.8356C10.3698 4.35341 10.787 4 11.2758 4H12.5816C13.0704 4 13.4876 4.35341 13.5679 4.8356L13.8083 6.27728C14.6162 6.53233 15.3503 6.95375 15.9703 7.50134L17.3131 6.99826C17.7709 6.82676 18.2856 7.01136 18.53 7.4347L19.1829 8.56551C19.4273 8.98886 19.3298 9.52686 18.9524 9.83755L17.8658 10.7321C17.9537 11.1408 18 11.565 18 12C18 12.4348 17.9537 12.8588 17.8659 13.2674L18.9534 14.1627C19.3308 14.4734 19.4283 15.0114 19.1839 15.4347L18.531 16.5655C18.2866 16.9889 17.7719 17.1735 17.3142 17.002L15.9704 16.4986C15.3503 17.0462 14.6162 17.4677 13.8083 17.7227L13.5679 19.1644C13.4876 19.6466 13.0704 20 12.5816 20H11.2758C10.787 20 10.3698 19.6466 10.2894 19.1644L10.0408 17.6729C9.27409 17.4081 8.57776 16.9923 7.98745 16.461L6.5433 17.002C6.08553 17.1735 5.57087 16.9889 5.32645 16.5655L4.67358 15.4347C4.42916 15.0114 4.52663 14.4734 4.90404 14.1627L6.11343 13.1671C6.03901 12.7896 6 12.3993 6 12C6 11.6005 6.03905 11.2101 6.11353 10.8325L4.90501 9.83755C4.52761 9.52686 4.43014 8.98886 4.67456 8.56551L5.32743 7.4347C5.57185 7.01136 6.08651 6.82676 6.54428 6.99826L7.98755 7.53896C8.57784 7.00768 9.27413 6.59188 10.0408 6.32714L10.2894 4.8356ZM15 12C15 13.6569 13.6569 15 12 15C10.3431 15 9 13.6569 9 12C9 10.3431 10.3431 9 12 9C13.6569 9 15 10.3431 15 12Z"
							fill="currentColor"
						/>
					</svg>
				}
				label={__('Edit block', 'lazy-blocks')}
				href={lazyBlockData.edit_url.replace('&amp;', '&')}
				target="_blank"
				rel="noopener noreferrer"
			/>
		</BlockControls>
	) : null;
	const inspectorControlsRender = Object.keys(controlsHasGroup).map(
		(group) => {
			if (!controlsHasGroup[group]) {
				return null;
			}

			const normalizedGroup = normalizeControlGroup(group);

			return (
				<InspectorControls key={`inspector-${group}`} group={group}>
					<div
						className={`lzb-inspector-controls lzb-inspector-controls-${group}`}
						data-lazyblocks-block-name={props.name}
					>
						{DEFAULT_GROUP === group &&
							allowErrorNotice &&
							invalidControlsCount > 0 && (
								<div className="lzb-invalid-notice">
									{sprintf(
										// translators: %d: number of child controls.
										_n(
											'Validation failed. %d control requires attention.',
											'Validation failed. %d controls require attention.',
											invalidControlsCount,
											'lazy-blocks'
										),
										invalidControlsCount
									)}
								</div>
							)}
						<RenderControls
							placement="inspector"
							group={normalizedGroup}
							isLazyBlockSelected={isLazyBlockSelected}
							allowErrorNotice={allowErrorNotice}
							meta={meta}
							setMeta={(...args) => {
								if (postType) {
									setMeta(...args);
								}
							}}
							{...props}
						/>
					</div>
				</InspectorControls>
			);
		}
	);

	const blockProps = useBlockProps({ className });

	// Native render block without our custom border and styles.
	const isNativeRender =
		'always' === lazyBlockData.code.show_preview && !hasContentControls;
	if (isNativeRender) {
		return (
			<>
				{inspectorControlsRender}
				{blockControlsRender}

				<PreviewServerCallback
					block={lazyBlockData.slug}
					clientId={clientId}
					attributes={filteredAttsForRender}
					context={context}
					withBlockProps
				/>
			</>
		);
	}

	return (
		<>
			{inspectorControlsRender}
			{blockControlsRender}
			<div {...blockProps}>
				<div className="lzb-content-title">
					{lazyBlockData.icon &&
					/^dashicons/.test(lazyBlockData.icon) ? (
						<span className={lazyBlockData.icon} />
					) : null}
					{lazyBlockData.icon &&
					!/^dashicons/.test(lazyBlockData.icon) ? (
						// eslint-disable-next-line react/no-danger
						<span
							dangerouslySetInnerHTML={{
								__html: lazyBlockData.icon,
							}}
						/>
					) : null}

					<h6>{lazyBlockData.title}</h6>
				</div>
				<div
					className="lzb-content-controls"
					data-lazyblocks-block-name={props.name}
				>
					<RenderControls
						placement="content"
						isLazyBlockSelected={isLazyBlockSelected}
						allowErrorNotice={allowErrorNotice}
						meta={meta}
						setMeta={(...args) => {
							if (postType) {
								setMeta(...args);
							}
						}}
						{...props}
					/>
				</div>
				{showPreview || checkPreview ? (
					<div className="lzb-preview-server" hidden={!showPreview}>
						<PreviewServerCallback
							block={lazyBlockData.slug}
							clientId={clientId}
							attributes={filteredAttsForRender}
							context={context}
							isHidden={!showPreview}
							onInnerBlocksAreaChange={setHasInnerBlocksArea}
						/>
					</div>
				) : null}
			</div>
		</>
	);
}
