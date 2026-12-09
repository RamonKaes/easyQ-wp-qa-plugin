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

The next free number is F-404.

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
| F-382 | should | `easyq/answer-form`, `easyq/comment-form` and the wall of `easyq/messages` print their own `id` next to `get_block_wrapper_attributes()` (`Forms::answer_form()`, `Forms::comment_form()`, `Messages_Render`), and all three declare `anchor`. Since WordPress 7.0 core prints the anchor as `id` from the wrapper (`wp-includes/block-supports/anchor.php`), so with an anchor set the element has two `id` attributes and the browser keeps the first: `#easyq-answer-form`, `#wall`, `aria-controls` of the Reply button and the state key the view script reads from `ref.id` no longer match. `easyq/question` and `easyq/comment-list` pass their `id` into the wrapper call. | D × Guidelines | Review of 2026-12-09; since core serializes the anchor on the server (7.0) | No test sets an anchor on a block that has an `id` of its own. |
| F-383 | should | `easyq/search`, `easyq/ask-box` and `easyq/user-avatar` declare `shadow` with `__experimentalSkipSerialization`, so core leaves the shadow to the render (`wp-includes/block-supports/shadow.php`), as `core/search` and `core/avatar` apply it themselves (`wp-includes/blocks/search.php`, `avatar.php`). The render of easyQ never reads `style.shadow`: the editor offers a control that changes nothing. | D × Guidelines | Review of 2026-12-09 | The guard of the supports compares `block.json` with core's, not what the render does with a support it took over. |
| F-384 | should | After a favorite is added or removed in place only the text of the button changes, without `speak()`, unlike a vote; after a notice is closed in place its wrapper, which holds the focused button, becomes `hidden`, so the focus is lost and nothing is said (WCAG 2.4.3, 4.1.3; `src/view/index.js`, `favorite`, `dismissNotice`). | D × Presentation | Review of 2026-12-09 | axe does not see focus after an action; the E2E tests of both actions check the state, not focus or the live region. |
| F-385 | low | `easyq/notices` uses one fixed router region and one fixed element `id`, but `block.json` allows it more than once: a second instance doubles the region, the `id` and the flash message. | D × State | Review of 2026-12-09 | No test renders the block twice. |
| F-386 | low | Editor previews differ from what is rendered and from core's: blocks with a heading level (`easyq/page-title` and others on the default placeholder of `src/editor/edit.js`) preview as a paragraph, where `core/query-title` renders the heading; the preview of `easyq/post-activity` formats dates with `toLocaleDateString()` instead of `@wordpress/date`; the preview of `easyq/user-navigation` carries real links; `placeholder` of `easyq/search` and `easyq/ask-box` and `isLink` of `easyq/post-title` lack `"role": "content"`, which their core counterparts have. | D × Guidelines | Review of 2026-12-09 | The editor tests check that every block previews without an error, not what the preview shows. |
| F-387 | low | `easyq/tags` counts all tags on every render (`Tags::popular()`), although the block only lists the first ones; `core/tag-cloud` reads through the cached `get_terms()`. | D × Volume | Review of 2026-12-09 | The measurement of the large site had no page with the tags block next to another list. |
| F-388 | should | The ask form checks no similar questions and suggests no example tags: `GET /questions/similar` and the settings `do_ask_check_qs`, `match_ask_check_qs`, `page_size_ask_check_qs`, `do_example_tags`, `match_example_tags` exist, but no form and no script calls the route. Question2Answer checks on change of the title and on load (`qa-include/pages/ask.php`); `docs/feature-mapping.md` lists both as ported. | Mapping, sections 4 and 5.8 | Review of 2026-12-09; since phase 4 | The tests hold the route; `Docs_Test` holds that every mapped option exists, not that a page uses it. |
| F-389 | should | The category of a question cannot be changed after it was asked: the edit form has no category field, and a user who may only retag or recategorize (`permit_retag_cat`) gets no form at all. The form handler and `PATCH /questions/{id}` accept `category`. Question2Answer shows category and tags to both (`qa-include/pages/question-post.php`, `qa_page_q_edit_q_form()`). | Mapping, sections 2 and 4 | Review of 2026-12-09 | The tests change the category through REST. |
| F-390 | should | An answer cannot be turned into a comment in the frontend: `POST /answers/{id}/convert` and the action `convert` of the form handler exist, no form sends them. Question2Answer offers it on the edit form of an answer (`qa_page_q_edit_a_form()`). | Mapping, sections 4 and 6 | Review of 2026-12-09 | The tests convert through REST. |
| F-391 | should | The event `search` of Question2Answer (`qa-include/pages/search.php`) is listed as ported in section 7 of the mapping, but `Events::HOOKS` has no such hook and nothing fires one. | Mapping, section 7; P | Review of 2026-12-09 | `Docs_Test` compares `docs/hooks.md` with the code, not the mapping with the hooks. |
| F-392 | should | Section 9 of the mapping lists the module `page` as "registration API for additional Q&A routes" and the module `filter` for "posts and profiles"; there is no hook to add a route, and no filter for the profile fields a user saves (`filter_profile` in `qa-include/plugins/qa-filter-basic.php`). | Mapping, section 9; P | Review of 2026-12-09 | Section 9 has no guard. |
| F-393 | should | `ask?cat=` does not preselect the category (`qa-include/pages/ask.php`), and `easyq/ask-box` does not pass the category of the page on as the widget does (`qa-include/plugins/qa-widget-ask-box.php`). | Mapping, section 4; C | Review of 2026-12-09 | No test asks from a category page. |
| F-394 | should | The edit forms have no "email me" field, which Question2Answer offers the author on the edit forms of a question, an answer and a comment (`qa-include/pages/question-post.php`); REST accepts `notify` from the author, and the comment above `Controller::check_edit()` says Question2Answer sets it only on a new post. | Mapping, section 4; B | Review of 2026-12-09 | The tests set `notify` on edit through REST. |
| F-395 | should | The lists of activity, answers and comments and the start list cannot be narrowed to a category, while Question2Answer reads the category from the path of each (`qa-include/pages/activity.php`, `answers.php`, `comments.php`, `default.php`) and its category navigation keeps the list; the feeds of easyQ do take the category. | Mapping, section 3; C | Review of 2026-12-09 | The route guard draws the routes from the plugin, not from Question2Answer. |
| F-396 | low | Wording of the mapping: `use_microdata` is marked ported, but there is no setting (JSON-LD is always printed, and the guide of the admin lists the option as dropped); the navigation options (`nav_*`), `show_a_c_links`, `caching_qlist_time`, `avatar_default_*`, `max_store_user_updates`, `max_copy_user_updates` and the options of the bundled plugins are not named in the mapping. | Mapping, section 5 | Review of 2026-12-09 | `Docs_Test` checks the options the mapping names, not that it names all of `tests/fixtures/q2a-options.php`. |
| F-397 | low | "Select as best answer" is shown on a hidden or waiting answer and the server refuses it; Question2Answer shows it only for a visible answer (`qa-include/pages/question-view.php`, `!$answer['hidden'] && !$answer['queued']`). | D × State | Review of 2026-12-09 | The rule test checks `answer_selectable` of the question, not the answer the button stands on. |
| F-398 | should | `easyq/tags` is a plain list: no size by popularity (`tag_cloud_size_popular`, `tag_cloud_font_size`, `tag_cloud_minimal_font_size` of `qa-plugin/tag-cloud-widget/`), and tags that hold a blocked word are listed. `readme.txt` and `README.md` promise "a tag cloud", while section 10 of the mapping still calls it a proposal. | Mapping, section 10; D | Review of 2026-12-09 | The readme guard checks versions and lengths, not features. |
| F-399 | should | `easyq/categories` against the category list of Question2Answer (`qa-include/plugins/qa-widget-category-list.php`, `qa_category_navigation()` in `qa-include/app/format.php`): no entry "All categories", the current category is not marked in the list (only in the dropdown; `wp_list_categories()` marks it with `current-cat` and `aria-current`), no mark on favorite categories, no description as `title`, and the links always open the question list of the category instead of keeping the list and sort of the page. | Mapping, section 4; D | Review of 2026-12-09 | The block tests check counts, hierarchy and the dropdown. |
| F-400 | low | `easyq/related-questions` renders nothing without a match, where the widget says "No related questions found" (`qa-include/plugins/qa-widget-related-qs.php`); and the number asked for is cut before the questions the viewer may not see are left out, so fewer can be listed. | D × State | Review of 2026-12-09 | The test of the block has no question the viewer may not see among the matches. |
| F-401 | low | `easyq/activity-count` shows the number of comments also when comments are off for questions and answers; the widget leaves the row out then (`qa-include/plugins/qa-widget-activity-count.php`). | D × State | Review of 2026-12-09 | The block test runs with the default settings. |
| F-402 | low | On uninstall with data removal the uploaded avatars stay in the Media Library and lose the meta that marks them (`Uninstaller::uninstall_site()`, on purpose, as the comment there says); the FAQ of `readme.txt` promises that the user data of easyQ is removed and does not name the images. | O × Guidelines | Review of 2026-12-09 | `Uninstall_Test` checks tables, options and meta. |
| F-403 | low | The text domain `easyq` and the link to translate.wordpress.org in `readme.txt` assume the slug `easyq` on WordPress.org, which derives the slug from the plugin name unless another one is asked for at the submission; with another slug the language packs would not load. Nothing to change in the code: a note for the submission, which the owner does. | Delivery | Review of 2026-12-09 | Outside the code. |

