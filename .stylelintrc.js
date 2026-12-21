const config = require('@nk-crew/plugin-toolkit/stylelint');

module.exports = {
	...config,
	rules: {
		...config.rules,
		// The plugin supports WordPress versions without the design tokens, so their fallbacks
		// stay in the source; the build does not add them.
		'plugin-wpds/no-token-fallback-values': null,
	},
};
