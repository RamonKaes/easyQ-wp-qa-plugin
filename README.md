# easyQ Questions and Answers

![The easyQ icon, a white Q on blue](https://raw.githubusercontent.com/RamonKaes/easyQ-wp-qa-plugin/main/.wordpress-org/icon-128x128.png)

[![CI](https://github.com/RamonKaes/easyQ-wp-qa-plugin/actions/workflows/ci.yml/badge.svg)](https://github.com/RamonKaes/easyQ-wp-qa-plugin/actions/workflows/ci.yml)
[![Questions? Ask on easyQ](https://easyq.info/badge.svg)](https://easyq.info/projects/ramonkaes-easyq-wp-qa-plugin)

A complete question and answer community for WordPress, built from blocks.

Visitors ask questions, the community answers, comments and votes, and the asker
picks the best answer. easyQ brings the proven feature set of
[Question2Answer](https://www.question2answer.org/) 1.8.8 to WordPress, rebuilt
the WordPress way: every page is a block template, every part of it a block, and
your theme decides how it looks.

> **Status: testing phase of version 1.0.3**, before it goes to the WordPress.org plugin
> directory. Every feature of the phase plan up to the release works. Please
> [try it on a test site](#try-it) and [tell us what you find](#feedback).

## Features

### Questions and answers

- Questions with title, text, category and tags; answers and comments on both
- Up and down votes, best answer selection, related questions
- Question lists: recent, hot, unanswered, most votes, most answers, most views and
  recent activity
- Nested categories, a tag cloud and a full-text search with relevance ranking
- Editing, closing (as a duplicate or with a reason), hiding and restoring posts

### Community and moderation

- Points for questions, answers, votes and best answers, with user ranks and titles;
  changing the points recalculates them for all users at once
- User levels from registered user to super administrator, mapped to WordPress roles
  and capabilities
- Flags, an approval queue, user approval and blocking, rate limits per user and IP
  address, a list of words that are censored
- A text and terms to accept on the WordPress registration form, and blocked
  usernames
- Posting without an account, if you allow it
- User profiles with custom fields and activity lists
- Private messages, a wall on each profile, favorite questions, users, tags and
  categories, and a page of updates
- Email notifications with templates editable in the admin

### Made for WordPress

- Over 50 blocks (question list, voting, answer form, user profile and more) and block
  patterns, arranged and styled in the Site Editor like any other template
- No stylesheet of its own: the Q&A area takes on the look of your block theme; classic
  themes are supported too
- Voting, answering and commenting without page reloads, built on the Interactivity API
- RSS feeds, XML sitemaps, search engine metadata and Q&A links for the Navigation
  block
- Users, roles, avatars and media are those of WordPress; works on multisite
- Accessible markup, checked automatically with axe
- Settings on one screen with tabs, built with the WordPress Settings API and also
  available through the REST API
- Category management in the style of the core category screen, also through the REST
  API
- One moderation list for questions, answers and comments in the style of the core
  Comments screen, with the posts awaiting approval counted in the menu and the admin
  bar, and blocking of IP addresses
- A dashboard with the figures of the Q&A area, and maintenance tools that recount
  posts, rebuild the search index, recalculate points and categories, refill the
  updates pages of users and delete hidden posts, also on the command line with
  `wp easyq recalc`
- Site Health tests of the database tables, the permalinks and the read-only mode,
  and an easyQ section on the Info tab
- A REST API for every action and documented hooks for extensions
- Privacy by design: no external requests of its own, no tracking, suggested privacy policy text (which names Gravatar while the site shows avatars, as core's text for comments does)
  that follows the settings, IP addresses removed after a set number of days, and
  export and erasure of all Q&A data through the privacy tools of WordPress; consent to
  the registration terms stored as proof

## What is next

easyQ is built in phases, see the
[phase plan](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/feature-mapping.md#13-phases):

1. **Release:** after the testing phase, easyQ in the WordPress.org plugin
   directory, with the language packs of [the translations](#languages)
2. **Extensions:** a selection of the plugins Question2Answer bundles

## Try it

easyQ is not in the plugin directory yet. Try it on a test site, not on a live one:

1. Download `easyq-<version>.zip` (e.g. `easyq-1.0.1.zip`) from the assets of the
   [latest release](https://github.com/RamonKaes/easyQ-wp-qa-plugin/releases/latest).
   Not the archives "Source code (zip)" or "Source code (tar.gz)" GitHub adds to every
   release: they unpack into a folder with the wrong name and lack the built scripts
   (`build/`), so the plugin does not work from them. The `.sha256` file next to the
   archive holds its checksum.
2. In WordPress, go to Plugins → Add Plugin, click Upload Plugin, choose the archive,
   click Install Now and then Activate. A site with a block theme, e.g. Twenty
   Twenty-Five, shows easyQ as it is meant to look.
3. Open `/questions/` on your site. Add the Q&A pages to your menu with the Navigation
   block, and adjust the page templates under Appearance → Editor → Templates.

To build the archive from the source instead, see [Development](#development)
(`npm run plugin-zip`), or start the bundled development site with `wp-env`.

## Feedback

Found a bug, missing a feature, or something does not work as you expect? Please open an
[issue on GitHub](https://github.com/RamonKaes/easyQ-wp-qa-plugin/issues) with the steps
to reproduce it and the versions of easyQ, WordPress and PHP and the theme you use.
Report security issues privately, not in an issue: see [SECURITY.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/SECURITY.md).

## Languages

easyQ speaks English and has translations into German (informal and formal), Dutch,
French, Italian, Japanese, Polish, Portuguese (Brazil), Russian, Simplified Chinese,
Spanish (Spain) and Turkish. They are prepared for
[translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/easyq/),
where native speakers review them; once easyQ is in the plugin directory, WordPress
installs the translation of the site language by itself. The archive of a release bundles
no translations, so until then easyQ shows English. To test a translation now, compile its
file from [`.wordpress-org/translations/`](https://github.com/RamonKaes/easyQ-wp-qa-plugin/tree/main/.wordpress-org/translations)
into the languages folder of your site with WP-CLI, e.g. for French:

```bash
wp i18n make-mo easyq-fr_FR.po wp-content/languages/plugins
```

This translates the pages and the PHP screens; the strings of the block editor and the
settings and tools screens need JSON files as well, made with `wp i18n make-json` and a map
from `src/` to `build/` (as `tests/e2e/translations.spec.js` does). Corrections are welcome
as an issue; see also [Translating](#translating).

## Requirements

- WordPress 6.7 or later
- PHP 8.2 or later
- A MySQL or MariaDB version supported by WordPress
- For the unsubscribe button of mail programs: a site that sends its emails over SMTP. With the `mail()` function of PHP, the default of WordPress, the header `List-Unsubscribe` leaves in an encoded form that some mail programs do not read; the unsubscribe link in the text always works.

## How easyQ is built

easyQ is developed with the help of [Claude](https://www.anthropic.com/claude), an AI
assistant by Anthropic. Claude helps above all with code reviews, tests and documentation,
which makes development much easier and a lot faster. Every change, whoever wrote it, has
to pass the same checks before it is published: the WordPress coding standards, static
analysis at the strictest level, unit, integration and end-to-end tests with accessibility
checks, and the official Plugin Check.

## Principles

- **WordPress core guidelines without exception.** Coding standards, Plugin Handbook,
  Block Editor Handbook, accessibility, internationalization and the wordpress.org
  plugin guidelines.
- **No plugin CSS.** All styling comes from the active theme.
- **Privacy by design and by default.**
- **High compatibility.** Everything is extensible through documented hooks.

The full mapping of Question2Answer features to WordPress is documented in
[docs/feature-mapping.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/feature-mapping.md), the public hooks in
[docs/hooks.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/hooks.md), the REST API in [docs/rest-api.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/rest-api.md),
the blocks in [docs/blocks.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/blocks.md), templates and
styles in [docs/theming.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/theming.md), the WP-CLI
command in [docs/cli.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/cli.md) and the stored data
in [docs/data.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/docs/data.md). Contributions: see
[CONTRIBUTING.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/CONTRIBUTING.md); security issues:
[SECURITY.md](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/SECURITY.md).

## Development

### Prerequisites

- PHP 8.2+ and [Composer](https://getcomposer.org/)
- Node.js 22.13+ and npm
- Docker (for [`wp-env`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/))

### Setup

```bash
composer install
npm install
npm run build
npm run env:start
```

The development site runs at <http://localhost:8888>, the test site at
<http://localhost:8889> (user `admin`, password `password`). They are two separate
`wp-env` environments: `.wp-env.json` for development and `.wp-env.test.json` for the
integration and end-to-end tests, which reset its content. Run `wp-env` commands for the
test site with `npm run env:test -- <command>`, e.g. `npm run env:test -- run cli wp plugin list`.

### Commands

| Command | Purpose |
| --- | --- |
| `composer lint` | PHP coding standards (WPCS, PHPCompatibility) |
| `composer lint:fix` | Fix coding standard violations automatically |
| `composer analyse` | Static analysis with PHPStan |
| `composer test:unit` | Unit tests without WordPress |
| `npm run test:php` | Integration tests with the WordPress test suite |
| `npm run test:php:multisite` | Integration tests on multisite |
| `npm run test:e2e` | End-to-end tests with Playwright |
| `npm run build` | Build the editor script and the interactivity module |
| `npm run start` | Rebuild JavaScript on changes |
| `npm run lint:js` | JavaScript coding standards |
| `npm run lint:md` | Markdown coding standards |
| `npm run lint:po` | Check the translations in `.wordpress-org/translations/` with gettext's `msgfmt --check` |
| `npm run plugin-check` | Official Plugin Check on the development site, which `.wp-env.json` sets up with it |
| `npm run i18n:pot` | Regenerate `languages/easyq.pot` |
| `npm run plugin-zip` | Build the release archive |
| `npm run screenshots` | Compare the screenshots of the plugin directory with `.wordpress-org/`; `-- --update-snapshots=all` makes them anew (tests/screenshots; without `=all`, only those beyond the tolerance) |

To test against another WordPress or PHP version, create `.wp-env.test.override.json`
(`.wp-env.override.json` for the development site) and start the environment again:

```json
{ "core": "WordPress/WordPress#6.7", "phpVersion": "8.2" }
```

If the override also changes the `port` of the test site, give the end-to-end tests the
address: `WP_BASE_URL=http://localhost:8890 npm run test:e2e`. To keep the usual test site
and run the end-to-end tests against a second one with a config file of its own, name that
file in `WP_ENV_CONFIG` as well, so the tests run WP-CLI there:
`WP_ENV_CONFIG=/path/to/.wp-env.json WP_BASE_URL=http://localhost:8890 npm run test:e2e`.

### Continuous integration

GitHub Actions checks every push to `main` and every pull request
([`.github/workflows/ci.yml`](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/.github/workflows/ci.yml)):

- Markdown linting;
- coding standards (WPCS, PHPCompatibilityWP) and PHPStan, JavaScript and `package.json`
  linting, and `msgfmt --check` on the translations;
- unit tests on PHP 8.2, 8.3, 8.4 and 8.5;
- test coverage, measured by Xdebug over the whole PHP process of the unit, single site and
  multisite tests, so every test counts whatever its `@covers` says: a line of PHP that a
  change adds and no test runs fails the run, unless a comment `// Not covered: <why>` or
  `// Not reachable: <why>` above it says why (`tests/coverage/`);
- integration tests on single site and multisite with the latest WordPress on PHP 8.2 to
  8.5, and WordPress 6.7 on PHP 8.2;
- end-to-end tests with Playwright and axe with the latest WordPress on PHP 8.4 and
  WordPress 6.7 on PHP 8.2; the artifacts of a failed run are attached to it;
- known vulnerabilities of the dependencies (`composer audit`, `npm audit --omit=dev`);
- [Plugin Check](https://github.com/WordPress/plugin-check-action) on the release archive,
  including experimental checks, with warnings failing the run.

A version tag (`1.0.0`) runs
[`.github/workflows/release.yml`](https://github.com/RamonKaes/easyQ-wp-qa-plugin/blob/main/.github/workflows/release.yml):
it checks that tag, header, `Stable tag` and `package.json` name the same version, builds the
release archive, runs Plugin Check on it with PHP 8.2 and 8.4 and attaches the archive, its
SHA-256 and the manifest of its files to a draft release.

Markdown is linted on every run; commits that only change Markdown files skip the other
jobs, except `Docs_Test`, which checks the documents against the code. Before pushing, run the
commands above for the parts you changed, at least `composer lint`, `composer analyse`
and the tests.

### Translating

easyQ is translated on
[translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/easyq/), and
WordPress installs the language pack of the site language by itself, as for core: easyQ
bundles no translations (`load_plugin_textdomain()` is not needed for plugins in the
directory). Please translate there rather than sending `.po` files as pull requests.
`languages/easyq.pot` is the template for translators outside WordPress.org and is
regenerated with `npm run i18n:pot`. The translations listed under [Languages](#languages)
are kept in `.wordpress-org/translations/` (`easyq-<locale>.po`) and imported there as
suggestions; `tests/integration/Translations_Test.php` holds each of them complete against
the template, with the plural forms of its locale and the placeholders of each original.

### Project structure

| Path | Content |
| --- | --- |
| `easyq.php` | Plugin bootstrap |
| `uninstall.php` | Data removal when the plugin is deleted |
| `includes/` | PHP classes; `EasyQ\Database\Schema` lives in `includes/database/class-schema.php` |
| `blocks/` | Block metadata (`block.json`) of every block; they are rendered by `includes/blocks/` |
| `src/` | JavaScript sources: block editor (`src/editor`), settings and tools screens (`src/settings`, `src/tools`) and frontend interactivity (`src/view`) |
| `build/` | Built JavaScript, created by `npm run build` |
| `languages/` | Translation template (`easyq.pot`); translations come as language packs from translate.wordpress.org |
| `tests/unit/` | Unit tests without WordPress |
| `tests/integration/` | Integration tests with the WordPress test suite |
| `tests/e2e/` | Playwright end-to-end tests |
| `docs/` | Project documentation |
| `.github/workflows/` | Continuous integration and the release build |
| `.wordpress-org/` | Screenshots, icon and banner of the plugin directory, and the translations to import; not in the release archive |

### Conventions

- Code, comments and documentation are written in English.
- Classes live in the `EasyQ` namespace and follow the WordPress file naming
  conventions (`class-*.php`, lowercase directories).
- Every change keeps PHPCS, PHPStan (level max), all tests and Plugin Check clean.
- The [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
  apply in full, including the rules PHPCS cannot check:
    - every file, class, method, function, property, constant and hook has a docblock
      with `@since`;
    - hooks get named callbacks, no closures;
    - calls pass boolean flags as named arguments, e.g. `error( $option, $actor, check_blocks: false )`;
    - HTML is valid, with self-closing void elements (`<br />`) and unique IDs;
    - no `@` error suppression;
    - test classes use capitalized words separated by underscores (`Feeds_Test`), in a
      file named like the class.
- Commits follow [Conventional Commits](https://www.conventionalcommits.org/).

## License

easyQ is free software, licensed under the
[GNU General Public License v2 or later](LICENSE).

## Credits

easyQ is based on [Question2Answer](https://www.question2answer.org/) by Gideon
Greenspan and contributors, licensed under the GNU General Public License v2 or later.
