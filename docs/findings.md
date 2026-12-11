# Findings

Every finding of a review is entered here, whatever its weight, and keeps its number
for good. The rules of the reviews and the matrix the findings refer to are in
`docs/review.md`.

- **Open** findings carry their class (**blocker**, **should**, **low**; the criteria
  are in the release gate), the cell of the matrix, and why no guard saw them.
- A **fixed** finding leaves this file. Its commit names the number (`F-7`), the
  guard that holds it from now on, and the counter-check: the fix taken back, the
  guard seen red, the file restored. The history is `git log --grep='F-7'`.
- **Deferred** findings stay with the reason and with the condition that brings them
  back. A deferred finding is no free pass: the next review checks whether the
  reason still holds.
- **Open suspicions** could not be reproduced yet. Each is classed by its worst
  plausible outcome, not by the failed attempt, names what reproducing it needs, and
  counts in the release gate like a finding of its class until it is reproduced (then
  it becomes a finding) or its opposite is measured (then it is refuted).
- **Rejected** findings and **refuted suspicions** stay as well, so that the next
  review does not spend its time on them again. A suspicion is refuted only by a
  measurement or a reading that shows the opposite, never because an attempt to
  reproduce it failed.

The next free number is F-465.

## Open

One list, in the order to work it off: blockers first, then should, then low; within a
class a finding comes before the one that builds on it (same file, same guard, same
rule), and each names what it waits on. F-251 to F-297 are from the cross-check of
2026-11-22 on commit f935125 (`.claude/audit/2026-11-22/` of the environment holds the
measurements); related findings of its part auditors are merged into one row. On the
owner's word of 2026-11-19 the findings of class should in the behavior and the missing
tests of rights, data and privacy are fixed before phase 9; the others may be deferred
with a reason.

