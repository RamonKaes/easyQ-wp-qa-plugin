# Review: what is checked, by what, and what is still open

This document is the state of the checks of easyQ. It does not say that the plugin is
free of errors; no review can. It says, for every place where something foreign enters
the plugin, along which lines that place has been attacked and which test holds the
result. A cell without a test is `open`, and `open` is said out loud.

Findings are in `docs/findings.md`. How easyQ meets the WordPress guidelines is in
`docs/guidelines-checklist.md`.

## Rules of the matrix

Rows are **entry classes**: every place through which something foreign reaches the
plugin, or through which the plugin acts on the outside. Columns are **axes** along
which each entry is attacked. Each cell holds exactly one of:

- **✓**: a test or tool holds the axis for the **whole** class, the allowed **and** the
  refused case. The test is named below the matrix.
- **partly**: shown for a part of the class, or by a test no review has confirmed yet.
- **F-n**: an open finding in `docs/findings.md`.
- **—**: does not apply, with the reason below the matrix.
- **open**: nobody has checked it.

Four rules decide what a cell may say:

1. **A ✓ reads the class from the plugin.** The test takes the set it checks from the
   registered routes, blocks, hooks, settings or the source. A test that lists
   representatives is `partly`, even if none is missing today.
2. **A guard on the source is a net, not a proof.** It carries a ✓ only next to a test
   that measures the behavior, or when it reads the form completely (tokens instead
   of text) and names its blind spot.
3. **A cell only gets better with evidence.** A review that raises a cell names the
   test and has seen it fail: the fix or the checked line removed, the test red, the
   file restored and compared.
4. **A cross-check that refutes a ✓ sets the cell back** and adds a finding. The
   finding names why the guard did not see it.

There is no severity threshold for what is unchecked: every `open` cell is listed in
the report of a review, whatever its row.

## Axes

| Axis | Question |
| --- | --- |
| Form | Array instead of string, empty, missing, twice, wrong type? |
| Value | Limits, Unicode, control characters, `%` and `_` in searches, `../`, length against the column, nested or pathological HTML |
| Identity | Visitor, subscriber, blocked user, unconfirmed user, author, other author, each level of easyQ, administrator, super admin: each allowed **and** refused |
| Frequency | What does the hundredth call cost, is it limited, can a form or a link be replayed? |
| Concurrency | Two tabs, double click, two users on the same row |
| Volume | Many rows: growth of the queries instead of their number, size of the response, batches |
| Time | Deadlines, the clock, expired nonces and keys, missed scheduled events |
| State | Target hidden, deleted, closed, moved, already done; a stale tab |
| Abuse | A sequence over several features, several accounts, several days; content that hits third parties |
| Error path | Which status, which message, which log entry, and does the typed text stay? |
| Presentation | Block themes and classic themes, 320 pixels, keyboard, screen reader, right-to-left, extreme user content |
| Multisite | Per-site tables and options, switched sites, network activation, super admins |
| Guidelines | Does it follow the handbooks and do it the way core does, with the place in the handbook or in core? Every row of `docs/guidelines-checklist.md` that applies has its evidence; `docs/core-counterparts.md` names the screen, controller or block of core to lay next to each part |

## Entry classes

The inventory is **drawn again for every review**, not copied from this table; the
table is the state, not the source.

Every command searches fixed strings (`grep -F`, one `-e` per string), so `$` and `(` mean
themselves in GNU grep and in the ugrep that some shells put behind `grep`. Each command
but the last must print at least one line; an empty result is a broken command, not an
empty class.

```bash
grep -rnF -e 'register_rest_route(' -e 'register_rest_field(' includes                # A
grep -rnF -e 'easyq_action' -e '$_POST' -e '$_FILES' includes/frontend includes/users   # B, I
grep -rnF -e '$_GET' -e '$_REQUEST' -e 'get_query_var(' includes                     # C, F
ls blocks && grep -rnF -e 'register_block_type' -e 'register_block_pattern' -e 'register_block_template' -e 'register_block_bindings_source' includes   # D
grep -rlnF -e 'wp_kses' -e 'Content_Renderer' includes                               # E
grep -rnF -e 'add_menu_page' -e 'add_submenu_page' -e 'admin_post_' includes         # F
grep -rnF -e 'register_setting(' includes                                            # G
grep -rnF -e '$_COOKIE' -e '$_SERVER' includes                                       # H
grep -rnF -e 'wp_mail(' includes                                                     # J
grep -rnF -e 'wp_schedule_' includes                                                 # K
grep -rnF -e 'add_feed(' -e 'wp_sitemaps' includes                                   # L
grep -rnF -e 'WP_CLI::add_command' includes                                          # M
grep -rnF -e 'wp_privacy_personal_data_' includes                                    # N
grep -rnF -e 'register_activation_hook' -e 'register_deactivation_hook' -e 'wp_initialize_site' -e 'wp_uninitialize_site' -e 'wpmu_drop_tables' easyq.php uninstall.php includes   # O
grep -rnF -e 'apply_filters(' -e 'apply_filters_ref_array(' -e 'do_action(' -e 'do_action_ref_array(' includes   # P: own hooks, dynamic names and the filters of others easyQ applies
grep -rnF -e 'site_status_tests' -e 'debug_information' includes                     # Q
grep -rnF -e 'wp_remote_' -e 'wp_safe_remote_' includes                              # must stay empty
```

An entry that fits no row is a new row.

