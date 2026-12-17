/**
 * WordPress dependencies.
 */
// eslint-disable-next-line import/no-extraneous-dependencies

import { ExternalLink, PanelBody } from '@wordpress/components';
import { select } from '@wordpress/data';
import { Component, Fragment, RawHTML } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { cloneDeep } from 'lodash';
import checkControlValidity, {
	FORMATTED_TYPES,
	requiredMessage,
} from '../../utils/check-control-validity';
/**
 * Internal dependencies.
 */
import getControlTypeData from '../../utils/get-control-type-data';
import getControlValue from '../../utils/get-control-value';
import FieldNotice from '../field-notice';
import RequiredMark from '../required-mark';

let options = window.lazyblocksGutenberg;
if (!options || !options.blocks || !options.blocks.length) {
	options = {
		post_type: 'post',
		blocks: [],
		controls: {},
	};
}

let instances = 0;

function normalizeControlGroup(group = 'default') {
	if (group === 'settings') {
		return 'default';
	}

	return group;
}

/**
 * We created the class Component because the functional one is not working correctly for some reason.
 * {@link https://shot.nkdev.info/AkJ2naU7MazVtAnv5F2A}
 *
 * @param {Object} props component data.
 *
 * @return {JSX} - render component.
 */
export default class RenderControls extends Component {
	constructor(...args) {
		super(...args);

		this.onControlChange = this.onControlChange.bind(this);
		this.getControls = this.getControls.bind(this);
		this.renderControl = this.renderControl.bind(this);
		this.renderControls = this.renderControls.bind(this);

		instances += 1;
		this.instanceId = instances;
		this.state = { showFieldError: false };
	}

	onControlChange(val, control, childIndex) {
		const { lazyBlockData, attributes, setAttributes, meta, setMeta } =
			this.props;
		const { onFieldValueChange } = this.props;
		if (onFieldValueChange) {
			onFieldValueChange(control.name, val);
			return;
		}
		let { name } = control;

		// prepare child items.
		if (
			control.child_of &&
			lazyBlockData.controls[control.child_of] &&
			childIndex > -1
		) {
			const childs = getControlValue(
				attributes,
				meta,
				lazyBlockData,
				lazyBlockData.controls[control.child_of]
			);

			if (childs && typeof childs[childIndex] !== 'undefined') {
				childs[childIndex][control.name] = val;
				val = childs;
			}

			control = lazyBlockData.controls[control.child_of];
			name = control.name;
		}

		// filter control value.
		val = applyFilters(
			`lzb.editor.control.${control.type}.updateValue`,
			val,
			control,
			childIndex
		);
		val = applyFilters(
			'lzb.editor.control.updateValue',
			val,
			control,
			childIndex
		);

		// Save post Meta.
		if (control.save_in_meta === 'true' && !this.props.isBuilderPreview) {
			setMeta({ ...meta, [control.save_in_meta_name || name]: val });

			// Save block attribute.
		} else {
			setAttributes({ [name]: val });
		}
	}

	/**
	 * Get controls
	 *
	 * @param {string|boolean} childOf - parent control name.
	 *
	 * @return {Object} controls list.
	 */
	getControls(childOf = '') {
		const { lazyBlockData } = this.props;
		const result = {};

		Object.entries(lazyBlockData.controls).forEach(([id, control]) => {
			if (
				(!childOf && !control.child_of) ||
				(childOf && control.child_of === childOf)
			) {
				result[id] = this.normalizeControl(control);
			}
		});

		return result;
	}

	/**
	 * Get the message under a field.
	 *
	 * @param {Object} control Control data.
	 * @param {any}    value   Value of the control.
	 *
	 * @return {string} Message, empty while there is nothing to show.
	 */
	getFieldError(control, value) {
		const { allowErrorNotice, isInvalidField } = this.props;
		const error = checkControlValidity(value, control) || '';
		const isEmpty = Array.isArray(value)
			? !value.length
			: !value && value !== 0;

		if (isInvalidField) {
			// The server found the required field empty, also when it has only spaces or tags
			// that it does not save.
			const droppedTags = FORMATTED_TYPES.includes(control.type)
				? /<(?!(?:img|audio|video)\b)[^>]*>/gi
				: /<[^>]*>/g;
			const isBlank =
				isEmpty ||
				(typeof value === 'string' &&
					!value.replace(droppedTags, '').trim());
			return error || (isBlank ? requiredMessage : '');
		}

		return allowErrorNotice || (this.state.showFieldError && !isEmpty)
			? error
			: '';
	}

