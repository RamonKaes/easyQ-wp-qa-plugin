/**
 * Playwright configuration of the screenshots of the plugin directory.
 *
 * Not part of `npm run test:e2e`. `npm run screenshots -- --update-snapshots=all` writes
 * `.wordpress-org/screenshot-*.png`; `npm run screenshots` compares a new run with them, so
 * the screenshots are reproducible.
 */
const path = require( 'path' );
const { defineConfig } = require( '@playwright/test' );
const baseConfig = require( '../../playwright.config.js' );

module.exports = defineConfig( {
	...baseConfig,
	testDir: __dirname,
	outputDir: path.join( __dirname, '../../artifacts/screenshots' ),
	snapshotPathTemplate: path.join(
		__dirname,
		'../../.wordpress-org/{arg}{ext}'
	),
	use: {
		...baseConfig.use,
		viewport: { width: 1280, height: 900 },
		deviceScaleFactor: 1,
		colorScheme: 'light',
		locale: 'en-US',
		timezoneId: 'UTC',
	},
	expect: {
		toHaveScreenshot: { maxDiffPixelRatio: 0.01, animations: 'disabled' },
	},
} );
