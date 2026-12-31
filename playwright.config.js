/**
 * Playwright configuration, based on the defaults of `@wordpress/scripts`.
 */
const { defineConfig } = require( '@playwright/test' );
const baseConfig = require( '@wordpress/scripts/config/playwright.config.js' );

module.exports = defineConfig( {
	...baseConfig,
	testDir: './tests/e2e',
	// A test that fails and passes when it is tried again is a failure: the second try
	// is there for the trace, not to turn the run green.
	failOnFlakyTests: !! process.env.CI,
	webServer: {
		...baseConfig.webServer,
		command: 'npm run env:start',
	},
} );
