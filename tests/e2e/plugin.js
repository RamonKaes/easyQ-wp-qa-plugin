/**
 * Activates and deactivates easyQ in the end-to-end tests.
 *
 * The plugin is addressed by its file, `easyq/easyq`: the test utilities derive a plugin's
 * slug from its HTML-encoded name instead, which changes with the name.
 */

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
const evalPhp = ( code ) =>
	require( 'child_process' ).spawnSync(
		'npx',
		[
			'wp-env',
			'run',
			'--config=.wp-env.test.json',
			'cli',
			'wp',
			'eval',
			code,
		],
		{ encoding: 'utf8' }
	).stdout;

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
	PLUGIN_NAME,
	evalPhp,
	deleteQuestion,
	deleteUsers,
	activatePlugin: ( requestUtils ) => setStatus( requestUtils, 'active' ),
	deactivatePlugin: ( requestUtils ) => setStatus( requestUtils, 'inactive' ),
};
