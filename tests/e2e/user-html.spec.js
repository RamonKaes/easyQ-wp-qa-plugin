/**
 * HTML of visitors on the question page: directives of the Interactivity API in it never
 * act on the store of easyQ, and the actions of the store survive a failed request.
 */
const { test, expect } = require( './plugin' );
const { activatePlugin, deleteQuestion, deleteUsers } = require( './plugin' );

const questionUrl = ( id ) => `/?easyq_route=question&easyq_arg=${ id }`;

test.describe( 'HTML of visitors', () => {
	let question;
	let permitFound;
	const author = `htmlauthor${ Date.now() }`;

	test.beforeAll( async ( { requestUtils } ) => {
		await activatePlugin( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyfive' );
		const settings = await requestUtils.rest( {
			path: '/wp/v2/settings',
		} );
		permitFound = settings.easyq_settings_permissions.permit_post_a;
		expect( permitFound ).toEqual( expect.any( Number ) );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/settings',
			data: { easyq_settings_permissions: { permit_post_a: 150 } },
		} );
		// Another test may leave categories behind, and then a question needs one.
		const categories = await requestUtils.rest( {
			path: '/easyq/v1/categories',
			params: { per_page: 1 },
		} );
		question = await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				...( categories.length
					? { category: categories[ 0 ].id }
					: {} ),
				title: `Question with an answer of a visitor ${ Date.now() }`,
				content: 'A question a visitor answers with HTML.',
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		// Each spec leaves the site as it found it, whatever runs after it.
		await deleteQuestion( requestUtils, question.id );
		await deleteUsers( requestUtils, [ author ] );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/settings',
			data: {
				easyq_settings_permissions: { permit_post_a: permitFound },
			},
		} );
	} );

	test( 'directives in the answer of another user never act for the reader', async ( {
		browser,
		page,
		requestUtils,
	} ) => {
		// A visitor writes through the forms of the site only: the REST API asks a visitor for
		// the nonce bound to their browser, which no page hands out (F-257).
		const visitor = await browser.newContext( {
			baseURL: requestUtils.baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		const refused = await visitor.request.post(
			`/?rest_route=/easyq/v1/questions/${ question.id }/answers`,
			{
				data: {
					content: '<p data-wp-init="actions.favorite">Refused</p>',
					format: 'html',
					name: 'Visitor',
					email: `visitor${ Date.now() }@example.org`,
				},
			}
		);
		expect( refused.status() ).toBe( 403 );
		expect( ( await refused.json() ).code ).toBe(
			'rest_cookie_invalid_nonce'
		);
		await visitor.close();

		// The HTML is written by the least trusted author who can send it: a member without
		// unfiltered_html, with the REST nonce core gives them (wp_ajax_rest_nonce()).
		await requestUtils.createUser( {
			username: author,
			email: `${ author }@example.com`,
			password: 'password',
			roles: [ 'subscriber' ],
		} );
		const member = await browser.newContext( {
			baseURL: requestUtils.baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		const login = await member.newPage();
		await login.goto( '/wp-login.php' );
		// Core focuses and selects the user name 200 ms after the load (`wp_attempt_focus()`
		// in wp-login.php); typed before, the password can replace the user name (F-381).
		await expect( login.locator( '#user_login' ) ).toBeFocused();
		await login.locator( '#user_login' ).fill( author );
		await login.locator( '#user_pass' ).fill( 'password' );
		await login.locator( '#wp-submit' ).click();
		await login.waitForURL( /wp-admin/ );
		const nonce = await (
			await member.request.get(
				'/wp-admin/admin-ajax.php?action=rest-nonce'
			)
		).text();
		const answer = async ( content ) => {
			const response = await member.request.post(
				`/?rest_route=/easyq/v1/questions/${ question.id }/answers`,
				{
					headers: { 'X-WP-Nonce': nonce },
					data: { content, format: 'html' },
				}
			);
			expect( response.status() ).toBe( 201 );
			return response.json();
		};

		const favorite = JSON.stringify( {
			favorite: false,
			favoriteType: 'question',
			favoriteId: question.id,
			labels: { add: 'Add', remove: 'Remove' },
		} );
		// Each form of a directive the browser sees: a click, a submit, one that runs by
		// itself, upper case, an asynchronous one, and its own interactive region.
		await answer(
			`<p data-wp-interactive="easyq" data-wp-context='${ favorite }' data-wp-init="actions.favorite">Injected init</p>` +
				`<form data-wp-interactive='{"namespace":"easyq"}' data-wp-context='${ favorite }' data-wp-on--submit="actions.favorite"><button type="submit">Injected submit</button></form>` +
				`<p><a href="#injected" DATA-WP-ON--CLICK="actions.favorite" data-wp-on-async--click="actions.favorite">Injected click</a></p>` +
				`<p data-wp-text="state.nonce" data-wp-bind--hidden="true">Injected text</p>`
		);
		await member.close();

		const requests = [];
		page.on( 'request', ( request ) => {
			if ( /favorites|\/vote/.test( request.url() ) ) {
				requests.push( request.url() );
			}
		} );
		await page.goto( questionUrl( question.id ) );
		const article = page.locator( 'article', {
			hasText: 'Injected init',
		} );
		await expect( article.getByText( 'Injected text' ) ).toBeVisible();

		// No attribute of the Interactivity API is left in what the author wrote.
		expect(
			await article
				.getByText( 'Injected init' )
				.evaluate( ( element ) =>
					[
						...element.parentElement.querySelectorAll( '*' ),
					].flatMap( ( child ) =>
						[ ...child.attributes ]
							.map( ( attribute ) => attribute.name )
							.filter( ( name ) => name.startsWith( 'data-wp-' ) )
					)
				)
		).toEqual( [] );

		// A member gets the tags core allows in comments, which have no form and no button
		// (F-542): the words stay, and there is nothing to submit.
		await expect( article.getByText( 'Injected submit' ) ).toBeVisible();
		await expect(
			article.getByRole( 'button', { name: 'Injected submit' } )
		).toHaveCount( 0 );
		await article.getByRole( 'link', { name: 'Injected click' } ).click();
		// The text the author wrote shows as written, not the nonce of the reader.
		await expect( article.getByText( 'Injected text' ) ).toBeVisible();
		await page.waitForTimeout( 500 );
		expect( requests ).toEqual( [] );

		const favorites = await requestUtils.rest( {
			path: '/easyq/v1/favorites',
		} );
		expect(
			favorites.filter(
				( item ) => item.type === 'question' && item.id === question.id
			)
		).toEqual( [] );
	} );

	test( 'directives in HTML of an author next to an easyQ block never act for the reader', async ( {
		page,
		requestUtils,
	} ) => {
		const favorite = JSON.stringify( {
			favorite: false,
			favoriteType: 'question',
			favoriteId: question.id,
			labels: { add: 'Add', remove: 'Remove' },
		} );
		// HTML core keeps for an author: directives with the namespace of easyQ, no form.
		const post = await requestUtils.createPost( {
			title: `Post with an easyQ block ${ Date.now() }`,
			status: 'publish',
			content:
				`<!-- wp:easyq/question {"questionId":${ question.id }} --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question -->` +
				`<!-- wp:html --><div data-wp-interactive="easyq" data-wp-context='${ favorite }' data-wp-init="actions.favorite"><button type="button" data-wp-on--click="actions.favorite" data-wp-on--mouseenter="actions.vote">Forged button</button></div><!-- /wp:html -->`,
		} );
		const requests = [];
		page.on( 'request', ( request ) => {
			if ( /favorites|\/vote/.test( request.url() ) ) {
				requests.push( request.url() );
			}
		} );
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		await page.goto( post.link );
		const forged = page.getByRole( 'button', { name: 'Forged button' } );
		await forged.hover();
		await forged.click();
		await page.waitForTimeout( 500 );
		expect( requests ).toEqual( [] );
		expect( errors ).toEqual( [] );
		expect(
			(
				await requestUtils.rest( { path: '/easyq/v1/favorites' } )
			).filter(
				( item ) => item.type === 'question' && item.id === question.id
			)
		).toEqual( [] );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ post.id }`,
			params: { force: true },
		} );
	} );

	for ( const failure of [ 'offline', 403, 429 ] ) {
		test( `a favorite that fails (${ failure }) shows what the server holds`, async ( {
			page,
			requestUtils,
		} ) => {
			await page.goto( questionUrl( question.id ) );
			await page.route( /favorites/, ( route ) =>
				'offline' === failure
					? route.abort( 'internetdisconnected' )
					: route.fulfill( {
							status: failure,
							contentType: 'application/json',
							body: JSON.stringify( {
								code: 'refused',
								message: 'Refused.',
								data: { status: failure },
							} ),
						} )
			);
			const errors = [];
			page.on( 'pageerror', ( error ) => errors.push( error.message ) );

			await page
				.getByRole( 'button', { name: 'Add to favorites' } )
				.click();
			await page.waitForLoadState();
			await page.waitForTimeout( 1000 );

			// The button says what the server holds: refused in place, the form asks the
			// server itself, as without JavaScript.
			const held = (
				await requestUtils.rest( { path: '/easyq/v1/favorites' } )
			).some(
				( item ) => item.type === 'question' && item.id === question.id
			);
			await expect(
				page.getByRole( 'button', { name: 'Remove from favorites' } )
			).toHaveCount( held ? 1 : 0 );
			expect( held ).toBe( true );
			expect( errors ).toEqual( [] );

			await requestUtils.rest( {
				method: 'DELETE',
				path: `/easyq/v1/favorites/question/${ question.id }`,
			} );
		} );
	}
} );
