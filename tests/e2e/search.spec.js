/**
 * The search field with the options of core's Search block on a page: the button that opens
 * the field, the icon button and the width.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { activatePlugin } = require( './plugin' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

test.describe( 'Search field', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		// The PHP integration tests reinstall the test site, which deactivates the plugin.
		await activatePlugin( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test( 'opens the field on its button and searches, as the Search block of core', async ( {
		page,
		requestUtils,
	} ) => {
		const marker = `Expandable${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: `${ marker } question to find`,
				content: 'Found through the field that opens on its button.',
			},
		} );
		const created = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Search fields',
				status: 'publish',
				content:
					'<!-- wp:easyq/search {"buttonPosition":"button-only","buttonUseIcon":true,"buttonText":"Find"} /-->' +
					'<!-- wp:search {"label":"Core","buttonPosition":"button-only","buttonUseIcon":true,"buttonText":"Find"} /-->' +
					'<!-- wp:easyq/ask-box {"width":300,"widthUnit":"px","backgroundColor":"contrast"} /-->',
			},
		} );
		await page.goto( created.link );

		const own = page.locator( '.wp-block-easyq-search' );
		const core = page.locator(
			'.wp-block-search:not(.wp-block-easyq-search):not(.wp-block-easyq-ask-box)'
		);
		const field = own.locator( 'input[type="search"]' );
		const button = own.locator( 'button' );

		// Closed as core's block is closed: same classes, same size of the button.
		await expect( own ).toHaveClass(
			/wp-block-search__searchfield-hidden/
		);
		await expect( core ).toHaveClass(
			/wp-block-search__searchfield-hidden/
		);
		await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( button ).toHaveAttribute(
			'aria-label',
			'Expand the field'
		);
		const sizes = await Promise.all(
			[ button, core.locator( 'button' ) ].map( ( element ) =>
				element.boundingBox()
			)
		);
		expect( Math.round( sizes[ 0 ].width ) ).toBe(
			Math.round( sizes[ 1 ].width )
		);
		expect( Math.round( sizes[ 0 ].height ) ).toBe(
			Math.round( sizes[ 1 ].height )
		);

		// The first press opens the field and moves the focus there; the second sends the form.
		await button.click();
		await expect( own ).not.toHaveClass(
			/wp-block-search__searchfield-hidden/
		);
		await expect( button ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( button ).toHaveAttribute( 'aria-label', 'Find' );
		await expect( field ).toBeFocused();

		const results = await new AxeBuilder( { page } )
			.include( '.wp-block-easyq-search' )
			.include( '.wp-block-easyq-ask-box' )
			.analyze();
		expect( results.violations ).toEqual( [] );

		await field.fill( marker );
		await button.click();
		await expect(
			page.getByRole( 'link', { name: `${ marker } question to find` } )
		).toBeVisible();

		// The ask box: its width on the wrapper, its color on the button.
		await page.goto( created.link );
		const ask = page.locator( '.wp-block-easyq-ask-box' );
		const wrapper = ask.locator( '.wp-block-search__inside-wrapper' );
		expect( Math.round( ( await wrapper.boundingBox() ).width ) ).toBe(
			300
		);
		const colors = await ask.evaluate( ( form ) => [
			window.getComputedStyle( form ).backgroundColor,
			window.getComputedStyle( form.querySelector( 'button' ) )
				.backgroundColor,
		] );
		expect( colors[ 0 ] ).toBe( 'rgba(0, 0, 0, 0)' );
		expect( colors[ 1 ] ).not.toBe( 'rgba(0, 0, 0, 0)' );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ created.id }`,
			params: { force: true },
		} );
	} );
} );
