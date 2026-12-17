import './editor.scss';

import { isBlobURL } from '@wordpress/blob';
import { MediaUpload } from '@wordpress/block-editor';
import {
	Button,
	Dropdown,
	DropZone,
	MenuGroup,
	MenuItem,
	NavigableMenu,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import classnames from 'classnames/dedupe';
import FieldNotice from '../field-notice';
import {
	closeSmall,
	document as fileIcon,
	gallery,
	image,
	link,
	media,
	upload,
} from '../wordpress-icons';

// From this width the field has room for a large preview and buttons with text.
const WIDE = 400;

const TYPES = {
	image: {
		icon: image,
		add: __('Add image', 'lazy-blocks'),
		drop: __('Drop an image here', 'lazy-blocks'),
		remove: __('Remove image', 'lazy-blocks'),
	},
	gallery: {
		icon: gallery,
		add: __('Add images', 'lazy-blocks'),
		drop: __('Drop images here', 'lazy-blocks'),
	},
	file: {
		icon: fileIcon,
		add: __('Add file', 'lazy-blocks'),
		drop: __('Drop a file here', 'lazy-blocks'),
		remove: __('Remove file', 'lazy-blocks'),
	},
};

function getFileName(url = '') {
	const name = url.split(/[?#]/)[0].replace(/^.*[\\/]/, '');
	try {
		return decodeURIComponent(name);
	} catch (_e) {
		return name;
	}
}

function UrlForm({ onSubmit }) {
	const [url, setUrl] = useState('');
	const input = useRef(null);

	useEffect(() => input.current.focus(), []);

	return (
		<form
			className="lzb-media-field__url"
			onSubmit={(event) => {
				event.preventDefault();
				event.stopPropagation();
				onSubmit(url);
			}}
		>
			<TextControl
				ref={input}
				inputMode="url"
				label={__('Image URL', 'lazy-blocks')}
				placeholder="https://"
				value={url}
				onChange={setUrl}
				required
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			<Button variant="primary" type="submit">
				{__('Insert', 'lazy-blocks')}
			</Button>
		</form>
	);
}

/**
 * Everything the field can do with a value, in one menu.
 *
 * @param {Object}   props         Component props.
 * @param {Object}   props.actions Functions by the name of the action. One that is missing is not shown.
 * @param {boolean}  props.isFull  Whether the field is a gallery with images.
 * @param {Function} props.onClose Closes the menu.
 */
function MediaMenu({ actions, isFull, onClose }) {
	const [isUrl, setIsUrl] = useState(false);

	if (isUrl) {
		return (
			<UrlForm
				onSubmit={(url) => {
					onClose();
					actions.insertUrl(url);
				}}
			/>
		);
	}

	const run = (action) => () => {
		onClose();
		action();
	};

	return (
		<NavigableMenu className="lzb-media-field__menu">
			<MenuGroup>
				{actions.openLibrary ? (
					<MenuItem icon={media} onClick={run(actions.openLibrary)}>
						{isFull
							? __('Edit gallery', 'lazy-blocks')
							: __('Open Media Library', 'lazy-blocks')}
					</MenuItem>
				) : null}
				{actions.openFiles ? (
					<MenuItem icon={upload} onClick={run(actions.openFiles)}>
						{isFull
							? __('Upload more images', 'lazy-blocks')
							: __('Upload', 'lazy-blocks')}
					</MenuItem>
				) : null}
				{actions.insertUrl ? (
					<MenuItem icon={link} onClick={() => setIsUrl(true)}>
						{__('Insert from URL', 'lazy-blocks')}
					</MenuItem>
				) : null}
			</MenuGroup>
			{isFull ? (
				<MenuGroup>
					<MenuItem isDestructive onClick={run(actions.remove)}>
						{__('Remove', 'lazy-blocks')}
					</MenuItem>
				</MenuGroup>
			) : null}
		</NavigableMenu>
	);
}

/**
 * Upload files and report them together, in the order they were given.
 *
 * Files finish in any order and WordPress does not say which is which, so each one is an upload of
 * its own. A file comes with a temporary blob URL first.
 *
 * @param {Object}   options              Options.
 * @param {Array}    options.allowedTypes Types that may be uploaded.
 * @param {boolean}  options.multiple     Whether the field takes more than one file.
 * @param {Function} options.onUploaded   Gets the list of uploaded files.
 *
 * @return {Object} `upload`, `isUploading` and `errors`.
 */
function useUpload({ allowedTypes, multiple, onUploaded }) {
	const [pending, setPending] = useState(0);
	const [errors, setErrors] = useState([]);
	const mediaUpload = useSelect(
		(select) => select('core/block-editor').getSettings().mediaUpload,
		[]
	);

	function uploadFiles(files) {
		const filesList = multiple ? [...files] : [...files].slice(0, 1);
		if (!filesList.length) return;

		const results = filesList.map(() => null);
		const settled = new Set();

		setErrors([]);
		setPending((count) => count + filesList.length);

		filesList.forEach((file, index) => {
			function settle() {
				if (settled.has(index)) return;
				settled.add(index);
				setPending((count) => count - 1);

				const uploaded = results.filter(Boolean);
				if (settled.size === filesList.length && uploaded.length) {
					onUploaded(uploaded);
				}
			}

			mediaUpload({
				allowedTypes,
				filesList: [file],
				onFileChange: ([item]) => {
					if (!item?.id || isBlobURL(item.url)) return;
					results[index] = {
						...item,
						// The library gives a text here, an upload gives what REST returned.
						description: item.description?.raw ?? item.description,
					};
					settle();
				},
				onError: (error) => {
					setErrors((list) => [...list, error?.message || error]);
					settle();
				},
			});
		});
	}

	return {
		upload: mediaUpload ? uploadFiles : null,
		isUploading: pending > 0,
		errors,
		clearErrors: () => setErrors([]),
	};
}

/**
 * One field for a picture, several pictures or a file.
 *
 * In a narrow place it is a row whose click opens the menu. In a wide one the preview is large and
 * the actions are buttons. A gallery with images is the grid of `renderPreview`, which opens the
 * same menu.
 *
 * @param {Object}        props               Component props.
 * @param {string}        props.type          `image`, `gallery` or `file`.
 * @param {Array}         props.items         Chosen media.
 * @param {string}        props.thumbnail     Small picture of the first item.
 * @param {Function}      props.renderPreview Gets the width of the field in pixels.
 * @param {Array}         props.allowedTypes  Types the library and the upload accept.
 * @param {string}        props.accept        Types the file window of the system offers.
 * @param {Function}      props.onSelect      Gets one item, or the whole list of a gallery.
 * @param {Function|null} props.onSelectURL   Gets an address. Without it the field has no such option.
 * @param {Function}      props.onRemove      Empties the field.
 */
export default function MediaField({
	type,
	items,
	thumbnail,
	renderPreview,
	allowedTypes,
	accept,
	...callbacks
}) {
	const text = TYPES[type];
	const isGallery = type === 'gallery';
	const hasValue = items.length > 0;

	// Each change of the value is a step of its own for Undo.
	const { __unstableMarkLastChangeAsPersistent: markPersistent } =
		useDispatch('core/block-editor');
	const change =
		(callback) =>
		(...args) => {
			callback(...args);
			markPersistent?.();
		};
	const onSelect = change(callbacks.onSelect);
	const onSelectURL = callbacks.onSelectURL && change(callbacks.onSelectURL);
	const onRemove = change(callbacks.onRemove);

	const root = useRef(null);
	const input = useRef(null);
	const restoreFocus = useRef(false);
	const [width, setWidth] = useState(0);
	const isWide = width >= WIDE;

	// The gallery can change while files are on their way.
	const latest = useRef();
	latest.current = (uploaded) =>
		onSelect(isGallery ? [...items, ...uploaded] : uploaded[0]);

	const {
		upload: uploadFiles,
		isUploading,
		errors,
		clearErrors,
	} = useUpload({
		allowedTypes,
		multiple: isGallery,
		onUploaded: (uploaded) => latest.current(uploaded),
	});

	useLayoutEffect(() => {
		const measure = () => setWidth(root.current?.offsetWidth || 0);
		measure();
		const observer = new ResizeObserver(measure);
		observer.observe(root.current);

		return () => observer.disconnect();
	}, []);

	// The button that had the focus is gone when the value comes or goes.
	useEffect(() => {
		const { activeElement, body } = root.current.ownerDocument;
		const button = root.current.querySelector('button');
		if (!restoreFocus.current || !button) return;

		restoreFocus.current = false;
		if (!activeElement || activeElement === body) button.focus();
	}, [hasValue, isUploading]);

	// An action of this field, which clears the message about the previous one.
	const act =
		(action) =>
		(...args) => {
			restoreFocus.current = true;
			clearErrors();
			action(...args);
		};

	function renderField(openLibrary) {
		const actions = {
			openLibrary: openLibrary && act(openLibrary),
			openFiles: uploadFiles && act(() => input.current.click()),
			insertUrl: onSelectURL && act(onSelectURL),
			remove: act(onRemove),
		};
		const canChange = !!(uploadFiles || onSelectURL);

		const renderMenu = (renderToggle, placement = 'bottom-end') => (
			<Dropdown
				className="lzb-media-field__dropdown"
				popoverProps={{ placement }}
				renderToggle={({ isOpen, onToggle }) =>
					renderToggle({
						'aria-expanded': isOpen,
						'aria-haspopup': 'menu',
						onClick: onToggle,
					})
				}
				renderContent={({ onClose }) => (
					<MediaMenu
						actions={actions}
						isFull={isGallery && hasValue}
						onClose={onClose}
					/>
				)}
			/>
		);

		const uploading = (
			<div className="lzb-media-field__row is-uploading" role="status">
				<Spinner />
				{__('Uploading…', 'lazy-blocks')}
			</div>
		);

		if (isGallery && hasValue) {
			const count = sprintf(
				// translators: %d: number of images.
				_n('%d image', '%d images', items.length, 'lazy-blocks'),
				items.length
			);

			return (
				<>
					{renderMenu(
						(toggle) => (
							<button
								type="button"
								className="lzb-media-field__grid"
								aria-label={sprintf(
									// translators: %s: number of images or name of the chosen file.
									__('%s, change', 'lazy-blocks'),
									count
								)}
								{...toggle}
							>
								{renderPreview(width)}
							</button>
						),
						'bottom-start'
					)}
					{isUploading ? uploading : null}
				</>
			);
		}

		const picture = (
			<span className="lzb-media-field__picture">
				{thumbnail ? <img src={thumbnail} alt="" /> : text.icon}
			</span>
		);

		if (!hasValue) {
			if (isUploading) return uploading;

			if (!canChange) {
				return (
					<div className="lzb-media-field__row">
						{picture}
						{__(
							'You need permission to upload media.',
							'lazy-blocks'
						)}
					</div>
				);
			}

			if (!isWide) {
				return (
					<div className="lzb-media-field__row">
						{renderMenu((toggle) => (
							<Button
								className="lzb-media-field__toggle"
								{...toggle}
							>
								<span className="lzb-media-field__picture is-empty" />
								<span className="lzb-media-field__title">
									{text.add}
								</span>
							</Button>
						))}
					</div>
				);
			}

			return (
				<div className="lzb-media-field__row">
					{picture}
					<span className="lzb-media-field__hint">{text.drop}</span>
					<span className="lzb-media-field__buttons">
						{uploadFiles ? (
							<>
								<Button
									variant="secondary"
									onClick={actions.openFiles}
								>
									{__('Upload', 'lazy-blocks')}
								</Button>
								<Button
									variant="secondary"
									onClick={actions.openLibrary}
								>
									{__('Media Library', 'lazy-blocks')}
								</Button>
							</>
						) : null}
						{onSelectURL ? (
							<Dropdown
								popoverProps={{ placement: 'bottom-end' }}
								renderToggle={({ isOpen, onToggle }) => (
									<Button
										variant="tertiary"
										aria-expanded={isOpen}
										onClick={onToggle}
									>
										{__('Insert from URL', 'lazy-blocks')}
									</Button>
								)}
								renderContent={({ onClose }) => (
									<UrlForm
										onSubmit={(url) => {
											onClose();
											actions.insertUrl(url);
										}}
									/>
								)}
							/>
						) : null}
					</span>
				</div>
			);
		}

		const fileName = getFileName(items[0].url);
		const name =
			(type === 'file' && items[0].title) || fileName || items[0].title;
		const title = (
			<span className="lzb-media-field__title">
				<span className="lzb-media-field__name" title={name}>
					{name}
				</span>
				{fileName && name !== fileName ? (
					<span
						className="lzb-media-field__file-name"
						title={fileName}
					>
						{fileName}
					</span>
				) : null}
			</span>
		);

		if (isWide) {
			return (
				<>
					{renderPreview?.(width)}
					{isUploading ? (
						uploading
					) : (
						<div className="lzb-media-field__row">
							{renderPreview ? null : picture}
							{title}
							<span className="lzb-media-field__buttons">
								{canChange
									? renderMenu((toggle) => (
											<Button
												variant="secondary"
												{...toggle}
											>
												{__('Replace', 'lazy-blocks')}
											</Button>
										))
									: null}
								<Button
									variant="tertiary"
									isDestructive
									onClick={actions.remove}
								>
									{__('Remove', 'lazy-blocks')}
								</Button>
							</span>
						</div>
					)}
				</>
			);
		}

		if (isUploading) return uploading;

		return (
			<div className="lzb-media-field__row">
				{canChange ? (
					renderMenu((toggle) => (
						<Button
							className="lzb-media-field__toggle"
							aria-label={sprintf(
								// translators: %s: number of images or name of the chosen file.
								__('%s, change', 'lazy-blocks'),
								name
							)}
							{...toggle}
						>
							{picture}
							{title}
						</Button>
					))
				) : (
					<span className="lzb-media-field__toggle">
						{picture}
						{title}
					</span>
				)}
				<Button
					className="lzb-media-field__remove"
					icon={closeSmall}
					label={text.remove}
					onClick={actions.remove}
				/>
			</div>
		);
	}

	return (
		<div
			ref={root}
			className={classnames(
				'lzb-media-field',
				isWide && 'is-wide',
				isGallery && hasValue && 'is-grid'
			)}
		>
			<div className="lzb-media-field__box">
				{uploadFiles ? (
					<>
						<DropZone
							onFilesDrop={(files) => {
								clearErrors();
								uploadFiles(files);
							}}
						/>
						<MediaUpload
							onSelect={onSelect}
							// The library returns the focus to the menu item, which is gone.
							onClose={() =>
								requestAnimationFrame(() =>
									root.current
										?.querySelector('button')
										?.focus()
								)
							}
							allowedTypes={allowedTypes}
							multiple={isGallery}
							gallery={isGallery}
							value={
								isGallery
									? items
											.map((item) => item.id)
											.filter(Boolean)
									: items[0]?.id
							}
							render={({ open }) => renderField(open)}
						/>
						<input
							ref={input}
							type="file"
							hidden
							accept={accept}
							multiple={isGallery}
							onChange={(event) => {
								uploadFiles(event.target.files);
								event.target.value = '';
							}}
						/>
					</>
				) : (
					renderField()
				)}
			</div>
			{errors.length ? (
				<FieldNotice>
					{errors.map((message, index) => (
						<div key={index}>{message}</div>
					))}
				</FieldNotice>
			) : null}
		</div>
	);
}
