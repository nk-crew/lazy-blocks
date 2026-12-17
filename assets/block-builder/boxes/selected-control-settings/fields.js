import { TextControl, ToggleControl } from '@wordpress/components';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import OptionalSetting, {
	OptionsPanel,
} from '../../../components/control-option';
import {
	ChoicesSetting,
	OutputFormatSetting,
	ToggleSetting,
} from '../../../components/control-settings';
import SettingRow from '../../../components/setting-row';
import getCheckedDefault, {
	getCheckedDefaultUpdate,
} from '../../../utils/get-checked-default';
import getControlTypeData from '../../../utils/get-control-type-data';
import InspectorCard from '../../block/inspector-card';
import DefaultRow from './settings-rows/default';
import RequiredRow from './settings-rows/required';

const placementLabels = {
	content: __('Content', 'lazy-blocks'),
	inspector: __('Inspector', 'lazy-blocks'),
	both: __('Both', 'lazy-blocks'),
	nowhere: __('Hidden', 'lazy-blocks'),
};
const groupLabels = {
	styles: __('Styles', 'lazy-blocks'),
	advanced: __('Advanced', 'lazy-blocks'),
};

function layoutSummary(data, rows) {
	const placement = data.placement || 'content';
	const details = [];
	if (
		rows.some(([key]) => key === 'group') &&
		data.group &&
		!['default', 'settings'].includes(data.group)
	) {
		details.push(groupLabels[data.group || 'default'] || data.group);
	}
	if (rows.some(([key]) => key === 'width')) {
		details.push(`${data.width || '100'}%`);
	}
	return [placementLabels[placement], ...details].filter(Boolean).join(' · ');
}

export default function ControlSettings({ rowProps, rows, renderRows }) {
	const { data, updateData, fieldGroup, locked } = rowProps;
	const select = data.type === 'select';
	const radio = data.type === 'radio';
	const checkbox = data.type === 'checkbox';
	const multiple = data.multiple === 'true';
	const hasChoices = select || radio || (checkbox && multiple);
	const definition = rows.settings.filter(([key]) =>
		['label', 'name', 'help'].includes(key)
	);
	const defaults = rows.settings.filter(([key]) => key === 'default');
	const settings = rows.settings.filter(
		(row) =>
			!definition.includes(row) && !(hasChoices && defaults.includes(row))
	);
	const required = rows.behavior.find(([key]) => key === 'required');
	const optionalRequired = required?.[1] === RequiredRow;
	const TypeRow = rows.type;
	const toggles = [
		...(optionalRequired
			? [['required', __('Required', 'lazy-blocks')]]
			: []),
		...(select || radio
			? [['allow_null', __('Allow null', 'lazy-blocks')]]
			: []),
		...((select || checkbox) &&
		!locked &&
		(!fieldGroup || data.location !== 'summary')
			? [['multiple', __('Multiple', 'lazy-blocks')]]
			: []),
	];
	const controlType = getControlTypeData(data.type);
	const label = definition.filter(([key]) => key === 'label');
	const name = definition.filter(([key]) => key === 'name');
	const help = definition.filter(([key]) => key === 'help');

	const showSavedChoices =
		checkbox &&
		!multiple &&
		Array.isArray(data.choices) &&
		data.choices.length > 0;
	const showFormat =
		!fieldGroup && (hasChoices || (checkbox && !!data.output_format));

	return (
		<>
			{definition.length ||
			TypeRow ||
			rows.layout.length ||
			rows.summary.length ||
			fieldGroup ? (
				<section
					aria-label={__('Settings', 'lazy-blocks')}
					className="lzb-hybrid-definition"
				>
					<InspectorCard
						icon={
							<span
								aria-hidden="true"
								dangerouslySetInnerHTML={{
									__html: controlType?.icon,
								}}
							/>
						}
						title={
							label.length ? (
								renderRows(label)
							) : (
								<h2 className="block-editor-block-card__title lzb-block-builder-block-heading">
									{controlType?.label}
								</h2>
							)
						}
						description={renderRows(help)}
					/>
					<div className="lzb-hybrid-summary">
						{TypeRow ? <TypeRow {...rowProps} /> : null}
						{name.length ? (
							<SettingRow
								label={
									fieldGroup
										? __('Meta key', 'lazy-blocks')
										: __('Name', 'lazy-blocks')
								}
								value={
									decodeEntities(data.name) ||
									__('Add name', 'lazy-blocks')
								}
							>
								{renderRows(name)}
							</SettingRow>
						) : null}
						{fieldGroup || rows.layout.length ? (
							<SettingRow
								label={__('Placement', 'lazy-blocks')}
								value={
									fieldGroup
										? rowProps.locationLabel
										: layoutSummary(data, rows.layout)
								}
							>
								{fieldGroup
									? rowProps.locationSettings
									: renderRows(rows.layout)}
							</SettingRow>
						) : null}
						{renderRows(rows.summary)}
					</div>
				</section>
			) : null}
			{hasChoices ||
			showSavedChoices ||
			toggles.length ||
			required ||
			settings.length ? (
				<OptionsPanel controlId={rowProps.id} updateData={updateData}>
					{hasChoices || showSavedChoices || showFormat ? (
						<div className="lzb-hybrid-summary">
							{hasChoices || showSavedChoices ? (
								<ChoicesSetting
									data={data}
									updateData={updateData}
									notice={
										hasChoices
											? undefined
											: __(
													'These choices are saved. Enable Multiple to edit them.',
													'lazy-blocks'
												)
									}
								>
									{renderRows(defaults)}
								</ChoicesSetting>
							) : null}
							{showFormat ? (
								<OutputFormatSetting
									data={data}
									updateData={updateData}
									notice={
										hasChoices
											? undefined
											: __(
													'The format is saved. Enable Multiple to edit it.',
													'lazy-blocks'
												)
									}
								/>
							) : null}
						</div>
					) : null}
					{checkbox && !multiple ? (
						<>
							<TextControl
								label={__('Alongside text', 'lazy-blocks')}
								value={data.alongside_text || ''}
								onChange={(alongside_text) =>
									updateData({ alongside_text })
								}
								__next40pxDefaultSize
								__nextHasNoMarginBottom
							/>
							<ToggleControl
								label={__('Checked by default', 'lazy-blocks')}
								checked={getCheckedDefault(data)}
								onChange={(value) =>
									updateData(
										getCheckedDefaultUpdate(data, value)
									)
								}
								__nextHasNoMarginBottom
							/>
						</>
					) : null}
					{toggles.map(([key, title]) => (
						<ToggleSetting
							key={key}
							name={key}
							label={title}
							data={data}
							updateData={updateData}
						/>
					))}
					{required && !optionalRequired
						? renderRows([required])
						: null}
					{renderRows(settings.filter(([key]) => key !== 'default'))}
					{!hasChoices && defaults.length ? (
						<OptionalSetting
							enabled={defaults[0][1] === DefaultRow}
							label={__('Default value', 'lazy-blocks')}
							initial={{ default: '' }}
							data={data}
							updateData={updateData}
						>
							{renderRows(defaults)}
						</OptionalSetting>
					) : null}
				</OptionsPanel>
			) : null}
		</>
	);
}
