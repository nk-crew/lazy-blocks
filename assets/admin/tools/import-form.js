import { Button, CheckboxControl, DropdownMenu } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import chevronDown from './chevron-down';

export default function ImportForm({
	themes = [],
	initialDestination,
	nonce,
	fieldGroup = false,
}) {
	const input = useRef(null);
	const [file, setFile] = useState(null);
	const [error, setError] = useState('');
	const [dragging, setDragging] = useState(false);
	const [replace, setReplace] = useState(false);
	const id = fieldGroup ? 'lzb-field-group-import' : 'lzb-import';
	const extensions = fieldGroup ? /\.json$/i : /\.(zip|json)$/i;
	const [destination, setDestination] = useState(
		themes.some((theme) => theme.value === initialDestination)
			? initialDestination
			: 'site'
	);

	const options = [
		{
			value: 'site',
			label: __('Site', 'lazy-blocks'),
			description: __('Available with any theme.', 'lazy-blocks'),
		},
		...themes.map((theme) => ({
			...theme,
			description: __(
				'Save in this theme’s blocks folder.',
				'lazy-blocks'
			),
		})),
	];
	const selected = options.find(({ value }) => value === destination);

	function acceptFile(files) {
		setReplace(false);
		if (files.length !== 1 || !extensions.test(files[0].name)) {
			input.current.value = '';
			setFile(null);
			setError(
				fieldGroup
					? __('Choose one JSON file.', 'lazy-blocks')
					: __('Choose one ZIP or JSON file.', 'lazy-blocks')
			);
			return false;
		}

		setError('');
		setFile(files[0]);
		return true;
	}

	return (
		<form
			method="post"
			encType="multipart/form-data"
			className="lzb-import-form"
		>
			<div
				className={
					dragging
						? 'lzb-import-dropzone is-dragging'
						: 'lzb-import-dropzone'
				}
				onDragOver={(event) => {
					if (event.dataTransfer.types.includes('Files')) {
						event.preventDefault();
						event.dataTransfer.dropEffect = 'copy';
						setDragging(true);
					}
				}}
				onDragLeave={(event) => {
					if (!event.currentTarget.contains(event.relatedTarget)) {
						setDragging(false);
					}
				}}
				onDrop={(event) => {
					event.preventDefault();
					setDragging(false);
					if (acceptFile(event.dataTransfer.files)) {
						input.current.files = event.dataTransfer.files;
					}
				}}
			>
				<p
					id={`${id}-file-formats`}
					className={file ? 'screen-reader-text' : undefined}
				>
					{fieldGroup
						? __(
								'Drop a field group JSON file here.',
								'lazy-blocks'
							)
						: __('Drop a ZIP or JSON file here.', 'lazy-blocks')}
				</p>
				<div className="lzb-import-file-name" role="status">
					{file?.name}
				</div>
				<button
					className="button"
					type="button"
					aria-describedby={`${id}-file-formats`}
					onClick={() => input.current.click()}
				>
					{file
						? __('Change file', 'lazy-blocks')
						: __('Select file', 'lazy-blocks')}
				</button>
				<input
					ref={input}
					id={`${id}-file`}
					aria-label={
						fieldGroup
							? __('Field group file', 'lazy-blocks')
							: __('Block file', 'lazy-blocks')
					}
					type="file"
					name={fieldGroup ? 'definition' : 'lzb_tools_import_json'}
					accept={fieldGroup ? '.json' : '.zip,.json'}
					hidden
					onChange={(event) => {
						if (event.target.files.length) {
							acceptFile(event.target.files);
						} else {
							setError('');
							setFile(null);
							setReplace(false);
						}
					}}
				/>
			</div>
			{error ? (
				<p className="lzb-import-error" role="alert">
					{error}
				</p>
			) : null}
			<input
				type="hidden"
				name={
					fieldGroup
						? 'lzb_field_group_import_nonce'
						: 'lzb_tools_import_nonce'
				}
				value={nonce}
			/>
			{fieldGroup ? (
				<div className="lzb-import-actions">
					<CheckboxControl
						label={__(
							'Update the existing group with this ID',
							'lazy-blocks'
						)}
						checked={replace}
						disabled={!file}
						onChange={setReplace}
						__nextHasNoMarginBottom
					/>
					{replace && (
						<input type="hidden" name="replace" value="1" />
					)}
				</div>
			) : (
				<input
					type="hidden"
					name="lzb_import_destination"
					value={destination}
				/>
			)}
			<div className="lzb-import-actions">
				<Button
					variant="primary"
					__next40pxDefaultSize
					type="submit"
					disabled={!file}
				>
					{fieldGroup
						? __('Import Field Group', 'lazy-blocks')
						: __('Import Block', 'lazy-blocks')}
				</Button>
				{themes.length ? (
					<DropdownMenu
						icon={null}
						label={sprintf(
							/* translators: %s: current import destination. */
							__('Import destination, %s', 'lazy-blocks'),
							selected.label
						)}
						toggleProps={{
							variant: 'secondary',
							__next40pxDefaultSize: true,
							children: (
								<>
									<span className="lzb-import-destination-label">
										{selected.label}
									</span>
									{chevronDown}
								</>
							),
						}}
						popoverProps={{
							className: 'lzb-import-destination-menu',
							placement: 'bottom-start',
						}}
						controls={options.map(
							({ value, label, description }) => ({
								title: (
									<span className="lzb-import-option">
										<span>{label}</span>
										<span>{description}</span>
									</span>
								),
								role: 'menuitemradio',
								isActive: value === destination,
								onClick: () => setDestination(value),
							})
						)}
					/>
				) : null}
			</div>
		</form>
	);
}
