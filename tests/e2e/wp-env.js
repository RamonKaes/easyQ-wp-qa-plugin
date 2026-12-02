/**
 * Runs a command in the WP-CLI container of the site the end-to-end tests run against.
 *
 * The site is the one `wp-scripts test-playwright --wp-env-config` starts: `.wp-env.test.json`,
 * with `.wp-env.test.override.json` and the `WP_ENV_*` variables merged in by wp-env itself.
 * As `WP_BASE_URL` and `WP_ARTIFACTS_PATH` do for `@wordpress/scripts`, the environment
 * variable `WP_ENV_CONFIG` names another config file, for a second site beside the usual one
 * (such as the oldest supported WordPress); `WP_BASE_URL` then names its address.
 */
const { spawnSync } = require( 'child_process' );

/**
 * Config file of the test site.
 */
const WP_ENV_CONFIG = process.env.WP_ENV_CONFIG || '.wp-env.test.json';

/**
 * Runs `wp-env run` with the config file of the test site.
 *
 * @param {string[]} args    Arguments after `wp-env run`, such as `[ 'cli', 'wp', 'option', 'get', 'home' ]`.
 * @param {Object}   options Options of `spawnSync()`, such as `input`.
 * @return {import('child_process').SpawnSyncReturns<string>} Exit code and output.
 */
const wpEnvRun = ( args, options = {} ) =>
	spawnSync(
		'npx',
		[ 'wp-env', 'run', `--config=${ WP_ENV_CONFIG }`, ...args ],
		{ encoding: 'utf8', ...options }
	);

module.exports = { WP_ENV_CONFIG, wpEnvRun };
