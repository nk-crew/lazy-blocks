/**
 * Styles.
 */
import './editor.scss';

import {
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToolsPanel,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToolsPanelItem,
	ToolsPanel as StableToolsPanel,
	ToolsPanelItem as StableToolsPanelItem,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
/**
 * WordPress dependencies.
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import getControlTypeData from '../../../utils/get-control-type-data';
import ControlSettings from './fields';
import getSettingsRows from './settings-rows';

const ToolsPanel = StableToolsPanel || __experimentalToolsPanel;
const ToolsPanelItem = StableToolsPanelItem || __experimentalToolsPanelItem;

const BEHAVIOR_LABELS = {
	hide_if_not_selected: __('Only when selected', 'lazy-blocks'),
	translate: __('Translate with WPML', 'lazy-blocks'),
	save_in_meta: __('Save in post meta', 'lazy-blocks'),
};

function renderRows(rows, rowProps, controlTypeData) {
	return rows.map(([key, Row]) => (
		<Row
			key={`settings-row-${rowProps.id}-${key}`}
			controlTypeData={controlTypeData}
			{...rowProps}
		/>
	));
}

export default function SelectedControlSettings() {
	const id = useSelect(
		(select) => select('lazy-blocks/block-data').getSelectedControlId(),
		[]
	);

	const data = useSelect(
		(select) => select('lazy-blocks/block-data').getSelectedControl(),
		[]
	);

	const { updateControlData } = useDispatch('lazy-blocks/block-data');

	if (!id || !data) {
		return (
			<div className="lzb-block-builder-controls-item-settings">
				<p className="lzb-block-builder-controls-item-settings-empty">
					{__(
						'Select a control in the list to edit its settings.',
						'lazy-blocks'
					)}
				</p>
			</div>
		);
	}

	return (
		<ControlSettingsInspector
			id={id}
			data={data}
			updateData={(newData, optionalId = false) =>
				updateControlData(optionalId || id, newData)
			}
		/>
	);
}

export function ControlSettingsInspector(rowProps) {
	const { id, data } = rowProps;
	const controlTypeData = getControlTypeData(data.type);
	const rows = getSettingsRows(rowProps);
	const behavior = rows.behavior.filter(([key]) => key !== 'required');

	return (
		<div className="lzb-block-builder-controls-item-settings">
			{rows.header.map((entry) => (
				<div
					key={entry[0]}
					className="lzb-block-builder-inspector-strip"
				>
					{renderRows([entry], rowProps, controlTypeData)}
				</div>
			))}
			<ControlSettings
				rowProps={rowProps}
				rows={rows}
				renderRows={(entries) =>
					renderRows(
						entries,
						{ ...rowProps, optionsPanel: true },
						controlTypeData
					)
				}
			/>
			{renderRows(rows.panels, rowProps, controlTypeData)}
			{behavior.length ? (
				<ToolsPanel
					label={__('Behavior', 'lazy-blocks')}
					resetAll={() => {
						const reset = {};
						behavior.forEach(([key]) => {
							reset[key] = 'false';
						});
						rowProps.updateData(reset);
					}}
				>
					{behavior.map(([key, Row]) => (
						<ToolsPanelItem
							key={`settings-row-${id}-${key}`}
							label={BEHAVIOR_LABELS[key]}
							hasValue={() => data[key] === 'true'}
							onDeselect={() =>
								rowProps.updateData({ [key]: 'false' })
							}
							onSelect={
								key === 'save_in_meta'
									? () =>
											rowProps.updateData({
												save_in_meta: 'true',
											})
									: undefined
							}
						>
							<Row
								controlTypeData={controlTypeData}
								{...rowProps}
							/>
						</ToolsPanelItem>
					))}
				</ToolsPanel>
			) : null}
		</div>
	);
}