| | Class | Where |
| --- | --- | --- |
| A | REST API | `includes/rest/` |
| B | Forms of the Q&A pages and of the registration | `includes/frontend/class-form-handler.php`, `includes/frontend/class-flash.php`, `includes/users/class-registration.php`, `includes/users/class-blocked-names.php` |
| C | Addresses and query parameters of the Q&A pages | `includes/frontend/class-routes.php`, `includes/blocks/render/` |
| D | Block attributes and patterns | `blocks/`, `src/`, `includes/blocks/` |
| E | Text of users on output | `includes/posts/class-content-renderer.php`, `includes/blocks/render/` |
| F | Admin screens, with the users list and the profile screen of core | `includes/admin/` |
| G | Settings | `includes/settings/`, `includes/mail/class-templates.php` |
| H | Cookies, IP address and request headers | `includes/users/class-visitor-cookie.php`, `includes/util/class-ip.php`, `includes/notices/class-notices.php` |
| I | Uploads | none since 1.1.0 (decision 92 of the feature mapping): easyQ takes no files; `includes/users/class-avatars.php` only reads the address of an avatar from core |
| J | Emails and the links in them | `includes/mail/` |
| K | Scheduled events | `includes/privacy/class-ip-retention.php`, the events of removed features in `includes/database/class-installer.php` |
| L | Feeds and sitemap | `includes/feeds/class-feeds.php`, `includes/frontend/class-sitemap-provider.php` |
| M | WP-CLI | `includes/cli/class-command.php` |
| N | Privacy tools of WordPress | `includes/privacy/` |
| O | Activation, upgrade, deactivation, uninstall, new and deleted sites | `includes/database/`, `includes/class-uninstaller.php` |
| P | Values other plugins return through the filters | `docs/hooks.md` |
| Q | Site Health | `includes/health/class-site-health.php` |

## State on 2026-11-18

The first run over the whole matrix (`/big-review` without rows), begun on 2026-11-17 on
`3c5790a` and halted for the night, continued on 2026-11-18, by one session (Claude Opus 5.5) with six reading agents (each Claude Opus 5.5, read from their
sessions), one per group of rows: A; B and I; C, D and E; F and G; H, J, K and L; M to Q.
The agents read the source of their rows whole, reproduced on the development instance
(wp-env 8888, over HTTP with `curl -i`, then `debug.log`) with fresh accounts per series,
and proposed cells, findings and mutations; the session ran the machines, the browser
tests, coverage and mutation, and fixed. Their reports are outside the repository.

### What the tools said

Set up from zero: `npm run build`, the test environment emptied with `wp-env clean all`.

| Tool | Result |
| --- | --- |
| `composer lint`, `composer analyse`, `composer test:unit`, `npm run lint:js` | Green (96 unit tests before the round, 98 after) |
| `npm run test:php`, `npm run test:php:multisite` | Green (773 and 788 tests on `3c5790a`); green again after the first group of fixes |
| `npm run test:e2e` | Green (144 tests) |
| `npm run plugin-check` | No errors (on 8888: the emptied test environment has no Plugin Check) |
| Inventory (`grep` per row) | Every command printed lines (A 39, B and I 21, C and F 57, D 54, E 9, F 11, G 3, H 13, J 12, K 4, L 8, M 1, N 2, O 5, P 21, Q 2); no outgoing request |

### The open suspicions first

The four suspicions of 2026-11-16 were run in the browser: the directive in the answer of a
visitor was measured not to act (`tests/e2e/user-html.spec.js`, red with the strip of
F-60 taken out), the tag feed in two scripts was measured correct, the pickers of the editor
find a question and a user behind more than a hundred; the failed request of the store and
the category select became F-134 and F-135.

### Measured, not read

Coverage (`mutate.py coverage`, Xdebug in the process, past PHPUnit, both suites green
with 781 and 796 tests): 830 executable lines under `includes/` run in no test, and two
files are loaded by none (`includes/frontend/views/classic.php`,
`includes/frontend/views/no-comments.php`). Calibrated: `Post_Service::edit_answer()` and
`Privacy::export_newsletter()` (removed in 1.1.0), which the first measurement through the report of PHPUnit
listed as not covered (it counts only the units a test names in `@covers`), are covered;
in the first only the branch that queues an answer with comments again is not. Each line
was decided on 2026-11-19, in 370 blocks (four reading agents, each Claude Opus 5.5): 52
run in the end-to-end or unit tests, 92 stay without a test with their reason in a comment
at the line (`// Not covered:` for guards against races, failing inserts and the like;
`// Not reachable:` for checks the signature of a core class or a second net asks for,
which were kept rather than removed), 221 need a test and are F-209 to F-213, and five are
lines of a `match` Xdebug counts apart from its arms. The decisions found F-206 to F-208.

Mutation (`mutate.py run`): every proposal of the reading agents with an anchor found once,
145 in all, A and B/I on both suites in batches, C to Q on the single site and the green
ones again on multisite. 64 lines stayed unchecked on both suites (A 4, B/I 16, C to Q 44);
four were held on multisite only (O-3, O-4, O-5, O-7). Guards for four of them were added
(`32e5a5d`); the others are F-193 to F-203, two of them second nets behind a check that
already holds (the activity and search feeds), one equivalent (FG-M10: a third argument
`check_admin_referer()` does not take). Eight fix commits of earlier rounds taken back: all
red (F-7 on multisite only, which it is about). Attacks on the guards: five of six stayed
green (F-204); `REST_Query_Growth_Test` saw a query added to a permission check of a link.

