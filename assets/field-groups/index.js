import './index.scss';

import { registerPlugin } from '@wordpress/plugins';
import Author from './author';
import Builder from './builder';

const { metaKey } = window.lazyblocksFieldGroups;

registerPlugin('lazyblocks-field-groups', {
	render: metaKey ? Builder : Author,
});