| No. | Class | Finding | Cell | Trigger, since | Why no guard saw it |
| --- | --- | --- | --- | --- | --- |
| F-416 | blocker | The stream of a followed user (`entity_type` U in `sharedevents` and `userevents`) survives Erase Personal Data and `wp_delete_user()`: followers keep seeing the anonymous posts as updates of that user, against the readme and the policy text. | N State, O State | Review of 2026-12-11, old (061621f, fae8b0c) | `User_Events_Test` reads columns ending in `user_id`; the stream names the user in `entity_id`. |
| F-417 | blocker | On a network the input of the sign-up form (profile fields, terms text and time, newsletter wish) stays in `wp_signups.meta` after activation, outside export, erasure and uninstall; core keeps the meta for good (`wpmu_activate_signup()`). | B Multisite, N | Review of 2026-12-11, old (d19c3e9, 919e4f0) | `Registration_Test` checks that the input arrives, not that it leaves. |
| F-418 | should | An uploaded avatar ignores core's `force_default` (Settings → Discussion shows the admin's photo for every default avatar) and gives comments of a type without avatar one (`get_avatar_data()`). | I Guidelines | Review of 2026-12-11, old | The tests asked for the avatar of a user only. |
| F-419 | should | The address of an uploaded avatar keeps the name of the uploaded file (`IMG_20261211_143502.png`), so a phone photo publishes when it was taken, against the docblock of `Avatar_Editor_Imagick` and `docs/rest-api.md`. | I Value | Review of 2026-12-11, old (63f8779e) | `Avatars_Test` read the profiles of the image, not its address. |
| F-420 | should | Profile fields are stored through `sanitize_text_field()`: `<3 &` becomes `&lt;3 &amp;`, `<word>` and `%ab` vanish without a word, and the growth past the length check is cut silently in `set_value()`. F-262 stores user text as typed. | B Value | Review of 2026-12-11, old (ee5f48c2) | No test read a stored profile value back. |
| F-421 | should | A profile field or a tag that is not UTF-8 is dropped with 200 (the stored value of the field is deleted) instead of refused, against F-234 part 10. | A Value | Review of 2026-12-11, old | The guard listed content, title and one message. |
| F-422 | should | Links of items name routes that are not theirs: a favorite links `self` to the question, favorites of a user, category or tag have none, an IP links `collection` to `/ips`, which does not exist. | A Guidelines | Review of 2026-12-11, old (796e4ed) | `REST_Schemas_Test` checks `self` on a list without favorites. |
| F-423 | should | `POST /posts/{id}/vote` refuses the own, hidden or queued post and voting turned off in the handler, not in its `permission_callback`, with codes of its own; `OPTIONS` offers the method to the author. | A Identity, A Error path | Review of 2026-12-11, old | `REST_Roles_Test` sweeps the permission callbacks as a visitor only. |
| F-425 | should | The titles of the feed keep typed tags; core strips them (`the_title_rss`). `Feeds_Test::test_builds_valid_rss` holds the deviation (`Fish & chips <script>`), so changing it needs the owner's word. | L Guidelines | Review of 2026-12-11, old | The test asserts the current behaviour. |
| F-426 | should | The search page strips everything that looks like a tag from the term (`?q=<section>` finds nothing); core, Question2Answer and the REST route keep it. | C Value | Review of 2026-12-11, old (065f2d8) | No test searched for a term with angle brackets. |
| F-427 | should | The excerpt of the related questions goes through `wp_trim_words()` on plain text and loses text in angle brackets (`a<b or x>y` → `ay`). | E Value | Review of 2026-12-11, new (9e463d7) | The test used plain words. |
| F-428 | should | A route of another plugin named `user_wall`, `user_questions`, `user_answers` or `user_activity` through `easyq_routes` takes the template slug of a profile section and replaces it. | C Guidelines | Review of 2026-12-11, new (f2d71fc) | `Routing_Test` checked the names of easyQ's routes, not the template slugs they make. |
| F-429 | should | A Q&A link of the Navigation block turned into a submenu loses the update of its address and `aria-current`; core marks submenus as links. | C Guidelines, C Presentation | Review of 2026-12-11, old (1d54425) | `Navigation_Test` renders `core/navigation-link` only. |
| F-430 | should | A tag with a censored word is shown with stars but links to the tag page, which shows the word in heading, title and address; Question2Answer leaves such tags out of lists. | E Value | Review of 2026-12-11, old (d620d5c) | The censoring tests look at post text. |
| F-431 | should | The category dropdown lands on `/?easyq_route=category&easyq_arg=…`, a second address of the page with 200 and no canonical; core redirects such addresses (`redirect_canonical()`). | C Guidelines, D Guidelines | Review of 2026-12-11, old (ff7392f) | No test followed the dropdown. |
| F-432 | should | Blocks lack options of their core counterpart: Breadcrumbs (`separator`, `showHomeItem`, `showCurrentItem`), post-author (`linkTarget`, `byline`), post-date (`isLink`), post-excerpt (`moreText`), page-title (`showPrefix`). | D Guidelines | Review of 2026-12-11, old | `Block_Supports_Test` compares supports, not attributes. |
| F-433 | should | The dashboard and its widget show a moderator of one category the queue of the whole site, while menu and list say 0; Question2Answer hides it (`app/admin.php`). | F Identity | Review of 2026-12-11, old | The dashboard tests use moderators of the whole site. |
| F-434 | should | None of the four list tables has sortable columns, unlike their core counterparts (`get_sortable_columns()`). | F Guidelines | Review of 2026-12-11, old | `Admin_Design_Test` does not compare columns with core. |
| F-435 | should | The help of the Feeds tab says at most 100 items; the setting stores at most 50. | F Docs | Review of 2026-12-11, new (0c7aba4) | `Help_Test` checks labels, not numbers. |
| F-436 | should | The help of the email templates names `###TITLE###`, which no template knows. | G Docs | Review of 2026-12-11, new (0c7aba4) | `Help_Test` checks labels, not placeholders. |
| F-437 | should | Several screens print a second nonce field with the ID `_wpnonce` (Tools six times, template edit, category and user-field edit, both lists, newsletter tab); core gives the second its own name (`edit-tags.php`). | F Guidelines, F Presentation | Review of 2026-12-11, old | The checklist row names a guard that checks styles only. |
| F-438 | should | The data export hands plain text of posts and messages raw to core, which renders it through `wp_kses( …, 'personal_data_export' )`: `<section>` and text in angle brackets vanish from the export. | N Value | Review of 2026-12-11, old | F-262 fixed titles, names and the extra field only. |
| F-439 | should | `easyq_profile_fields` and `easyq_profile_errors` do not run on the profile screen (`Profile_Screen::save()`) and the registration, so a check of another plugin is passed there. | P Identity, P Abuse | Review of 2026-12-11, new (f2d71fc) | `Users_REST_Test` sends through the REST API only. |
| F-440 | should | `easyq_{type}_errors` do not run when a post is edited, and `docs/hooks.md` says core has no check on edits; core has `wp_update_comment_data` returning `WP_Error`, Question2Answer filters edits too. | P Guidelines | Review of 2026-12-11, old (cd53111) | `Form_Handler_Test` sends the hook on new posts. |
| F-441 | low | `Visitor_Key::bind()` binds every `easyq_` nonce to the key cookie, also the registration and the forms sent without the key (`UNBOUND`): a key set between showing and sending refuses them as expired. | B State | Review of 2026-12-11, old (c1468a15) | `Visitor_Key_Test` checks the forms of the Q&A pages. |
| F-442 | low | `POST /ips/{ip}/hide-all` leaves the queued posts of the address waiting; Question2Answer hides them too (`qa_db_get_ip_visible_postids()`). | A State | Review of 2026-12-11, old | The test asserts that queued posts stay queued. |
| F-443 | low | Question2Answer's "Hide all posts" of a blocked user (`pages/user-profile.php`, `dohideall`) has no route and no button. | Mapping | Review of 2026-12-11, old | The mapping compared options, not buttons. |
| F-444 | low | An empty category list prints nothing; core's Categories block says "No categories". | D Guidelines | Review of 2026-12-11, new (0777cc5) | No test rendered the block without categories. |
| F-445 | low | The category dropdown drops `sort`, which the category links keep, against the comment in the code. | C Value | Review of 2026-12-11, new (a04f28a) | The test checks the links. |
| F-446 | low | `Mailer::deliver()` decodes the whole subject: a placeholder with `&amp;` typed by a user reaches the subject as `&`. | J Value | Review of 2026-12-11, old | The tests decode site and display names, which core stores with entities. |
| F-447 | low | The sender name of the newsletter is stored escaped and sent so (`Tips & Tricks &lt;3`); with no name set and a site name with `<`, `wp_mail()` refuses every newsletter and the run counts the recipients as done. | J Value, J Error path | Review of 2026-12-11, old | No test used a name with markup. |
| F-448 | low | The Points and User Titles screens have no fingerprint of what was loaded (F-169 covered the settings tabs), so a stale tab silently drops a title. | G Concurrency | Review of 2026-12-11, old | `Settings_Test` covers the tabs of the settings screen. |
| F-449 | low | An unknown `do` of the newsletter form cancels a running newsletter and reports "The test email was sent to you." | G Form, F Error path | Review of 2026-12-11, old | The tests send the known buttons. |
| F-450 | low | The notice of the bulk actions of the users list is hooked on every admin screen and can be shown by a link ("42 users blocked." on the dashboard). | F Guidelines | Review of 2026-12-11, old | `Users_Screen_Test` checks the users screen. |
| F-451 | low | The search subtitle of the posts screen lacks the `<strong>` that core and the other lists of easyQ use. | F Presentation | Review of 2026-12-11, old | The test checks the words. |
| F-452 | low | The bulk delete of user fields asks to confirm fields deleted meanwhile; the categories screen guards this. | F State | Review of 2026-12-11, new (F-334) | No test deleted a field between the two steps. |
| F-453 | low | One block word of about 20,000 characters or one IP rule of about 5,000 makes PCRE fail: a warning on every check and nothing is blocked; the `// Not covered` of `Text::block_words_match_all()` says it cannot happen. | G Value | Review of 2026-12-11, old | The settings take any length. |
| F-454 | low | The tool "refill events" (part of `--all`) empties both stream tables and loses events no post keeps; Question2Answer does not empty them. | M State | Review of 2026-12-11, old | `Updates_Test` compares with what the posts hold. |
| F-455 | low | `wp easyq recalc --all <tool>` says "Name the tools to run, or use --all.", which does not say what is wrong. | M Error path | Review of 2026-12-11, old | `CLI_Command_Test` asserts this message. |
| F-456 | low | `docs/data.md` lacks six options (`easyq_tools_run`, `easyq_newsletter_run`, `easyq_db_upgrade_failed`, `easyq_updates_threshold`, `easyq_sites`, `easyq_deleted_sites_swept`) and the streams of users. | O Docs | Review of 2026-12-11, old | `Docs_Test` checks a fixed list of constants. |
| F-457 | low | The changelog of 1.0.2 lacks the hook `easyq_search_questions` and several fixes. | Delivery | Review of 2026-12-11, new (b877343) | Nothing compares the changelog with the history. |
| F-458 | low | `docs/findings.md` named F-404 as the next free number while F-404 to F-413 were taken. | Docs | Review of 2026-12-11, new | Nothing compares the number with the history. |
| F-459 | should | `Limits::within()` runs the action when a lock is not free within 10 seconds, even with no request of the hour left: two slow requests (mail of a message, wall, feedback, upload) pass the limit together again (F-352). | B Identity | Review of 2026-12-11, new (ebe8f7c) | `Limits_Race_Test` holds the lock while it is free, not a lock that stays taken. |
| F-460 | low | The wall and the message boxes answer a page past the last with 200 and "Nothing posted yet.", where the lists of questions answer 404 as core does. | C Error path | Review of 2026-12-11, old | `Page_State_Test` measures the lists of questions only. |
| F-461 | should | `Forms::field()` writes `rows="8"` and adds the `rows` it is given: the textarea of the wall and of the message form has the attribute twice, invalid HTML, and their rows do not apply. | D Presentation | Review of 2026-12-11, old | No test reads the attributes of a rendered field twice. |
| F-462 | should | `Templates::require_login()` names `auth_redirect()` as its model but sends no `nocache_headers()`, so a cache may keep the redirect of a visitor. | C Guidelines | Review of 2026-12-11, old | `Frontend_Page_Paths_Test` reads the target of the redirect, not its headers. |
| F-463 | should | `easyq/user-avatar` without a link prints `alt=""`, where `core/avatar` always names the user ("%s Avatar"). | D Guidelines | Review of 2026-12-11, old | `User_Blocks_Test` compares the classes of the markup, not the alternative text. |
| F-464 | should | Translated parts are joined with spaces: "(solved)" after the number of answers, "(ranked #%s)" after the points; a language cannot change the order. | E Guidelines | Review of 2026-12-11, old | PHPCS sees one string per call, not two joined. |
| F-403 | low | The text domain `easyq` and the link to translate.wordpress.org in `readme.txt` assume the slug `easyq` on WordPress.org, which derives the slug from the plugin name unless another one is asked for at the submission; with another slug the language packs would not load. Nothing to change in the code: a note for the submission, which the owner does. | Delivery | Review of 2026-12-09 | Outside the code. |

