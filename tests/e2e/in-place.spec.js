/**
 * Answering and loading comments without reloading the question page.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { activatePlugin, deleteQuestion, deleteUsers } = require( './plugin' );
const { wpEnvRun } = require( './wp-env' );

const questionUrl = ( id ) => `/?easyq_route=question&easyq_arg=${ id }`;

test.describe( 'Question page in place', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		// The PHP integration tests reinstall the test site, which deactivates the plugin.
		await activatePlugin( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	// The admin asks the questions, and the author of a question gets an Answer button, as in Q2A.
	const openAnswerForm = ( page ) =>
		page.getByRole( 'link', { name: 'Answer', exact: true } ).click();

	// What the store says when the server gives no usable answer (Forms::form()).
	const failed =
		'The server did not answer as expected. What you wrote is still in the form; please check the page and try again.';

	// Where the store shows that error, next to the button of the form.
	const formError = ( page ) =>
		page
			.locator( 'form', { has: page.getByLabel( 'Your answer' ) } )
			.locator( 'strong[data-wp-text="state.formError"]' );

	// What a test creates, removed after it, so that no spec depends on the order it runs in:
	// a question left hidden here would show in the moderation lists of another spec.
	let questions = [];
	let users = [];

	test.afterEach( async ( { requestUtils } ) => {
		for ( const id of questions ) {
			await deleteQuestion( requestUtils, id );
		}
		await deleteUsers( requestUtils, users );
		questions = [];
		users = [];
	} );

	const ask = async ( requestUtils, title, data = {} ) => {
		const question = await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: `${ title } ${ Date.now() }`,
				content: 'Body.',
				...data,
			},
		} );
		questions.push( question.id );
		return question;
	};

	test( 'publishes an answer without reloading the page', async ( {
		page,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Answered in place' );
		await page.goto( questionUrl( question.id ) );
		await page.evaluate( () => ( window.easyqNoReload = true ) );

		const text = 'This answer was sent in the background.';
		await openAnswerForm( page );
		await page.getByLabel( 'Your answer' ).fill( text );
		await page.getByRole( 'button', { name: 'Answer' } ).click();

		await expect(
			page.locator( '[data-wp-router-region="easyq/notices"]' )
		).toHaveText( 'Your answer has been published.' );
		// Announced to screen readers, too.
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText(
			'Your answer has been published.'
		);
		await expect(
			page.locator( 'article' ).getByText( text )
		).toBeVisible();
		await expect( page.getByLabel( 'Your answer' ) ).toHaveValue( '' );
		expect( await page.evaluate( () => window.easyqNoReload ) ).toBe(
			true
		);

		// The buttons of the new answer have the outline style of the theme, too. Core gives each
		// outline button a style of its own (`is-style-outline--N`) in the head of the page; the
		// router of WordPress 7.1 loads the styles of the next page, the router of 6.7 does not,
		// so there the new buttons show the fill of the theme until the page is loaded again, as
		// core's own blocks in a region of the router do (F-315, in the ledger). Measured on 6.7
		// and 7.1.5; the router learned it in Gutenberg's PR #70353 (June 2025, after
		// WordPress 6.8), the first core version with it is not pinned, so the line stands at the
		// measured 7.1: on 6.9 or 7.0 a router that loads styles turns the older check red.
		const background = ( locator ) =>
			locator.evaluate(
				( element ) =>
					window.getComputedStyle( element ).backgroundColor
			);
		const actions = page.locator(
			'.wp-block-easyq-post-actions .wp-block-button__link'
		);
		const [ major, minor ] = wpEnvRun( [ 'cli', 'wp', 'core', 'version' ] )
			.stdout.trim()
			.split( '.' )
			.map( Number );
		if ( major > 7 || ( major === 7 && minor >= 1 ) ) {
			expect( await background( actions.last() ) ).toBe(
				await background( actions.first() )
			);
		} else {
			expect( await background( actions.last() ) ).not.toBe(
				await background( actions.first() )
			);
			// Loaded again, the page has the style of every button.
			await page.reload();
			expect( await background( actions.last() ) ).toBe(
				await background( actions.first() )
			);
		}
	} );

	test( 'the store actions raise no warning of core about synchronous events', async ( {
		page,
		requestUtils,
	} ) => {
		const warnings = [];
		page.on( 'console', ( message ) => {
			if ( message.text().includes( 'withSyncEvent' ) ) {
				warnings.push( message.text() );
			}
		} );
		const question = await ask(
			requestUtils,
			'Clicked through the actions'
		);
		await page.goto( questionUrl( question.id ) );

		// Every action of the store that calls preventDefault() is wrapped in withSyncEvent(),
		// as core asks (F-230); read from the store itself, so a new action is checked too
		// (F-278). Core marks a wrapped action with `sync` and hands any other the event late,
		// warning for currentTarget, preventDefault() and stop*Propagation() only
		// (wrapEventAsync() of the interactivity module). Three actions read only event.target
		// and two read no event, so they stay asynchronous, as core prefers; prefetchList is
		// the prefetch of core/query's view, which core leaves unwrapped (F-467); every other
		// action must be wrapped. The two of the ask form (F-388) are clicked through in
		// frontend.spec.js, which listens for the same warning (F-410).
		const unwrapped = [
			'toggleComment',
			'suggestTags',
			'checkTitle',
			'addExampleTag',
			'prefetchList',
		];
		const actions = await page.evaluate( async () => {
			const interactivity = await import( '@wordpress/interactivity' );
			if ( ! interactivity.withSyncEvent ) {
				return null;
			}
			const store = interactivity.store( 'easyq' ).actions;
			return Object.keys( store ).map( ( name ) => [
				name,
				store[ name ]?.sync === true,
			] );
		} );
		test.skip(
			actions === null,
			'withSyncEvent() exists since WordPress 6.8.'
		);
		expect( actions.map( ( [ name ] ) => name ) ).toEqual(
			expect.arrayContaining( [ 'vote', 'submit', ...unwrapped ] )
		);
		expect(
			actions
				.filter(
					( [ name, sync ] ) => sync === unwrapped.includes( name )
				)
				.map( ( [ name ] ) => name )
		).toEqual( [] );

		// And clicked through, without a warning of core.
		await openAnswerForm( page );
		await page.getByRole( 'button', { name: 'Add to favorites' } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Remove from favorites' } )
		).toBeVisible();
		expect( warnings ).toEqual( [] );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/easyq/v1/favorites/question/${ question.id }`,
		} );
	} );

	test( 'adds a favorite once with a double click and says so', async ( {
		page,
		requestUtils,
	} ) => {
		const question = await ask(
			requestUtils,
			'Favorite with a double click'
		);
		await page.goto( questionUrl( question.id ) );
		let sent = 0;
		await page.route( /favorites/, async ( route ) => {
			sent++;
			await new Promise( ( resolve ) => setTimeout( resolve, 800 ) );
			await route.continue();
		} );

		const button = page.getByRole( 'button', { name: 'Add to favorites' } );
		await button.click();
		await button.click( { force: true } );

		// One request, and the button says what the server holds (F-226).
		await expect(
			page.getByRole( 'button', { name: 'Remove from favorites' } )
		).toBeVisible();
		await page.unroute( /favorites/ );
		expect( sent ).toBe( 1 );
		const held = (
			await requestUtils.rest( { path: '/easyq/v1/favorites' } )
		).some(
			( item ) => item.type === 'question' && item.id === question.id
		);
		expect( held ).toBe( true );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/easyq/v1/favorites/question/${ question.id }`,
		} );
	} );

	test( 'does not send an answer again when the answer of the server breaks', async ( {
		page,
		requestUtils,
	} ) => {
		const question = await ask(
			requestUtils,
			'Answered while the server broke'
		);
		await page.goto( questionUrl( question.id ) );
		let posts = 0;
		// The server stores the answer, then the answer to the browser breaks.
		await page.route( '**/*', async ( route ) => {
			const request = route.request();
			if ( request.method() !== 'POST' ) {
				return route.continue();
			}
			posts++;
			if ( request.headers()[ 'x-easyq-in-place' ] === '1' ) {
				await route.fetch();
				return route.fulfill( { status: 502, body: 'Bad gateway' } );
			}
			return route.continue();
		} );

		await openAnswerForm( page );
		const text = 'This answer is stored once although the server broke.';
		await page.getByLabel( 'Your answer' ).fill( text );
		await page.getByRole( 'button', { name: 'Answer' } ).click();

		// It says so, keeps the text, and shows the page afresh with the stored answer (F-263).
		await expect( formError( page ) ).toHaveText( failed );
		await expect( page.locator( '#a11y-speak-assertive' ) ).toContainText(
			failed
		);
		await expect( page.getByLabel( 'Your answer' ) ).toHaveValue( text );
		await expect(
			page.locator( 'article' ).getByText( text, { exact: true } )
		).toBeVisible();
		await expect( page.locator( 'form[aria-busy]' ) ).toHaveCount( 0 );
		await expect
			.poll(
				async () =>
					(
						await requestUtils.rest( {
							path: `/easyq/v1/questions/${ question.id }/answers`,
						} )
					).length
			)
			.toBe( 1 );
		await page.waitForTimeout( 1500 );
		await page.unroute( '**/*' );

		// The store showed the page as the server holds it, and sent nothing again (F-226).
		expect( posts ).toBe( 1 );
		const answers = await requestUtils.rest( {
			path: `/easyq/v1/questions/${ question.id }/answers`,
		} );
		expect( answers ).toHaveLength( 1 );
	} );

	for ( const [ name, reply ] of [
		[
			'200 with a broken answer',
			{ status: 200, contentType: 'application/json', body: '{"url":' },
		],
		[ '429', { status: 429, contentType: 'text/html', body: 'Too many' } ],
		[
			'404 of a proxy',
			{ status: 404, contentType: 'text/html', body: '' },
		],
	] ) {
		test( `says so and keeps the text after an unusable answer: ${ name }`, async ( {
			page,
			requestUtils,
		} ) => {
			const question = await ask(
				requestUtils,
				`Answered with ${ name }`
			);
			await page.goto( questionUrl( question.id ) );
			await page.evaluate( () => ( window.easyqNoReload = true ) );
			await page.route( '**/*', async ( route ) =>
				route.request().headers()[ 'x-easyq-in-place' ] === '1'
					? route.fulfill( reply )
					: route.continue()
			);

			await openAnswerForm( page );
			const text = `An answer the server did not take (${ name }).`;
			await page.getByLabel( 'Your answer' ).fill( text );
			await page.getByRole( 'button', { name: 'Answer' } ).click();

			await expect( formError( page ) ).toHaveText( failed );
			await expect(
				page.locator( '#a11y-speak-assertive' )
			).toContainText( failed );
			await expect( page.getByLabel( 'Your answer' ) ).toHaveValue(
				text
			);
			await expect( page.locator( 'form[aria-busy]' ) ).toHaveCount( 0 );
			expect( await page.evaluate( () => window.easyqNoReload ) ).toBe(
				true
			);
		} );
	}

	test( 'loads the page of a stored answer when the router cannot be loaded', async ( {
		page,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Answered without a router' );
		await page.goto( questionUrl( question.id ) );
		// A lost connection or a blocked file after the post (F-264).
		await page.route( /interactivity-router/, ( route ) => route.abort() );

		await openAnswerForm( page );
		const text = 'This answer is shown although the router was blocked.';
		await page.getByLabel( 'Your answer' ).fill( text );
		await page.getByRole( 'button', { name: 'Answer' } ).click();

		// The page of the address is loaded as a whole, as core's router does.
		await expect(
			page.locator( '[data-wp-router-region="easyq/notices"]' )
		).toHaveText( 'Your answer has been published.' );
		await expect(
			page.locator( 'article' ).getByText( text, { exact: true } )
		).toBeVisible();
		await expect( page.locator( 'form[aria-busy]' ) ).toHaveCount( 0 );
		await page.unroute( /interactivity-router/ );
	} );

	test( 'shows the errors of a refused answer when the router cannot be loaded', async ( {
		page,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Refused without a router' );
		await page.goto( questionUrl( question.id ) );
		await page.route( /interactivity-router/, ( route ) => route.abort() );

		await openAnswerForm( page );
		await page.getByLabel( 'Your answer' ).fill( 'x' );
		await page.getByRole( 'button', { name: 'Answer' } ).click();

		// Sent again as without JavaScript: nothing was stored, the errors show.
		const field = page.getByLabel( 'Your answer' );
		await expect( field ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( field ).toHaveValue( 'x' );
		await page.unroute( /interactivity-router/ );
	} );

	for ( const state of [ 'closed', 'hidden', 'deleted' ] ) {
		test( `keeps the text of an answer to a question ${ state } meanwhile and says why`, async ( {
			browser,
			requestUtils,
		} ) => {
			const question = await ask(
				requestUtils,
				`Answered when ${ state }`
			);
			// A member who may not see hidden questions, in a tab of their own.
			const username = `tab${ state }${ Date.now() }`;
			users.push( username );
			await requestUtils.createUser( {
				username,
				email: `${ username }@example.com`,
				password: 'password',
				roles: [ 'subscriber' ],
			} );
			const context = await browser.newContext( {
				storageState: { cookies: [], origins: [] },
			} );
			const page = await context.newPage();
			await page.goto( `${ requestUtils.baseURL }/wp-login.php` );
			await expect( page.locator( '#user_login' ) ).toBeFocused();
			// Core focuses and selects the user name 200 ms after the load (`wp_attempt_focus()`
			// in wp-login.php); typed before, the password can replace the user name (F-381).
			await expect( page.locator( '#user_login' ) ).toBeFocused();
			await page.locator( '#user_login' ).fill( username );
			await page.locator( '#user_pass' ).fill( 'password' );
			await page.locator( '#wp-submit' ).click();
			await page.waitForURL( /wp-admin/ );
			await page.goto(
				`${ requestUtils.baseURL }${ questionUrl( question.id ) }`
			);
			const text = `An answer to a question ${ state } in another tab.`;
			await page.getByLabel( 'Your answer' ).fill( text );

			// Another tab changes the question while this one is open.
			await requestUtils.rest( {
				method: 'PATCH',
				path: `/easyq/v1/questions/${ question.id }`,
				data:
					state === 'closed'
						? { closed: true, note: 'Closed in another tab.' }
						: { status: 'hidden' },
			} );
			if ( state === 'deleted' ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/easyq/v1/questions/${ question.id }`,
					params: { force: true },
				} );
			}
			await page.getByRole( 'button', { name: 'Answer' } ).click();

			// The message of the server, and the text, stay on the page (F-224, F-263).
			if ( state === 'closed' ) {
				await expect(
					page.locator(
						'[data-wp-router-region="easyq/notices"] [role="alert"]'
					)
				).not.toBeEmpty();
				await expect(
					page.locator( 'textarea[readonly]' )
				).toHaveValue( text );
			} else {
				await expect( formError( page ) ).not.toHaveText( '' );
				await expect( formError( page ) ).not.toHaveText( failed );
				await expect( page.getByLabel( 'Your answer' ) ).toHaveValue(
					text
				);
			}
			await expect( page.locator( 'form[aria-busy]' ) ).toHaveCount( 0 );
			await context.close();
		} );
	}

	test( 'sends a form once however often its button is pressed', async ( {
		page,
		requestUtils,
	} ) => {
		const question = await ask(
			requestUtils,
			'Answered with a double click'
		);
		await page.goto( questionUrl( question.id ) );

		// Slow the background request down, so that the second click comes while it is on its way.
		let sent = 0;
		await page.route( '**/*', async ( route ) => {
			const request = route.request();
			if (
				request.method() === 'POST' &&
				request.headers()[ 'x-easyq-in-place' ] === '1'
			) {
				sent++;
				await new Promise( ( resolve ) => setTimeout( resolve, 1000 ) );
			}
			await route.continue();
		} );

		await openAnswerForm( page );
		await page
			.getByLabel( 'Your answer' )
			.fill( 'This answer is sent only once.' );
		const button = page.getByRole( 'button', { name: 'Answer' } );
		await button.click();
		await button.click( { force: true } );

		await expect(
			page.locator( '[data-wp-router-region="easyq/notices"]' )
		).toHaveText( 'Your answer has been published.' );
		await page.unroute( '**/*' );
		expect( sent ).toBe( 1 );
		const answers = await requestUtils.rest( {
			path: `/easyq/v1/questions/${ question.id }/answers`,
		} );
		expect( answers ).toHaveLength( 1 );
	} );

	test( 'shows errors next to the field without reloading the page', async ( {
		page,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Too short answer' );
		await page.goto( questionUrl( question.id ) );
		await page.evaluate( () => ( window.easyqNoReload = true ) );

		await openAnswerForm( page );
		await page.getByLabel( 'Your answer' ).fill( 'x' );
		await page.getByRole( 'button', { name: 'Answer' } ).click();

		const field = page.getByLabel( 'Your answer' );
		await expect( field ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( field ).toBeFocused();
		await expect( field ).toHaveValue( 'x' );
		expect( await page.evaluate( () => window.easyqNoReload ) ).toBe(
			true
		);
	} );

	test( 'keeps a refused comment in its form without JavaScript, without storing anything', async ( {
		browser,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Refused comment' );
		const answer = await requestUtils.rest( {
			method: 'POST',
			path: `/easyq/v1/questions/${ question.id }/answers`,
			data: { content: 'An answer to comment on.' },
		} );
		const context = await browser.newContext( {
			javaScriptEnabled: false,
			storageState: requestUtils.storageStatePath,
		} );
		const plain = await context.newPage();
		await plain.goto(
			new URL(
				`${ questionUrl( question.id ) }&easyq_comment=${ answer.id }`,
				requestUtils.baseURL
			).href
		);
		// With permalinks (as earlier specs may leave them) the query address leads to the pretty
		// one, as core's redirect_canonical() (F-431); the form is sent from where the page is.
		const address = plain.url();
		expect( new URL( address ).searchParams.get( 'easyq_comment' ) ).toBe(
			String( answer.id )
		);

		const form = plain.locator( `#easyq-comment-form-${ answer.id }` );
		await form.getByLabel( 'Your comment' ).fill( 'x' );
		await form.getByRole( 'button', { name: 'Add comment' } ).click();

		// The page answers the form itself: the address stays, without a stored notice.
		await expect( plain ).toHaveURL( address );
		const field = plain
			.locator( `#easyq-comment-form-${ answer.id }` )
			.getByLabel( 'Your comment' );
		await expect( field ).toHaveValue( 'x' );
		await expect( field ).toHaveAttribute( 'aria-invalid', 'true' );
		await context.close();
	} );

	test( 'opens the answer form with the Answer button, with and without JavaScript', async ( {
		browser,
		page,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Answer button' );
		await page.goto( questionUrl( question.id ) );
		await page.evaluate( () => ( window.easyqNoReload = true ) );

		const button = page.getByRole( 'link', {
			name: 'Answer',
			exact: true,
		} );
		await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( page.getByLabel( 'Your answer' ) ).toBeHidden();
		await button.click();

		await expect( page.getByLabel( 'Your answer' ) ).toBeFocused();
		await expect( button ).toBeHidden();
		expect( await page.evaluate( () => window.easyqNoReload ) ).toBe(
			true
		);

		const context = await browser.newContext( {
			javaScriptEnabled: false,
			storageState: requestUtils.storageStatePath,
		} );
		const plain = await context.newPage();
		await plain.goto(
			`${ requestUtils.baseURL }${ questionUrl( question.id ) }`
		);
		await plain
			.getByRole( 'link', { name: 'Answer', exact: true } )
			.click();
		await expect( plain.getByLabel( 'Your answer' ) ).toBeVisible();
		await context.close();
	} );

	test( 'shows the latest comments and loads the earlier ones, with and without JavaScript', async ( {
		browser,
		page,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Long discussion' );
		// Q2A allows comments on answers, not on questions, by default.
		const answer = await requestUtils.rest( {
			method: 'POST',
			path: `/easyq/v1/questions/${ question.id }/answers`,
			data: { content: 'An answer that gets many comments.' },
		} );
		for ( let i = 1; i <= 11; i++ ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/easyq/v1/posts/${ answer.id }/comments`,
				data: { content: `Comment number ${ i } of the discussion.` },
			} );
		}

		await page.goto( questionUrl( question.id ) );
		const comments = page.locator(
			`#easyq-comments-${ answer.id } li[id^="easyq-post-"]`
		);
		await expect( comments ).toHaveCount( 5 );
		await expect(
			page.getByText( 'Comment number 11 of the discussion.' )
		).toBeVisible();
		await expect(
			page.getByText( 'Comment number 1 of the discussion.' )
		).toHaveCount( 0 );

		await page.evaluate( () => ( window.easyqNoReload = true ) );
		await page
			.getByRole( 'link', { name: 'Show 6 previous comments' } )
			.click();

		await expect( comments ).toHaveCount( 11 );
		await expect(
			page.getByText( 'Comment number 1 of the discussion.' )
		).toBeVisible();
		expect( await page.evaluate( () => window.easyqNoReload ) ).toBe(
			true
		);

		const context = await browser.newContext( {
			javaScriptEnabled: false,
		} );
		const plain = await context.newPage();
		await plain.goto(
			`${ requestUtils.baseURL }${ questionUrl( question.id ) }`
		);
		await plain
			.getByRole( 'link', { name: 'Show 6 previous comments' } )
			.click();
		await expect(
			plain.locator(
				`#easyq-comments-${ answer.id } li[id^="easyq-post-"]`
			)
		).toHaveCount( 11 );
		await context.close();
	} );

	test( 'opens the comment form with the Reply button of a comment, with and without JavaScript', async ( {
		browser,
		page,
		requestUtils,
	} ) => {
		const question = await ask( requestUtils, 'Replied to' );
		const answer = await requestUtils.rest( {
			method: 'POST',
			path: `/easyq/v1/questions/${ question.id }/answers`,
			data: { content: 'An answer with a comment to reply to.' },
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: `/easyq/v1/posts/${ answer.id }/comments`,
			data: { content: 'A comment that gets a reply.' },
		} );

		await page.goto( questionUrl( question.id ) );
		await page.evaluate( () => ( window.easyqNoReload = true ) );
		const form = page.locator( `#easyq-comment-form-${ answer.id }` );
		const reply = page.getByRole( 'link', { name: /^Reply to / } );
		await expect( form ).not.toHaveAttribute( 'open' );
		await expect( reply ).toHaveAttribute( 'aria-expanded', 'false' );

		await reply.click();
		await expect( form ).toHaveAttribute( 'open' );
		await expect( form.getByLabel( 'Your comment' ) ).toBeFocused();
		await expect( reply ).toHaveAttribute( 'aria-expanded', 'true' );
		expect( await page.evaluate( () => window.easyqNoReload ) ).toBe(
			true
		);

		// Closing the form with its summary keeps the button in step.
		await form.locator( 'summary' ).click();
		await expect( reply ).toHaveAttribute( 'aria-expanded', 'false' );

		const context = await browser.newContext( {
			javaScriptEnabled: false,
			storageState: requestUtils.storageStatePath,
		} );
		const plain = await context.newPage();
		await plain.goto(
			`${ requestUtils.baseURL }${ questionUrl( question.id ) }`
		);
		await plain.getByRole( 'link', { name: /^Reply to / } ).click();
		await expect( plain ).toHaveURL(
			new RegExp( `easyq_comment=${ answer.id }` )
		);
		await expect(
			plain
				.locator( `#easyq-comment-form-${ answer.id }` )
				.getByLabel( 'Your comment' )
		).toBeVisible();
		await context.close();
	} );

	test( 'a comment form in a template of its own loads the store and sends in place', async ( {
		page,
		requestUtils,
	} ) => {
		// A list of questions with a comment form, without the question block, the votes or the
		// answer form, which load the module of the store, around it (F-269).
		const question = await ask( requestUtils, 'Commented in a list' );
		const settings = ( on ) =>
			requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/settings',
				data: { easyq_settings_posting: { comment_on_qs: on } },
			} );
		await settings( true );
		// Comments on questions are on for this test only, also when it fails.
		try {
			const post = await requestUtils.createPost( {
				title: `A list with comment forms ${ Date.now() }`,
				status: 'publish',
				content:
					'<!-- wp:easyq/question-query {"query":{"source":"recent","perPage":1,"inherit":false}} --><!-- wp:easyq/question-template -->' +
					'<!-- wp:easyq/post-title /--><!-- wp:easyq/comment-form /-->' +
					'<!-- /wp:easyq/question-template --><!-- /wp:easyq/question-query -->',
			} );
			await page.goto( post.link );
			await page.evaluate( () => ( window.easyqNoReload = true ) );

			const form = page.locator( `#easyq-comment-form-${ question.id }` );
			await form.getByText( 'Add a comment' ).click();
			await form
				.getByLabel( 'Your comment' )
				.fill( 'A comment sent from a list of questions.' );
			await form.getByRole( 'button', { name: 'Add comment' } ).click();

			await expect
				.poll(
					async () =>
						(
							await requestUtils.rest( {
								path: `/easyq/v1/posts/${ question.id }/comments`,
							} )
						).length
				)
				.toBe( 1 );
			// Sent by the store, in place: the page was not loaded again.
			expect( await page.evaluate( () => window.easyqNoReload ) ).toBe(
				true
			);
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/posts/${ post.id }`,
				params: { force: true },
			} );
		} finally {
			await settings( false );
		}
	} );

	test( 'suggests existing tags while typing', async ( {
		page,
		requestUtils,
	} ) => {
		const tag = `walrus${ Date.now() }`;
		await ask( requestUtils, 'A question with a rare tag', {
			tags: [ tag ],
		} );

		await page.goto( '/?easyq_route=ask' );
		const field = page.getByLabel( 'Tags', { exact: true } );
		await expect( field ).toHaveAttribute( 'list', 'easyq-ask-tags-list' );
		await field.pressSequentially( `cooking ${ tag.slice( 0, -2 ) }` );

		// The suggestion completes the word being typed and keeps the tags before it.
		await expect(
			page.locator( '#easyq-ask-tags-list option' )
		).toHaveAttribute( 'value', `cooking ${ tag }` );

		await field.pressSequentially( ' ' );
		await expect(
			page.locator( '#easyq-ask-tags-list option' )
		).toHaveCount( 0 );
	} );
} );
