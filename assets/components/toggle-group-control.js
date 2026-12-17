import {
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControl,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControlOption,
	ToggleGroupControl as StableToggleGroupControl,
	ToggleGroupControlOption as StableToggleGroupControlOption,
} from '@wordpress/components';

export const ToggleGroupControl =
	StableToggleGroupControl || __experimentalToggleGroupControl;
export const ToggleGroupControlOption =
	StableToggleGroupControlOption || __experimentalToggleGroupControlOption;