F-382 to F-403 are from the review of 2026-12-09 on commit 1fd07c7, which laid easyQ next to Question2Answer page by page, option by option and widget by widget, and the blocks next to their core counterparts; the cell "Mapping" names the section of `docs/feature-mapping.md` a missing feature belongs to.

F-353 to F-364 are from the first measurement of a large site (2026-12-06 and 2026-12-07). F-371 (low, Q × Performance) came from the measurement of 2026-12-07 afternoon: the count of unselected questions (`Counts::UNSELECTED`) read all 1,200,001 posts in 2.45 s, because answers and comments carry `selected_child_id` NULL too and the index `selected_child_id` does not narrow by type; the ledger row of F-363 had been written from the number of questions. On the owner's word the index `type_selected_child_id (type,selected_child_id,closed_by_id,created)` came with version 4 of the schema; with `closed_by_id` in it the count reads the index alone (131,368 index rows, 0.11 s), without it the optimizer still read the whole table. The old index stays for the selected answers of a user (`Points`), and no index is the start of another (`Schema_Test`). `Unselected_Count_Test` holds the plan (EXPLAIN), the rows read, the columns and the upgrade from 1.0.0; counter-check 5/5 red on both suites, 2/2 in the unit suite. No guard saw it because the measurement charged the count to whichever request came first; `tests/measure/fill.php` now stores the counts as a running site has them. The same measurement found F-372: core's query of the users of a role behind the special users read 80,236 rows, over its kept limit of 51,000; on the owner's word it stands in the ledger and `kept.tsv` keeps it up to 100,000 rows. F-373 (low, B × Performance) came from the E2E run after F-371: the previews of a question list in the block editor asked the REST API for the same question 17 times and for its author 11 times at once, because `useEasyQ()` kept an answer only once it had arrived and every block of the list item asked for itself; the title waited behind the others (53 requests for all blocks, the title after 2.1 s, after 7.2 s on a server with Xdebug, which turned `editor.spec.js` red). The requests on their way are now shared and the answers kept (21 requests, every path once, the title after 1.9 s). `editor.spec.js` holds it: no REST path of easyQ is asked twice, also not by a list inserted later; counter-check 2/2 red (`mutate.py`, E2E). No guard saw it because the E2E run waited for the preview, not for the number of requests behind it. F-374 (low, test × Guidelines), from the CI of f2bb93e: two guards of 2026-12-05 and 2026-12-07 were red only on the versions the local runs do not cover. `Comment_Claim_Test` read three comments that compare with core functions newer than the minimum version (`wp_print_speculation_rules()` 6.8, `wp_is_valid_utf8()` 6.9, `WP_AI_Client_Cache::clear()` 7.0) and found them missing on WordPress 6.7; such a name now counts only while the running core is older than the version written next to it in `NEWER_CORE`, is checked from then on, and must be newer than the minimum and still stand in a comment. `Core_Structure_Test` called `ReflectionProperty::setAccessible()`, which has no effect since PHP 8.1 and is deprecated in 8.5, so PHPUnit turned the notice into an error; the call is gone. Counter-check: the CI jobs on WordPress 6.7 and PHP 8.5 that were red. No guard saw it because the local runs use the latest WordPress on PHP 8.4. F-375 to F-379 came from adapting easyQ to WordPress 7.2 (2026-12-08). F-375 (low, test × Guidelines): from 7.2 on `wp_kses()` parses with the HTML API (core filter `wp_kses_force_legacy_parser` false) and drops the text inside a removed `<script>` as well, and `wp_admin_notice()` writes `&` in a link as `&#38;`; five tests expected the text of the legacy parser, `Categories_Screen_Test` one spelling of the ampersand. The tests now ask core which parser runs (`Test_Case::kept_script_text()`) and read the link through `WP_HTML_Tag_Processor`, so they hold the same on 6.7 and 7.2; counter-check: the old expectations red on 7.2, the new ones green on both. F-376 (low, test × Accessibility): core's toggle control is a `switch` from 7.2 on, no longer a `checkbox`; `editor.spec.js` finds a toggle by either role. F-377 (should, B × Guidelines): core 7.2 gives its blocks new design tools (background image, size and gradient, minimum height and width, shadow, fit text, text align, heading and button colors); 35 blocks lacked the ones of their core counterpart, and `Block_Supports_Test`, which reads both sides from the running core, turned red. Each block now offers what its counterpart offers, with core's values. F-378 (should, B × Accessibility): from 7.2 on a core column no longer breaks long words for the boxes inside it (`word-break: normal`, only `overflow-wrap: break-word`), and a flex item stays as wide as its longest word; at 320 pixels a long tag stuck out of the tags page, the rows of the question list and the line under the title of a question (WCAG 1.4.10). The tags page stretches its items in a column that does not wrap (core layout `justifyContent: stretch`, `flexWrap: nowrap`), and the tags of a question stand on a line of their own, as Question2Answer lists them; `themes.spec.js` was red on 7.2 and is green in every theme; the related questions in Twenty Twenty-One stick out as core's Latest Posts block does there (F-380, ledger). F-379 (low, Docs × Guidelines): the readmes said "Tested up to: 7.1". No guard saw F-375 to F-379 before 7.2 came out: the guards read the running core, and that was 7.1. The second full E2E run of that day added to F-378 the user lists (a voter named `backvoter1796751788750` stuck out of the users page at 320 pixels in seven themes: the name stood in a flex column that did not stretch its items; now it does, also in the compact list) and found F-381 (low, test × Concurrency): five logins of `frontend.spec.js`, `in-place.spec.js` and `user-html.spec.js` typed into the form while core's `wp_attempt_focus()` (`wp-login.php`) focuses and selects the user name 200 ms after the load, so once the password replaced the user name. The tests now wait until core has focused the field. No guard saw it because the race needs a slow run. Before them the list was empty: none since 2026-12-05: F-336 was fixed on the owner's word. F-338 (should, F × Docs) came up while writing that help: the user titles screen and its help said that users from the level Expert on show their level instead of their title, which neither easyQ (`User_Titles::title()`) nor Question2Answer (`qa-include/pages/user-profile.php`) does; no guard compared the texts of the screens with the code. Both were fixed together; `Help_Test` now holds that every label the help quotes is one the plugin shows, and that the titles screen names no level. F-339 (should, F × Accessibility), from the CI of 66eb305: the row of a category with subcategories, which has no check box since F-334, left the check box cell empty, as core leaves it for a term it cannot delete (`WP_Terms_List_Table::column_cb()`); WordPress 6.7 renders that cell as a row header (`<th scope="row" class="check-column">`, later versions a `<td>`), so axe reported an empty table header on 6.7 only. The cell now says why it has no check box, for screen readers; `Categories_Screen_Test` holds it on every version, the E2E run with axe on 6.7 in CI. F-340 (should, F × Guidelines), from translating the help tabs: words with two meanings shared one msgid. The settings tab "Email" and the column "Email" of the email templates, both meaning emails the site sends, were translated as the address of core's users list (pl_PL "Adres email", zh_CN "邮箱"); the views "Awaiting approval" and "Blocked" of the users list shared the words of the status of one user, so inflecting languages named a list of users in the singular; "Title" of the user titles shared the title of a post (ru_RU "Звание" on the field for the title of a question). Core gives such a word a context, `_x( 'General', 'settings screen' )` (`wp-admin/menu.php`), `_x( 'Pending', 'post status' )` (`wp-includes/post.php`), `_x( 'Title', 'column name' )` (`wp-admin/includes/class-wp-posts-list-table.php`); easyQ does the same for these five, and only these: the other words used in two places mean the same in both. No guard read the template for one msgid in two meanings; `Translation_Contexts_Test` now holds the context of each, and all twelve translations carry the new entries.

