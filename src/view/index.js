/**
 * Interactivity of the easyQ blocks in the frontend.
 *
 * Every interactive element is a regular form that works without JavaScript;
 * this module sends it in the background and updates the page in place.
 *
 * @since 1.0.0
 */
import * as interactivity from '@wordpress/interactivity';

const { store, getContext, getElement } = interactivity;

// Actions that call `preventDefault()` say so, as core asks since WordPress 6.8; before it,
// every action ran with the event at once, so the actions are used as they are.
// Read at run time: a named import of a missing export would stop the whole module on 6.7.
const withSyncEvent =
	Reflect.get( interactivity, 'withSyncEvent' ) ||
	( ( callback ) => callback );

/**
 * Returns the form of a submit event, or null for any other event or element.
 *
 * The actions that write act only for the forms easyQ renders: core removes `<form>`
 * from the HTML of contributors (`wp_kses_allowed_html()`, since 5.0.1), so a directive
 * in the HTML of someone else, on any other element or run by itself, never votes,
 * adds a favorite or dismisses a notice for the reader.
 *
 * @since 1.0.0
 *
 * @param {Event} [event] Event of the action.
 * @return {HTMLFormElement|null} The form, or null.
 */
function submittedForm( event ) {
	return event?.type === 'submit' &&
		event.target instanceof window.HTMLFormElement
		? event.target
		: null;
}

/**
 * Lets an action wait for a promise that may fail: the promise yielded resolves to null
 * instead of rejecting.
 *
 * WordPress 6.7 goes on with the wrong value after a rejected promise that the action
 * catches: its `withScope()` drops what the generator's `throw()` returns, so the next
 * `yield` gets the result of the one before (later versions take it). An action
 * therefore never yields a promise that may reject.
 *
 * @since 1.0.0
 *
 * @param {Promise} promise Promise.
 * @return {Promise} Its value, or null if it failed.
 */
const orNull = ( promise ) => promise.catch( () => null );

/**
 * Sends the request of a button in the background and returns its JSON, or null when
 * there is no usable answer: refused, not JSON, or no connection. The caller then
 * submits the form normally, as `submit` does, so the server says why, as without
 * JavaScript; nothing on the page changes before the server has answered.
 *
 * @since 1.0.0
 *
 * @param {string} url     Address of the REST route.
 * @param {Object} options Options of `fetch()`.
 * @return {Object|null} Data of the response, or null.
 */
function* requestJson( url, options ) {
	const response = yield orNull(
		fetch( url, {
			credentials: 'same-origin',
			...options,
		} )
	);
	return response?.ok ? yield orNull( response.json() ) : null;
}

/**
 * Loads a Q&A address with the Interactivity Router: the Q&A regions of the
 * page (the question and the notices) are replaced, the rest of the page stays.
 * Afterwards the element of the address's anchor gets the focus, and a notice
 * is announced to screen readers.
 *
 * When the router module cannot be loaded (a lost connection, a blocked file), the page
 * is loaded as a whole, as core's router does when it cannot load a page
 * (`forcePageReload()`), or `fallback` runs, e.g. to send a form as without JavaScript.
 *
 * @since 1.0.0
 *
 * @param {string}            url                Address to load.
 * @param {string|null}       [html]             The page itself, when the server sent it instead of an address.
 * @param {Object}            [options]          Options.
 * @param {(() => void)|null} [options.fallback] What to do without the router; default: load `url`.
 * @param {boolean}           [options.force]    Whether to load the page afresh, not from the router's cache.
 */
function* navigateTo(
	url,
	html = null,
	{ fallback = null, force = false } = {}
) {
	const router = yield orNull( import( '@wordpress/interactivity-router' ) );
	if ( ! router ) {
		( fallback ?? ( () => window.location.assign( url ) ) )();
		return;
	}
	// The router would announce "Page loaded"; the message, focused field or focused list says more.
	yield router.actions.navigate(
		url,
		html
			? {
					screenReaderAnnouncement: false,
					html,
					force: true,
					replace: true,
				}
			: { screenReaderAnnouncement: false, force }
	);

	const hash = new URL( url, window.location.href ).hash.slice( 1 );
	const target =
		// Only fields of the Q&A regions, not of the theme's header, for example.
		document.querySelector(
			'[data-wp-router-region^="easyq/"] [aria-invalid="true"]'
		) ||
		( hash && document.getElementById( decodeURIComponent( hash ) ) );
	if ( target ) {
		if ( ! target.matches( 'input, textarea, select, button, a[href]' ) ) {
			target.setAttribute( 'tabindex', '-1' );
		}
		target.focus();
	}

	const notice = document.querySelector(
		'[data-wp-router-region="easyq/notices"]:not([hidden]) [role]'
	);
	if ( notice ) {
		yield* announce(
			notice.textContent.trim(),
			notice.getAttribute( 'role' ) === 'alert' ? 'assertive' : 'polite'
		);
	}
}

