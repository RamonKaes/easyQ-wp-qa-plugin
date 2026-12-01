# Contributing to easyQ

Thank you for helping. easyQ follows the WordPress way in everything: the coding
standards, the handbooks and how core does a thing where the handbooks are silent.

## Before you start

- Bugs and ideas: open an issue on GitHub and describe what you did, what you
  expected and what happened.
- Security issues: do not open an issue, see [SECURITY.md](SECURITY.md).
- Translations: translate on
  [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/easyq/),
  not through pull requests; WordPress installs the language packs by itself.

## Development

The setup, the commands and the continuous integration are described in
[README.md](README.md#development). In short:

```bash
composer install
npm install
npm run build
npm run env:start
```

## Pull requests

- One topic per pull request, with tests: integration tests for PHP
  (`tests/integration`), unit tests where WordPress is not needed (`tests/unit`),
  end-to-end tests with axe for what users see (`tests/e2e`).
- Before you push, run at least `composer lint`, `composer analyse` and the tests
  of the parts you changed; the CI runs everything, Plugin Check on the release
  archive included.
- No stylesheet: easyQ takes its look from the theme (block supports, core
  classes).
- No requests to external services and no tracking.
- Every action is also available through the REST API; a new action or hook is
  documented in [docs/rest-api.md](docs/rest-api.md) and
  [docs/hooks.md](docs/hooks.md).
- Code, comments and documentation are written in English; every file, class,
  method, function, property, constant and hook has a docblock with `@since`.
- Translatable strings use the text domain `easyq`, whole sentences, a translator
  comment for every placeholder and a context where a word could be read two ways.

## License

By contributing you agree that your contribution is licensed under the
GPL-2.0-or-later, the license of easyQ.
