/**
 * WordPress dependencies.
 */
import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Modal,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import Choices from '../../../components/choices';
import { moreVertical } from '../../block/icons';

export default function StyleVariationsSettings({
	data,
	updateData,
	activeStyle,
	onSelectStyle,
}) {
	const [isManaging, setManaging] = useState(false);
	const { styles } = data;

	return (
		<section className="lzb-block-builder-variations">
			<header>
				<h3>{__('Styles', 'lazy-blocks')}</h3>
				<DropdownMenu
					label={__('Style variation options', 'lazy-blocks')}
					icon={moreVertical}
				>
					{({ onClose }) => (
						<MenuGroup>
							<MenuItem
								onClick={() => {
									onClose();
									setManaging(true);
								}}
							>
								{__('Manage style variations', 'lazy-blocks')}
							</MenuItem>
						</MenuGroup>
					)}
				</DropdownMenu>
			</header>
			<div className="lzb-block-builder-style-tiles">
				<Button
					variant="secondary"
					aria-pressed={!activeStyle}
					onClick={() => onSelectStyle('')}
				>
					{__('Default', 'lazy-blocks')}
				</Button>
				{styles
					.filter(({ name }) => name)
					.map(({ name, label }, index) => (
						<Button
							key={index}
							variant="secondary"
							aria-pressed={activeStyle === name}
							onClick={() => onSelectStyle(name)}
						>
							{label || name}
						</Button>
					))}
			</div>
			{isManaging ? (
				<Modal
					title={__('Style Variations', 'lazy-blocks')}
					onRequestClose={() => setManaging(false)}
				>
					<Choices
						label={null}
						labelAddChoice={__(
							'+ Add Style Variation',
							'lazy-blocks'
						)}
						help={
							!!styles.length &&
							__(
								'Add the style variation name, which will be used as a class name on your block. For example, if you add a style variation with the name `outline`, when a user selects this style, the class name `is-style-outline` will be added to the block.',
								'lazy-blocks'
							)
						}
						value={styles}
						onChange={(val) => updateData({ styles: val })}
						options={[
							{
								name: 'name',
								label: __('Name', 'lazy-blocks'),
							},
							{
								name: 'label',
								label: __('Label', 'lazy-blocks'),
							},
						]}
					/>
				</Modal>
			) : null}
		</section>
	);
}
