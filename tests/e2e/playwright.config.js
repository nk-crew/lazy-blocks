/**
 * External dependencies
 */

import { fileURLToPath } from 'node:url';
import { createPlaywrightConfig } from '@nk-crew/plugin-toolkit/playwright';
import { defineConfig } from '@playwright/test';

// scripts/checks.mjs starts one WordPress per worker. Every worker loads this file
// and reads its own site from the environment, as the specs do.
const sites = JSON.parse(process.env.E2E_SITES || '[]');
const site = sites[process.env.TEST_PARALLEL_INDEX || 0];
if (sites.length && !site) {
	throw new Error('Set E2E_WORKERS instead of --workers.');
}
if (site) {
	process.env.WP_BASE_URL = site.url;
	process.env.STORAGE_STATE_PATH = site.storageState;
	process.env.E2E_THEME = site.theme;
}

const config = defineConfig(
	createPlaywrightConfig({
		testDir: fileURLToPath(new URL('./specs', `file:${__filename}`).href),
		globalSetup: fileURLToPath(
			new URL('./config/global-setup.js', `file:${__filename}`).href
		),
		timeout: 100_000,
		reporters: [
			'./config/flaky-tests-reporter.js',
			...(process.env.PLAYWRIGHT_JSON_OUTPUT_FILE ? ['json'] : []),
		],
		overrides: site && {
			fullyParallel: true,
			workers: sites.length,
			webServer: undefined,
		},
	})
);

export default config;