	normalizeControl(control) {
		const defaults = getControlTypeData(control.type)?.attributes;
		return defaults ? { ...cloneDeep(defaults), ...control } : control;
	}

	/**
	 * Render controls
	 *
	 * @param {string}         placement  - controls placement [inspector, content]
	 * @param {string}         group      - control group [default/settings, content, list, styles, advanced]
	 * @param {string|boolean} childOf    - parent control name.
	 * @param {number|boolean} childIndex - child index in parent.
	 *
	 * @return {Array} react blocks with controls.
	 */
	renderControls(
		placement,
		group = 'default',
		childOf = '',
		childIndex = false
	) {
		group = normalizeControlGroup(group);

		let result = [];
		const controls = this.getControls(childOf);

		// prepare attributes.
		Object.keys(controls).forEach((k) => {
			const control = controls[k];

			const renderedControl = this.renderControl(
				control,
				placement,
				k,
				childIndex,
				group
			);

			if (renderedControl) {
				result.push(renderedControl);
			}
		});

		// additional element for better formatting in inspector.
		if (placement === 'inspector' && result.length) {
			result = <PanelBody>{result}</PanelBody>;
		}

		// filter render result.
		result = applyFilters('lzb.editor.controls.render', result, {
			placement,
			group,
			childOf,
			childIndex,
			getControls: this.getControls,
			renderControl: this.renderControl,
		});

		return result;
	}

