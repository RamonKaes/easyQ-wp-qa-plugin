/**
 * The translations installed as the language packs of translate.wordpress.org would install
 * them: the Q&A pages and admin screens speak the language and stay free of accessibility
 * violations, with the longer German texts, the Japanese script and the three plural forms
 * of Russian.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { activatePlugin } = require( './plugin' );
const { wpEnvRun } = require( './wp-env' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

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

// Per locale: what the question list, a question, the ask form, the settings and the posts
// screen show; the form of address of the ask form, where the locale has two.
const LOCALES = [
	{
		locale: 'de_DE',
		texts: [
			'Neueste Fragen',
			'Antworten',
			'Frage',
			'Einstellungen',
			'Beiträge',
		],
		address: /\b([Dd]u|[Dd]ein\w*)\b/,
	},
	{
		locale: 'de_DE_formal',
		texts: [
			'Neueste Fragen',
			'Antworten',
			'Frage',
			'Einstellungen',
			'Beiträge',
		],
		address: /\b(Sie|Ihre?\w*)\b/,
	},
	{
		locale: 'ja',
		texts: [ '最近の質問', '回答', '質問', '設定', '投稿' ],
	},
	{
		locale: 'ru_RU',
		texts: [
			'Последние вопросы',
			'0 ответов',
			'Задать вопрос',
			'Настройки',
			'Публикации',
		],
	},
];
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

	for ( const { locale, texts, address } of LOCALES ) {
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

			for ( const [ path, text, region ] of [
				[ route( 'questions' ), texts[ 0 ], 'main' ],
				[ route( 'question', question.id ), texts[ 1 ], 'main' ],
				[ route( 'ask' ), texts[ 2 ], 'main' ],
				[
					'/wp-admin/admin.php?page=easyq-settings',
					texts[ 3 ],
					'#wpbody-content',
				],
				[
					'/wp-admin/admin.php?page=easyq-posts',
					texts[ 4 ],
					'#wpbody-content',
				],
			] ) {
				await page.goto( path );
				await expect( page.locator( region ) ).toContainText( text );
				const body = await page.locator( 'body' ).innerText();
				expect( body ).not.toMatch(
					/(Warning|Notice|Deprecated|Fatal error):/
				);
				// Not the notice of core that a newer WordPress is out (WordPress 6.7 in the CI).
				const results = await new AxeBuilder( { page } )
					.include( region )
					.exclude( '.update-nag' )
					.analyze();
				expect( results.violations, path ).toEqual( [] );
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
