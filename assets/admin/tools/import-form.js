import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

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

	function acceptFile(files) {
		if (files.length !== 1 || !/\.(zip|json)$/i.test(files[0].name)) {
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
						if (
							event.target.files.length &&
							!acceptFile(event.target.files)
						) {
							event.target.value = '';
							setFile(null);
						} else if (!event.target.files.length) {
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
			<div className="lzb-import-destination">
				<label htmlFor="lzb-import-destination">
					{__('Save blocks in', 'lazy-blocks')}
				</label>
				<select
					id="lzb-import-destination"
					name="lzb_import_destination"
					value={destination}
					aria-describedby="lzb-import-destination-help"
					onChange={(event) => setDestination(event.target.value)}
				>
					<option value="site">{__('Site', 'lazy-blocks')}</option>
					{themes.map(({ value, label }) => (
						<option key={value} value={value}>
							{label}
						</option>
					))}
				</select>
				<p className="description" id="lzb-import-destination-help">
					{destination === 'site'
						? __(
								'Blocks stay on this site when you change themes.',
								'lazy-blocks'
							)
						: __(
								'Files are saved in the selected theme’s blocks folder.',
								'lazy-blocks'
							)}
				</p>
			</div>
			<input type="hidden" name="lzb_tools_import_nonce" value={nonce} />
			<button
				className="button button-primary"
				type="submit"
				disabled={!file}
			>
				{__('Import Block', 'lazy-blocks')}
			</button>
		</form>
	);
}
