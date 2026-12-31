/**
 * The easyQ moderation screen.
 */
const { test, expect } = require( './plugin' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const {
	activatePlugin,
	deleteQuestion,
	deleteUsers,
	evalPhp,
} = require( './plugin' );

const IP = '192.0.2.44';

test.describe( 'Moderation screen', () => {
	let question;

	test.beforeAll( async ( { requestUtils } ) => {
		// The PHP integration tests reinstall the test site, which deactivates the plugin.
		await activatePlugin( requestUtils );
		question = await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: 'A question for the moderation screen',
				content: 'It gets hidden and shown again.',
			},
		} );
		await requestUtils.rest( {
			method: 'PATCH',
			path: `/easyq/v1/questions/${ question.id }`,
			data: { status: 'hidden' },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		// Hidden again if a test showed it, then deleted for good.
		await requestUtils
			.rest( {
				method: 'PATCH',
				path: `/easyq/v1/questions/${ question.id }`,
				data: { status: 'hidden' },
			} )
			.catch( () => {} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/easyq/v1/questions/${ question.id }`,
			params: { force: true },
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/settings',
			data: { easyq_settings_spam: { block_ips_write: '' } },
		} );
	} );

	test( 'shows a hidden post again with a bulk action', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'admin.php',
			'page=easyq-posts&view=hidden'
		);
		await expect(
			page.getByRole( 'link', { name: /^Hidden/ } )
		).toHaveAttribute( 'aria-current', 'page' );

		await page.getByLabel( `Select post ${ question.id }` ).check();
		await page
			.getByLabel( 'Select bulk action' )
			.first()
			.selectOption( 'reshow' );
		await page.getByRole( 'button', { name: 'Apply' } ).first().click();

		await expect( page.getByText( '1 post shown again.' ) ).toBeVisible();
		await expect( page.getByText( 'No posts are hidden.' ) ).toBeVisible();
	} );

	test( 'blocks and unblocks an IP address', async ( { admin, page } ) => {
		await admin.visitAdminPage(
			'admin.php',
			`page=easyq-posts&ip=${ IP }`
		);
		await expect(
			page.getByRole( 'heading', { name: `IP address ${ IP }` } )
		).toBeVisible();

		await page
			.getByRole( 'button', { name: 'Block this IP address' } )
			.click();
		await expect(
			page.getByText( 'The IP address is blocked.' )
		).toBeVisible();
		await expect(
			page.getByText( `This address is blocked by: ${ IP }` )
		).toBeVisible();

		await page
			.getByRole( 'button', { name: 'Unblock this IP address' } )
			.click();
		await expect(
			page.getByText( 'The IP address is no longer blocked.' )
		).toBeVisible();
	} );

	test( 'has no accessibility violations', async ( { admin, page } ) => {
		for ( const query of [
			'',
			'&view=pending',
			'&view=flagged',
			'&view=hidden',
			'&view=closed',
			`&ip=${ IP }`,
		] ) {
			await admin.visitAdminPage(
				'admin.php',
				`page=easyq-posts${ query }`
			);
			// The screen itself: a table or a form, not a notice alone.
			await expect(
				page
					.locator( '#wpbody-content .wrap' )
					.locator( 'table, form' )
					.first()
			).toBeVisible();
			const results = await new AxeBuilder( { page } )
				.include( '#wpbody-content .wrap' )
				.analyze();
			expect( results.violations, query || 'all' ).toEqual( [] );
		}
	} );
} );

test.describe( 'Reason for hiding the post of someone else', () => {
	const username = `hidden-author-${ Date.now() }`;
	let questionId;

	const reasonOf = async ( requestUtils ) =>
		(
			await requestUtils.rest( {
				path: `/easyq/v1/questions/${ questionId }`,
			} )
		).reason;

	test.beforeAll( async ( { requestUtils } ) => {
		await activatePlugin( requestUtils );
		// The PHP integration tests leave a theme that does not exist; the question page needs one.
		await requestUtils.activateTheme( 'twentytwentyfive' );
		const author = await requestUtils.createUser( {
			username,
			email: `${ username }@example.com`,
			password: 'password',
			roles: [ 'subscriber' ],
		} );
		// A question of someone else: the admin of the tests is asked for the reason.
		questionId = Number(
			evalPhp(
				`echo EasyQ\\Services::post_service()->create_question( new EasyQ\\Actor( ${ author.id } ), 'A question a moderator hides with a reason', 'It is hidden twice and shown again.' );`
			).trim()
		);
		expect( questionId ).toBeGreaterThan( 0 );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await deleteQuestion( requestUtils, questionId );
		await deleteUsers( requestUtils, [ username ] );
	} );

	test( 'the posts screen asks before it hides', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage( 'admin.php', 'page=easyq-posts' );
		await page.getByLabel( `Select post ${ questionId }` ).check();
		await page
			.getByLabel( 'Select bulk action' )
			.first()
			.selectOption( 'hide' );
		await page.getByRole( 'button', { name: 'Apply' } ).first().click();

		// The page between: nothing is hidden yet.
		await expect(
			page.getByRole( 'heading', { name: 'Hide Post', level: 1 } )
		).toBeVisible();
		await expect(
			page.getByText( 'A question a moderator hides with a reason' )
		).toBeVisible();
		expect(
			(
				await requestUtils.rest( {
					path: `/easyq/v1/questions/${ questionId }`,
				} )
			).status
		).not.toBe( 'hidden' );

		const results = await new AxeBuilder( { page } )
			.include( '#wpbody-content .wrap' )
			.analyze();
		expect( results.violations ).toEqual( [] );

		const reason = page.getByLabel( 'Reason' );
		await expect( reason ).toHaveAccessibleDescription( /^Optional\./ );
		await reason.fill( 'Advertising for a shop.' );
		await page.getByRole( 'button', { name: 'Hide Post' } ).click();

		await expect( page.getByText( '1 post hidden.' ) ).toBeVisible();
		expect( await reasonOf( requestUtils ) ).toBe(
			'Advertising for a shop.'
		);

		// Shown again for the next test, and the reason goes with it.
		await requestUtils.rest( {
			method: 'PATCH',
			path: `/easyq/v1/questions/${ questionId }`,
			data: { status: 'normal' },
		} );
		expect( await reasonOf( requestUtils ) ).toBeFalsy();
	} );

	test( 'the Hide button of the question page asks below the post', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto( `/?easyq_route=question&easyq_arg=${ questionId }` );
		await page
			.locator( `#easyq-post-${ questionId }` )
			.getByRole( 'link', { name: 'Hide', exact: true } )
			.first()
			.click();

		const form = page.locator( `#easyq-hide-${ questionId }` );
		await expect(
			form.getByRole( 'heading', { name: 'Hide Post' } )
		).toBeVisible();
		const results = await new AxeBuilder( { page } )
			.include( `#easyq-hide-${ questionId }` )
			.analyze();
		expect( results.violations ).toEqual( [] );

		const reason = form.getByLabel( 'Reason' );
		await expect( reason ).toHaveAccessibleDescription( /^Optional\./ );
		await reason.fill( 'Asked twice.' );
		await form.getByRole( 'button', { name: 'Hide Post' } ).click();

		// The moderator reads the reason on the post, without the form.
		await expect( page.getByText( 'Hidden: Asked twice.' ) ).toBeVisible();
		await expect(
			page.locator( `#easyq-hide-${ questionId }` )
		).toHaveCount( 0 );
		expect( await reasonOf( requestUtils ) ).toBe( 'Asked twice.' );
	} );
} );
