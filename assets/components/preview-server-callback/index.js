/**
 * WordPress dependencies.
 */
// eslint-disable-next-line import/no-extraneous-dependencies

import apiFetch from '@wordpress/api-fetch';
import { Spinner } from '@wordpress/components';
import { usePrevious } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import deprecated from '@wordpress/deprecated';
import { useEffect, useRef, useState } from '@wordpress/element';
import { actions, applyFilters, doAction } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { isEqual } from 'lodash';
import PreviewErrorBoundary from '../../components/preview-error-boundary';
/**
 * Internal dependencies.
 */
import RenderBlockContent from './render-block-content';

const catchAllHandlers = new WeakSet();

function dispatchPreviewAction(event, props) {
	const action = `lzb.components.PreviewServerCallback.${event}`;
	const legacyAction = `lazyblocks.components.PreviewServerCallback.${event}`;

	doAction(action, props);
	// WordPress debug scripts copy all handlers into each dispatched action.
	actions.all?.handlers.forEach((handler) => {
		catchAllHandlers.add(handler);
	});
	if (
		actions[legacyAction]?.handlers.some(
			(handler) => !catchAllHandlers.has(handler)
		)
	) {
		deprecated(legacyAction, { since: '5.0.0', alternative: action });
	}
	doAction(legacyAction, props);
}

/**
 * Block Editor custom PHP preview.
 *
 * Based on ServerSideRender
 * https://github.com/WordPress/gutenberg/blob/master/packages/components/src/server-side-render/index.js
 *
 * @param {Object} props - component props.
 *
 * @return {JSX} - component render.
 */
export default function PreviewServerCallback(props) {
	const {
		block,
		attributes = null,
		urlQueryArgs = {},
		onBeforeChange = () => {},
		onChange = () => {},
		withBlockProps = false,
		// Load the output without rendering it, so its scripts do not run.
		isHidden = false,
		onInnerBlocksAreaChange,
		context,
	} = props;

	const [response, setResponse] = useState(null);
	const [onChanged, setOnChanged] = useState(0);
	const [isLoading, setIsLoading] = useState(false);
	const [allowRender, setAllowRender] = useState(true);

	const isMountedRef = useRef(true);
	const currentFetchRequest = useRef(null);
	const fetchTimeout = useRef();
	const blockContentWrapper = useRef();

	const prevProps = usePrevious(props);

	const { postId } = useSelect((select) => {
		const { getCurrentPostId } = select('core/editor') || {};

		return {
			postId: getCurrentPostId ? getCurrentPostId() : 0,
		};
	}, []);

	function updateResponse(data) {
		setResponse(data);
		setOnChanged(onChanged + 1);
	}

	function fetchData() {
		if (!isMountedRef.current) {
			return;
		}

		setIsLoading(true);

		// Store the latest fetch request so that when we process it, we can
		// check if it is the current request, to avoid race conditions on slow networks.
		const fetchRequest = apiFetch({
			path: 'lazy-blocks/v1/block-render',
			method: 'POST',
			data: {
				render_location: 'editor',
				name: block,
				post_id: postId || 0,
				context,
				...(attributes !== null ? { attributes } : {}),
				...urlQueryArgs,
			},
		})
			.then((res) => {
				if (!isMountedRef.current) {
					return;
				}

				if (fetchRequest === currentFetchRequest.current) {
					onBeforeChange();
					dispatchPreviewAction('onBeforeChange', props);

					if (res && res.success) {
						updateResponse(res.response);
					} else if (res && !res.success && res.error_code) {
						if (res.error_code === 'lazy_block_invalid') {
							updateResponse(null);
						} else if (
							res.error_code === 'lazy_block_no_render_callback'
						) {
							updateResponse(null);
							setAllowRender(false);
						}
					}
				}

				setIsLoading(false);
			})
			.catch((res) => {
				if (!isMountedRef.current) {
					return;
				}

				if (fetchRequest === currentFetchRequest.current) {
					onBeforeChange();
					dispatchPreviewAction('onBeforeChange', props);

					updateResponse({
						error: true,
						response: res,
					});
				}

				setIsLoading(false);
			});

		currentFetchRequest.current = fetchRequest;
	}

	const debouncedFetchData = () => {
		// Clear the previous timeout.
		clearTimeout(fetchTimeout.current);

		fetchTimeout.current = setTimeout(() => {
			fetchData();
		}, 500);
	};

	// When the component unmounts, set isMountedRef to false. This will
	// let the async fetch callbacks know when to stop.
	useEffect(() => {
		isMountedRef.current = true;

		return () => {
			isMountedRef.current = false;
		};
	}, []);

	// eslint-disable-next-line react-hooks/exhaustive-deps
	useEffect(() => {
		if (!allowRender) {
			return;
		}

		// Filter to allow custom providers to disable fetching. Used in the Pro blocks preloading feature.
		// Forward everything from this component to filter.
		const allowFetch = applyFilters(
			'lzb.components.PreviewServerCallback.allowFetch',
			true,
			{
				props,
				prevProps,
				response,
				setResponse: updateResponse,
				isLoading,
				setIsLoading,
				allowRender,
				setAllowRender,
				isMountedRef,
				currentFetchRequest,
				postId,
				fetchData,
				debouncedFetchData,
			}
		);

		if (!allowFetch) {
			return;
		}

		// Don't debounce the first fetch. This ensures that the first render
		// shows data as soon as possible
		if (prevProps === undefined) {
			fetchData();
		} else {
			// Check for changes in both attributes AND context
			const attributesChanged = !isEqual(
				prevProps.attributes,
				props.attributes
			);
			const contextChanged = !isEqual(prevProps.context, props.context);

			if (attributesChanged || contextChanged) {
				debouncedFetchData();
			}
		}
	});

	// Handle callbacks and events when response changed.
	useEffect(() => {
		// Prevent initial render call.
		if (!onChanged) {
			return;
		}

		onChange();
		dispatchPreviewAction('onChange', props);
	}, [onChange, onChanged, props]);

	useEffect(() => {
		if (typeof response === 'string') {
			const output = new window.DOMParser().parseFromString(
				response,
				'text/html'
			);
			onInnerBlocksAreaChange?.(!!output.querySelector('innerblocks'));
		}
	}, [onInnerBlocksAreaChange, response]);

	let result = '';

	if (!allowRender || isHidden) {
		result = '';
	} else if (response && response.error) {
		// translators: %s: error message describing the problem
		const errorMessage = sprintf(
			// Translators: %s - error text.
			__('Error loading block preview: %s', 'lazy-blocks'),
			response.response.message ||
				response.response.code ||
				response.response
		);
		result = errorMessage;
	} else {
		result = (
			<>
				{response ? (
					<RenderBlockContent
						content={response}
						props={props}
						blockContentWrapper={blockContentWrapper}
						withBlockProps={withBlockProps}
					/>
				) : null}
				{isLoading ? <Spinner /> : null}
			</>
		);
	}

	return (
		<>
			<PreviewErrorBoundary>{result}</PreviewErrorBoundary>
			<link ref={blockContentWrapper} />
		</>
	);
}
