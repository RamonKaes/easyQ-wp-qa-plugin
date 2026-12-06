/**
 * The translations installed as the language packs of translate.wordpress.org would install
 * them: the Q&A pages and admin screens speak the language and stay free of accessibility
 * violations, in every locale the plugin ships, with the longer German texts, the Japanese
 * script and the three plural forms of Russian.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { activatePlugin } = require( './plugin' );
const { wpEnvRun } = require( './wp-env' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const fs = require( 'fs' );
const path = require( 'path' );

const route = ( name, arg ) =>
	`/?easyq_route=${ name }${ arg ? `&easyq_arg=${ arg }` : '' }`;

/**
 * Runs a shell command in the WP-CLI container of the test site, in the WordPress root.
 *
 * @param {string} command Command.
 * @return {string} Output.
 */
function cli( command ) {
	const result = wpEnvRun( [ 'cli', '--', 'bash', '-c', command ] );
	expect( result.status, result.stderr ).toBe( 0 );
	return result.stdout;
}

const PACKS = 'wp-content/languages/plugins';
const SOURCE = 'wp-content/plugins/easyq/.wordpress-org/translations';

// What WordPress.org's import reads from the release archive: the strings of src/ live in build/.
const MAP = JSON.stringify( {
	'src/editor/edit.js': 'build/editor.js',
	'src/editor/inspector.js': 'build/editor.js',
	'src/tools/index.js': 'build/tools.js',
} );

// What the question list, a question, the ask form, the settings and the posts screen show,
// by the string of the plugin: each locale is asked for its own translation of it.
const SHOWN = [
	'Recent questions',
	'Your answer',
	'Ask the question',
	'Settings',
	'Q&A Posts',
];

/**
 * Reads the translation of a string without context from a PO file.
 *
 * @param {string} po    Content of the PO file.
 * @param {string} msgid String.
 * @return {string} Translation.
 */
function translation( po, msgid ) {
	const found = po.match(
		new RegExp(
			`(?<!msgctxt "[^\\n]*"\\n)msgid "${ msgid }"\\nmsgstr "(.+)"`
		)
	);
	expect( found, msgid ).not.toBeNull();
	return found[ 1 ];
}

// The same pages in words written here for four locales, and the form of address of the ask
// form, where the locale has two.
const WRITTEN = {
	de_DE: {
		texts: [
			'Neueste Fragen',
			'Antworten',
			'Frage',
			'Einstellungen',
			'Beiträge',
		],
		address: /\b([Dd]u|[Dd]ein\w*)\b/,
	},
	de_DE_formal: {
		texts: [
			'Neueste Fragen',
			'Antworten',
			'Frage',
			'Einstellungen',
			'Beiträge',
		],
		address: /\b(Sie|Ihre?\w*)\b/,
	},
	ja: { texts: [ '最近の質問', '回答', '質問', '設定', '投稿' ] },
	ru_RU: {
		texts: [
			'Последние вопросы',
			'0 ответов',
			'Задать вопрос',
			'Настройки',
			'Публикации',
		],
	},
};

// Every locale the plugin ships a translation for, read from the folder.
const TRANSLATIONS = path.join(
	__dirname,
	'../../.wordpress-org/translations'
);
const LOCALES = fs
	.readdirSync( TRANSLATIONS )
	.map( ( file ) => file.match( /^easyq-(.+)\.po$/ ) )
	.filter( Boolean )
	.map( ( [ file, locale ] ) => {
		const po = fs.readFileSync( path.join( TRANSLATIONS, file ), 'utf8' );
		return {
			locale,
			own: SHOWN.map( ( msgid ) => translation( po, msgid ) ),
			texts: WRITTEN[ locale ]?.texts,
			address: WRITTEN[ locale ]?.address,
		};
	} );
if ( LOCALES.length < 12 ) {
	throw new Error( `Only ${ LOCALES.length } translations found.` );
}
for ( const locale of Object.keys( WRITTEN ) ) {
	if ( ! LOCALES.some( ( found ) => found.locale === locale ) ) {
		throw new Error( `No translation for ${ locale }.` );
	}
}
const INSTALLED = LOCALES.map( ( { locale } ) => locale ).join( ' ' );

// The heading of the answers of a question with 1, 3 and 5 answers: one form for every
// number in Japanese, three forms in Russian (1, 2–4, 5–20).
const ANSWER_COUNTS = {
	ja: [ '1件の回答', '3件の回答', '5件の回答' ],
	ru_RU: [ '1 ответ', '3 ответа', '5 ответов' ],
};

