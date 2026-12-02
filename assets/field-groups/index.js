import './index.scss';

import { registerPlugin } from '@wordpress/plugins';
import Author from './author';
import Builder from './builder';
import { pluginName } from './slots';

const { metaKey } = window.lazyblocksFieldGroups;

registerPlugin(pluginName, {
	render: metaKey ? Builder : Author,
});
