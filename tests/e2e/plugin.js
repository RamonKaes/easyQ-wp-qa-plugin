/**
 * Activates and deactivates easyQ in the end-to-end tests.
 *
 * The plugin is addressed by its file, `easyq/easyq`: the test utilities derive a plugin's
 * slug from its HTML-encoded name instead, which changes with the name.
 */
const {
	test: base,
	expect,
} = require( '@wordpress/e2e-test-utils-playwright' );
const { wpEnvRun } = require( './wp-env' );

/**
 * The test function of every spec: it fails a test whose page threw an error nobody caught.
 *
 * A script that throws after an action leaves the page as the test expects it (the number
 * of votes is right, the error comes after), so no assertion about the page sees it.
 */
const test = base.extend( {
	uncaughtErrors: [
		async ( { browser, context }, use ) => {
			const errors = [];
			const listen = ( opened ) =>
				opened.on( 'weberror', ( webError ) =>
					errors.push( webError.error().message )
				);
			// The context of the test, and every one a test opens for another visitor.
			listen( context );
			const newContext = browser.newContext;
			browser.newContext = async ( ...args ) => {
				const opened = await newContext.apply( browser, args );
				listen( opened );
				return opened;
			};
			await use( errors );
			browser.newContext = newContext;
			expect( errors, 'Errors of the page that nobody caught' ).toEqual(
				[]
			);
		},
		{ auto: true },
	],
} );

/**
 * Name of the plugin on the Plugins screen.
 */
const PLUGIN_NAME = 'easyQ Questions and Answers';

/**
 * Runs PHP in the test site through WP-CLI, for data no route of the REST API writes.
 *
 * @param {string} code PHP code.
 * @return {string} Output.
 */
const evalPhp = ( code ) => wpEnvRun( [ 'cli', 'wp', 'eval', code ] ).stdout;

/**
 * Sets the status of the plugin.
 *
 * @param {Object} requestUtils Request utilities of the test.
 * @param {string} status       `active` or `inactive`.
 */
const setStatus = ( requestUtils, status ) =>
	requestUtils.rest( {
		method: 'PUT',
		path: '/wp/v2/plugins/easyq/easyq',
		data: { status },
	} );

/**
 * Deletes a question with its answers and comments, as a test leaves the site as it found it.
 *
 * As in Question2Answer, a post is deleted only when hidden and without replies, so the
 * replies go first; a question the test deleted itself is skipped.
 *
 * @param {Object} requestUtils Request utilities of the test.
 * @param {number} id           ID of the question.
 */
const deleteQuestion = async ( requestUtils, id ) => {
	const list = ( path ) =>
		requestUtils.rest( {
			path: `/easyq/v1${ path }`,
			params: { per_page: 100 },
		} );
	const remove = async ( type, post ) => {
		const postId = post.id;
		if ( post.status !== 'hidden' ) {
			await requestUtils.rest( {
				method: 'PATCH',
				path: `/easyq/v1/${ type }/${ postId }`,
				data: { status: 'hidden' },
			} );
		}
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/easyq/v1/${ type }/${ postId }`,
			params: { force: true },
		} );
	};

	const found = await requestUtils
		.rest( { path: `/easyq/v1/questions/${ id }` } )
		.catch( () => null );
	if ( ! found ) {
		return;
	}
	// The note of a closed question is a reply of it, as in Question2Answer.
	if ( found.closed ) {
		await requestUtils.rest( {
			method: 'PATCH',
			path: `/easyq/v1/questions/${ id }`,
			data: { closed: false },
		} );
	}
	for ( const answer of await list( `/questions/${ id }/answers` ) ) {
		for ( const comment of await list(
			`/posts/${ answer.id }/comments`
		) ) {
			await remove( 'comments', comment );
		}
		await remove( 'answers', answer );
	}
	for ( const comment of await list( `/posts/${ id }/comments` ) ) {
		await remove( 'comments', comment );
	}
	await remove( 'questions', found );
};

/**
 * Deletes users by the name a test gave them, their posts going to the admin.
 *
 * @param {Object}   requestUtils Request utilities of the test.
 * @param {string[]} usernames    Login names.
 */
const deleteUsers = async ( requestUtils, usernames ) => {
	for ( const username of usernames ) {
		const found = await requestUtils.rest( {
			path: '/wp/v2/users',
			params: { search: username, context: 'edit' },
		} );
		for ( const user of found.filter(
			( item ) => item.username === username
		) ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/users/${ user.id }`,
				params: { force: true, reassign: 1 },
			} );
		}
	}
};

module.exports = {
	test,
	expect,
	PLUGIN_NAME,
	evalPhp,
	deleteQuestion,
	deleteUsers,
	activatePlugin: ( requestUtils ) => setStatus( requestUtils, 'active' ),
	deactivatePlugin: ( requestUtils ) => setStatus( requestUtils, 'inactive' ),
};