test.describe( 'Translations', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await activatePlugin( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyfive' );
		// Core accepts a site language only when its files are there (sanitize_option( 'WPLANG' )):
		// empty core files make both locales available without translating core.
		cli(
			`mkdir -p ${ PACKS } && echo '${ MAP }' > /tmp/easyq-map.json && for l in ${ INSTALLED }; do ` +
				`[ -e wp-content/languages/$l.mo ] || { printf 'msgid ""\\nmsgstr "Language: %s\\\\n"\\n' $l > /tmp/$l.po && wp i18n make-mo /tmp/$l.po wp-content/languages && touch wp-content/languages/.easyq-$l; } && ` +
				`wp i18n make-mo ${ SOURCE }/easyq-$l.po ${ PACKS } && ` +
				// From a copy: WP-CLI 2 removes the JavaScript strings from the PO file it reads
				// unless told `--no-purge`, a flag WP-CLI 3 (i18n-command 3.0) no longer knows.
				`mkdir -p /tmp/easyq-po && cp ${ SOURCE }/easyq-$l.po /tmp/easyq-po/ && ` +
				`wp i18n make-json /tmp/easyq-po/easyq-$l.po ${ PACKS } --use-map=/tmp/easyq-map.json; done`
		);
	} );

	test.afterAll( () => {
		cli(
			`wp option update WPLANG ''; for l in ${ INSTALLED }; do rm -f ${ PACKS }/easyq-$l.mo ${ PACKS }/easyq-$l-*.json; ` +
				`[ -e wp-content/languages/.easyq-$l ] && rm -f wp-content/languages/$l.mo wp-content/languages/.easyq-$l; done; true`
		);
	} );

	for ( const { locale, own, texts, address } of LOCALES ) {
		test( `pages and screens speak ${ locale } without violations`, async ( {
			page,
			requestUtils,
		} ) => {
			cli( `wp option update WPLANG ${ locale }` );
			const question = await requestUtils.rest( {
				method: 'POST',
				path: '/easyq/v1/questions',
				data: {
					title: `Übersetzte Frage ${ locale } ${ Date.now() }`,
					content: 'Geprüft mit axe.',
					tags: [ 'deutsch' ],
				},
			} );

			for ( const [ index, url, region ] of [
				[ 0, route( 'questions' ), 'main' ],
				[ 1, route( 'question', question.id ), 'main' ],
				[ 2, route( 'ask' ), 'main' ],
				[
					3,
					'/wp-admin/admin.php?page=easyq-settings',
					'#wpbody-content',
				],
				[
					4,
					'/wp-admin/admin.php?page=easyq-posts',
					'#wpbody-content',
				],
			] ) {
				await page.goto( url );
				await expect( page.locator( region ) ).toContainText(
					own[ index ]
				);
				if ( texts ) {
					await expect( page.locator( region ) ).toContainText(
						texts[ index ]
					);
				}
				const body = await page.locator( 'body' ).innerText();
				expect( body ).not.toMatch(
					/(Warning|Notice|Deprecated|Fatal error):/
				);
				// Not the notice of core that a newer WordPress is out (WordPress 6.7 in the CI).
				const results = await new AxeBuilder( { page } )
					.include( region )
					.exclude( '.update-nag' )
					.analyze();
				expect( results.violations, url ).toEqual( [] );
			}

			// The ask form addresses the visitor in the form of the locale.
			if ( address ) {
				await page.goto( route( 'ask' ) );
				const form = await page.locator( 'main' ).innerText();
				expect( form ).toMatch( address );
			}
		} );
	}

	for ( const [ locale, headings ] of Object.entries( ANSWER_COUNTS ) ) {
		test( `the number of answers takes the plural form of ${ locale }`, async ( {
			page,
			requestUtils,
		} ) => {
			cli( `wp option update WPLANG ${ locale }` );
			const question = await requestUtils.rest( {
				method: 'POST',
				path: '/easyq/v1/questions',
				data: {
					title: `Plural ${ locale } ${ Date.now() }`,
					content: 'Counted in the language of the site.',
				},
			} );
			let answers = 0;
			for ( const [ count, heading ] of [ 1, 3, 5 ].map( ( n, i ) => [
				n,
				headings[ i ],
			] ) ) {
				for ( ; answers < count; answers++ ) {
					await requestUtils.rest( {
						method: 'POST',
						path: `/easyq/v1/questions/${ question.id }/answers`,
						data: {
							content: `Answer ${ answers + 1 } of ${ count }.`,
						},
					} );
				}
				await page.goto( route( 'question', question.id ) );
				await expect(
					page.getByRole( 'heading', { name: heading, exact: true } )
				).toBeVisible();
			}
			const results = await new AxeBuilder( { page } )
				.include( 'main' )
				.analyze();
			expect( results.violations ).toEqual( [] );
		} );
	}

	test( 'the block editor shows the translated strings of easyQ', async ( {
		admin,
		editor,
	} ) => {
		cli( 'wp option update WPLANG de_DE' );
		await admin.createNewPost();
		await editor.insertBlock( { name: 'easyq/question-query' } );
		await editor.openDocumentSettingsSidebar();
		const translations = await editor.canvas
			.locator( 'body' )
			.evaluate( () => window.parent.wp.i18n.__( 'Hot', 'easyq' ) );
		expect( translations ).toBe( 'Angesagt' );
	} );
} );
