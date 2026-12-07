/**
 * Feeds and sitemaps over HTTP, as feed readers and search engines see them.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { activatePlugin } = require( './plugin' );

test.describe( 'Feeds and sitemaps', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		// The PHP integration tests reinstall the test site, which deactivates the plugin.
		await activatePlugin( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test( 'serves the recent questions as RSS and links to it', async ( {
		page,
		request,
		requestUtils,
	} ) => {
		const title = `Feed question ${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: { title, content: 'Shown in the feed.' },
		} );

		const feed = await request.get(
			`${ requestUtils.baseURL }/?feed=easyq&easyq_route=feed&easyq_arg=questions`
		);
		expect( feed.ok() ).toBe( true );
		expect( feed.headers()[ 'content-type' ] ).toContain(
			'application/rss+xml'
		);
		// As core sends its feeds: the time of the newest item, for readers that ask again.
		expect( feed.headers()[ 'last-modified' ] ).toMatch( / GMT$/ );
		// And a tag of the feed: a reader that sends it back gets no feed a second time. Apache adds
		// the encoding to the tag it compresses ("…-gzip"); the plugin compares the tag it wrote, as
		// core does for its feeds (`WP::send_headers()`), so the test sends back that one.
		const tag = feed.headers().etag;
		expect( tag ).toMatch( /^(W\/)?"[0-9a-f]{32}(-[a-z]+)?"$/ );
		const written = tag.replace( /^W\//, '' ).replace( /-[a-z]+"$/, '"' );
		const again = await request.get(
			`${ requestUtils.baseURL }/?feed=easyq&easyq_route=feed&easyq_arg=questions`,
			{ headers: { 'If-None-Match': written } }
		);
		expect( again.status() ).toBe( 304 );
		const xml = await feed.text();
		expect( xml ).toContain( '<rss version="2.0"' );
		expect( xml ).toContain( `<title>${ title }</title>` );

		await page.goto( '/?easyq_route=home' );
		await expect(
			page.locator(
				// Titled as core titles its feeds: the site, a separator, the feed.
				'link[rel="alternate"][type="application/rss+xml"][title$=" » Recent questions and answers Feed"]'
			)
		).toHaveCount( 1 );
	} );

	test( 'answers disabled feeds with not found', async ( {
		playwright,
		requestUtils,
	} ) => {
		// A visitor: core sends no-cache headers to logged-in users anyway.
		const visitor = await playwright.request.newContext( {
			storageState: { cookies: [], origins: [] },
		} );
		const feed = await visitor.get(
			`${ requestUtils.baseURL }/?feed=easyq&easyq_route=feed&easyq_arg=hot`
		);

		expect( feed.status() ).toBe( 404 );
		// Not kept by caches, as core sends its not-found pages.
		expect( feed.headers()[ 'cache-control' ] ).toContain( 'no-cache' );
		// A sentence, not a feed: no reader takes it for one.
		expect( feed.headers()[ 'content-type' ] ).toContain( 'text/plain' );
		await visitor.dispose();
	} );

	test( 'adds questions to the sitemaps', async ( {
		request,
		requestUtils,
	} ) => {
		const question = await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: `Sitemap question ${ Date.now() }`,
				content: 'Listed in the sitemap.',
			},
		} );

		// The addresses depend on the permalink setting, so they are taken from the index.
		const index = await request.get(
			`${ requestUtils.baseURL }/?sitemap=index`
		);
		const locations = [
			...( await index.text() ).matchAll( /<loc>([^<]+)<\/loc>/g ),
		]
			.map( ( match ) => match[ 1 ].replaceAll( '&amp;', '&' ) )
			.filter(
				( url ) =>
					/sitemap[-=]easyq/.test( url ) &&
					url.includes( 'questions' )
			);
		expect( locations.length ).toBeGreaterThan( 0 );

		const questions = await request.get( locations[ 0 ] );
		expect( questions.ok() ).toBe( true );
		// The new question, in the address form of the current permalink setting.
		expect( await questions.text() ).toContain(
			locations[ 0 ].includes( '?' )
				? `easyq_route=question&amp;easyq_arg=${ question.id }</loc>`
				: `/questions/${ question.id }/`
		);
	} );
} );