## Open suspicions

Each is classed by its worst plausible outcome and counts in the release gate like a
finding of its class.

| Class | Suspicion | Worst plausible outcome | Reproducing needs |
| --- | --- | --- | --- |

None. The race of `Counts::get()` (read 2026-12-09) was reproduced and fixed on 2026-12-10. The race of `Post_Service::select_answer()` became F-312 and
was fixed on 2026-12-02.

The other suspicions of 2026-11-21 were measured by the cross-check of 2026-11-22: the
cross-site visitor post became F-257, the network sign-up F-254, `aria-busy` F-264, the
large network F-260 (deactivation refuted), the count of waiting posts F-292 (frontend
refuted), the deleted network user F-259 (rights part refuted, see F-261), the lock of
the tools F-287, two erasures at once F-252, the full quota F-291; the sitemap of
another site, right to left and `withSyncEvent()` are refuted (see "Refuted
suspicions").

## Open cells

The cells of `docs/review.md` that stayed `open` after the round of 2026-11-17, or that
the gate listed, with the owner's decision of 2026-12-01 (all proposals taken) and what
holds them since (gate 3).

| Cell | What was looked at | Decision and what holds it |
| --- | --- | --- |
| E × Volume | Censoring plain text with 10,000 matches in 50,000 bytes took 0.08 s; it grows with the square of the length (500,000 bytes: 13 s), but posts are limited to 12,000 characters. | No finding. `Content_Renderer_Test::test_the_largest_post_full_of_block_words_is_censored_in_time` censors the largest post, plain and HTML, full of block words, under 2 s (counter-check: a quadratic step in the map of bytes, red). `partly`. |
| F × Form | Arrays in every query parameter of eight screens answer 200 without a message of easyQ; the only message (`s[]` on the posts screen) comes from core's `_admin_search_query()`, and core's own `edit.php?s[]=a` ends in a fatal error. | No finding; core does the same. Stays `partly`. |
| H × Form | Cookies as arrays, out of range, zero, negative, `%00` and `1e5` against a page and a route: 200, no message in `debug.log`. | No finding. `Cookies_IP_Test::test_a_cookie_of_another_shape_than_text_reads_as_no_cookie` (counter-check: the type check in `Cookies::get()` removed, red). `partly`. |
| L × Multisite | Measured on a network on 2026-11-22: sitemaps and feeds of each site list only their own content; a site with `blog_public=0` answers 404 for its sitemap, as core. | No finding. `Feeds_Test::test_each_site_of_a_network_lists_only_its_own_questions_in_feeds_and_sitemaps` (counter-check: tables by the network prefix, red). `partly`. |
| M × Multisite | Measured on a network on 2026-11-22: `wp easyq recalc --all --url=two` repaired site two and left the main site as it was. | No finding. `Tools_Test::test_a_tool_repairs_the_site_it_runs_on_and_no_other_site_of_the_network` runs the tool the command runs on the second site (same counter-check, red). `partly`. |
| N × Concurrency | Named by gate 3 of 2026-11-18; the cross-check of 2026-11-22 set it `partly` (`Concurrency_Test`). The race of `Post_Service::select_answer()`, an open suspicion of class low until 2026-12-02, became F-312 and was fixed. | No finding left. `Concurrency_Test::test_two_selections_at_once_leave_the_points_with_the_answer_that_stays` (counter-check: the condition of the UPDATE removed, red). Stays `partly`. |

## Ledger

Findings the owner decided not to fix because the fix would cost more than it brings,
each with the reason and the date of the owner's word. Claude proposes candidates,
nothing moves here without the owner.

| No. | Class | Finding | Why not fixed | Owner's word |
| --- | --- | --- | --- | --- |
| F-380 | low | At 320 pixels in Twenty Twenty-One the title of a related question that is one long word sticks out of the page (right edge at 902 pixels). The block renders the markup of `core/latest-posts`, the theme sets that title `display: inline-block` (`.wp-block-latest-posts > li > a`), and from WordPress 7.2 on the core column around it no longer breaks the word. Core's own Latest Posts block shows the same title the same way (measured 2026-12-08). | The block renders as its core counterpart does and the theme decides how it looks; other markup would take the theme's style from the title in every theme. Not a list of themes: `themes.spec.js` renders core's Latest Posts block with the same word in each theme first and lets the title stick out only where core's does, and only as far; where core's breaks, easyQ's must. If core or the theme changes, the test asks the same of easyQ at once. | 2026-12-08 |
| F-372 | low | Core's query behind the special users reads every user and each user's meta: `get_users( array( 'role__in' => … ) )` in `User_Query::special()` (the roles with a level of Expert or higher, administrator and editor by default) finds the role with `wp_usermeta.meta_value LIKE '%"administrator"%'`, which the optimizer reads along `user_login_key` with a lookup of the meta of every user: 80,236 rows for `page users sort=special (admin)` and 80,221 for `rest /users sort=special` with 20,000 members, over the limit of 51,000 that `tests/measure/kept.tsv` gave both. The order of the users does not change it (`orderby` `ID`: the same plan). Measured 2026-12-07 (`tests/measure/measure.sh again`), before and after F-371. | It is core's own query of a role, as core's users screen filters by role; easyQ adds no row to it. `tests/measure/kept.tsv` keeps both requests with a limit of 100,000 rows, a quarter over the measured cost, so a new outlier is a finding again (counter-check with 100,001 rows: two findings, exit 1). | 2026-12-07 |
| F-370 | low | Eight checks that no caller in the plugin reaches are run by no test: the fallback for a missing template in `Email_Templates_Screen::render_edit()`, the unknown key in `Settings_Screen::render_control()`, the unknown step in `Command::run()`, the empty batch of `recount_posts/answers` in `Tools`, a row without its key in `Post_Data`, the error of `prepare_item_for_response()` in the create callbacks of `Categories_Controller` and `User_Fields_Controller`, and the unknown category in the private count of `Activity_Query`. Found by the coverage of all three suites, 2026-12-07. | Each is a second net behind a check its callers make first, and most keep the type for the static analysis; removing them would trade a line no test runs for a cast. Each line says so (`// Not reachable`), and the coverage gate counts them as decided. | 2026-12-07 |
| F-362 | should | The search of the posts screen and of `GET /posts` reads every post: `title LIKE` and `content LIKE` over the whole table, 30 s on a site with 1,200,000 posts when the word is rare in one type of post. Measured 2026-12-07 (`tests/measure/measure.sh`). | The search behaves as core's (`WP_Query::parse_search()`), and the moderators must find hidden and waiting posts, which the word index of the search does not hold. | 2026-12-07 |
| F-363 | low | After each new post the next list of unanswered questions counts them again (`Counts::UNANSWERED`, `UNSELECTED`, `UNUPVOTED`), once, then kept. Measured 2026-12-07 with 200,000 questions: 543, 131,368 and 1,902 index rows, the longest 0.11 s (before F-371 the count of unselected questions read all 1,200,001 posts in 2.45 s). | Question2Answer counts them the same way after a post (`qa_db_unaqcount_update()`). | 2026-12-07 |
| F-315 | low | On WordPress 6.7, the buttons of a post that a form sent in place adds show the fill of the theme instead of its outline style until the page is loaded again: core gives every outline button a style of its own (`is-style-outline--N`, numbered by `wp_unique_id()`), and the router of 6.7 loads no styles of the next page. Measured on 6.7 and 7.1.5; the router loads them since Gutenberg's PR #70353 (June 2025, after WordPress 6.8). | The behavior of core's router on WordPress 6.7, which core's own blocks in a region of the router share; the router of 7.1 loads the styles, and the page loaded again has them. `in-place.spec.js` holds both: the outline on 7.1 and later, on older versions the fill until the reload and the outline after it. | 2026-12-03 |
| F-293 | low | An upgrade from schema 1 with duplicate names of user fields never finishes (`ADD UNIQUE KEY name` fails, retried hourly; Site Health does not say why). Cross-check 2026-11-22, commit f935125. | Schema 1 existed on development installs only; no released version has it, so no site that installs a release can reach the upgrade. | 2026-12-01 |
| F-196 | low | The branch of the censoring that skips separators in the map of bytes is held by no test. | The branch cannot be reached today: a match never holds a separator added for a block tag; the line says so (`// Not reachable today`). | 2026-11-20 |
| F-178 | low | Two tabs without the visitor cookie create two cookies, and the first anonymous post loses edit and selection rights. Question2Answer behaves the same. | Rare (two tabs before the first cookie), Question2Answer behaves the same, and the harm is the lost right to edit one anonymous post. | 2026-11-20 |
| F-205 | low | The store acts only on the submit of a form (F-138), because core removes `<form>` from the HTML of contributors; a plugin that lets `input` or `select` into the post filter brings `<form>` back (`wp_kses_allowed_html()`), and with it a form with directives in HTML of others. | Arises only when another plugin brings `<form>` back into the post filter of core; the regions of easyQ are protected on the server (F-137). | 2026-11-20 |
| F-147 | should | `X-WP-Total` and `X-WP-TotalPages` of `GET /questions?search=` change with the page asked (measured 3, 7, 8), while `docs/rest-api.md` promises the headers as core sends them. | A true total needs a count in the interface of every search provider; the search page of Question2Answer shows none. `docs/rest-api.md` says now that the headers of a search are a lower bound. | 2026-11-20 |
| F-223 | should | With `ip_anonymize` every limit per IP holds for the whole /24 (or /64): 20 failed logins from one address lock every neighbour out for the hour, also with the right password; likewise registrations, flags and questions. The help of the setting (`includes/settings/class-fields.php:1075`) does not say so. Bears on F-112 (Kept): its reason names the sharing as wanted, not the lock-out of others. | Follows from F-112 (kept): who shortens addresses shares the limits of a network; counting apart would store the full address again, if only hashed. The help of the setting says so now. | 2026-11-20 |
| F-234, part | low | Blocked IP addresses stay in the settings without a time limit, while the IP addresses of posts and limits are removed after the retention period. | Core keeps its list of disallowed comment keys (`disallowed_keys`) without a limit as well, and so does Question2Answer; the site owner keeps the list and removes an entry when it is no longer needed. | 2026-11-21 |
| F-198, part | should | The visibility check of the activity feed is held by no test. | A second net behind the activity query, which already leaves hidden posts out; no way reaches it. | 2026-11-20 |

## Deferred

| No. | Class | Finding | Why deferred | Comes back when |
| --- | --- | --- | --- | --- |

None since 2026-12-02: F-2 was done as the owner decided on 2026-12-01. The mutations stay a
tool of the reviews (`mutate.py`), outside the CI.

## Rejected

| No. | Finding | Why rejected |
| --- | --- | --- |
| F-112 | Without `ip_anonymize` each IPv6 address has its own limit, so a visitor with a /64 network has as many as they like. | Kept with the owner's word (2026-11-16): core and Question2Answer count exact addresses, and easyQ stays as close to core as it can; with `ip_anonymize` the addresses of a network share a limit already. |
| F-36, part | The whole `$_POST` is handed to four handlers of the admin screens. | Each handler reads the fields it needs one by one and checks their type, after the nonce and the capability; core's own handlers read `$_POST` directly. Handing over the unslashed copy changes no check; the other parts of F-36 are fixed with F-35. |

## Refuted suspicions

Read on 2026-11-14 in the rows A, B, F, G and I, with what was read:

- A lower role reaches the `load-` handler of a screen: core dies before the hook
  (`wp-admin/includes/menu.php`), and each handler checks `easyq_manage` itself.
- The form handler runs REST requests without the rights of the user: the internal
  request goes through the permission callbacks as the current user.
- Open redirect through the return address: `wp_validate_redirect()`
  (`Form_Handler_Test::test_does_not_return_to_other_sites`, mutation red).
- The registration saves fields without its nonce (REST, `user-new.php`, WP-CLI):
  `save()` stops without it (mutation red).
- An upload decides its type from the client: `wp_handle_upload()` checks the content
  and the image is re-encoded; removing the allowed types turns a test red.
- Tokens of the emails compared without `hash_equals()`, or one kind accepted for the
  other: both use it, with different prefixes.
- Messages, favorites and notices of other users: the user comes from the session in
  every query (mutations red).
- `options.php` saves the settings for a lower role: `option_page_capability_{group}`
  is set for every group (mutation red for the templates and the registry).
- SQL without `prepare()` or a `LIKE` without `esc_like()` in the services behind the
  routes: none found.

Reproduced on 2026-11-15, of the suspicions the round of 2026-11-14 found by reading
(the others became F-42 to F-55):

- A minimum above its maximum (`min_len_q_title` over `max_len_q_title`,
  `min_num_q_tags` over `max_num_q_tags`) blocks asking: measured with 50 over 20 and
  5 over 2, a title of 50 characters and two tags pass. The validator takes the
  larger of the two for titles and caps the minimum of tags, as
  `qa-include/plugins/qa-filter-basic.php` does.
- The row-action nonce of the posts screen is not bound to the action: F-33 made it
  `easyq-post-{action}_{id}`.
- A huge hotness weight breaks the order: measured, it gives a float near 5e19, which
  the `float` column holds; the order follows the weights the site owner chose.
- Category levels below Expert are accepted on save although the form offers Expert
  and higher: Question2Answer accepts every level up to the editor's own as well and
  even offers Approved, and a category level only ever raises the level.
- Rate limits are read before and counted after the insert, so requests at the same
  moment pass together: so does `qa_user_limits_remaining()` with
  `qa_limits_increment()`, and core has no lock for comments either. It stays under
  A × Concurrency, `open`.

Measured on 2026-11-17, of the open suspicions of 2026-11-16 (the other two became
F-134 and F-135):

- A `data-wp-` directive in the answer of a visitor drives an action of the store: an
  answer with directives in six forms (init, submit in its own region, click in upper
  case, async, text, bind) leaves no `data-wp-` attribute on the page, sends no
  request and adds no favorite (`tests/e2e/user-html.spec.js`); with the directive
  strip of `Content_Renderer` taken out, the test fails. Other ways into the region
  were open and became F-137 and F-138.
- The tag feed with tags of the same name in two scripts: NFC, NFD, a Cyrillic `а` and
  an accent each make a tag of their own, and each feed lists exactly its question
  (measured with `curl` on the development instance).
- The question and user pickers of the editor with more than 100 entries: each finds
  the first of 106 by search (`tests/e2e/pickers.spec.js`); the category select did
  not and became F-135.

Read or measured on 2026-11-15 in the rows C, D, E, H and J to Q:

- WP-CLI help lines longer than 80 characters: WP-CLI wraps the synopsis itself; a
  line of 137 characters in the source came out at 79 in `wp help easyq`.
- Interactivity directives in user text of the lists: the lists print excerpts
  without HTML; only the block metadata part became F-104.
- A tag address loses `+` (`tag/c++`): the tag resolves as `c++`.
- Deleted users leave empty pages in the profile sitemap: the count follows the
  rows that are listed; no empty page came out.
- `Templates::require_login()` differs from `auth_redirect()`: read, it builds the
  same login address with the same return address.

Measured on 2026-11-22 by the cross-check, of the open suspicions of 2026-11-21:

- The sitemap or a feed of one site lists content of another site of the network:
  measured on a network, each site's sitemaps (`wp-sitemap-easyq-*`) and feeds list
  only its own questions, profiles and tags.
- Right to left was never measured: with `dir="rtl"` in Twenty Twenty-Five at 1280 and
  320 pixels on 13 pages, and in seven other themes, nothing overflows, the layout is
  mirrored, the arrows of the pagination flip with core's style, the breadcrumbs follow
  core's rules.
- Forms of the store go out twice once core removes its fallback for
  `preventDefault()`: core 7.1.5 still has it; with the module patched in the browser
  to defer every action without `withSyncEvent()`, every action wrote once, and the
  control run with every action deferred wrote twice. The guard gap is F-278.
- Moderators on a network block only as super administrators: a site administrator
  blocks (200) and is refused for an editor (403) on the multisite suite; what holds is
  F-261.
