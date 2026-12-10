/**
 * Loading easyQ data for previews in the editor.
 *
 * @since 1.0.0
 */
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';

const cache = new Map();

// Requests on their way, so that the blocks of a list that need the same item share one.
const pending = new Map();

/**
 * Loads a REST path, once for every block that asks while the answer is on its way.
 *
 * @since 1.0.1
 *
 * @param {string} path REST path below easyq/v1.
 * @return {Promise<Object|Array>} Response data.
 */
function load( path ) {
	if ( ! pending.has( path ) ) {
		pending.set(
			path,
			apiFetch( { path: `/easyq/v1/${ path }` } ).then(
				( result ) => {
					cache.set( path, result );
					pending.delete( path );
					return result;
				},
				( error ) => {
					pending.delete( path );
					throw error;
				}
			)
		);
	}
	return pending.get( path );
}

const ACTIVITY_SOURCES = [
	'activity',
	'recent_qa',
	'recent_answers',
	'recent_comments',
	'updates',
];

/**
 * Loads a REST path once per editor session.
 *
 * @since 1.0.0
 *
 * @param {string|null} path REST path below easyq/v1, or null to load nothing.
 * @return {Object|Array|undefined} Response data, or undefined while loading or on failure.
 */
export function useEasyQ( path ) {
	const [ data, setData ] = useState( () =>
		path ? cache.get( path ) : undefined
	);

	useEffect( () => {
		if ( ! path ) {
			setData( undefined );
			return;
		}
		if ( cache.has( path ) ) {
			setData( cache.get( path ) );
			return;
		}

		let active = true;
		load( path )
			.then( ( result ) => {
				if ( active ) {
					setData( result );
				}
			} )
			.catch( () => {
				if ( active ) {
					setData( undefined );
				}
			} );

		return () => {
			active = false;
		};
	}, [ path ] );

	return data;
}

/**
 * Returns the REST path of a question list query.
 *
 * @since 1.0.0
 *
 * @param {Object} query   Block query.
 * @param {number} perPage Number of questions.
 * @return {string} Path.
 */
export function questionsPath( query = {}, perPage = 3 ) {
	const args = { per_page: perPage };
	if ( ! query.inherit ) {
		// Activity lists and the related questions are previewed with the newest questions: the
		// REST API lists questions only, and the editor has no question of the page.
		args.source = [ ...ACTIVITY_SOURCES, 'related' ].includes(
			query.source
		)
			? 'recent'
			: query.source || 'recent';
		if ( query.author ) {
			args.author = query.author;
		}
		if ( query.category ) {
			args.category = query.category;
		}
		if ( query.tag ) {
			args.tag = query.tag;
		}
	}

	return addQueryArgs( 'questions', args );
}

/**
 * Returns the REST path of a user list query.
 *
 * @since 1.0.0
 *
 * @param {Object} query   Block query.
 * @param {number} perPage Number of users.
 * @return {string} Path.
 */
export function usersPath( query = {}, perPage = 1 ) {
	return addQueryArgs( 'users', {
		per_page: perPage,
		sort: ( ! query.inherit && query.sort ) || 'points',
	} );
}
