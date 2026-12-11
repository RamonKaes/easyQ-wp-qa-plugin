/**
 * Users page, profile pages and the account page in the browser.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { activatePlugin } = require( './plugin' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const route = ( name, arg, section ) =>
	`/?easyq_route=${ name }${ arg ? `&easyq_arg=${ arg }` : '' }${
		section ? `&easyq_section=${ section }` : ''
	}`;

test.describe( 'Q&A users, profiles and account', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		// The PHP integration tests reinstall the test site, which deactivates the plugin.
		await activatePlugin( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test( 'saves profile fields on the account page and shows them on the profile', async ( {
		page,
	} ) => {
		const location = `Hamburg ${ Date.now() }`;

		await page.goto( route( 'account' ) );
		await page.getByLabel( /location/i ).fill( location );
		await page.getByRole( 'button', { name: 'Save profile' } ).click();

		await expect(
			page.getByText( 'Your profile has been saved.' )
		).toBeVisible();
		await expect( page.getByLabel( /location/i ) ).toHaveValue( location );

		await page.goto( route( 'user', 'admin' ) );
		await expect( page.getByText( location ) ).toBeVisible();
	} );

	test( 'asks visitors to log in on the account page', async ( {
		browser,
		requestUtils,
	} ) => {
		const context = await browser.newContext( {
			storageState: { cookies: [], origins: [] },
		} );
		const page = await context.newPage();

		await page.goto( `${ requestUtils.baseURL }${ route( 'account' ) }` );

		await expect(
			page.getByRole( 'button', { name: 'Save profile' } )
		).toHaveCount( 0 );
		await expect(
			page.locator( 'main' ).getByRole( 'link', { name: 'Log in' } )
		).toBeVisible();

		await context.close();
	} );

	test( 'keeps no metadata of an uploaded photo in the avatar', async ( {
		page,
		requestUtils,
	} ) => {
		// The web server of wp-env has ImageMagick with its formats (the CLI container of the PHP
		// tests has none), so this upload goes through Avatar_Editor_Imagick::strip_profiles(),
		// as on most hosts. Core's editor keeps the EXIF, IPTC and XMP profiles (F-276).
		// Said by the web server itself, not assumed: with GD the test would pass whatever easyQ
		// does, as GD writes no metadata. Read from Site Health, where core names the editor it
		// chooses (`WP_Debug_Data`, "Active editor") and the formats of its ImageMagick.
		await page.goto( '/wp-admin/site-health.php?tab=debug' );
		const told = ( label ) =>
			page
				.locator( 'tr', {
					has: page.locator( 'th', {
						hasText: new RegExp( `^${ label }$` ),
					} ),
				} )
				.locator( 'td' );
		await expect( told( 'Active editor' ) ).toHaveText(
			'WP_Image_Editor_Imagick'
		);
		await expect(
			told( 'ImageMagick supported file formats' )
		).toContainText( 'JPEG' );

		const marker = `easyq-private-place-${ Date.now() }`;
		const segment = ( type, payload ) => {
			const head = Buffer.alloc( 4 );
			head.writeUInt16BE( type, 0 );
			head.writeUInt16BE( payload.length + 2, 2 );
			return Buffer.concat( [ head, payload ] );
		};
		// EXIF with an image description: a TIFF header and one IFD entry, ASCII at offset 26.
		const text = Buffer.from( `${ marker }\0` );
		const tiff = Buffer.alloc( 26 );
		tiff.write( 'II', 0 );
		tiff.writeUInt16LE( 42, 2 );
		tiff.writeUInt32LE( 8, 4 );
		tiff.writeUInt16LE( 1, 8 );
		tiff.writeUInt16LE( 0x010e, 10 );
		tiff.writeUInt16LE( 2, 12 );
		tiff.writeUInt32LE( text.length, 14 );
		tiff.writeUInt32LE( 26, 18 );
		const exif = Buffer.concat( [ Buffer.from( 'Exif\0\0' ), tiff, text ] );
		const xmp = Buffer.from(
			`http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"><rdf:Description xmlns:dc="http://purl.org/dc/elements/1.1/" dc:source="${ marker }"/></rdf:RDF></x:xmpmeta>`
		);
		// A 64 × 64 JPEG without metadata.
		const jpeg = Buffer.from(
			'/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABALDA4MChAODQ4SERATGCgaGBYWGDEjJR0oOjM9PDkzODdASFxOQERXRTc4UG1RV19iZ2hnPk1xeXBkeFxlZ2P/2wBDARESEhgVGC8aGi9jQjhCY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2P/wAARCABAAEADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwCSiiivGPWCiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKAP/9k=',
			'base64'
		);
		const photo = Buffer.concat( [
			jpeg.subarray( 0, 2 ),
			segment( 0xffe1, exif ),
			segment( 0xffe1, xmp ),
			segment( 0xfffe, Buffer.from( marker ) ),
			jpeg.subarray( 2 ),
		] );

		const settings = ( on ) =>
			requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/settings',
				data: { easyq_settings_users: { avatar_allow_upload: on } },
			} );
		await settings( true );
		try {
			await page.goto( route( 'account' ) );
			await page.getByLabel( 'Upload a new avatar' ).setInputFiles( {
				name: 'portrait.jpg',
				mimeType: 'image/jpeg',
				buffer: photo,
			} );
			await page.getByRole( 'button', { name: 'Save profile' } ).click();
			await expect(
				page.getByText( 'Your profile has been saved.' )
			).toBeVisible();

			const src = await page
				.getByRole( 'img', { name: 'Your current avatar' } )
				.getAttribute( 'src' );
			expect( src ).toContain( '/wp-content/uploads/' );
			const stored = await ( await page.request.get( src ) ).body();
			expect( stored.subarray( 0, 2 ).toString( 'hex' ) ).toBe( 'ffd8' );
			expect( stored.includes( marker ) ).toBe( false );
			expect( stored.includes( 'Exif\0\0' ) ).toBe( false );
		} finally {
			await page.goto( route( 'account' ) );
			await page.getByLabel( /Remove the uploaded image/ ).check();
			await page.getByRole( 'button', { name: 'Save profile' } ).click();
			await settings( false );
		}
	} );

	test( 'switches between the sections of a profile', async ( { page } ) => {
		await page.goto( route( 'user', 'admin' ) );

		const navigation = page.getByRole( 'navigation', {
			name: /^Profile of/,
		} );
		await expect(
			navigation.getByRole( 'link', { name: 'Profile' } )
		).toHaveAttribute( 'aria-current', 'page' );

		await navigation.getByRole( 'link', { name: /^Answers/ } ).click();
		await expect(
			navigation.getByRole( 'link', { name: /^Answers/ } )
		).toHaveAttribute( 'aria-current', 'page' );
	} );

	test( 'lists users and links to their profiles', async ( {
		page,
		requestUtils,
	} ) => {
		// Top users are those who took part, as in Question2Answer.
		await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: `Question for the users list ${ Date.now() }`,
				content: 'Makes the author a top user.',
			},
		} );

		await page.goto( route( 'users' ) );

		const list = page.locator( '.wp-block-easyq-user-template' );
		await expect( list ).toBeVisible();
		await list.getByRole( 'link' ).first().click();

		await expect(
			page.getByRole( 'navigation', { name: /^Profile of/ } )
		).toBeVisible();
	} );

	test( 'has no accessibility violations on profile and account pages', async ( {
		page,
	} ) => {
		for ( const url of [
			route( 'users' ),
			route( 'user', 'admin' ),
			route( 'user', 'admin', 'activity' ),
			route( 'account' ),
		] ) {
			await page.goto( url );
			const results = await new AxeBuilder( { page } )
				.include( 'main' )
				.analyze();
			expect( results.violations, url ).toEqual( [] );
		}
	} );
} );