	/**
	 * Render single control.
	 *
	 * @param {Object}         controlData - control data
	 * @param {string}         placement   - placement
	 * @param {string}         uniqueId    - unique control ID
	 * @param {number|boolean} childIndex  - child index in parent.
	 * @param {string}         group       - group control
	 *
	 * @return {object|boolean} react control.
	 */
	renderControl(
		controlData,
		placement,
		uniqueId,
		childIndex = false,
		group = 'default'
	) {
		const { lazyBlockData, isLazyBlockSelected, attributes, meta } =
			this.props;
		let result = false;
		const controlGroup = normalizeControlGroup(controlData.group);

		let placementCheck =
			controlData.type &&
			controlData.placement !== 'nowhere' &&
			(controlData.placement === 'both' ||
				controlData.placement === placement);

		const { label } = controlData;
		let isRequired = false;
		const controlTypeData = getControlTypeData(controlData.type);

		// Group check.
		if (placement !== 'content') {
			placementCheck = placementCheck && controlGroup === group;
		}

		// restrictions.
		if (controlTypeData && controlTypeData.restrictions) {
			// Restrict placement.
			if (
				placementCheck &&
				controlTypeData.restrictions.placement_settings
			) {
				placementCheck =
					controlTypeData.restrictions.placement_settings.indexOf(
						placement
					) > -1 ||
					controlTypeData.restrictions.placement_settings.indexOf(
						`${placement}-fallback`
					) > -1;
			}

			// Restrict hide if not selected.
			if (
				placementCheck &&
				placement === 'content' &&
				(controlData.placement === 'content' ||
					controlData.placement === 'both') &&
				controlTypeData.restrictions.hide_if_not_selected_settings &&
				controlData.hide_if_not_selected &&
				controlData.hide_if_not_selected === 'true'
			) {
				placementCheck = isLazyBlockSelected;
			}

			// Restrict required mark
			if (
				controlTypeData.restrictions.required_settings &&
				controlData.required &&
				controlData.required === 'true'
			) {
				isRequired = true;
			}
		}

		const formattedLabel =
			label || isRequired ? (
				<>
					<span dangerouslySetInnerHTML={{ __html: label || '' }} />
					{isRequired ? <RequiredMark /> : null}
				</>
			) : (
				false
			);

		// prepare control output
		if (controlData.child_of || placementCheck) {
			// prepare data for filter.
			const controlRenderData = {
				data: {
					...controlData,
					help: controlData.help ? (
						<RawHTML>{controlData.help}</RawHTML>
					) : (
						false
					),
					label: formattedLabel,
				},
				placement,
				childIndex,
				uniqueId,
				getValue: (
					optionalControl = controlData,
					optionalChildIndex = childIndex
				) =>
					getControlValue(
						attributes,
						meta,
						lazyBlockData,
						optionalControl,
						optionalChildIndex
					),
				onChange: (val) => {
					this.onControlChange(val, controlData, childIndex);
				},
				getControls: this.getControls,
				renderControls: this.renderControls,
			};

			const error = this.getFieldError(
				controlData,
				controlRenderData.getValue()
			);
			controlRenderData.errorId = error
				? `lzb-field-error-${this.instanceId}-${uniqueId}-${childIndex}`
				: '';

			// get control data from filter.
			let controlResult = applyFilters(
				`lzb.editor.control.${controlData.type}.render`,
				'',
				controlRenderData,
				this.props
			);

			// The type is not registered. The control list of the builder shows its label instead.
			if (
				!controlResult &&
				controlTypeData.name === 'undefined' &&
				!this.props.controlFallback
			) {
				controlResult = applyFilters(
					'lzb.editor.control.undefined.render',
					'',
					controlRenderData,
					this.props
				);
			}

			if (controlResult) {
				controlResult = applyFilters(
					'lzb.editor.control.render',
					controlResult,
					controlRenderData,
					this.props
				);
			}

			if (controlResult) {
				const controlNotice = [];

				// Display an error for meta controls when the post type doesn't support custom fields and the control is configured to save_in_meta fields.
				if (
					!this.props.isBuilderPreview &&
					controlTypeData.name !== 'undefined' &&
					controlData.save_in_meta === 'true'
				) {
					const postType = select('core/editor').getCurrentPostType();
					const postTypeObject = select('core').getPostType(postType);

					const postTypeSupportMeta =
						postTypeObject?.supports?.['custom-fields'] || false;
					if (!postTypeSupportMeta) {
						controlNotice.push(
							<FieldNotice
								key={`notice-meta-${controlData.name}`}
								status="warning"
							>
								{__(
									'Custom fields are not enabled for this post type. Enable "custom-fields" support to use this control.',
									'lazy-blocks'
								)}{' '}
								<ExternalLink href="https://developer.wordpress.org/reference/functions/add_post_type_support/">
									{__('Learn how', 'lazy-blocks')}
								</ExternalLink>
							</FieldNotice>
						);
					}
				}

				if (error) {
					controlNotice.push(
						<FieldNotice
							key={`notice-required-${controlData.name}`}
							id={controlRenderData.errorId}
						>
							{error}
						</FieldNotice>
					);
				}

				if (placement === 'inspector') {
					result = (
						<Fragment key={`control-${uniqueId}`}>
							{controlResult}
							{controlNotice}
						</Fragment>
					);
				} else {
					result = (
						<div
							key={`control-${uniqueId}`}
							style={{
								width: controlData.width
									? `${controlData.width}%`
									: '',
							}}
						>
							{controlResult}
							{controlNotice}
						</div>
					);
				}
			}
		}

		const { controlId, controlFallback } = this.props;
		return (
			result ||
			(controlFallback && uniqueId === controlId
				? controlFallback(formattedLabel)
				: false)
		);
	}

	render() {
		const { placement, group, controlId, isFieldGroup } = this.props;
		if (controlId) {
			const control = this.props.lazyBlockData.controls[controlId];
			if (!control || control.child_of) return null;

			const result = this.renderControl(
				this.normalizeControl(control),
				placement,
				controlId,
				false,
				normalizeControlGroup(group)
			);

			return isFieldGroup && result ? (
				<div onBlur={() => this.setState({ showFieldError: true })}>
					{result}
				</div>
			) : (
				result
			);
		}
		return this.renderControls(placement, group);
	}
}
