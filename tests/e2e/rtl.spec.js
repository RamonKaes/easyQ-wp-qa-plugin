/**
 * Right to left as core does it: the direction of the document and the mirrored arrows of
 * the pagination come from core, so easyQ follows a right-to-left language as core's blocks do.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { activatePlugin } = require( './plugin' );

test.describe( 'Right to left', () => {
	let pageId;

	test.beforeAll( async ( { requestUtils } ) => {
		await activatePlugin( requestUtils );
		for ( const word of [ 'First', 'Second' ] ) {
			const title = `${ word } RTL question ${ Date.now() }`;
			await requestUtils.rest( {
				method: 'POST',
				path: '/easyq/v1/questions',
				data: { title, content: 'Asked for the right-to-left test.' },
			} );
		}
		for ( const title of [ 'First RTL post', 'Second RTL post' ] ) {
			await requestUtils.createPost( { title, status: 'publish' } );
		}
		// core's pagination with arrows beside easyQ's, one item per page each.
		pageId = (
			await requestUtils.createPage( {
				title: 'RTL pagination',
				status: 'publish',
				content:
					'<!-- wp:query {"queryId":9,"query":{"perPage":1,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --><!-- wp:query-pagination {"paginationArrow":"arrow"} --><!-- wp:query-pagination-previous /--><!-- wp:query-pagination-next /--><!-- /wp:query-pagination --></div><!-- /wp:query -->' +
					'<!-- wp:easyq/question-query {"queryId":7,"query":{"source":"recent","perPage":1,"inherit":false}} --><!-- wp:easyq/question-template --><!-- wp:easyq/post-title /--><!-- /wp:easyq/question-template --><!-- wp:easyq/query-pagination {"arrow":"arrow","showNumbers":false} /--><!-- /wp:easyq/question-query -->',
			} )
		).id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPages();
		await requestUtils.deleteAllPosts();
	} );

	test( 'mirrors the arrows of the pagination as core mirrors its own', async ( {
		page,
	} ) => {
		await page.goto( `/?page_id=${ pageId }&easyq_e2e_rtl=1` );
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );

		const transform = ( selector ) =>
			page
				.locator( selector )
				.first()
				.evaluate(
					( arrow ) =>
						arrow.ownerDocument.defaultView.getComputedStyle(
							arrow
						).transform
				);
		const core = await transform(
			'.wp-block-query .wp-block-query-pagination-next-arrow'
		);
		// The stylesheet of core for right to left turns the arrow around.
		expect( core ).toBe( 'matrix(-1, 0, 0, 1, 0, 0)' );
		expect(
			await transform(
				'.wp-block-easyq-query-pagination .wp-block-query-pagination-next-arrow'
			)
		).toBe( core );

		// Left to right, both point the way they are written.
		await page.goto( `/?page_id=${ pageId }` );
		await expect( page.locator( 'html' ) ).not.toHaveAttribute(
			'dir',
			'rtl'
		);
		expect(
			await transform(
				'.wp-block-easyq-query-pagination .wp-block-query-pagination-next-arrow'
			)
		).not.toBe( 'matrix(-1, 0, 0, 1, 0, 0)' );
	} );
} );