/**
 * The router region of a list that pages without a reload.
 *
 * @since 1.1.0
 */
const LIST_REGION = '[data-wp-router-region^="easyq/query-"]';

/**
 * Whether an element is a link the router may load into a list, as core's Query Loop checks
 * its links (`isValidLink()` of `core/query`), and stands in such a list: a directive in other
 * HTML never loads a page.
 *
 * @since 1.1.0
 *
 * @param {Element|null} ref Element of the directive.
 * @return {boolean} Whether to load it.
 */
function listLink( ref ) {
	return (
		ref instanceof window.HTMLAnchorElement &&
		!! ref.href &&
		( ! ref.target || ref.target === '_self' ) &&
		ref.origin === window.location.origin &&
		!! ref.closest( LIST_REGION )
	);
}

/**
 * Announces a message to screen readers with core's `speak()`; the message stays on the
 * page when the module cannot be loaded.
 *
 * @since 1.0.0
 *
 * @param {string} message    Message.
 * @param {string} politeness `polite` or `assertive`.
 */
function* announce( message, politeness ) {
	const a11y = yield orNull( import( '@wordpress/a11y' ) );
	a11y?.speak( message, politeness );
}

/**
 * Writes a count as number_format_i18n() does: groups of three digits with the thousands
 * separator of the site.
 *
 * @param {number} count Count.
 * @return {string} Text.
 */
function formatCount( count ) {
	const digits = String( Math.abs( count ) ).replace(
		/\B(?=(\d{3})+(?!\d))/g,
		state.thousandsSeparator ?? ','
	);

	return count < 0 ? `-${ digits }` : digits;
}

