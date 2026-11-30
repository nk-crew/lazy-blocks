import { Button, DropdownMenu } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import chevronDown from './chevron-down';

export default function ImportForm({ themes, initialDestination, nonce }) {
	const input = useRef(null);
	const [file, setFile] = useState(null);
	const [error, setError] = useState('');
	const [dragging, setDragging] = useState(false);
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
		if (files.length !== 1 || !/\.(zip|json)$/i.test(files[0].name)) {
			input.current.value = '';
			setFile(null);
			setError(__('Choose one ZIP or JSON file.', 'lazy-blocks'));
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
					id="lzb-import-file-formats"
					className={file ? 'screen-reader-text' : undefined}
				>
					{__('Drop a ZIP or JSON file here.', 'lazy-blocks')}
				</p>
				<div className="lzb-import-file-name" role="status">
					{file?.name}
				</div>
				<button
					className="button"
					type="button"
					aria-describedby="lzb-import-file-formats"
					onClick={() => input.current.click()}
				>
					{file
						? __('Change file', 'lazy-blocks')
						: __('Select file', 'lazy-blocks')}
				</button>
				<input
					ref={input}
					id="lzb-import-file"
					aria-label={__('Block file', 'lazy-blocks')}
					type="file"
					name="lzb_tools_import_json"
					accept=".zip,.json"
					hidden
					onChange={(event) => {
						if (event.target.files.length) {
							acceptFile(event.target.files);
						} else {
							setError('');
							setFile(null);
						}
					}}
				/>
			</div>
			{error ? (
				<p className="lzb-import-error" role="alert">
					{error}
				</p>
			) : null}
			<input type="hidden" name="lzb_tools_import_nonce" value={nonce} />
			<input
				type="hidden"
				name="lzb_import_destination"
				value={destination}
			/>
			<div className="lzb-import-actions">
				<Button
					variant="primary"
					__next40pxDefaultSize
					type="submit"
					disabled={!file}
				>
					{__('Import Block', 'lazy-blocks')}
				</Button>
				{themes.length ? (
					<DropdownMenu
						icon={chevronDown}
						label={sprintf(
							/* translators: %s: current import destination. */
							__('Import destination, %s', 'lazy-blocks'),
							selected.label
						)}
						toggleProps={{
							variant: 'secondary',
							__next40pxDefaultSize: true,
							iconPosition: 'right',
							children: (
								<span className="lzb-import-destination-label">
									{selected.label}
								</span>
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