### Fixed in this round

Eighteen findings, each in a commit with its guard and counter-check: F-134 (the store
submits the form without a usable answer), F-135 (every category in the question list),
F-136 (only the level of the whole site manages the Q&A area), F-137 and F-138 (no
directive in HTML of others acts on the store), F-139 (block words where lower case changes
the length), F-140 (messages only to shown profiles), F-141 (tags whatever their case),
F-142 (the locks of stopped runs on uninstall), F-143 (the readme on deleting data), F-148
(links only when `_fields` asks), F-173 (lists of block words of any length), F-176 (the
address the proxy appended), F-179 and F-180 (every offered placeholder replaced), F-182
(every email through the filters), F-188 (a filter that returns no string), F-201 (a dead
line).

### The matrix

A cell names an open finding where one is open; several findings of a cell are in
`docs/findings.md`. Set by the cross-check of 2026-11-22: cells that named a finding
fixed since are `partly` again (the fix added a test for a part, no review raised them),
cells with a finding of that cross-check name it, and L Multisite and M Multisite were
measured on a network (`partly`). No cell carries ✓, so none was refuted.

| | Form | Value | Identity | Frequency | Concurrency | Volume | Time | State | Abuse | Error path | Presentation | Multisite | Guidelines |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| A | partly | F-262 | partly | partly | partly | partly | partly | partly | partly | partly | — | partly | partly |
| B | partly | F-262 | partly | partly | partly | partly | partly | partly | partly | F-263 | F-266 | partly | F-266 |
| C | partly | partly | partly | partly | partly | partly | — | partly | partly | partly | partly | partly | F-286 |
| D | partly | partly | partly | — | F-278 | partly | — | partly | partly | F-263 | partly | partly | F-269 |
| E | — | F-274 | partly | — | — | partly | — | partly | partly | partly | partly | partly | partly |
| F | partly | partly | F-273 | partly | partly | F-279 | partly | partly | partly | partly | F-295 | partly | F-270 |
| G | partly | F-289 | partly | partly | F-288 | partly | — | partly | partly | partly | partly | partly | partly |
| H | partly | partly | partly | partly | partly | — | partly | partly | partly | partly | — | partly | partly |
| I | partly | F-276 | partly | partly | partly | partly | — | partly | partly | partly | partly | F-291 | partly |
| J | — | F-262 | partly | partly | partly | partly | partly | partly | partly | F-294 | partly | partly | partly |
| K | — | — | — | partly | partly | F-279 | partly | partly | — | partly | — | partly | partly |
| L | partly | partly | partly | partly | — | partly | partly | partly | partly | partly | partly | partly | partly |
| M | partly | — | — | — | F-287 | partly | partly | partly | — | partly | — | partly | partly |
| N | — | — | partly | — | partly | partly | — | partly | — | partly | — | partly | partly |
| O | — | — | — | partly | partly | partly | partly | partly | — | partly | — | partly | partly |
| P | partly | F-296 | partly | partly | — | — | — | — | — | partly | — | — | partly |
| Q | — | — | — | — | — | partly | — | partly | — | partly | partly | partly | partly |

Cells that changed from `—`: H Identity (the visitor cookie decides what a visitor may
edit), M Time (an expired lock of the tools), O Frequency (an install on every request
until it is done); each has a test for a part (`Cookies_IP_Test`, `Tools_Test`,
`Lifecycle_Test`). Cells that changed from `open` to `partly` name a test that holds a part,
with both sides: C Form (`Request_Bounds_Test`), D Form (`Block_Attributes_Test`, numbers
only), F Frequency and F Time (`Tools_Test`, `Posts_Screen_Test`, `Profile_Screen_Test`), G
Frequency (`Users_Admin_Screens_Test`), G Abuse (`Capabilities_Test`, F-136). The cells
that stay `open` were looked at; the decision for each is under "Open cells" in
`docs/findings.md`.

### The rows