// The derived state below runs without an element, so without a context, too: the server
// sends its closures of the same names as `{}` (`wp_interactivity_state()`), and the router
// of WordPress 6.7 reads the getters when it merges the state of the next page into the
// store (`deepMerge()` in `populateServerData()`); later versions read them only in an element.
const { state } = store( 'easyq', {
	state: {
		/**
		 * Whether the vote button of the current context matches the visitor's vote.
		 *
		 * @since 1.0.0
		 *
		 * @return {boolean} Whether the button is pressed.
		 */
		get isPressed() {
			const context = getContext();
			return !! context && context.vote === context.direction;
		},

		/**
		 * The symbol of the vote button of the current context: filled while it is pressed,
		 * outlined otherwise, as the server renders it (Post_Fields::VOTE_SYMBOLS).
		 *
		 * @since 1.0.0
		 *
		 * @return {string} Symbol.
		 */
		get voteSymbol() {
			const context = getContext();
			const pressed = !! context && context.vote === context.direction;
			if ( context?.direction === -1 ) {
				return pressed ? '▼' : '▽';
			}
			return pressed ? '▲' : '△';
		},

		/**
		 * Questions that may be the same as the one being asked, as `{ link, title }`; the
		 * server fills it for the title the ask form starts with, see Forms::title_checks().
		 *
		 * @since 1.0.2
		 *
		 * @type {Array<{link: string, title: string}>}
		 */
		similarQuestions: [],

		/**
		 * Whether the ask form has questions that may be the same to show.
		 *
		 * @since 1.0.2
		 *
		 * @return {boolean} Whether there are any.
		 */
		get hasSimilar() {
			return state.similarQuestions.length > 0;
		},

		/**
		 * Example tags for the question being asked, from the tags of questions like it.
		 *
		 * @since 1.0.2
		 *
		 * @type {string[]}
		 */
		exampleTags: [],

		/**
		 * Whether the ask form has example tags to show.
		 *
		 * @since 1.0.2
		 *
		 * @return {boolean} Whether there are any.
		 */
		get hasExampleTags() {
			return state.exampleTags.length > 0;
		},

		/**
		 * Which comment forms are open, by the key `c{post ID}`; the server fills it, see Forms::comment_form().
		 *
		 * @since 1.0.0
		 *
		 * @type {Object<string, boolean>}
		 */
		commentForms: {},

		/**
		 * Key of the comment form that a Reply button opened and whose field gets the focus.
		 *
		 * @since 1.0.0
		 *
		 * @type {string}
		 */
		commentFocus: '',

		/**
		 * Errors of forms sent in the background that the server gave no usable answer for,
		 * by the key of the form (`formKey` of its context).
		 *
		 * @since 1.0.0
		 *
		 * @type {Object<string, string>}
		 */
		formErrors: {},

		/**
		 * The error of the form of the current context, shown next to its button.
		 *
		 * @since 1.0.0
		 *
		 * @return {string} Error, or ''.
		 */
		get formError() {
			return state.formErrors[ getContext()?.formKey ] ?? '';
		},
	},
	callbacks: {
		/**
		 * Prefetches the next and previous page of a list once a page was loaded into
		 * it, as core's Query Loop does (`callbacks.prefetch` of `core/query`).
		 *
		 * @since 1.1.0
		 */
		*prefetchList() {
			const { url } = getContext();
			const { ref } = getElement();
			if ( url && listLink( ref ) ) {
				const router = yield orNull(
					import( '@wordpress/interactivity-router' )
				);
				yield orNull(
					Promise.resolve( router?.actions.prefetch( ref.href ) )
				);
			}
		},

		/**
		 * Moves the focus into the answer form once the Answer button opened it,
		 * as the button disappears.
		 *
		 * @since 1.0.0
		 */
		focusAnswer() {
			if ( getContext().answerOpen ) {
				getElement().ref.querySelector( 'textarea' )?.focus();
			}
		},

		/**
		 * Moves the focus into a comment form once a Reply button opened it.
		 *
		 * @since 1.0.0
		 */
		focusComment() {
			const { ref } = getElement();
			const key = `c${ ref.id.replace( 'easyq-comment-form-', '' ) }`;
			if ( state.commentForms[ key ] && state.commentFocus === key ) {
				state.commentFocus = '';
				ref.querySelector( 'textarea' )?.focus();
			}
		},
	},
	actions: {
		/**
		 * Loads a page of a list that pages without a reload (`enhancedPagination`)
		 * into the list, as core's Query Loop does (`actions.navigate` of
		 * `core/query`): the list is replaced, the router announces the page, and the
		 * first link of the list gets the focus. Without the router the page loads.
		 *
		 * @since 1.1.0
		 *
		 * @param {MouseEvent} event Click event of the link.
		 */
		navigateList: withSyncEvent( function* ( event ) {
			const { ref } = getElement();
			if (
				! listLink( ref ) ||
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.altKey ||
				event.shiftKey ||
				event.defaultPrevented
			) {
				return;
			}
			event.preventDefault();
			const router = yield orNull(
				import( '@wordpress/interactivity-router' )
			);
			if ( ! router ) {
				window.location.assign( ref.href );
				return;
			}
			// Read before the page changes, as core does: the router replaces what is inside the list.
			const context = getContext();
			const list = ref.closest( LIST_REGION );
			yield orNull(
				Promise.resolve( router.actions.navigate( ref.href ) )
			);
			context.url = ref.href;
			list.querySelector( '.wp-block-post-template a[href]' )?.focus();
		} ),

		/**
		 * Prefetches a page of a list when the pointer rests on its link, as core's
		 * Query Loop does (`actions.prefetch` of `core/query`).
		 *
		 * @since 1.1.0
		 */
		*prefetchList() {
			const { ref } = getElement();
			if ( listLink( ref ) ) {
				const router = yield orNull(
					import( '@wordpress/interactivity-router' )
				);
				yield orNull(
					Promise.resolve( router?.actions.prefetch( ref.href ) )
				);
			}
		},

		/**
		 * Follows a link within the Q&A area without reloading the page, e.g.
		 * "Show previous comments". Links opened in a new tab work as usual.
		 *
		 * @since 1.0.0
		 *
		 * @param {MouseEvent} event Click event of the link.
		 */
		navigate: withSyncEvent( function* ( event ) {
			if (
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			event.preventDefault();
			yield* navigateTo( getElement().ref.href );
		} ),

		/**
		 * Opens the answer form in place of the Answer button, which without
		 * JavaScript loads the page with the form.
		 *
		 * @since 1.0.0
		 *
		 * @param {MouseEvent} event Click event of the button.
		 */
		openAnswer: withSyncEvent( function ( event ) {
			if (
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			event.preventDefault();
			getContext().answerOpen = true;
		} ),

		/**
		 * Opens the comment form of the question or answer of a comment, from
		 * its Reply button, as Question2Answer does. Links opened in a new tab
		 * work as usual.
		 *
		 * @since 1.0.0
		 *
		 * @param {MouseEvent} event Click event of the button.
		 */
		openComment: withSyncEvent( function ( event ) {
			if (
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			event.preventDefault();
			const key = getContext().commentForm;
			state.commentForms[ key ] = true;
			state.commentFocus = key;
		} ),

		/**
		 * Keeps the state of a comment form in step when it is opened or closed by its summary.
		 *
		 * @since 1.0.0
		 *
		 * @param {Event} event Toggle event of the details element.
		 */
		toggleComment( event ) {
			const key = `c${ event.target.id.replace(
				'easyq-comment-form-',
				''
			) }`;
			state.commentForms[ key ] = event.target.open;
		},

		/**
		 * Asks for questions that may be the same and for example tags once the title of
		 * the ask form changed, as Question2Answer does (`qa_title_change()`).
		 *
		 * @since 1.0.2
		 *
		 * @param {Event} event Change event of the title field.
		 */
		*checkTitle( event ) {
			const title = event.target.value.trim();
			const request = ( state.titleRequest ?? 0 ) + 1;
			state.titleRequest = request;

			let found = null;
			if ( title ) {
				try {
					// The address may carry the route as `rest_route`, without pretty permalinks.
					const url = new URL(
						`${ state.restUrl }questions/similar`
					);
					url.searchParams.set( 'title', title );
					found = yield* requestJson( url, {
						headers: { 'X-WP-Nonce': state.nonce },
					} );
				} catch {
					found = null;
				}
			}
			// A later change asked again; its answer counts.
			if ( request !== state.titleRequest ) {
				return;
			}

			// The titles arrive escaped for HTML; the list shows them as text.
			const parser = new window.DOMParser();
			const had = state.similarQuestions.length;
			state.similarQuestions = ( found?.questions ?? [] ).map(
				( question ) => ( {
					link: question.link,
					title:
						parser.parseFromString(
							question.title?.rendered ?? '',
							'text/html'
						).body.textContent ?? '',
				} )
			);
			state.exampleTags = found?.tags ?? [];
			if ( state.similarQuestions.length && ! had ) {
				yield* announce( state.similarFound, 'polite' );
			}
		},

		/**
		 * Adds an example tag to the tag field of its form, unless it is there.
		 *
		 * @since 1.0.2
		 */
		addExampleTag() {
			const field = getElement()
				.ref.closest( 'form' )
				?.querySelector( 'input[name="tags"]' );
			if ( ! field ) {
				return;
			}
			const context = getContext();
			const tags = field.value
				.split( context.comma ? /,\s*/ : /\s+/ )
				.map( ( tag ) => tag.trim() )
				.filter( Boolean );
			if ( ! tags.includes( context.item ) ) {
				tags.push( context.item );
				field.value = tags.join( context.comma ? ', ' : ' ' );
			}
			field.focus();
		},

		/**
		 * Suggests existing tags for the word being typed in a tag field, as
		 * Question2Answer completes tags. The suggestions are the field's text
		 * with the word completed, offered by the field's datalist.
		 *
		 * @since 1.0.0
		 *
		 * @param {InputEvent} event Input event of the field.
		 */
		*suggestTags( event ) {
			const context = getContext();
			const value = event.target.value;
			// The word being typed follows the last separator; tags never contain one.
			const separator = context.comma ? /,\s*/ : /\s+/;
			const words = value.split( separator );
			const word = words.pop().trim();
			const request = ( context.request ?? 0 ) + 1;
			context.request = request;
			if ( ! word || /[\s,]$/.test( value ) ) {
				context.suggestions = [];
				return;
			}

			let tags = [];
			try {
				// The address may carry the route as `rest_route`, without pretty permalinks.
				const url = new URL( `${ state.restUrl }tags` );
				url.searchParams.set( 'search', word );
				url.searchParams.set(
					'per_page',
					context.count + words.length
				);
				// A public route of the same site: without the nonce, so a cached page with a
				// stale one still gets suggestions.
				const response = yield orNull( fetch( url ) );
				tags =
					( response?.ok && ( yield orNull( response.json() ) ) ) ||
					[];
			} catch {
				tags = [];
			}
			// A later input asked again; its answer counts.
			if ( request !== context.request ) {
				return;
			}

			const typed = words.map( ( tag ) => tag.trim().toLowerCase() );
			const prefix = value.slice( 0, value.length - word.length );
			context.suggestions = tags
				.map( ( tag ) => tag.name )
				.filter( ( name ) => ! typed.includes( name ) )
				.slice( 0, context.count )
				.map( ( name ) => prefix + name );
		},

		/**
		 * Sends an answer or comment form in the background. The server handles
		 * it like a regular submission: after a success it returns the address
		 * that shows the new post, after a failure the page itself with the
		 * errors and what was typed. Without any response the form is submitted
		 * normally; with an unusable one (an error page, a broken answer) the form
		 * keeps what was typed and says so.
		 *
		 * @since 1.0.0
		 *
		 * @param {SubmitEvent} event Submit event of the form.
		 */
		submit: withSyncEvent( function* ( event ) {
			const form = submittedForm( event );
			if ( ! form ) {
				return;
			}
			event.preventDefault();
			// A second click while the form is on its way would post it twice: the nonce
			// can be used again, as core's nonces can.
			if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			const key = getContext().formKey;
			const button = form.querySelector( '[type="submit"]' );
			button?.setAttribute( 'aria-disabled', 'true' );
			form.setAttribute( 'aria-busy', 'true' );
			state.formErrors[ key ] = '';

			// Whatever happens below, the form can be sent again (F-264).
			try {
				let url = null;
				let html = null;
				let message = null;
				let status = 0;
				const response = yield orNull(
					fetch(
						form.getAttribute( 'action' ) || window.location.href,
						{
							method: 'POST',
							body: new FormData( form ),
							credentials: 'same-origin',
							headers: { 'X-EasyQ-In-Place': '1' },
						}
					)
				);
				if ( response ) {
					status = response.status;
					const type = response.headers.get( 'Content-Type' ) || '';
					if ( type.includes( 'application/json' ) ) {
						const data = yield orNull( response.json() );
						const text = response.ok ? data?.url : data?.message;
						url =
							response.ok && typeof text === 'string'
								? text
								: null;
						message =
							! response.ok && typeof text === 'string'
								? text
								: null;
					} else if ( response.ok && type.includes( 'text/html' ) ) {
						html = yield orNull( response.text() );
					}
				}

				if ( ! status ) {
					// The request did not reach the server: the form goes as without JavaScript.
					form.submit();
					return;
				}

				if ( url || html ) {
					// Without the router, the address of a success is loaded; a failure, which stored
					// nothing, is sent again as without JavaScript to show its errors.
					yield* navigateTo( url || window.location.href, html, {
						fallback: html ? () => form.submit() : null,
					} );

					// The router keeps the form element and what was typed into it.
					if ( ! form.querySelector( '[aria-invalid="true"]' ) ) {
						form.reset();
					}
					return;
				}

				// The server answered, but not usably. It may have stored the post (a proxy error
				// or a broken answer after storing), so it is not sent again: the page is loaded
				// afresh, as core's router would show its cached copy, and the form keeps what was
				// typed. A message of the server (the question is gone, F-263) says why; the page
				// stays, since its question is not shown any more.
				if ( ! message && status !== 404 && status !== 429 ) {
					yield* navigateTo( window.location.href, null, {
						force: true,
					} );
				}
				state.formErrors[ key ] = message || state.formFailed;
				yield* announce( state.formErrors[ key ], 'assertive' );
			} finally {
				form.removeAttribute( 'aria-busy' );
				button?.removeAttribute( 'aria-disabled' );
			}
		} ),

		/**
		 * Sends a vote and updates the count. Without a usable answer, for
		 * example because the visitor must log in or the connection is gone,
		 * the form is submitted normally so the page explains why.
		 *
		 * @since 1.0.0
		 *
		 * @param {SubmitEvent} event Submit event of the vote form.
		 */
		vote: withSyncEvent( function* ( event ) {
			const form = submittedForm( event );
			if ( ! form ) {
				return;
			}
			event.preventDefault();
			// A second click while the vote is on its way would count from the old state.
			if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			const context = getContext();
			const vote =
				context.vote === context.direction ? 0 : context.direction;
			form.setAttribute( 'aria-busy', 'true' );

			const post = yield* requestJson(
				`${ state.restUrl }posts/${ context.postId }/vote`,
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': state.nonce,
					},
					body: JSON.stringify( { vote } ),
				}
			);

			form.removeAttribute( 'aria-busy' );
			if ( ! post?.votes ) {
				// The form asks the server for what was meant: taking a vote back sends 0.
				if ( form.elements.vote ) {
					form.elements.vote.value = String( vote );
				}
				form.submit();
				return;
			}

			context.net = post.votes.net;
			context.up = post.votes.up;
			context.down = post.votes.down;
			context.netText = formatCount( post.votes.net );
			context.upText = formatCount( post.votes.up );
			context.downText = formatCount( post.votes.down );
			context.vote = post.votes.user;

			// The count changes in place; screen readers hear the new one (WCAG 4.1.3).
			if ( context.announce ) {
				yield* announce(
					context.announce
						.replace( '%1$s', context.upText )
						.replace( '%2$s', context.downText )
						.replace( '%s', context.netText ),
					'polite'
				);
			}
		} ),

		/**
		 * Dismisses a notice. Without a usable answer the form is submitted normally.
		 *
		 * @since 1.0.0
		 *
		 * @param {SubmitEvent} event Submit event of the notice form.
		 */
		dismissNotice: withSyncEvent( function* ( event ) {
			const form = submittedForm( event );
			if ( ! form ) {
				return;
			}
			event.preventDefault();
			// A second click while the first is on its way would find the notice gone (404).
			if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			form.setAttribute( 'aria-busy', 'true' );
			const context = getContext();

			const result = yield* requestJson(
				`${ state.restUrl }notices/${ context.noticeId }`,
				{
					method: 'DELETE',
					headers: { 'X-WP-Nonce': state.nonce },
				}
			);

			form.removeAttribute( 'aria-busy' );
			if ( ! result ) {
				form.submit();
				return;
			}

			context.dismissed = true;

			// The notice held the focus and is hidden now: the focus moves to the next
			// notice, or to the region, and screen readers hear what happened
			// (WCAG 2.4.3, 4.1.3).
			const region = form.closest( '[data-wp-router-region]' );
			const own = form.closest( '[data-wp-context]' );
			const next = Array.from(
				region?.querySelectorAll( 'form button' ) ?? []
			).find(
				( button ) =>
					! own?.contains( button ) && ! button.closest( '[hidden]' )
			);
			( next ?? region )?.focus();
			if ( context.spoken ) {
				yield* announce( context.spoken, 'polite' );
			}
		} ),

		/**
		 * Adds or removes a favorite. Without a usable answer the form is
		 * submitted normally so the page explains why.
		 *
		 * @since 1.0.0
		 *
		 * @param {SubmitEvent} event Submit event of the favorite form.
		 */
		favorite: withSyncEvent( function* ( event ) {
			const form = submittedForm( event );
			if ( ! form ) {
				return;
			}
			event.preventDefault();
			// A second click while the first is on its way would turn the display around.
			if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			form.setAttribute( 'aria-busy', 'true' );
			const context = getContext();
			const add = ! context.favorite;

			const result = yield* requestJson( `${ state.restUrl }favorites`, {
				method: add ? 'POST' : 'DELETE',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': state.nonce,
				},
				body: JSON.stringify( {
					type: context.favoriteType,
					id: context.favoriteId,
				} ),
			} );

			form.removeAttribute( 'aria-busy' );
			if ( ! result ) {
				form.submit();
				return;
			}

			// What was sent and stored, not a toggle of what is shown.
			context.favorite = add;
			context.label = context.favorite
				? context.labels.remove
				: context.labels.add;
			form.elements.favorite.value = context.favorite ? '0' : '1';

			// The name of the button changes under the focus; screen readers hear the
			// result, as they hear the new count after a vote (WCAG 4.1.3).
			if ( context.spoken ) {
				yield* announce(
					context.favorite
						? context.spoken.add
						: context.spoken.remove,
					'polite'
				);
			}
		} ),
	},
} );
