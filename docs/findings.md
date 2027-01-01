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

The next free number is F-553.

## Open

One list, in the order to work it off: blockers first, then should, then low; within a
class a finding comes before the one that builds on it (same file, same guard, same
rule), and each names what it waits on.

| No. | Class | Finding | Cell | Trigger, since | Why no guard saw it |
| --- | --- | --- | --- | --- | --- |
| F-542 | should | Everyone who may post can send `format: html` to `POST /questions`, to the answers of a question or when editing (`includes/rest/class-post-input.php`, argument `format` without a permission), a visitor too where visitors may post. Questions and answers then pass core's filter for posts (`Content_Renderer::kses()`), which keeps the `style` attribute with `position`, `top`, `left`, `z-index` and `opacity` (`wp-includes/kses.php`, `safecss_filter_attr()`) and `img`, `audio` and `video` with foreign addresses: a post can lay a layer over the question page, and the browser of every reader calls a foreign host, against the promise of no external requests. The forms send no format, so only a hand-made request does it today. Core gives this filter to contributors, whose posts an editor publishes. | A × Abuse, E × Value | Nothing; since 1.0.0. Review of 2027-01-01 | F-60 and F-205 decided that posts are filtered as core filters posts; no guard asks who may send HTML or which styles and media the filter keeps. |
| F-543 | should | The edit form of a post prints the fields other plugins add (`Forms`, action `easyq_{type}_form`, F-440), and `easyq_{type}_errors` checks an edit, but `Form_Handler::EXTENSIBLE` names only `ask`, `answer` and `comment`: the added field of the edit form never reaches the request. A captcha plugin that requires its field refuses every edit made through the form. | B × Form, P × Value | Nothing; since F-440. Review of 2027-01-01 | `Form_Handler_Test` checks that the edit form has the field and that the REST route runs the filter, not that the form hands the field on. |
| F-544 | should | The address of an answer or comment is the question page with an anchor (`URLs::post()`), without the page of the answers and without opening the comments shown shortened: with more answers than `page_size_q_as`, or more comments than `show_fewer_cs_from`, the links in every notification email, in the activity lists and in the search lead to page 1, where the anchor does not exist. Question2Answer resolves `?show=` to the page and the comment list (`qa-include/pages/question.php`). | C × State, J × State | Nothing; since 1.0.0. Review of 2027-01-01 | The tests of the emails and lists use questions with few answers. |
| F-545 | should | Users await approval (`moderate_users`) only when core's form of a single site registered them: `User_Status` hangs on `register_new_user` alone. A sign-up of a network (`wpmu_activate_user`) and an account another plugin creates through `wp_insert_user()` are never marked, post without moderation, and the view of users awaiting approval stays empty. `Registration` handles the network path, `User_Status` does not. | B × Multisite, F × State | Nothing; since 1.0.0. Review of 2027-01-01 | The tests of the approval register through `register_new_user()`. |
| F-546 | should | `docs/feature-mapping.md` promises two things the code does not have: an optional Akismet check (row Akismet, and the row about external requests), and that users can hide themselves from the user lists (row Public profile). No filter lets a spam plugin send a post to moderation instead of refusing it (`Permissions::moderation_reason()`). | G × Guidelines | Nothing; since 1.0.0. Review of 2027-01-01 | `Docs_Test` holds paths, classes, routes and hooks of the documents, not sentences about features. |
| F-547 | should | Below 782 pixels the posts screen keeps the author column beside the post, 55 pixels wide, so names break inside the word. Core hides that column in its comments list through rules bound to the table of comments (`wp-admin/css/list-tables.css`), which the table `easyq-posts` does not get; columns before the primary one are not hidden by the general rule. Seen in the browser at 375 pixels: comments list one column, posts list two. | F × Presentation | Nothing; since 1.0.0. Review of 2027-01-01 | The admin specs run at the desktop width. |
| F-548 | should | Each vote on an answer throws away every kept count (`Votes`, `Counts::invalidate()` ignores the names it is given) and rewrites two autoloaded options; the next page of a visitor counts again. F-363 in the ledger accepted the recount after a new post; votes are far more frequent, and a vote can only change `Counts::UNUPVOTED`, and only when the highest vote of the question crosses zero. | A × Frequency, A × Volume | Nothing; since F-353. Review of 2027-01-01 | The measurement of 2026-12-07 measured reading, not the writes between the pages. |
| F-549 | should | A page that gives a visitor the key cookie of the forms (`Visitor_Key::ensure()` in `Form_Handler::hidden_fields()`) is not kept out of page caches: `Router` defines `DONOTCACHEPAGE` for waiting and hidden questions and for the visitor cookie only. A cache that stores the page hands the next visitor a form bound to the key of the first, and posting without an account fails until the cache is emptied. Only where visitors may post; by reading, not seen with a cache plugin. | H × State, B × State | Nothing; since F-257. Review of 2027-01-01 | The tests of the forms run without a page cache. |
| F-550 | should | The date of a post says `edited` for every later change (`Post_Fields`, block `easyq/post-date`): retagged, moved to another category, closed, reopened, hidden, shown again, and for the author's own change seconds after posting. Question2Answer names the change and shows it only after five minutes, by another user, or for hiding and closing (`qa-include/app/format.php`); the activity lists already have the words (`Activity_Item`). | D × Presentation | Nothing; since 1.0.0. Review of 2027-01-01 | `Block_Settings_Test` holds the formats of the date, not the word for the kind of change. |
| F-523 | should | The header `List-Unsubscribe` of an email about a post leaves a site that sends with PHP `mail()`, the default of WordPress, in encoded words (`=?us-ascii?Q?<https://…?=`, folded). Measured on WordPress 7.2 with PHPMailer 7.2.0: with the mailer `mail` a value of a custom header longer than 47 characters is encoded, with `smtp` and `sendmail` only one longer than 982; the address with post and token is always longer than 47. RFC 2047 allows encoded words in unstructured text only and RFC 8058 expects the address between `<` and `>`, so a mail service may not show its unsubscribe button for these emails; the link in the text works. Which services decode the header is not measured. The plugin cannot write the header past PHPMailer, and how WordPress sends is the site's choice (an SMTP plugin sends it plain). On the owner's word of 2026-12-31 `README.md` says so under Requirements and `readme.txt` in the answer to what easyQ needs; stays open until a mail service is measured or core sends the header plain. | Mail × Guidelines | 2026-12-31, while writing the guard of F-498; since the header exists | No test read the header as a mail program reads it; the guard of F-498 decodes it before it compares. |
| F-551 | low | `Reopen` is offered on a question closed by its selected answer (`do_close_on_select`) and does nothing: `reopenable` in `Permissions::post_rules()` asks only whether the question is closed, `Post_Service::reopen()` returns it unchanged without a closing note, and the route reports success. Question2Answer has the same rule. | A × State | Nothing; since 1.0.0. Review of 2027-01-01 | `Post_Service_Test` reopens questions closed with a note or as a duplicate. |
| F-552 | low | A blocked user who becomes Moderator or higher, also through the WordPress role, cannot be unblocked: `User_Status::unblock()` returns for everyone who may not be blocked, and no screen offers it. The way out is to lower the level first, which no message says. | F × State | Nothing; since F-49. Review of 2027-01-01 | `User_Moderation_Test` holds that moderators cannot be blocked, not the order block first, level later. |
| F-403 | low | The text domain `easyq` and the link to translate.wordpress.org in `readme.txt` assume the slug `easyq` on WordPress.org, which derives the slug from the plugin name unless another one is asked for at the submission; with another slug the language packs would not load. Nothing to change in the code: a note for the submission, which the owner does. | Delivery | Review of 2026-12-09 | Outside the code. |

