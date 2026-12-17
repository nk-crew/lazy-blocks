import { isRTL } from '@wordpress/i18n';

// A popover of a sidebar opens beside the sidebar, over the content.
export const besideSidebar = {
	placement: isRTL() ? 'right-start' : 'left-start',
	offset: 36,
	shift: true,
};
