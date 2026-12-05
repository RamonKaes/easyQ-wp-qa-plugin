/**
 * The easyQ settings screen.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { activatePlugin } = require( './plugin' );

test.describe( 'Settings screen', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		// The PHP integration tests reinstall the test site, which deactivates the plugin.
		await activatePlugin( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/settings',
			data: {
				easyq_settings_posting: {
					comment_on_qs: false,
					min_len_a_content: 12,
				},
			},
		} );
	} );

	test( 'saves a tab and keeps the other tabs', async ( { admin, page } ) => {
		const tabs = page.getByRole( 'navigation', {
			name: 'Settings sections',
		} );

		await admin.visitAdminPage( 'admin.php', 'page=easyq-settings' );
		await expect(
			tabs.getByRole( 'link', { name: 'General' } )
		).toHaveAttribute( 'aria-current', 'page' );

		await tabs.getByRole( 'link', { name: 'Posting' } ).click();
		await page.getByLabel( 'Allow comments on questions' ).check();
		await page
			.getByLabel( 'Minimum length of answers, in characters' )
			.fill( '20' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect(
			tabs.getByRole( 'link', { name: 'Posting' } )
		).toHaveAttribute( 'aria-current', 'page' );
		await expect(
			page.getByLabel( 'Allow comments on questions' )
		).toBeChecked();
		await expect(
			page.getByLabel( 'Minimum length of answers, in characters' )
		).toHaveValue( '20' );

		// Unchecking is saved too.
		await page.getByLabel( 'Allow comments on questions' ).uncheck();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect(
			page.getByLabel( 'Allow comments on questions' )
		).not.toBeChecked();

		// Other tabs keep their values.
		await tabs.getByRole( 'link', { name: 'Viewing' } ).click();
		await expect(
			page.getByLabel( 'Allow voting on questions' )
		).toBeChecked();
	} );

	test( 'disables the points minimum while no points are needed', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'admin.php',
			'page=easyq-settings&tab=permissions'
		);
		const points = page.locator(
			'#easyq-permissions-permit-post-q-points'
		);

		// Like the page selection under Settings → Reading: in place, but disabled.
		await expect( points ).toBeVisible();
		await expect( points ).toBeDisabled();
		await page
			.getByLabel( 'Asking questions' )
			.selectOption( { label: 'Registered users with enough points' } );
		await expect( points ).toBeEnabled();
		await page
			.getByLabel( 'Asking questions' )
			.selectOption( { label: 'Registered users' } );
		await expect( points ).toBeDisabled();
		await expect( points ).toBeVisible();
	} );

	test( 'has no accessibility violations on any tab', async ( {
		admin,
		page,
	} ) => {
		// Every tab the screen offers, read from its navigation.
		await admin.visitAdminPage( 'admin.php', 'page=easyq-settings' );
		const tabs = await page
			.getByRole( 'navigation', { name: 'Settings sections' } )
			.getByRole( 'link' )
			.evaluateAll( ( links ) =>
				links.map( ( link ) =>
					new URL( link.href ).searchParams.get( 'tab' )
				)
			);
		expect( tabs.length ).toBeGreaterThanOrEqual( 10 );
		expect( tabs ).toEqual(
			expect.arrayContaining( [ 'general', 'newsletter' ] )
		);
		for ( const tab of tabs ) {
			await admin.visitAdminPage(
				'admin.php',
				`page=easyq-settings&tab=${ tab }`
			);
			await expect( page.locator( '.nav-tab-active' ) ).toHaveAttribute(
				'href',
				new RegExp( `tab=${ tab }$` )
			);
			const results = await new AxeBuilder( { page } )
				.include( '#wpbody-content .wrap' )
				.analyze();
			expect( results.violations, tab ).toEqual( [] );
		}
	} );

	// WCAG 1.4.10 Reflow, as core's admin screens: 320 CSS pixels wide without scrolling sideways.
	test( 'reflows the admin screens of easyQ at 320 pixels', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Screens that name the address of the user, with one of a usual length, not the short one of the test site.
		const me = await requestUtils.rest( {
			path: '/wp/v2/users/me',
			params: { context: 'edit' },
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users/me',
			data: { email: 'administrator@q-and-a.example.org' },
		} );
		await admin.visitAdminPage( 'admin.php', 'page=easyq' );
		const screens = new Set(
			await page
				.locator( '#toplevel_page_easyq a' )
				.evaluateAll( ( links ) => links.map( ( link ) => link.href ) )
		);
		for ( const list of [ 'easyq-settings', 'easyq-email-templates' ] ) {
			await admin.visitAdminPage( 'admin.php', `page=${ list }` );
			const links = await page
				.locator(
					'#wpbody-content a[href*="page=easyq-settings&tab="], #wpbody-content a[href*="page=easyq-email-templates&template="]'
				)
				.evaluateAll( ( found ) => found.map( ( link ) => link.href ) );
			links.forEach( ( link ) => screens.add( link ) );
		}
		expect( screens.size ).toBeGreaterThan( 20 );
		expect(
			[ ...screens ].some( ( url ) =>
				url.includes( 'easyq-user-titles' )
			)
		).toBe( true );

		await page.setViewportSize( { width: 320, height: 800 } );
		const wide = [];
		try {
			for ( const url of screens ) {
				await page.goto( url );
				const width = await page.evaluate(
					() => document.documentElement.scrollWidth
				);
				if ( width > 320 ) {
					wide.push( `${ url }: ${ width }` );
				}
			}
		} finally {
			await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/users/me',
				data: { email: me.email },
			} );
		}
		expect( wide ).toEqual( [] );
	} );
} );