F-382 to F-403 are from the review of 2026-12-09 on commit 1fd07c7, which laid easyQ next to Question2Answer page by page, option by option and widget by widget, and the blocks next to their core counterparts; the cell "Mapping" names the section of `docs/feature-mapping.md` a missing feature belongs to.

F-353 to F-364 are from the first measurement of a large site (2026-12-06 and 2026-12-07). F-371 (low, Q × Performance) came from the measurement of 2026-12-07 afternoon: the count of unselected questions (`Counts::UNSELECTED`) read all 1,200,001 posts in 2.45 s, because answers and comments carry `selected_child_id` NULL too and the index `selected_child_id` does not narrow by type; the ledger row of F-363 had been written from the number of questions. On the owner's word the index `type_selected_child_id (type,selected_child_id,closed_by_id,created)` came with version 4 of the schema; with `closed_by_id` in it the count reads the index alone (131,368 index rows, 0.11 s), without it the optimizer still read the whole table. The old index stays for the selected answers of a user (`Points`), and no index is the start of another (`Schema_Test`). `Unselected_Count_Test` holds the plan (EXPLAIN), the rows read, the columns and the upgrade from 1.0.0; counter-check 5/5 red on both suites, 2/2 in the unit suite. No guard saw it because the measurement charged the count to whichever request came first; `tests/measure/fill.php` now stores the counts as a running site has them. The same measurement found F-372: core's query of the users of a role behind the special users read 80,236 rows, over its kept limit of 51,000; on the owner's word it stands in the ledger and `kept.tsv` keeps it up to 100,000 rows. F-373 (low, B × Performance) came from the E2E run after F-371: the previews of a question list in the block editor asked the REST API for the same question 17 times and for its author 11 times at once, because `useEasyQ()` kept an answer only once it had arrived and every block of the list item asked for itself; the title waited behind the others (53 requests for all blocks, the title after 2.1 s, after 7.2 s on a server with Xdebug, which turned `editor.spec.js` red). The requests on their way are now shared and the answers kept (21 requests, every path once, the title after 1.9 s). `editor.spec.js` holds it: no REST path of easyQ is asked twice, also not by a list inserted later; counter-check 2/2 red (`mutate.py`, E2E). No guard saw it because the E2E run waited for the preview, not for the number of requests behind it. F-374 (low, test × Guidelines), from the CI of f2bb93e: two guards of 2026-12-05 and 2026-12-07 were red only on the versions the local runs do not cover. `Comment_Claim_Test` read three comments that compare with core functions newer than the minimum version (`wp_print_speculation_rules()` 6.8, `wp_is_valid_utf8()` 6.9, `WP_AI_Client_Cache::clear()` 7.0) and found them missing on WordPress 6.7; such a name now counts only while the running core is older than the version written next to it in `NEWER_CORE`, is checked from then on, and must be newer than the minimum and still stand in a comment. `Core_Structure_Test` called `ReflectionProperty::setAccessible()`, which has no effect since PHP 8.1 and is deprecated in 8.5, so PHPUnit turned the notice into an error; the call is gone. Counter-check: the CI jobs on WordPress 6.7 and PHP 8.5 that were red. No guard saw it because the local runs use the latest WordPress on PHP 8.4. F-375 to F-379 came from adapting easyQ to WordPress 7.2 (2026-12-08). F-375 (low, test × Guidelines): from 7.2 on `wp_kses()` parses with the HTML API (core filter `wp_kses_force_legacy_parser` false) and drops the text inside a removed `<script>` as well, and `wp_admin_notice()` writes `&` in a link as `&#38;`; five tests expected the text of the legacy parser, `Categories_Screen_Test` one spelling of the ampersand. The tests now ask core which parser runs (`Test_Case::kept_script_text()`) and read the link through `WP_HTML_Tag_Processor`, so they hold the same on 6.7 and 7.2; counter-check: the old expectations red on 7.2, the new ones green on both. F-376 (low, test × Accessibility): core's toggle control is a `switch` from 7.2 on, no longer a `checkbox`; `editor.spec.js` finds a toggle by either role. F-377 (should, B × Guidelines): core 7.2 gives its blocks new design tools (background image, size and gradient, minimum height and width, shadow, fit text, text align, heading and button colors); 35 blocks lacked the ones of their core counterpart, and `Block_Supports_Test`, which reads both sides from the running core, turned red. Each block now offers what its counterpart offers, with core's values. F-378 (should, B × Accessibility): from 7.2 on a core column no longer breaks long words for the boxes inside it (`word-break: normal`, only `overflow-wrap: break-word`), and a flex item stays as wide as its longest word; at 320 pixels a long tag stuck out of the tags page, the rows of the question list and the line under the title of a question (WCAG 1.4.10). The tags page stretches its items in a column that does not wrap (core layout `justifyContent: stretch`, `flexWrap: nowrap`), and the tags of a question stand on a line of their own, as Question2Answer lists them; `themes.spec.js` was red on 7.2 and is green in every theme; the related questions in Twenty Twenty-One stick out as core's Latest Posts block does there (F-380, ledger). F-379 (low, Docs × Guidelines): the readmes said "Tested up to: 7.1". No guard saw F-375 to F-379 before 7.2 came out: the guards read the running core, and that was 7.1. The second full E2E run of that day added to F-378 the user lists (a voter named `backvoter1796751788750` stuck out of the users page at 320 pixels in seven themes: the name stood in a flex column that did not stretch its items; now it does, also in the compact list) and found F-381 (low, test × Concurrency): five logins of `frontend.spec.js`, `in-place.spec.js` and `user-html.spec.js` typed into the form while core's `wp_attempt_focus()` (`wp-login.php`) focuses and selects the user name 200 ms after the load, so once the password replaced the user name. The tests now wait until core has focused the field. No guard saw it because the race needs a slow run. Before them the list was empty: none since 2026-12-05: F-336 was fixed on the owner's word. F-338 (should, F × Docs) came up while writing that help: the user titles screen and its help said that users from the level Expert on show their level instead of their title, which neither easyQ (`User_Titles::title()`) nor Question2Answer (`qa-include/pages/user-profile.php`) does; no guard compared the texts of the screens with the code. Both were fixed together; `Help_Test` now holds that every label the help quotes is one the plugin shows, and that the titles screen names no level. F-339 (should, F × Accessibility), from the CI of 66eb305: the row of a category with subcategories, which has no check box since F-334, left the check box cell empty, as core leaves it for a term it cannot delete (`WP_Terms_List_Table::column_cb()`); WordPress 6.7 renders that cell as a row header (`<th scope="row" class="check-column">`, later versions a `<td>`), so axe reported an empty table header on 6.7 only. The cell now says why it has no check box, for screen readers; `Categories_Screen_Test` holds it on every version, the E2E run with axe on 6.7 in CI. F-340 (should, F × Guidelines), from translating the help tabs: words with two meanings shared one msgid. The settings tab "Email" and the column "Email" of the email templates, both meaning emails the site sends, were translated as the address of core's users list (pl_PL "Adres email", zh_CN "邮箱"); the views "Awaiting approval" and "Blocked" of the users list shared the words of the status of one user, so inflecting languages named a list of users in the singular; "Title" of the user titles shared the title of a post (ru_RU "Звание" on the field for the title of a question). Core gives such a word a context, `_x( 'General', 'settings screen' )` (`wp-admin/menu.php`), `_x( 'Pending', 'post status' )` (`wp-includes/post.php`), `_x( 'Title', 'column name' )` (`wp-admin/includes/class-wp-posts-list-table.php`); easyQ does the same for these five, and only these: the other words used in two places mean the same in both. No guard read the template for one msgid in two meanings; `Translation_Contexts_Test` now holds the context of each, and all twelve translations carry the new entries.

## Open suspicions

Each is classed by its worst plausible outcome and counts in the release gate like a
finding of its class.

| Class | Suspicion | Worst plausible outcome | Reproducing needs |
| --- | --- | --- | --- |
| low | `Counts::get()` reads an empty option, counts, and stores; a post added between the count and the write calls `Counts::invalidate()`, which finds nothing to remove, and the old number is stored (read 2026-12-09). | A count of the dashboard widget, the menu or a list is off by one until the next post. Core's `wp_count_posts()` has the same window with a persistent cache. | Two requests held apart at the count, as `Concurrency_Test` does. |

One since 2026-12-09. The race of `Post_Service::select_answer()` became F-312 and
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
