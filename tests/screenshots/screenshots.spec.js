/**
 * The screenshots of the plugin directory (readme.txt, "Screenshots"), in Twenty Twenty-Five.
 *
 * Every run fills the test site with the same content (seed.php) and compares the pages with
 * `.wordpress-org/screenshot-N.png`; `--update-snapshots` writes them anew. The order and the
 * captions are those of readme.txt.
 */
const { spawnSync } = require( 'child_process' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const route = ( name, arg ) =>
	`/?easyq_route=${ name }${ arg ? `&easyq_arg=${ arg }` : '' }`;

/**
 * Runs WP-CLI in the test site.
 *
 * @param {string[]} args Arguments after `wp`.
 * @return {string} Output.
 */
function wp( args ) {
	const result = spawnSync(
		'npx',
		[ 'wp-env', 'run', '--config=.wp-env.test.json', 'cli', 'wp', ...args ],
		{ encoding: 'utf8' }
	);
	expect( result.status, result.stderr ).toBe( 0 );
	return result.stdout;
}

// What changes from one run to the next and is no part of easyQ: notices of core updates.
const STABLE = `
	.update-nag, #wpfooter, .notice:not(.easyq-notice), #wp-admin-bar-updates, #adminmenu .update-plugins { display: none !important; }
	* { caret-color: transparent !important; }
`;

let seed;
let blogname;

test.describe( 'Screenshots of the plugin directory', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'easyq/easyq' ).catch( () => {} );
		wp( [ 'plugin', 'activate', 'easyq' ] );
		await requestUtils.activateTheme( 'twentytwentyfive' );
		blogname = wp( [ 'option', 'get', 'blogname' ] )
			.trim()
			.split( '\n' )
			.pop();
		wp( [ 'option', 'update', 'blogname', 'Community Q&A' ] );
		seed = JSON.parse(
			wp( [
				'eval-file',
				'wp-content/plugins/easyq/tests/screenshots/seed.php',
			] )
				.trim()
				.split( '\n' )
				.pop()
		);
	} );

	test.afterAll( () => {
		wp( [ 'option', 'update', 'blogname', blogname ] );
		wp( [
			'eval-file',
			'wp-content/plugins/easyq/tests/screenshots/seed.php',
			'reset',
			seed.show_avatars,
		] );
	} );

	test.describe( 'as a visitor', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		for ( const [ number, path ] of [
			[ 1, () => route( 'questions' ) ],
			[ 2, () => route( 'question', seed.question ) ],
			[ 4, () => route( 'user', seed.user ) ],
		] ) {
			test( `screenshot ${ number }`, async ( { page } ) => {
				await page.goto( path() );
				await page.addStyleTag( { content: STABLE } );
				await expect( page ).toHaveScreenshot(
					`screenshot-${ number }.png`
				);
			} );
		}
	} );

	// The form only shows for users who may ask: here the administrator, with the toolbar.
	test( 'screenshot 3', async ( { page } ) => {
		await page.goto( route( 'ask' ) );
		await page.addStyleTag( { content: STABLE } );
		await expect( page ).toHaveScreenshot( 'screenshot-3.png' );
	} );

	test( 'screenshot 5', async ( { admin, editor, page } ) => {
		await admin.visitSiteEditor( {
			postId: 'twentytwentyfive//easyq-question',
			postType: 'wp_template',
			canvas: 'edit',
		} );
		await editor.canvas
			.locator( '[data-type="easyq/post-title"]' )
			.first()
			.click();
		await editor.openDocumentSettingsSidebar();
		await page.addStyleTag( { content: STABLE } );
		await expect( page ).toHaveScreenshot( 'screenshot-5.png', {
			maxDiffPixelRatio: 0.02,
		} );
	} );

	for ( const [ number, screen ] of [
		[ 6, 'easyq-posts' ],
		[ 7, 'easyq-settings' ],
		[ 8, 'easyq' ],
	] ) {
		test( `screenshot ${ number }`, async ( { page } ) => {
			await page.goto( `/wp-admin/admin.php?page=${ screen }` );
			await page.addStyleTag( { content: STABLE } );
			await expect( page ).toHaveScreenshot(
				`screenshot-${ number }.png`
			);
		} );
	}
} );