F-403 is from the review of 2026-12-09 on commit 1fd07c7. On the owner's word of 2026-12-13 the
submission asks for the slug `easyq`.

## Open suspicions

Each is classed by its worst plausible outcome and counts in the release gate like a
finding of its class.

| Class | Suspicion | Worst plausible outcome | Reproducing needs |
| --- | --- | --- | --- |

None. The suspicion F-523 was reproduced on 2026-12-31 and is a finding now. The race of `Counts::get()` (read 2026-12-09) was reproduced and fixed on 2026-12-10. The race of `Post_Service::select_answer()` became F-312 and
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
| F-223 | should | With `ip_anonymize` every limit per IP holds for the whole /24 (or /64): flags and questions of one address count for every neighbour; until 1.1.0 also failed logins and registrations, which easyQ no longer limits (decision 92 of `docs/feature-mapping.md`). The help of the setting (`includes/settings/class-fields.php:1075`) does not say so. Bears on F-112 (Kept): its reason names the sharing as wanted, not the lock-out of others. | Follows from F-112 (kept): who shortens addresses shares the limits of a network; counting apart would store the full address again, if only hashed. The help of the setting says so now. | 2026-11-20 |
| F-234, part | low | Blocked IP addresses stay in the settings without a time limit, while the IP addresses of posts and limits are removed after the retention period. | Core keeps its list of disallowed comment keys (`disallowed_keys`) without a limit as well, and so does Question2Answer; the site owner keeps the list and removes an entry when it is no longer needed. | 2026-11-21 |
| F-198, part | should | The visibility check of the activity feed is held by no test. | A second net behind the activity query, which already leaves hidden posts out; no way reaches it. | 2026-11-20 |

## Deferred

| No. | Class | Finding | Why deferred | Comes back when |
| --- | --- | --- | --- | --- |

None since 2026-12-02: F-2 was done as the owner decided on 2026-12-01. The mutations stay a
tool of the reviews (`mutate.py`), outside the CI.

## Left with their feature

The owner decided on 2026-12-11: "Wir übernehmen keine Jobs die Wordpress selber steuert oder
für die der Admin ein Wordpress Plugin einsetzen muss" (easyQ takes over no job that WordPress
controls itself or for which the admin uses a WordPress plugin), and removed six features in
1.1.0 (decision 92 of `docs/feature-mapping.md`): the limits and blocked IP addresses on
core's login and registration, the rewritten new-user emails of core, the newsletter, the own
sender address, the feedback form and the avatar upload. Kept: the canonical link and the
structured data. Open findings of a removed feature leave this file without a fix:

| No. | Finding | Feature |
| --- | --- | --- |
| F-447 | The sender name of the newsletter was stored escaped and sent so. | Newsletter |
| F-449 | An unknown `do` of the newsletter form cancelled a running newsletter. | Newsletter |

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
  and the image is re-encoded; removing the allowed types turns a test red. The avatar
  upload left with 1.1.0 (decision 92); easyQ takes no uploads since.
- Tokens of the emails compared without `hash_equals()`, or one kind accepted for the
  other: the unsubscribe token and the confirmation token of a notification address
  (`Unsubscribe::token()`, `Unsubscribe::confirm_token()`) both use it, with different
  prefixes; the token of the newsletter left with 1.1.0.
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
