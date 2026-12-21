const config = require('@nk-crew/plugin-toolkit/stylelint');

// stylelint-scss 7 removed this rule, and Stylelint rejects a config that names an unknown rule.
// The toolkit's shared config still turns it off.
const { 'scss/at-import-partial-extension': removed, ...rules } = config.rules;

module.exports = {
	...config,
	rules: {
		...rules,
		// The plugin supports WordPress versions without the design tokens, so their fallbacks
		// stay in the source; the build does not add them.
		'plugin-wpds/no-token-fallback-values': null,
	},
};