Every row was checked in this round: read whole by its agent, measured on the development
instance, its cells set against the tests above, and its guards attacked (see "Measured,
not read"). No row is reported without a finding; the findings per row are in
`docs/findings.md` by their cell.

### State of the release gate

1. Holds: no finding classed blocker is open but F-25, deferred to phase 9; no open
   suspicion is classed blocker. The blockers of this round (F-136, F-137, F-138,
   F-139, F-140, F-173) are fixed.
2. Holds: no cell of the columns Identity, Value or Error path is `open` in A, B, F, G
   or I; several of them name open findings.
3. Does not hold yet: the cells that stay `open` (E Volume, F Form, H Form, L
   Multisite, M Multisite, N Concurrency) have a decision proposed in
   `docs/findings.md`, "Open cells", which the owner has not taken.

Open after the round: 62 findings (29 should, 33 low) and ten suspicions (seven should,
three low).

### Does it count as a round

Yes, since 2026-11-19. Every row was read, measured and mutated, the machines ran from
zero, every line no test runs has its decision, and every fix of this round was checked
with the five questions of step 7a, after which the end-to-end tests ran again in full
(152, green). It is the first complete round over the whole matrix. Settled: zero of two
rounds, since it found findings of class should and blocker in old code. Settled: zero of two rounds,
since this round found findings of class should and blocker in old code.

## Cross-check on 2026-11-19

The first `/cross-check-review` over the whole matrix, on `76f1989`, in a fresh session with
nine part auditors in their own contexts (all Opus 5.5). Findings F-214 to F-234 and four
open suspicions are in `docs/findings.md`; the notes and measurements are outside the
repository, in the audit folder of the environment.

- **Refuted ✓ (rule 4):** A × Frequency (mutations of `c_flag` and `a_to_c` in
  `Limits::EVENT_ACTIONS` green on both suites), A × Volume (the `maximum` of `per_page`
  raised to 100,000, green), A × State (four rules for hidden posts in
  `Permissions::post_rules()`, green): F-231.
- **Refuted —:** B × Volume (lengths cut without a message, F-225), C × Concurrency (the
  view counter writes from a page address; now `partly`), E × Error path (block words
  that reach the backtrack limit stop censoring silently; now `partly`).
- **New measurements:** A × Value and Error path (F-214), A, B, C, F, J × Identity
  (F-216 to F-221), B × State and Error path (F-224), F × Form (arrays in the query of the
  admin screens: warnings of core only; now `partly`).
- **Did not run (usage limit):** coverage with Xdebug, the mutation sets of the part
  auditors "Mensch und Recht" and "Browser und Store" (`mut-6`), the data mutations on
  the single-site suite, `npm run env:start` from the fresh clone (ports in use). The run
  therefore does not count as a round until these are made up.

## Cross-check on 2026-11-22

`/cross-check-review` over the whole matrix on commit f935125, step by step with a halt
after each part on the owner's wish (2026-11-22 and 2026-11-23). Lead and the nine part
auditors (Identity and rights, Security, Abuse and domain logic, Robustness, Data,
multisite and lifecycle, Browser and store, People and law, WordPress guidelines,
Hygiene) ran on Opus 5.5, each auditor in a context of its own and blind to
`docs/findings.md` until the lead's phase B. Notes and frozen lists:
`.claude/audit/2026-11-22/` of the environment.

- **Machines**: PHPCS, PHPStan, unit (101), ESLint, PHP single site (1065) and multisite
  (1081) after `wp-env clean all`, E2E (161), Plugin Check on the development site and
  as the CI action runs it (release archive, PHP 8.2, Plugin Check 2.2.0, experimental,
  warnings counted): all green. Coverage with Xdebug: 492 lines unrun, 81 of them added
  since 2026-11-19 without a comment (F-297).
- **Findings**: F-251 to F-297: 4 blocker (F-251 to F-254), 29 should (F-255 to F-283), 14 low (F-284 to F-297; merged
  rows). The open suspicions of 2026-11-21: six became findings, three are refuted, one
  became F-252; three new suspicions (two should).
- **Fresh clone** (`README.md`, `CLAUDE.md`): composer, npm, build, lints, analysis,
  unit, both PHP suites with override ports green; deviations in F-296.
- **History**: eight reverts of five fix commits since 2026-11-19: three red, two
  equivalent, three green (F-277, F-297).
- **Guards attacked** in a form they are not built for: four green (F-297), the mail
  guard held.
- **Fix commits checked** (§4a of the command): F-144 (lock untested, F-277), F-218
  (refused cases untested and Question2Answer's approve rule missing, F-272, F-284),
  F-224 (the hidden question and the store path missed, F-263), F-230 (texts and the
  `withSyncEvent()` guard, F-270, F-278), F-234 part 21 (generic codes, F-268), F-244
  (drops tables of other installs, F-253), F-12 (case of the route, F-255).

### Does the cross-check of 2026-11-22 count as a round

Yes: over the whole matrix and complete; every part auditor, coverage and the mutations
on both suites ran. Not run: E2E in the fresh clone, a screen reader, right to left in
the admin, WP-Cron through a real page view on a network. Blocker in old code: F-251,
F-252, F-254 (F-253 is a gap of the fix of F-244). Rounds in a row without a finding of
class should or blocker in old code: 0.

## Phase 9 on 2026-12-01

The owner took the proposals for the open cells (`docs/findings.md`, "Open cells") and
put F-293 in the ledger. E Volume and H Form are `partly` with a test each, L and M
Multisite have a test each, O Error path no longer names F-293. Gate on `aae86c2` plus
these changes:

1. Holds but for F-25 (blocker, deferred to phase 9: the WordPress.org username is
   still to come); no open suspicion is classed blocker.
2. Holds: no cell of Identity, Value or Error path is `open` in A, B, F, G or I.
3. Holds: no cell is `open`; every cell that stays below ✓ has its decision in
   `docs/findings.md`.

## Closing run of phase 9 on 2026-12-02

On `d33e614` (version 1.0.0, release workflow, icon and banner). The rows phase 9
touched were read again: delivery and guidelines (readme to the standard of the
directory, External services, source and build named, language packs instead of
bundled translations, the release archive and its contents, the assets of the
directory), I18n (text domain loaded just in time, script translations without a
folder of the plugin, contexts: F-309, F-310) and D Presentation (editor previews
without avatars: F-311). The three findings of phase 9 are fixed with a guard and
a counter-check each; no new finding came up in the closing run.

- **Machines**: build, PHPCS, PHPStan (max), ESLint, Markdown and `package.json`
  lint, unit (102), PHP single site 1,176 (6 skipped) and multisite 1,208
  (1 skipped) on WordPress 7.1.5 with PHP 8.4, end-to-end 177 with axe (the
  German language packs included), Plugin Check on the development site ("No
  errors found"), the screenshots compared with `.wordpress-org` (8 of 8 the
  same); all green. `npm run i18n:pot` changed only the date.
- **WordPress 6.7 with PHP 8.2**: PHP single site 1,176 (6 skipped) and multisite
  1,208 (1 skipped), green, in a wp-env of its own outside the repository (the
  temporary `.wp-env.test.override.json` of the project was not used). The
  end-to-end tests did not run on 6.7: their helpers address the test site of
  `.wp-env.test.json`.
- **Release archive** (2026-12-01, on `81d3bc4`): reproducible file by file; installed
  on WordPress 6.7 with PHP 8.2 and on 7.1.5 with PHP 8.5, Plugin Check on it
  without errors, uninstall with and without removing the data, network
  activation (commit `282d669`).

State of the release gate:

1. Does not hold: F-25 (blocker) is open until the owner names the WordPress.org
   username for `Contributors`; the release workflow refuses the placeholder. No
   open suspicion is classed blocker.
2. Holds.
3. Holds: no cell is `open`.

Open below blocker: F-2 (should, deferred with the owner's decision until after
the first release) and one open suspicion of class low (`select_answer()`).

Update on 2026-12-02: the owner named the WordPress.org username `ramon-kaes`
(profiles.wordpress.org/ramon-kaes); `Contributors` holds it, F-25 is fixed. Gate 1
holds now; all three points of the release gate hold.

## Pre-submission polish on 2026-12-02

On the owner's word ("first it must be perfect"), five points before the submission to
WordPress.org, on `1497f0c` (tag 1.0.0, not moved). Findings F-312 to F-323; F-2 done.

1. **End-to-end tests on WordPress 6.7 with PHP 8.2.** The job `e2e` of the CI has the
   matrix of `integration`; the helpers of the tests run WP-CLI through
   `tests/e2e/wp-env.js`, which takes the config of the test site (with its override
   file) or the one named by `WP_ENV_CONFIG`. The first run on 6.7 found F-313 (forms
   sent in place did nothing: derived state read without a context by the router of
   6.7, and a rejected promise that `withScope()` of 6.7 mishandles) and F-314 (a test
   inserted a block easyQ never had). F-315 (outline buttons of a post added in place lose
   their style until reload on 6.7, as core's own blocks do there) went to the ledger on
   the owner's word of 2026-12-03; `in-place.spec.js` expects each version's behavior.
2. **F-2.** Every test counts: Xdebug measures the whole PHP process
   (`tests/coverage/prepend.php`), and the CI fails on an executable line a change
   adds that no test runs (`tests/coverage/diff-coverage.js`).
3. **The open suspicion of `select_answer()`** became F-312: the selection changes in
   one conditional UPDATE, as core's `WP_Upgrader::create_lock()` lets one statement
   decide; a second selection from the same copy answers 409.
4. **Pre-review as the Plugin Review Team.** Read on 2026-12-02: the Detailed Plugin
   Guidelines (modified 2026-03-11), Common issues (2026-03-20), Plugin Assets
   (2025-01-31) and "How your readme.txt works". Measured: the slug `easyq` is free
   (plugin API 404, no plugin of that or a similar name in the search); the name starts
   with no trademark ("Question2Answer" only in descriptions, guideline 17); the
   `Contributors` profile exists; no request to another server of easyQ's own, Gravatar
   through `get_avatar()` named under External services; no tracking; notices only as
   answers to an action on easyQ's own screens; `uninstall.php` guarded by
   `WP_UNINSTALL_PLUGIN`; every PHP file guarded by `ABSPATH` but the four
   `build/*.asset.php` that `wp-scripts` generates (they only return an array, as core's
   own); no HEREDOC; icon and banner from the owner's own Q (`/var/www/html/easyq`),
   in the colors of the admin; screenshots from the plugin's own seed. The release
   archive, built as `release.yml` builds it (627,500 bytes): `easyq.php`,
   `uninstall.php`, `includes/`, `blocks/`, `build/`, `src/`, `languages/easyq.pot`,
   `readme.txt`, `LICENSE`, and `package.json` and `README.md`, which npm-packlist
   always adds; no tests, no configuration of the tools. One deviation: F-316, the
   readme was larger than the 10k the handbook names.
5. **Hands-on walkthrough** in Twenty Twenty-Five, -Four and -Three and in German
   (report in the shared notes of the session, outside the repository): F-317 to F-323.

Closing run on 2026-12-02 on the code of 7f3791d (later commits change only
`tests/coverage/`, screenshots and documents):

- **Machines** (WordPress 7.1.5, PHP 8.4): build, PHPCS, PHPStan (max), ESLint
  (after 7f3791d), Markdown lint, unit 102, PHP single site 1,178 (6 skipped) and
  multisite 1,210 (1 skipped), end-to-end 177 with axe, Plugin Check on the development
  site ("No errors found"), the screenshots made anew (`--update-snapshots=all`, de25570)
  and compared, `npm run i18n:pot` (line references only); all green.
- **WordPress 6.7 with PHP 8.2** (a wp-env of its own on port 8890,
  `WP_ENV_CONFIG`): end-to-end 175 passed, 1 skipped, 1 red: F-315. After the
  owner's word (ledger, 2026-12-03) the spec expects each version's behavior:
  `in-place.spec.js` green on 6.7 (19, 1 skipped) and on 7.1.5 (20); each branch turns
  red when the other behavior is forced (mutate.py).
- **Coverage** (Xdebug over the whole process, before the last fixes): 15,311 of
  15,650 executable lines under `includes/` run; every line added since 1.0.0 runs.

State of the release gate:

1. Holds: no blocker is open, no open suspicion is classed blocker.
2. Holds.
3. Holds: no cell is `open`.

Open below blocker: none. F-315 is in the ledger (owner, 2026-12-03).

## Blocks and their defaults on 2026-12-05

On the owner's word: the blocks are the interface of future site owners; their
settings must be complete enough to fit any design, and the templates must look right
without configuration. On `9cb7884` (tag 1.0.0, not moved). Findings F-324 to F-329.

- **Supports against core** (row D × Guidelines). Every block with a core counterpart
  was compared with it in the registry of WordPress 7.1: 26 blocks lacked tools core
  offers there (F-326). `Block_Supports_Test` now reads both from the registry of the
  running WordPress and names the five supports left out, each with its reason.
  Blocks without a counterpart (counts, points, status, navigation of sort orders
  and profiles) keep the set of the field blocks (core's Date).
- **Settings a site owner expects.** The count of votes could not be shown without
  the buttons (F-324, Q2A `voting_on_q_page_only`); the blocks that render buttons
  offered no button colors (F-328, core's Group). Headings with `showTitle` and
  `level`, `isLink` and `linkTarget`, `showAvatar`, date formats, prefix, suffix and
  separator of terms, the options of core's Search and Pagination were there.
- **Defaults** (row D × Presentation), compared with question2answer.org, the Polaris
  demo, easyq.info and Stack Exchange as the owner named them (Stack Exchange refuses
  automated browsers; its layout is well known), in Twenty Twenty-Five, -Four and
  -Three. A row of a question list was about 240 pixels high, two outline buttons of
  the theme stacked beside the title (F-325); the statistics of a profile were set in
  the body size (F-327). `Layout_Typography_Test` holds the hierarchy of the font
  sizes and the gaps of a list row over every template and pattern; titles of pages
  and of the question on its page keep the size of their heading, as core's single
  and archive templates leave them.
- **Setup.** Activate, visit `/questions/`: two steps in a block theme. The templates
  are named "Q&A: …" in the Site Editor, the Navigation block offers the Q&A pages as
  link variations, every block has a description, keywords and an icon of its own.
- **Not changed.** The vote buttons of the question page keep the size of the theme's
  buttons (Twenty Twenty-Five: about 82 by 52 pixels); Question2Answer and the other
  references use small arrows. Making them smaller takes a stylesheet or values in
  pixels, which the project does not ship; the site owner sets the size per block
  (font size) or for all buttons under Styles → Blocks → Button.
- **Right to left** (row D × Presentation; the owner's word of 2026-12-05: "rtl and ltr
  as in core"). Measured in Hebrew on the test site: the Q&A pages, the ask form, four
  admin screens and the editor take `dir="rtl"` and core's RTL stylesheets and mirror
  as core's blocks beside them; easyQ ships no stylesheet of its own to mirror. The
  arrows of the pagination turn around as core's (`rtl.spec.js`, with a switch of the
  end-to-end mu-plugin that sets the direction as a language pack does). Arrows in
  admin links stay in the translatable strings, as in core. One deviation: the
  options of the pagination arrows were glyphs instead of core's words (F-329).

Strings changed for the translations: "Show vote buttons", "Without buttons only the
count is shown, e.g. in question lists.", "%s vote" / "%s votes", the description of
the Votes block ("Vote count with buttons to vote up and down, or the count alone."),
"A decorative arrow for the next and previous link.", and "None", "Arrow", "Chevron"
with the context "Arrow option for Next/Previous link". `languages/easyq.pot` is made
anew; both German files have them.

Closing run on 2026-12-05 on d2cd656 (WordPress 7.1.5, PHP 8.4): build, ESLint,
Markdown lint, PHPCS, PHPStan (max), unit 102, PHP single site 1,185 (6 skipped) and
multisite 1,217 (1 skipped), end-to-end 179 with axe, Plugin Check ("No errors
found"); all green. After it, on 7295d90 (F-329 and the right-to-left guard): build,
ESLint, PHPCS, end-to-end 181 and Plugin Check ("No errors found") again, all green. Not run: the end-to-end suite on
WordPress 6.7 with PHP 8.2 (the CI runs it); the new supports are keys that 6.7
ignores where it lacks them, and the guard of F-326 reads the counterparts of the
running version.

State of the release gate:

1. Holds: no blocker is open, no open suspicion is classed blocker.
2. Holds.
3. Holds: no cell is `open`.

Open below blocker: none. F-324 to F-329 are fixed.

## Translations and readmes on 2026-12-05

Since 2027-01-01 the files are German (informal and formal), Spanish (Spain), French,
Italian, Japanese and Portuguese (Brazil): on the owner's word of that day Dutch, Polish,
Russian, Simplified Chinese and Turkish were removed (decision 94). `Translations_Test`
holds the seven files, and `translations.spec.js` shows the answer count in the one
Japanese and the two German forms; no file with three plural forms is left. What follows
is the state of 2026-12-05.

On the owner's choice of the most used WordPress locales: Spanish (Spain), French,
Portuguese (Brazil), Italian, Japanese, Dutch, Russian, Simplified Chinese, Polish and
Turkish, beside the two German files, in `.wordpress-org/translations/` as suggestions
for translate.wordpress.org (f51fad3). Each is complete against `languages/easyq.pot`
(2,044 strings), with the plural forms of the core language pack of WordPress 7.1.4 and
its form of address; terms follow the core translation of the locale (188 strings
word for word from core, some overridden where core's sense does not fit a Q&A post,
e.g. "Post" as a WordPress article). Uncertain terms per locale are noted for the
reviewers outside the repository; native speakers approve them there.

- **Guards** (row I18n, 31eb878): `Translations_Test` holds every file to the template,
  the header and plural forms of its locale (compared number by number), every plural
  form translated and the placeholders, tags and mail tokens of each original;
  `translations.spec.js` installs Japanese and Russian beside German, the pages and
  screens without violations and the answer count in the one Japanese and three Russian
  forms; `npm run lint:po` (`msgfmt --check`) runs in the lint job, as WordPress's PO
  reader cannot see a string defined twice. Counter-checks: seven mutations of the PHP
  guard and three of the end-to-end guard red; a string defined twice green in PHP and
  a fatal error of `msgfmt` (the reason for the CI step).
- **Delivery**: the release archive built as `release.yml` builds it holds no `.po` and
  no `.wordpress-org/`, only `languages/easyq.pot`; `git archive` and Plugin Check
  leave `.wordpress-org/` out as before.
- **Readmes** (00ac97c): `README.md` names the testing phase, the release asset
  `easyq-<version>.zip` to upload (not GitHub's source archives, which lack `build/`),
  feedback through issues and security reports as `SECURITY.md` says, and the
  languages; `readme.txt` and its German translations name the languages and the
  results of the review of the blocks (F-324 to F-326, F-328, right to left), within
  10k (9,937 bytes). The changelog stays 1.0.0.

Closing run on 00ac97c, in a checkout that also held the uncommitted work of a parallel
session on the admin screens (WordPress 7.1.5, PHP 8.4): build, PHPCS, PHPStan (max),
ESLint, Markdown and `package.json` lint, `lint:po`, unit 102, end-to-end 185 with axe
and Plugin Check ("No errors found") green. PHP single site 1,236 (6 skipped) and
multisite 1,268 (1 skipped) with two failures, both in that parallel work and not in
these commits: `Categories_Screen_Test::test_menu_entry_needs_categories_in_use` and
`Docs_Test::test_void_elements_close_themselves` (`<meta>` in `class-q2a-guide.php`).
Not run: the suites on WordPress 6.7 with PHP 8.2 (the CI runs them). No new finding.

## State on 2026-12-11

`/big-review` over the whole matrix, one session (Opus 5.5), started from the workbench
session; part readers for the rows A, B–I, C–E, F–G, H–L, M–Q and the files they skipped.

- **Findings:** F-414 to F-466. Fixed with guard and counter-check, one commit each:
  F-414 to F-419, F-421 to F-424, F-426 to F-431, F-433, F-435 to F-441, F-459, F-461
  to F-466; F-458 left the list (documentation). Three follow-ups of own fixes were caught by
  existing guards and fixed (comment of F-438, the method name of F-439, a query per
  favorite tag after F-422).
- **Open, should:** F-420 and F-425 wait for the owner's word (each changes what a test
  holds); F-432 (block options of the core counterparts) and F-434 (sortable columns) are
  not done in this round.
- **Open, low:** F-442 to F-457, F-460.
- **What did not run:** coverage per line, the `decisions` sample of `mutate.py`, the
  counter-check of all fix commits at once (each fix had its own),
  `tests/abuse/abuse.sh`, `tests/measure/measure.sh` (mandatory before the release),
  the mutation of ten Met lines of `docs/guidelines-checklist.md`, and the browser tests
  after the fixes. The round therefore does not count as complete (see "What counts as a
  round").
- **Full suites after the fixes:** unit 170 OK (seed 1796992378); single site 1484, 6 skipped
  (seed 1796992944); multisite 1520, 1 skipped (seed 1796993061). The first full run (seeds
  1796992382, 1796992501) found a query per favorite tag after F-422, fixed in a follow-up.
- **Release gate:** no blocker open; the open cells of the rows A, B, F, G and I are those
  under "Open cells" in `docs/findings.md`; `languages/easyq.pot` is not regenerated after
  the changed strings (help, F-435, F-463, F-464): `npm run i18n:pot` before the release.

## Removals of 1.1.0 on 2026-12-11

On the owner's rule of 2026-12-11 (decision 92 of the feature mapping) six features left
the plugin, one commit each, each with a guard in `Removed_Features_Test` and a red
counter-check: the limits and blocked addresses on core's login and registration, the
rewritten new-user emails of core, the newsletter, the own sender address, the feedback
form and the avatar upload. Schema version 5 removes what sites stored for them
(`Installer_Test`).

- **Matrix:** row I (Uploads) has no input left; its cells lapse until a feature takes
  files again. Row K holds the daily IP clean-up and the clearing of the removed newsletter
  event; row J lost the newsletter, the feedback and the new-user emails, row B the
  feedback form and the file field of the account form.
- **Findings:** F-447 and F-449 left with their feature (`docs/findings.md`, "Left with
  their feature"); F-420 and F-425 are fixed on the owner's word of the same day.
- **Not done:** the readme entry of 1.1.0 waits for the version (the release rules of
  `Docs_Test` start the changelog with the current version).

## Cross-cutting standards

| Standard | Held by | Not covered |
| --- | --- | --- |
| WordPress Coding Standards, escaping, nonces, prepared SQL | PHPCS in the CI | Whether the escaping fits the context; whether a nonce is also a permission check |
| Types | PHPStan at level max, without a baseline | Values that arrive at run time with another type |
| WordPress.org guidelines | Plugin Check, `docs/guidelines-checklist.md` | The manual review of the plugin team |
| WCAG 2.2 AA | axe on the pages of the end-to-end tests | What axe cannot see: order of focus, names that make sense, announcements after an action without reload; a walk with a screen reader |
| Privacy | No outgoing request in `includes/`; `Personal_Data_Test`, `IP_Retention_Test`, `Policy_Text_Test` | Whether the suggested policy text names every stored value |
| Documents match the code | `Docs_Test` | Sentences; it checks names, routes, hooks and paths |
| Lines no test runs | Coverage in the CI, as a report only | Lines that run without being checked; see F-2 |

## Release gate

Version 1.0.0 is not released while one of these holds:

1. A finding classed **blocker** is open, or an open suspicion whose worst plausible
   outcome is a blocker (`docs/findings.md`, "Open suspicions").
2. A cell of the columns Identity, Value or Error path is `open` in the rows A, B, F,
   G or I.
3. A cell that applies has never been looked at by a review: `open` is allowed
   elsewhere at the release, but only as a decision that is written down with its
   reason in `docs/findings.md`.

A finding is a **blocker** when it lets someone read or change what their role does
not allow; when it runs foreign script or SQL; when it loses or damages data; when
it is a fatal error or a PHP message on a supported version of WordPress or PHP;
when it keeps someone from finishing a task with the keyboard or a screen reader;
when it breaks a promise of the readme (no external requests, no tracking, data
removed on request); or when it would fail the review of WordPress.org. Everything
else is **should** (fixed before the release unless deferred with a reason) or
**low**.

## When another round is needed

- After every phase of `docs/feature-mapping.md`: the rows the phase touched.
- After a finding a guard should have seen: every cell that guard carries.
- Before the release: the whole matrix, then a cross-check in a fresh context that
  does not get the reasons of the review and tries to refute the ✓ cells first.

### What counts as a round

Only a review that looked can report that it found nothing (decided on 2026-11-16):

- **Only a run over the whole matrix**: `/big-review` without rows as argument, or a
  cross-check. A run over chosen rows reads those rows, not the others, so it counts
  neither for nor against the release. The first round of 2026-11-14 ran over A, B,
  F, G and I and reported no open finding; the other twelve rows carried eight
  blockers (F-56 to F-63). The two rounds of 2026-11-14 and 2026-11-15 were both
  run over chosen rows. The first run over the whole matrix began on 2026-11-17 (see
  "State on 2026-11-18").
- **Only a complete run.** If a mandatory part did not run (a tool of
  `/big-review` step 1, the multisite suite, the browser tests, coverage, a part
  auditor of the cross-check), because a permission, the time or the usage limit
  stopped it, the round counts once that part has been made up. The report names it
  under "What did not run", with the reason.
- **A state per row in every report**: checked (with the evidence) or not. "No
  finding" holds only for the rows the report lists as checked.
- **A suspicion that could not be reproduced is not "no finding".** It is classed by
  its worst plausible outcome, not by the failed attempt, and stays under "Open
  suspicions" in `docs/findings.md` until it is reproduced or its opposite measured.
  It counts in the release gate like a finding of its class.
- **Every report names the model of each session** that took part, read from the
  session, not assumed.

### When the reviews have settled

The owner decided on 2026-11-17: rounds and fixes go on until the reviews have
settled, and only then does work go on with phase 9 (translation and release) and
phase 10 (extensions). New phases bring new code and new rows, and translations and
screenshots made before the fixes would be made twice.

**Changed by the owner on 2026-11-19**, after the first complete round took three
days: before phase 9 the findings of class should in the behavior are fixed, and
tests are added where losing a line would touch rights, data or privacy; the other
missing tests and the low findings are deferred until after the release
(`docs/findings.md`, "Deferred"). Then one `/cross-check-review` in a fresh context
closes the reviews: without a finding of class blocker, work goes on with phase 9;
what it finds of class should is fixed or deferred with a reason. The rule of two
rounds in a row below applies again after phase 10.

- **Settled means two rounds in a row without a finding of class should or blocker
  in old code.** A round is a run as defined above: over the whole matrix and
  complete. One round without such a finding can be luck, and a round nearly always
  finds something; two in a row cannot be luck.
- **Old code** is code that has been through a round over its row unchanged: the
  finding names the commit since which the place is unchanged. A finding in code a
  fix of the last round wrote is a gap of that fix: it is fixed like any other, but
  it neither resets the count nor keeps it going, or the rounds would never end,
  since every fix writes new code.
- **An open suspicion of class should or blocker** in old code counts like a
  finding until it is reproduced or refuted.
- **Low findings** are entered and fixed or decided like any other, and do not
  reset the count.
- **The rounds alternate**: a `/big-review` that fixes, then a `/cross-check-review`
  in a fresh context, which does not know the reasons of the review and finds other
  things. Every report ends with the count: how many rounds in a row now stand
  without a finding of class should or blocker in old code.

A review never reports "no errors". It reports the state of the release gate and
every cell that is not ✓.
