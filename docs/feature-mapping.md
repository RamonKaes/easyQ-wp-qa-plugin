# easyQ – Feature Mapping: Question2Answer 1.8.8 → WordPress

This document maps every feature, page, option, table and interface of
Question2Answer (Q2A) 1.8.8 to its target in WordPress. It is the binding basis for the
implementation; deviations are recorded here.

## Legend

| Code | Meaning |
| --- | --- |
| **P** | Ported – Q2A logic is carried over; target given |
| **WP** | Replaced by a WordPress core feature |
| **–** | Dropped; reason given |
| **N** | New – not in Q2A, added for WordPress conformance |
| **X** | Deferred to the extension selection at the end of the project |

---

## 0. Principles

1. **WordPress core guidelines, without exception.** WordPress Coding Standards (PHP,
   JS, HTML), Plugin Handbook, Block Editor Handbook, accessibility (WCAG 2.2 AA),
   internationalization, security best practices and the wordpress.org plugin
   guidelines. Every release passes the official Plugin Check tool without findings.
2. **No plugin CSS.** All styling comes from the active block theme. easyQ reuses core
   markup and class names (`wp-block-*`, `wp-element-button`, …), exposes block
   supports (color, typography, spacing, border, layout) and relies on `theme.json`
   presets. Layout is built with core blocks (Group, Row, Stack, Columns) in templates
   and patterns. The CSS that core generates from block supports and global styles is
   the only CSS on the page. Any unavoidable exception must be agreed on first and
   listed in section 12.
3. **Privacy by design and by default (GDPR).** No external requests without opt-in,
   minimal data, defined retention periods, opt-in for every non-essential email,
   full support for the WordPress privacy tools. Details in section 11.
4. **High compatibility.** No global state outside the plugin namespace, no
   overriding of core behaviour, everything extensible through documented hooks.
5. **Language.** All repository documentation and all code comments are written in
   English.

| Topic | Decision |
| --- | --- |
| Name / slug / text domain | easyQ / `easyq` / `easyq` |
| PHP namespace | `EasyQ\`; classes in `includes/` with WordPress file names (`class-*.php`) |
| Prefix for functions, options, hooks, meta | `easyq_` |
| Tables | `{$wpdb->prefix}easyq_*` (per site on multisite) |
| Blocks | `easyq/<name>` |
| REST namespace | `easyq/v1` |
| Capabilities | `easyq_*` |
| Minimum versions | PHP 8.2, WordPress 6.7 |
| Languages | English (source), German `de_DE` (informal) and `de_DE_formal` (formal) |
| License | GPLv2 or later |
| Basis | Q2A logic (`qa-include/app`, `qa-include/db`) ported into classes; no Q2A code is loaded as is |

**Configuration rule:** Global settings provide defaults. Every block can override its
behaviour (page size, columns, avatar size, visible metadata, …) per instance.

---

## 1. Data model

Q2A uses 31 tables. The schema is created with `dbDelta()`, versioned through the option
`easyq_db_version` and upgraded step by step.

| Q2A table | Target | Notes |
| --- | --- | --- |
| `posts` | **P** `easyq_posts` | Questions, answers, comments including states (`_HIDDEN`, `_QUEUED`); plus type `NOTE` for the reasons questions are closed with. `userid` becomes a WP user ID (`BIGINT UNSIGNED`) |
| `postmetas` | **P** `easyq_postmeta` | Compatible with the WP metadata API (`add_metadata( 'easyq_post', … )`) |
| `categories` | **P** `easyq_categories` | Up to 4 levels, `backpath`, counters, position |
| `categorymetas` | **P** `easyq_categorymeta` | Metadata API |
| `posttags`, `tagwords`, `tagmetas` | **P** `easyq_posttags`, `easyq_tagmeta` | Tags stay a custom structure (no taxonomy) because they are tied to the word index |
| `words`, `titlewords`, `contentwords` | **P** `easyq_words`, `easyq_titlewords`, `easyq_contentwords` | Search index; words are stored as binary UTF-8 with a unique key, so lookups are exact and no table locks are needed |
| `uservotes` | **P** `easyq_uservotes` | Votes and flags |
| `userpoints` | **P** `easyq_userpoints` | Aggregated points per user |
| `userlevels` | **P** `easyq_userlevels` | Per-category levels (section 2) |
| `userfields` | **P** `easyq_userfields` | Profile field configuration |
| `userprofile` | **WP** user meta `easyq_field_{name}` | The Q2A fields "website" and "about" map to the core user fields `user_url` and `description`; the default custom field is "location" |
| `usermetas` | **WP** user meta | |
| `userfavorites` | **P** `easyq_userfavorites` | Questions, users, tags, categories |
| `usernotices` | **P** `easyq_usernotices` | |
| `userevents`, `sharedevents` | **P** `easyq_userevents`, `easyq_sharedevents` | Basis for "My updates" |
| `messages` | **P** `easyq_messages` | Private messages and wall posts |
| `userlimits`, `iplimits` | **P** `easyq_userlimits`, `easyq_iplimits` | Rate limiting; IP data subject to retention (section 11) |
| `cookies` | **P** `easyq_cookies` | Anonymous posting only (section 11) |
| `users`, `userlogins` | **WP** `wp_users`, `wp_usermeta` | |
| `options` | **WP** `wp_options` | Grouped per settings section (`easyq_settings_<section>`) |
| `blobs` | **WP** Media Library | easyQ stores no files since 1.1.0 (decision 92) |
| `pages` | **–** | Replaced by WP pages and navigation |
| `widgets` | **–** | Replaced by blocks |
| `cache` | **WP** Transients / object cache | |
| Cached counts in `options` (`cache_qcount`, …; all of `cache_*`) | **P** option `easyq_counts` | Invalidated on change and recalculated on the next read instead of incremental updates |
| – | **N** option `easyq_email_templates` | Edited email templates (section 8); no table of its own |

**Uninstall (N):** `uninstall.php` removes tables, options and meta only if this is
explicitly enabled in the settings (default: keep data). Core deletes a plugin in one
request, so on a network the data can be removed before, under Network Admin → Plugins →
Remove Q&A Data, five sites a request as `network/upgrade.php` upgrades a network; easyQ is
off on every site from the start until the plugin is deleted, and the uninstall does only
the sites left (`Admin\Network_Removal_Screen`, `Uninstaller::remove_next_sites()`).

---

## 2. Users, levels, permissions

| Q2A | Target |
| --- | --- |
| Register, log in, log out, forgot/reset password | **WP** `wp-login.php` / core login block; Q2A pages `login`, `register`, `forgot`, `reset`, `logout` are dropped |
| Email confirmation (`confirm`) | **WP/P** WP confirms the address when the password is set; status stored as user meta `easyq_confirmed`. An own confirmation link only where the WP flow does not apply |
| User approval (`moderate_users`) | **P** user meta `easyq_approved`; "Awaiting approval" view and bulk action in the WP users list. Every new account waits, also one another plugin creates (`user_register`), except one an administrator adds: on the users screen, through the REST API of core or at the command line |
| Blocking users | **P** user meta `easyq_blocked`; view and bulk action in the WP users list |
| Change username (`allow_change_usernames`) | **–** WP logins are immutable; the public name is `display_name`, profile URLs use `user_nicename` |
| Log in with email (`allow_login_email_only`) | **WP** core feature |

**Levels.** Q2A knows Basic (0), Approved (10), Expert (20), Editor (50), Moderator (80),
Admin (100) and Super Admin (120).

- No new WP roles are created.
- A "WP role → Q&A level" mapping in the settings. Default: Subscriber, Contributor,
  Author → Basic; Editor → Moderator; Administrator → Admin; Super Admin (multisite) →
  Super Admin.
- Optional per user in the WP profile: a global Q&A level (can only raise the level
  given by the role) and per-category levels (`easyq_userlevels`). This covers experts
  and category moderators. The same rows, with the bonus points, are on the screen
  "Q&A Level" of the row actions of the users list (`EasyQ\Admin\User_Levels_Screen`),
  checked with `promote_user` and the membership of the site as core changes roles, so
  the administrators of a site of a network set them too (core opens the profile of
  others there only to super administrators).
- "Approved" and "confirmed" are states (user meta), not levels. Users without
  these meta values count as confirmed and need no approval, so existing users
  keep working when the plugin is installed or approval is switched on. Only new
  registrations through the WordPress form are marked as unconfirmed or waiting
  for approval. Setting the password through the emailed link confirms the address.
- Approved users have at least the level Approved, as in Q2A.

**Permissions.** All `permit_*` options (section 5.9) are kept: minimum level plus an
optional points threshold. Implemented as meta capabilities (`easyq_post_question`,
`easyq_vote_answer`, `easyq_edit_post`, `easyq_moderate`, …) resolved in `map_meta_cap`,
taking level, category, points, status and blocking into account. The admin
capability `easyq_manage` (default: Administrator) controls the backend.

---

## 3. Frontend routes

All Q&A pages live below a configurable base slug (default `questions`; translatable,
e.g. `fragen`). Routing uses rewrite rules and query vars; output uses block templates
registered with `register_block_template()`, editable in the Site Editor. Without pretty
permalinks everything works through query parameters. Header and footer come from the
theme's template parts.

**Classic themes** cannot load block templates. For them easyQ renders the blocks of the
same template before the document head and shows them as the content of a page in the
theme's own page template (`page.php`, else `singular.php` or `index.php`), so that the
Q&A pages get the theme's containers, widths, sidebars and page title. The page stands
in for the Q&A page in the main query: it has the title of the Q&A page, which the theme
prints in place of the level 1 heading of the blocks, no ID, no edit link and no
comments, and its content bypasses the content filters. Themes can instead provide
`easyq/classic.php`, which prints `Templates::classic_html()` between header and footer
itself (`includes/frontend/views/classic.php` is the fallback without any page template),
and the filter `easyq_classic_template_content` changes the block markup; the Site Editor
is only available in block themes.

| Q2A route | Target | Block template |
| --- | --- | --- |
| `/` (home) | **P** | `easyq-home`: the recent questions and answers, one item per question, newest event first, `page_size_home` items without further pages, with the ask box and the feed of questions and answers, as `qa-include/pages/default.php` |
| `activity/`, `activity/{category}` | **P** | `easyq-activity`; with the path of a category the list is narrowed to it and titled "Recent activity in …", as `qa-include/pages/activity.php` |
| `questions/` (sort: newest, hot, votes, answers, views) | **P** | `easyq-questions`: sort links, titles of the sort orders, `page_size_qs` per page; the feed of the recent or hot questions, as `qa-include/pages/questions.php` |
| `hot/` | **P** | `easyq-hot` |
| `unanswered/` (no answer, no selected answer, no upvotes) | **P** | `easyq-unanswered` |
| `answers/`, `comments/`, each with `/{category}` | **P** | `easyq-answers`, `easyq-comments`; in a category as `qa-include/pages/answers.php` and `comments.php` |
| `qa/{category}` (home in a category) | **P** | `easyq-home` for the recent questions and answers of a category, as `qa-include/pages/default.php`. `easyq/categories` keeps the list of the page in its links, as `qa_category_navigation()` with the path prefix of the page; on the question lists it keeps the sort order |
| `{id}/{slug}` (question) | **P** | `easyq-question` |
| `ask` | **P** | `easyq-ask` |
| `categories/…` | **P** | `easyq-categories`, `easyq-category` |
| `tags`, `tag/{tag}` | **P** | `easyq-tags`, `easyq-tag` |
| `search` | **P** | `easyq-search` |
| `users`, `users/new`, `users/special` | **P** | `easyq-users` |
| `users/blocked` | **WP** | View in the WP users list |
| `user/{name}` (+ `/questions`, `/answers`, `/activity`, `/wall`) | **P** | `easyq-user`, `easyq-user-questions`, `easyq-user-answers`, `easyq-user-activity`; and `easyq-user-wall` |
| `account` | **P/WP** | `easyq-account` for Q&A data (profile fields, notifications, privacy choices); the avatar comes from core's `get_avatar()`; email and password via the WP profile |
| `favorites`, `favorites/{questions,users,tags}` | **P** | `easyq-favorites` on one route: every list has its own pagination, so the sub-pages Q2A needs to page further are not needed. Visitors go to the login form, as in Q2A (decision 61) |
| `updates` | **P** | `easyq-updates`, with `?show=favorites` and `?show=content` as in Q2A; visitors go to the login form |
| `messages/`, `message/{name}` | **P** | `easyq-messages` (with `?box=sent` for Q2A's `messages/sent`), `easyq-message`; visitors go to the login form |
| `feedback` | **–** | left to a contact form plugin, which sends messages to the site owner. Removed in 1.1.0 (decision 92) |
| `unsubscribe` | **P** | `easyq-unsubscribe`: stops the emails about a post (7a) and confirms the address of an author without an account; with `List-Unsubscribe` / one-click headers |
| `ip/{ip}` | **P → admin** | Posts screen filtered by the address (section 5.1) |
| `login`, `register`, `forgot`, `reset`, `logout`, `confirm` | **WP** | Section 2 |
| `admin/*` | **P → admin** | Section 5 |
| `feed/*` | **P** | Section 5.10 |
| Custom pages (`pages`) | **WP** | WP pages |

**SEO (N):** Canonical URLs, titles via `document_title_parts`, structured data as JSON-LD
(`QAPage`) instead of microdata, integration into the core sitemaps (provider `easyq`
with the subtypes `questions`, `tags`, `categories` and, only if `sitemap_users` is
enabled, `users`), `noindex` for empty lists.

**Navigation (N):** The main Q&A pages are variations of the core Navigation Link block
(`get_block_type_variations`), e.g. "Q&A: Ask a question", so menus are built with core
blocks only. The link search of the Navigation block only queries posts, terms and
media and ignores custom REST search handlers, so a search handler would not show up
there. The address of a Q&A link is taken from the route when it is rendered
(`render_block_core/navigation-link`), and the link of the current page is marked like
core marks pages.

---

## 4. Blocks

The block architecture follows core's Query Loop model so that every part can be
arranged and styled in the Site Editor without plugin CSS.

### Building principles

- **Context providers + small field blocks** instead of large monolithic blocks.
  Lists provide items through block context; each visible piece (title, votes,
  author, …) is its own small block.
- **Block Bindings first.** A binding source `easyq/post` (and `easyq/user`) lets core
  blocks show easyQ data: Heading/Paragraph for title and text, Button for links, Image
  for avatars. Dedicated blocks exist only where core blocks cannot do the job
  (interaction, structured output, forms).
- **Core markup.** Dynamic blocks render the same markup and class names as their core
  counterparts (pagination, search, buttons, lists), so the theme's styles apply.
- **Block supports** as on the core counterparts: color with gradients, the full typography
  set, spacing, border and anchor on every block; text alignment on text blocks, block gap
  on flex rows, wide and full width on containers, and layout where blocks have children.
- **Keywords and variations** for the inserter: every block has keywords; the question and
  user lists offer their common sources (recent, hot, unanswered, activity, favorites; top,
  newest, special, favorite users) as variations, as core does for the Query Loop.
- **Block settings** in the sidebar for what belongs to the block. Settings that have a Q2A
  option (answer order, best answer first, answers per page, collapsing comments, relative
  dates, separated votes) default to the site setting and can be overridden per block.
  Questions, users and categories are picked by name. Options that a core counterpart has
  carry its attribute name and behaviour: `format` with the date format picker (Date),
  `linkTarget` and `rel` (Title, Author Name, Avatar), `isLink`, `showTitle` and `level`
  for fixed headings (Comments Title), `label`, `showLabel`, `buttonText` and
  `buttonPosition` (Search), `midSize` (Page Numbers), `showHierarchy`, `showEmpty` and
  `displayAsDropdown` (Terms List); blocks with several rows choose them with `rows`.
- **Icons** from `@wordpress/icons`, the same as the core counterpart where there is one,
  and an inserter preview (`example`) on every block that is not tied to a parent block, as
  core does (decision 75).
- **Interactivity API** for voting, favorites, loading more comments, inline answering –
  always with a working no-JS fallback (regular form posts). Answer and comment forms
  are sent in the background to the same form handler (header `X-EasyQ-In-Place`, which
  returns the address to show as JSON instead of redirecting); the Interactivity Router
  then replaces the question and the notices (router regions), so new posts, field
  errors and messages appear without reloading. The focus moves to the first invalid
  field or the new post, and messages are announced with `@wordpress/a11y`. Long
  discussions show the latest `show_fewer_cs_count` of more than `show_fewer_cs_from`
  comments, with a link to the earlier ones (`?easyq_comments={post}`). The address of an answer or
  comment names it (`?easyq_show={post}`, as `show` of Q2A): the page of the answers it is on
  opens, with the whole comment list it is in.

### Containers (context providers)

| Block | Q2A source | Key attributes |
| --- | --- | --- |
| `easyq/question-query` | All question lists | Source (recent, hot, votes, answers, views, unanswered variants, recent questions and answers, activity, recently answered or commented, favorites, updates), category, tag, author, per page, inherit from route |
| `easyq/question-template` | List item | – (repeats inner blocks per item) |
| `easyq/query-pagination` | Paging | One block with the markup of the core Query Pagination block and its previous, numbers and next parts; page numbers with `midSize` (default 2), arrows (none, ←→, «»), labels |
| `easyq/query-no-results` | Empty lists | `message` (empty: “No questions found.”); no inner blocks |
| `easyq/question` | Question page | Provides the current question from the route, or a chosen question |
| `easyq/answer-list` / `easyq/answer-template` | Answers | Sort order, selected first, page size; heading “N answers” with `showTitle` and `level` |
| `easyq/comment-list` / `easyq/comment-template` | Comments | Show fewer from / count |
| `easyq/user-query` / `easyq/user-template` | User lists | Sort (points, newest, special, favorites), inherit from route, per page; columns through the layout of the template, as in core |
| `easyq/user` | Profile page | Provides the current user from the route, or a chosen user |

### Field blocks (consume context)

| Block | Content |
| --- | --- |
| `easyq/post-title` | Question title; heading level, link with `linkTarget` and `rel` |
| `easyq/post-content` | Formatted content |
| `easyq/post-excerpt` | Shortened content (list items) |
| `easyq/post-votes` | Vote score and buttons, or the score alone (`showButtons`, Q2A `voting_on_q_page_only`); difference or up and down votes separately (`votes_separated`) |
| `easyq/post-answer-count` | Answer count, "selected" state |
| `easyq/post-view-count` | Views |
| `easyq/post-extra` | Extra field of a question, with the label of the setting; only while question pages show it |
| `easyq/post-date` | Created/updated, relative or absolute, date `format` (empty: site format) |
| `easyq/post-author` | Avatar, name (linked unless `isLink` is off), points, user title |
| `easyq/post-category` | Category, with prefix and suffix |
| `easyq/post-tags` | Tags, with separator, prefix and suffix |
| `easyq/post-status` | Closed, selected, hidden, queued |
| `easyq/post-actions` | Answer, comment, edit, close, select, flag, hide, delete … depending on permissions |
| `easyq/user-name`, `easyq/user-avatar` | Name and avatar, optionally linked to the profile (`isLink`, on by default for the name, off for the avatar) and opened in a new tab (`linkTarget`) |
| `easyq/user-points`, `easyq/user-title` | Points with rank, title |
| `easyq/user-fields` | Website, about and the profile fields; `rows` picks them (without the attribute all, also fields added later) |
| `easyq/user-stats` | Member for, level (Q2A "Type", apart from the title of the points, F-286), points, questions, answers, comments, votes given and received; `rows` picks them |

### Forms and standalone blocks

| Block | Q2A source | Settings |
| --- | --- | --- |
| `easyq/ask-form` | `ask` (similar-question check, tag suggestions, category picker, extra field) | – |
| `easyq/answer-form` | Question page | Heading “Your answer” with `showTitle` and `level` |
| `easyq/comment-form` | Question page | – |
| `easyq/ask-box` | Widget "Ask box" | As `easyq/search` |
| `easyq/search` | Search form (core search markup) | `placeholder`, `label`, `showLabel`, `buttonText`, `buttonPosition` (outside, inside, no button) |
| `easyq/categories` | Widget "Category list", `categories` | Counts, subcategories of the current category, favorites of the visitor, `showHierarchy`, `showEmpty`, `displayAsDropdown` (a form that works without JavaScript) |
| `easyq/tag-cloud` | widget "Tag cloud" | The core Tag Cloud block for the tags of questions: number, counts, smallest and largest size, styles Default and Outline |
| `easyq/tags` | `tags` | Number, counts, favorites of the visitor |
| `easyq/related-questions` | Widget "Related questions" | Number; heading with `showTitle` and `level` |
| `easyq/activity-count` | Widget "Activity count" | `rows`: questions, answers, comments, users |
| `easyq/post-activity` | What happened last to a question in activity lists ("answered 5 minutes ago by …") | Who did it, points |
| `easyq/favorite-button` | Favorite buttons of questions, users, tags and categories | – |
| `easyq/user-wall` | Wall | Heading with `showTitle` and `level` |
| `easyq/user-navigation` | Profile sections; on the viewer's own profile also My account, My favorites and Private messages (`qa_user_sub_navigation()` with `$ismyuser`) | – |
| `easyq/account` | `account` | – |
| `easyq/messages` | `messages`, `message` | Heading of the conversation with `showTitle` and `level` |
| `easyq/unsubscribe` | Unsubscribe and confirmation links of the emails about posts | – |
| `easyq/notices` | Visitor, welcome and user notices | – |
| `easyq/page-title` | Page titles | Heading level |
| `easyq/sort-navigation` | Sort tabs of the question lists (rendered as a core-style list of links) | – |
| `easyq/breadcrumbs` | Category path | – |

The `updates` page of Q2A is a `easyq/question-query` with the source `updates`; there is no block of its own.

**Patterns** for typical layouts, built from the blocks above and core blocks, in the
pattern category "Questions and answers". Every Q2A layout can be rebuilt with these
building blocks. Templates and patterns share their markup (`EasyQ\Blocks\Layouts`).

| Pattern | Use |
| --- | --- |
| `easyq/home` | Start page: title, ask box, sort links, question list; offered for the template `easyq-home` and in the inserter |
| `easyq/question-page` | Question page; offered for the template `easyq-question` only, hidden from the inserter because it needs the route |
| `easyq/profile` | User profile; offered for the template `easyq-user` only, hidden from the inserter |
| `easyq/navigation` | A core Navigation block with links to the Q&A pages every visitor can open (start, questions, unanswered, tags, categories, users, ask) |
| `easyq/recent-questions` | Heading and the five newest questions, one per line, for sidebars and front pages |
| `easyq/top-users` | Heading and the five users with the most points, for sidebars |

**Form styling.** `theme.json` has no element for form fields yet. easyQ renders fields
with the same markup as core forms (comment form, search) so they pick up the theme's
form styles. This is the area to check most carefully against several block themes
(section 12).

---

## 5. Admin area

All screens use core admin markup only (`wrap`, `form-table`, `WP_List_Table`,
`nav-tab-wrapper`, admin notices, `@wordpress/components` where React is needed) –
no plugin CSS.

### 5.1 Menu structure

Top-level menu **easyQ**, shown from `easyq_moderate`; moderators only see the Posts screen, everything else needs `easyq_manage`:

| Submenu | Q2A source | Implementation |
| --- | --- | --- |
| Dashboard | `admin/stats` | Figures of posts and users, the posts waiting for moderators, versions and the size of the Q&A tables, quick links; plus a widget on the WordPress dashboard for moderators. No check for the latest version (an external request); PHP and database versions are in Site Health |
| Posts **(N)** | `admin/moderate`, `admin/flagged`, `admin/hidden` | One `WP_List_Table` for questions, answers and comments, modelled on the core Comments screen: views All, Pending, Flagged, Hidden and Closed, filters by type, category, author and date, search, row and bulk actions (approve, reject, clear flags, hide, show again, reopen, delete), counter badge in the menu and the admin bar. Closing needs a reason and editing the editor of the site, so both stay on the question page |
| Categories | `admin/categories` | List and form like the core category screen, with its search and bulk action Delete (one question for all where the questions go), hierarchy, ordering, moving posts on delete, moving questions without a category or subcategory; only shown when the site uses categories |
| Points | `admin/points` | Settings API form in the groups of Q2A, with rows for posting, votes received and votes given, and "Show default values"; saving recalculates the points of all users at once |
| User titles | `admin/usertitles` | One table of titles with the points needed and empty rows for new ones, saved through the Settings API |
| User fields | `admin/userfields` | List and form like the core category screen, with its search and bulk action Delete, ordering, deleting with the values users entered |
| Email templates **(N)** | language files `emails` | List of all templates, editor with placeholders, preview, test mail, reset to default (section 8) |
| Settings | `admin/general` … `admin/mailing` | Settings API with tabs (5.2–5.12), arranged like the core settings screens: sections with headings and hints, related switches and numbers in one row with a short title and each control before its text, switches never alone without their text, one row per role for the Q&A levels, short titles that fit the title column, permissions in one width, and the points minimum of a permission disabled while its threshold needs no points, as core disables the page selection under Settings → Reading |
| Newsletter | `admin/mailing` | None since 1.1.0: a newsletter plugin (decision 92) |
| Tools | `admin/recalc` | Section 5.13: each tool runs in batches through the REST API with a progress bar; without JavaScript, each click runs one batch |
| IP address (linked) | `ip/{ip}` | The Posts screen filtered by an address, with buttons to block, unblock and hide all its posts; without the host name, which would be a request to a name server. On the question page the author block links there from the address of an author without an account, for those who may see addresses, and the status block tells moderators the number of flags; a related question and the answer it was asked about name each other in the status block (`follows_a` of Question2Answer), and the form to ask shows that answer |

Integration into core screens:

- **Users → Profile:** "easyQ" section with level (global and per category), points,
  states (confirmed, approved, blocked), profile fields, avatar.
- **Users → List:** columns for points and level, views "Awaiting approval" and
  "Blocked", bulk actions and the same as row actions; the number of users awaiting
  approval beside the menu item easyQ and on the dashboard.
- **Plugins:** a "Settings" link in the row of the plugin.
- **Site Health (N):** tests of the database tables, the permalinks and the read-only
  mode, and an easyQ section on the Info tab (decision 80).
- **WP-CLI (N):** `wp easyq recalc` runs the maintenance tools of section 5.13 on the
  command line (decision 79).

Dropped Q2A screens: `admin/approve` (→ users list), `admin/pages` (→ WP pages and
navigation), `admin/layoutwidgets` (→ blocks), `admin/plugins` (→ WP plugins).

Guide for switchers **(N)**: every screen of easyQ (each settings tab, the IP screen and the
Q&A level screen included) has the help tab "Coming from Question2Answer", after the
help tabs of the screen (`EasyQ\Admin\Help`) and with core's help sidebar (`WP_Screen::add_help_tab()`, as
`wp-admin/options-reading.php`). It names the Q2A admin pages that open on the screen and,
for each option of those pages and each option that moved to the screen, its new place:
the easyQ setting (label read from `EasyQ\Settings\Fields`), the place in WordPress, the
block setting (title read from the block registry) or why it is gone. The dashboard tab
lists every Q2A admin page with its new place, and the dashboard says in three paragraphs
how the Q&A pages appear in a block theme, where the settings are, and that an import from
Q2A is planned as a separate add-on plugin, without a date. The single source is
`EasyQ\Admin\Q2A_Guide`; `Q2A_Guide_Test` checks it against `tests/fixtures/q2a-options.php`,
a snapshot of the 312 options of Q2A 1.8.8 (`qa_default_option()`, the admin pages,
`qa_db_points_option_names()`), written by `tests/fixtures/extract-q2a-options.php`, and
checks that every setting, block attribute, place and reason it names exists.

### 5.2 Settings → General (`admin/general`)

| Option | Target |
| --- | --- |
| `site_title` | **WP** site title / page titles |
| `site_url` | **WP** `home_url()` |
| `neat_urls` | **WP** permalinks |
| `site_language` | **WP** site / user locale |
| `site_theme`, `site_theme_mobile` | **WP** block theme |
| `site_text_direction` | **WP** `is_rtl()` |
| `tags_or_categories` | **P** |
| `site_maintenance` | **P** as read-only mode for the Q&A area: as in Q2A, only those who manage it may change anything, every route and form of the REST API and the Q&A section of the profile included (decision 82); unlike Q2A, everybody may read |
| Base slug | **N** |
| Role-to-level mapping | **N** (section 2) |
| Delete data on uninstall | **N** |
| Erasing the posts of a user (`erase_posts`) | **N** keep without author (default) or delete those without replies by others (section 11) |

### 5.3 Settings → Email (`admin/emails`)

| Option | Target |
| --- | --- |
| `from_email` | **WP** the sender of core's `wp_mail()`; a plugin that sends email sets another (decision 92) |
| `feedback_email` | **P**; empty means the administration email address |
| `notify_admin_q_post` | **P** |
| `feedback_enabled`, `email_privacy` | **–** left to a contact form plugin, with its own note on privacy. Removed in 1.1.0 (decision 92) |
| `smtp_active`, `smtp_address`, `smtp_port`, `smtp_secure`, `smtp_authenticate`, `smtp_username`, `smtp_password` | **WP** `wp_mail()`; SMTP via dedicated plugins |

### 5.4 Settings → Users (`admin/users`)

| Option | Target |
| --- | --- |
| `show_notice_visitor`, `notice_visitor` | **P** |
| `show_notice_welcome`, `notice_welcome` | **P** |
| `show_custom_welcome`, `custom_welcome` | **–** left to WordPress: core writes the welcome email; a plugin changes its text. Removed in 1.1.0 (decision 92) |
| `show_custom_register`, `custom_register` | **P** above the WP registration form, as a notice added through `login_message` on `login_form_register` (Q2A puts it first in its form) |
| `show_register_terms`, `register_terms` | **P** required checkbox on the WP registration form (`register_form`, checked in `registration_errors`); an empty text links the WP privacy policy page. Time and text of the consent are stored with the user, exported and kept on erasure |
| `allow_login_email_only` | **WP** |
| `allow_change_usernames` | **–** (section 2) |
| `register_notify_admin` | **–** left to WordPress: core sends its email about new users to the site owner; a plugin turns it off. Removed in 1.1.0 (decision 92) |
| `suspend_register_users` | **WP** "Anyone can register" |
| `block_bad_usernames` | **P** (`EasyQ\Users\Blocked_Names`), matched as Q2A's `filter_handle()` matches block words; default `anonymous` as in Q2A. Q2A shows the handle, WordPress the display name, so the words are checked in the username on registration (`registration_errors`, `wpmu_validate_user_signup`) and in the display name and nickname when users change them (`user_profile_update_errors`, `rest_request_before_callbacks` for the handlers of `WP_REST_Users_Controller` that create or update users, as the REST server matches routes regardless of case); an unchanged older name can still be saved. Users who may edit or create users are not checked |
| `allow_private_messages`, `show_message_history`, `page_size_pms` | **P** |
| `allow_user_walls`, `page_size_wall` | **P** |
| `avatar_allow_gravatar`, `avatar_default_show` | **WP** Settings → Discussion (avatars) |
| `avatar_allow_upload`, `avatar_store_size` | **WP** an avatar plugin, which lets users upload their own picture; core's `get_avatar()` shows it. Removed in 1.1.0 (decisions 84 and 92) |
| `avatar_profile_size`, `avatar_users_size`, `avatar_q_page_q_size`, `avatar_q_page_a_size`, `avatar_q_page_c_size`, `avatar_q_list_size`, `avatar_message_list_size` | **WP** `avatarSize` of the author and avatar blocks, with the defaults of their core counterparts (decision 72) |

### 5.5 Settings → Layout (`admin/layout`)

All options are dropped; the block theme and the Site Editor handle layout.

| Option | Target |
| --- | --- |
| `logo_show`, `logo_url`, `logo_width`, `logo_height` | **WP** site logo |
| `show_custom_sidebar`, `custom_sidebar`, `show_custom_sidepanel`, `custom_sidepanel` | **WP** blocks in templates |
| `show_custom_header`, `custom_header`, `show_custom_footer`, `custom_footer` | **WP** template parts |
| `show_custom_in_head`, `custom_in_head` | **–** (theme/plugins; unfiltered HTML output is not allowed on wordpress.org) |
| `show_custom_home`, `custom_home_heading`, `custom_home_content` | **WP** home template content |
| `show_home_description`, `home_description` | **WP** meta description via SEO plugins; a filter is provided |

### 5.6 Settings → Viewing (`admin/viewing`)

| Option | Target |
| --- | --- |
| `q_urls_title_length` | **P** |
| `q_urls_remove_accents` | **WP** `sanitize_title()` always removes accents |
| `do_count_q_views`, `recalc_hotness_q_view` | **P** (view counting without storing IPs, section 11) |
| `show_view_counts`, `show_view_count_q_page` | **WP** placing the View Count block in the list or question template |
| `voting_on_qs`, `voting_on_as`, `voting_on_cs`, `votes_separated` | **P** |
| `voting_on_q_page_only` | **WP** the Votes block without buttons (`showButtons`) in the question lists, as the lists of the templates show it |
| `show_url_links`, `links_in_new_window` | **P** |
| `show_full_date_days` | **P** (date format from WP) |
| `show_when_created` | **WP** placing the Post Date block |
| `show_user_titles`, `show_user_points` | **P**; the Post Author block can turn each off |
| `show_post_update_meta`, `show_compact_numbers` | **P** |
| `use_microdata` | **–** as a setting: the structured data is always printed, as JSON-LD `QAPage` instead of microdata, unless an SEO plugin prints its own (filter `easyq_print_seo_meta`) |
| `minify_html` | **–** (job of caching/optimization plugins) |
| `sort_answers_by`, `show_selected_first`, `page_size_q_as` | **P** as block defaults |
| `show_a_form_immediate` | **P**; otherwise an Answer button opens the form, in place with JavaScript, as a link without |
| `show_fewer_cs_from`, `show_fewer_cs_count` | **P** |
| `show_c_reply_buttons` | **P**; the Reply button of a comment opens the comment form of its question or answer, in place with JavaScript, as a link (`?easyq_comment={id}`) without |
| `match_related_qs` | **P** for `easyq/related-questions` |
| `page_size_related_qs` | **P** as the `count` of `easyq/related-questions` |
| `pages_prev_next` | **WP** `midSize` of the Pagination block, with the default of core's page numbers (decision 70) |
| `sitemap_users` (new, off by default) | **N** user profiles in the sitemaps (section 3) |

### 5.7 Settings → Lists (`admin/lists`)

| Option | Target |
| --- | --- |
| `page_size_home`, `page_size_activity`, `page_size_qs`, `page_size_hot_qs`, `page_size_una_qs`, `page_size_tag_qs`, `page_size_search` | **P** as defaults of the question lists by source (hot, the three unanswered lists, tag pages, search) |
| `page_size_tags`, `columns_tags`, `page_size_users`, `columns_users` | **P** as block defaults |
| `search_module` | **P** as a search provider interface; the choice appears once a provider is registered |
| `hot_weight_q_age`, `hot_weight_a_age`, `hot_weight_answers`, `hot_weight_votes`, `hot_weight_views` | **P** |

### 5.8 Settings → Posting (`admin/posting`)

| Option | Target |
| --- | --- |
| `do_close_on_select`, `allow_close_questions`, `allow_close_own_questions` | **P** |
| `allow_self_answer`, `allow_multi_answers`, `follow_on_as` | **P** |
| `allow_no_category`, `allow_no_sub_category` (on the Q2A categories page) | **P** on this tab, like the default category under Settings → Writing; checked when asking, editing and moving |
| `comment_on_qs`, `comment_on_as` | **P** |
| `allow_anonymous_naming` | **P** (section 11) |
| `editor_for_qs`, `editor_for_as`, `editor_for_cs` | **X**: a rich editor is planned as a separate add-on plugin; 1.0.0 uses the plain textarea of core's comment form |
| `show_custom_ask`, `custom_ask`, `show_custom_answer`, `custom_answer`, `show_custom_comment`, `custom_comment` | **P** (HTML through `wp_kses_post`) |
| `extra_field_active`, `extra_field_prompt`, `extra_field_display`, `extra_field_label` | **P** field on the ask and edit forms, shown by the Extra Field block (decision 71) |
| `min_len_q_title`, `max_len_q_title`, `min_len_q_content`, `min_len_a_content`, `min_len_c_content` | **P** |
| `min_num_q_tags`, `max_num_q_tags`, `tag_separator_comma` | **P** |
| `notify_users_default` | **P** (default off, section 11) |
| `block_bad_words` | **P** |
| `do_ask_check_qs`, `match_ask_check_qs`, `page_size_ask_check_qs` | **P** |
| `do_example_tags`, `match_example_tags`, `page_size_ask_tags` | **P** |
| `do_complete_tags` | **P**; with JavaScript the tag fields of the ask and edit forms suggest existing tags for the word being typed through a `<datalist>`, from `GET /easyq/v1/tags?search=` |

### 5.9 Settings → Permissions (`admin/permissions`)

All **P**, each with a minimum level and, where applicable, minimum points (`*_points`):
`permit_view_q_page`, `permit_post_q`, `permit_post_a`,
`permit_post_c`, `permit_vote_q`, `permit_vote_a`, `permit_vote_c`, `permit_vote_down`,
`permit_retag_cat`, `permit_edit_q`, `permit_edit_a`, `permit_edit_c`,
`permit_edit_silent`, `permit_close_q`, `permit_select_a`, `permit_anon_view_ips`,
`permit_view_voters_flaggers`, `permit_flag`, `permit_moderate`, `permit_hide_show`,
`permit_delete_hidden`, `permit_view_new_users_page`, `permit_view_special_users_page`,
`permit_post_wall`.
Who may edit a question changes its category and tags on its edit form; who has only
`permit_retag_cat` gets that form with the category and the tags alone, behind a button
named "Recategorize" (or "Retag" without categories), as `qa_page_q_edit_q_form()`.
`allow_view_q_bots` is **–**: easyQ does not tell search engines from visitors, so they see
what visitors see; `noindex` and the sitemaps decide what is indexed.

### 5.10 Settings → Feeds (`admin/feeds`)

All **P**, implemented with `add_feed()` and RSS 2.0 output:
`feed_for_questions`, `feed_for_qa`, `feed_for_activity`, `feed_for_hot`,
`feed_for_unanswered`, `feed_for_tag_qs`, `feed_per_category`, `feed_for_search`,
`feed_number_items`, `feed_full_text`. Defaults as in Q2A.

Addresses: `/{base}/feed/{type}/{argument}` with the types `questions`, `hot`,
`unanswered`, `answers`, `comments`, `activity`, `qa`, `tag` and `search`; the argument
is a category path, a tag or search terms. Without pretty permalinks:
`?feed=easyq&easyq_route=feed&easyq_arg={type}&easyq_section={argument}`. Q&A list pages
link to their feed (`<link rel="alternate">`, titled as `feed_links_extra()` titles core's).
Feeds show only what visitors may see, name each author as core's feeds do (`dc:creator`),
and are not available when visitors may not view the Q&A area.
WordPress's conditional GET (based on its own posts) is turned off for these feeds.

### 5.11 Settings → Spam (`admin/spam`)

| Option | Target |
| --- | --- |
| `confirm_user_emails`, `confirm_user_required` | **P** (section 2) |
| `moderate_users` | **P** |
| `captcha_on_anon_post`, `captcha_on_unapproved`, `captcha_on_unconfirmed`, `captcha_module` | **WP** pattern of core: easyQ has no captcha of its own; a captcha plugin adds its field to the forms to ask, answer and comment (`easyq_{type}_form`) and checks it before the post is saved (`easyq_{type}_errors`), from the forms and the REST API, as it hooks into core's comment form; it decides when to ask (`docs/hooks.md`) |
| `captcha_on_feedback` | **–** easyQ has no feedback form since 1.1.0 (decision 92); a contact form plugin brings its own protection |
| `captcha_on_register`, `captcha_on_reset_password` | **WP** core's registration and lost password forms, where a captcha plugin hooks in (`register_form`, `registration_errors`, `lostpassword_form`, `lostpassword_post`) |
| `moderate_anon_post`, `moderate_unapproved`, `moderate_unconfirmed`, `moderate_by_points`, `moderate_points_limit`, `moderate_edited_again`, `moderate_notify_admin`, `moderate_update_time` | **P** |
| `flagging_of_posts`, `flagging_notify_first`, `flagging_notify_every`, `flagging_hide_after` | **P** |
| `block_ips_write` | **P** |
| `max_rate_ip_registers`, `max_rate_ip_logins` | **–** left to WordPress and the plugins the site chooses: easyQ does not hook into core's login and registration (`authenticate`, `registration_errors`, `wpmu_validate_user_signup`). Removed in 1.1.0 by the owner's decision of 2026-12-11 (decision 92); before, easyQ counted and refused them per IP address (decision 78) |
| `max_rate_ip_qs`, `max_rate_user_qs`, `max_rate_ip_as`, `max_rate_user_as`, `max_rate_ip_cs`, `max_rate_user_cs` | **P** |
| `max_rate_ip_votes`, `max_rate_user_votes`, `max_rate_ip_flags`, `max_rate_user_flags`, `max_rate_ip_messages`, `max_rate_user_messages` | **P** |
| `max_rate_ip_uploads`, `max_rate_user_uploads` | **WP** the avatar plugin that takes the uploads; easyQ takes none since 1.1.0 (decision 92) |
| Akismet | **WP** left to anti-spam plugins: easyQ has no check of its own and asks no service; a plugin refuses a post through `easyq_{type}_errors`, as it checks core's comments |
| IP retention and anonymization | **N** `ip_retention_days` and `ip_anonymize` (section 11) |

### 5.11a Options without a settings page

Question2Answer keeps these in its options table, on no page of its admin or only on
Admin → Pages; the guide of the admin (easyQ → Settings → Question2Answer) lists each
with its reason.

| Option | Target |
| --- | --- |
| `nav_ask`, `nav_qa_not_home`, `nav_questions`, `nav_tags`, `nav_unanswered`, `nav_users` | **WP** the Navigation block decides which links show (section 3) |
| `show_a_c_links` | **–** hidden option of the theme; the post actions block shows the links |
| `max_copy_user_updates`, `max_store_user_updates` | **–** fixed limits of the updates streams (decision 62) |
| `form_security_salt` | **WP** nonces |

### 5.12 Settings → Caching (`admin/caching`), Newsletter (`admin/mailing`)

| Option | Target |
| --- | --- |
| `caching_enabled`, `caching_driver`, `caching_q_start`, `caching_q_time`, `caching_qlist_time`, `caching_catwidget_time` | **WP** object cache / transients, internal, no settings |
| `mailing_enabled`, `mailing_from_name`, `mailing_from_email`, `mailing_subject`, `mailing_body`, `mailing_per_minute` | **WP** a newsletter plugin, which asks for and keeps the consent of each subscriber (decision 92) |

### 5.13 Points, user titles, user fields, tools

| Area | Target |
| --- | --- |
| Points: `points_base`, `points_post_q`, `points_post_a`, `points_select_a`, `points_a_selected`, `points_vote_up_q`, `points_vote_down_q`, `points_vote_up_a`, `points_vote_down_a`, `points_per_q_voted_up/down`, `points_per_a_voted_up/down`, `points_per_c_voted_up/down`, `points_q_voted_max_gain/loss`, `points_a_voted_max_gain/loss`, `points_c_voted_max_gain/loss`, `points_multiple` | **P**; saving recalculates the stored points of all users right away, with one statement per changed part |
| User titles (points → title, `points_to_titles`) | **P**, part of the points settings (`user_titles`) |
| User fields (name, type, visibility, on registration) | **P**; fields appear in the WP profile, the account block and optionally on the registration form |
| Tools: rebuild search index, recount posts (with hotness), recalculate points, recalculate categories, delete hidden posts | **P** batches through `POST /easyq/v1/tools/{tool}` with a progress bar; on the command line `wp easyq recalc <tool>…` or `--all` (decision 79) |
| Tools: refill events | **P** `refill_events`, with the updates page that the events are for |
| Tools: move blobs to disk/database, clear cache | **–** (Media Library / object cache) |
| Version check (`ajax/version`) | **WP** plugin updates |

---

## 6. AJAX → REST API

All endpoints under `easyq/v1`, nonce via `wp_rest`, authorization via
`permission_callback`, validation via argument schemas.

| Q2A AJAX | REST |
| --- | --- |
| `vote` | `POST /posts/{id}/vote` |
| `favorite` | `POST /favorites` / `DELETE /favorites/{type}/{id}` |
| `answer` | `POST /questions/{id}/answers` |
| `comment` | `POST /posts/{id}/comments` |
| `click_a`, `click_c` (select, hide, restore, delete, flag, approve, …) | As core changes items: `PATCH /questions/{id}`, `/answers/{id}`, `/comments/{id}` (`status`, `selected_answer`, `closed`, `author`), `DELETE` there with `force`, `PATCH /posts/{id}/flag`, `DELETE /posts/{id}/flags`, `POST /answers/{id}/convert` |
| `show_cs` | `GET /posts/{id}/comments` |
| `asktitle` | `GET /questions/similar`; the ask form asks it when its title changes, and the server fills the list for the title the page starts with |
| `category` | `GET /categories?parent=` |
| `notice` | `DELETE /notices/{id}` |
| `wallpost`, `click_wall` | `POST` / `DELETE /users/{id}/wall` |
| `click_pm` | `DELETE /messages/{id}` |
| `click_admin` | Row actions of the admin posts list |
| `recalc`, `mailing` | `POST /tools/{tool}`; the mailing is left to a newsletter plugin (decision 92) |
| `version` | **–** |

Additional read endpoints for questions, answers, categories, tags and users serve the
block editor previews and future extensions.

---

## 7. Events → WordPress hooks

Every Q2A event fires an action of its own, named as core names its actions
(`q_post` fires `easyq_post_question`, `q_delete_before` `easyq_before_delete_question`,
as core's `before_delete_post`), and the generic action `easyq_event`, with the event
parameters and the `EasyQ\Actor` who caused it. `easyq_event` passes the event names
of Q2A. The full list with parameters is maintained in [hooks.md](hooks.md).

| Group | Events |
| --- | --- |
| Questions | `q_post`, `q_queue`, `q_edit`, `q_requeue`, `q_approve`, `q_reject`, `q_hide`, `q_reshow`, `q_close`, `q_reopen`, `q_move`, `q_claim`, `q_delete_before`, `q_delete` |
| Answers | `a_post`, `a_queue`, `a_edit`, `a_requeue`, `a_approve`, `a_reject`, `a_hide`, `a_reshow`, `a_select`, `a_unselect`, `a_to_c`, `a_claim`, `a_delete_before`, `a_delete` |
| Comments | `c_post`, `c_queue`, `c_edit`, `c_requeue`, `c_approve`, `c_reject`, `c_hide`, `c_reshow`, `c_claim`, `c_delete_before`, `c_delete` |
| Votes and flags | `{q,a,c}_vote_up`, `{q,a,c}_vote_down`, `{q,a,c}_vote_nil`, `{q,a,c}_flag`, `{q,a,c}_unflag`, `{q,a,c}_clearflags` |
| Other | `search`, `ip_block`, `ip_unblock` |
| Users | `u_confirmed`, `u_save`, `u_level`, `u_block`, `u_unblock`, `u_delete_before`, `u_delete`, `u_message`, `u_wall_post`, `u_wall_delete`, `u_favorite`, `u_unfavorite` |

The three internal Q2A event modules become internal listeners: `event-limits`
(rate limits and last write activity, phase 2), `event-updates` and
`event-notify` (phase 7). Events WordPress already fires have core's actions and
no action of easyQ: `u_register` is `user_register`, `u_login` and `u_logout` are
`wp_login` and `wp_logout`, `u_password` and `u_reset` are `wp_set_password` and
`after_password_reset`, `u_edit` is `profile_update`.

---

## 8. Email

**Sending (phase 7a):** `EasyQ\Mail\Mailer` follows core's `wp_notify_postauthor()` and
`wp_notify_moderator()`: filters for sending, recipients and each email; each email in
the language of its recipient, with the text read after switching; the decoded site
name; plain text with `blog_charset`; no `From` of its own, core's `wp_mail()` sets the
sender (decision 92). Unlike
core it sets no `Reply-To` with the address of the author, as addresses stay private,
and adds neither the IP address and host name of the author nor links to delete, as
Q2A does not either; a host name would also be an external request. The emails about
new users are core's own, as core writes and sends them; easyQ does not change them
(decision 92).

**Stopping emails (N):** emails about a post carry a signed link and the
`List-Unsubscribe` headers. The link opens a page with a form, as mail programs and
scanners open links; the header posts directly (RFC 8058). Users can also turn off all
emails about their posts on their account page. Emails to the site owner have neither.

Two templates are easyQ's own, `hidden` and `rejected`: they tell the author of a post
that a moderator hid or rejected it, with the reason (decision 93).

Q2A ships 20 templates; 13 are kept and sent through `wp_mail()`:
`a_commented`, `a_followed`, `a_selected`, `c_commented`,
`flagged`, `moderate`, `remoderate`, `private_message`, `q_answered`, `q_commented`,
`q_posted`, `u_approved`, `wall_post`. `new_password` and `reset` are dropped in favour
of the core emails, and so are `u_registered`, `u_to_approve` and `welcome` since 1.1.0
(decision 92), and `feedback` goes with the feedback form. `confirm` is
dropped: setting the password through core's emailed link confirms the address
(section 2), so nothing triggers it.

**Editable templates (N):**

- The screen saves through the Settings API (`options.php`) into the option
  `easyq_email_templates`; a text equal to the default is not stored. The REST API has
  `/email-templates`.
- Admin screen "Email templates" (section 5.1): subject and body per template,
  list of available placeholders, preview with sample data, test mail to the current
  user, reset to default.
- Defaults are translatable strings; once edited, the stored text wins. On
  multilingual sites the edited text is passed through the WPML/Polylang string
  translation hooks where available.
- Placeholders use the format of core's own emails, `###SITENAME###`, not Q2A's `^site_title`.
- Placeholders unknown to a template are saved with a warning.
- Placeholders are replaced with escaped values; bodies are plain text (as in Q2A),
  optional HTML through a filter.
- Filter `easyq_email_{name}` for programmatic changes.
- Every notification email contains an unsubscribe/manage link (section 11).

---

## 9. Extensibility (Q2A plugin system)

| Q2A mechanism | Target |
| --- | --- |
| Plugin folder `qa-plugin/`, `metadata.json` | **WP** standalone WP plugins built on top of easyQ |
| Overrides (`qa_to_override`) | **WP** filters at the relevant places |
| Layers (theme extensions) | **WP** block render filters, custom blocks, block hooks |
| Theme (`qa-theme`) | **WP** block theme |
| Module `page` | **P** filter `easyq_routes`: a page with its address below the base slug, its title and its block template |
| Module `widget` | **WP** blocks |
| Modules `editor`, `viewer` | **X**: a rich editor is planned as a separate add-on plugin; 1.0.0 uses the plain textarea of core's comment form |
| Module `captcha` | **WP** pattern of core: actions and filters of the forms (`easyq_{type}_form`, `easyq_{type}_errors`) instead of a registry, as captcha plugins hook into core's forms |
| Module `search` | **P** search provider interface |
| Module `filter` | **P** filters that check a new post (`easyq_{type}_errors`) and that change and check the profile a user saves (`easyq_profile_fields`, `easyq_profile_errors`) |
| Module `event` | **WP** actions (section 7) |
| Module `login` | **WP** login plugins |
| Module `process` | **WP** actions |
| Language phrases (`qa_register_plugin_phrases`) | **WP** gettext |

All public hooks and interfaces are documented in `docs/hooks.md`.

---

## 10. Bundled Q2A plugins (selection at the end, **X**)

| Plugin | Proposal |
| --- | --- |
| reCAPTCHA | Left to captcha plugins, which hook into the forms (`easyq_{type}_form`, `easyq_{type}_errors`); each brings its own privacy notice |
| WYSIWYG editor (CKEditor) | Planned as a separate add-on plugin, based on core assets |
| Tag cloud widget | **P** as the block `easyq/tag-cloud` (1.0.2, chosen by the owner on 2026-12-09): sizes by popularity as `tag_cloud_size_popular`, `tag_cloud_font_size` and `tag_cloud_minimal_font_size` are the attributes `largestFontSize` and `smallestFontSize`, `tag_cloud_count_tags` is `numberOfTags`; tags with a blocked word are left out. Scaled and ordered by name as core's `wp_generate_tag_cloud()` does, not by `log(count) + 1` in order of popularity |
| Event logger | Port (log screen in the admin) |
| Mouseover layer | Port as a block option of the question list |
| OpenSearch | Port |
| XML sitemap | Covered by the core sitemaps (section 3) |
| Facebook login | Drop (login plugins) |
| Basic AdSense | Drop |
| Example page | Drop (replaced by developer documentation) |

---

## 11. Privacy (GDPR)

| Topic | Implementation |
| --- | --- |
| External requests | None from the server. easyQ ships no captcha and no spam service; a plugin that adds one through the hooks of the forms brings its own privacy notice. Avatars are core's (see Avatars) |
| Privacy policy guide | Suggested text via `wp_add_privacy_policy_content()` on `admin_init` (`EasyQ\Privacy\Policy_Text`), in the markup of the suggested text of core: data stored, purposes, retention, cookies. It follows the current settings (posting without an account, whether avatars are shown, private messages and their history, walls, shortened addresses, retention period), so core asks the site owner to review the policy when they change. What users can request comes with the exporters and erasers of posts (8b) |
| Data export / erasure | Exporters and erasers for the core privacy tools: posts, votes, flags, favorites, messages, wall posts, profile fields, IP data, consent records. Posts (`EasyQ\Privacy\Post_Data`) follow `wp_comments_personal_data_exporter()` and `_eraser()`: found by the account of the email address and, without an account, by the address for notifications, 500 per page; the export holds the text, date, name, address and IP address of the posts a person wrote and the date and IP address of the last change they made to other posts. Erasure anonymizes the author of posts by default (like core comments): no user, name, address or cookie, IP addresses shortened as `wp_privacy_anonymize_data()` does, also those of the visitor cookie the posts were written with, points recalculated; with `erase_posts` set to delete, posts without replies by others are hidden and deleted as a moderator would, the others are anonymized and reported as retained. Votes and flags are erased and the posts and points recounted, as `qa_delete_user()` does. The profile (`EasyQ\Privacy\Profile_Data`, after `wp_user_personal_data_exporter()`) exports the profile fields, points, level, status, email settings and the time of the last post; erasure removes the fields and that time, while points, level, approval or block and email settings stay with the account and are reported as retained |
| IP addresses | Stored only for abuse prevention (post creation/edit, rate limits, IP blocks). Configurable retention (`ip_retention_days`, 1 to 36,500 days, default 30), then removed by a daily WP-Cron event (`EasyQ\Privacy\IP_Retention`): the address of the creation by the date of the post or visitor cookie, that of the last change by the date of that change; counters of the rate limits as soon as their hour is over. Optional storage in anonymized form (last octet / last 80 bits removed) |
| View counting | No IP storage; duplicate views are filtered through a short-lived salted hash in a transient |
| Anonymous posting | Disabled by default. When enabled: the functional visitor cookie is set only at the moment of posting (the session cookie of the form key when the form is shown, see Cookies), the form shows a privacy notice with link to the privacy policy, name is optional, an email address is asked for only for opt-in notifications |
| Notifications | `notify_users_default` defaults to off; every mail links to the notification settings; one-click unsubscribe |
| Newsletter | None since 1.1.0 (decision 92): a newsletter plugin asks for and keeps the consent |
| Registration | Optional terms checkbox (`EasyQ\Users\Registration`); time and text of the consent stored with the user, in the profile export, kept on erasure as proof; described in the suggested privacy policy text when on |
| Public profile | Shown for users who took part in the Q&A area (`EasyQ\Users\User_Query`), with the profile fields the site owner defined; to others only the own profile and, for those who may list users, every profile. Users cannot hide themselves from the user lists |
| Avatars | Through core's `get_avatar()`: Gravatar governed by the core setting, or an avatar plugin. The local upload of easyQ 1.0 went in 1.1.0 (decision 92); the images stay in the Media Library |
| Cookies | Documented in the privacy guide; easyQ sets no cookies for visitors who only read. A page that shows a visitor a form they can send (posting without an account) sets the session cookie `easyq_key` with a random key, which binds the nonces of the forms to the browser (`EasyQ\Users\Visitor_Key`, as `qa_key` of Q2A); it is strictly necessary for the form, so it asks no consent. Such pages are personal for visitors and belong out of a shared page cache, as with Q2A |
| Fonts, scripts, assets | All bundled locally; no CDNs |

---

## 12. Quality assurance

| Level | Tool | Purpose |
| --- | --- | --- |
| Static analysis | PHPStan (with WordPress extension), PHPCS with WPCS, ESLint and Stylelint (`@wordpress/scripts`) | Type errors, coding standards |
| Unit tests | PHPUnit | Domain logic without WP: hotness, points, permissions, search index, validation |
| Integration tests | PHPUnit with the WP test suite (`wp-env`) | Database, hooks, REST, capabilities, privacy tools, multisite |
| End-to-end | Playwright (`@wordpress/e2e-test-utils-playwright`) | Ask, answer, vote, moderate, settings, blocks in the editor |
| Accessibility | axe in Playwright | |
| Theme compatibility | Playwright screenshots with Twenty Twenty-Five, Twenty Twenty-Four, Twenty Twenty-Three and at least two popular third-party block themes | Verifies the no-CSS approach, especially forms |
| Plugin review | Plugin Check (official) | wordpress.org requirements |
| CI | GitHub Actions on every push and pull request | PHP 8.2 to 8.5 × latest WordPress, PHP 8.2 × WordPress 6.7; single site and multisite; Plugin Check on the release archive with PHP 8.2 |

**CSS exceptions:** none so far. Any exception is listed here with reason and approval.

---

## 13. Phases

| Phase | Scope | Acceptance criteria | Status |
| --- | --- | --- | --- |
| 1 Foundation | Bootstrap, autoloader, activation/uninstall, schema, options, capabilities, tooling, CI | Activates without errors on single site and multisite; tables created; Plugin Check, PHPCS and PHPStan clean | Done |
| 2 Core domain | Posts (Q/A/C), states, categories, tags, votes, flags, points, hotness, search index, limits, events | Unit and integration tests cover the ported logic; results match Q2A | Done |
| 3 Users and permissions | Levels, role mapping, `map_meta_cap`, profile integration, approval/blocking, avatars, profile fields | Permission matrix fully tested | Done |
| 4 REST API | Endpoints from section 6 | Integration test per endpoint including permission and validation errors | Done (favorites, notices, wall and messages follow in phase 7) |
| 5 Frontend | Routing, block templates, all blocks, bindings, Interactivity API, feeds, SEO | All Q2A pages rebuilt; E2E tests for the main flows; axe clean; theme compatibility checks pass | Done: all Q2A pages of this phase, feeds, sitemaps, navigation links, block patterns, in-place answering and comments, `noindex` for empty lists, classic theme fallback; E2E tests with axe in Twenty Twenty-Five, -Four, -Three, -Two (block themes) and Twenty Twenty-One, Twenty Twenty (classic). Favorites, updates, messages, wall, feedback and unsubscribe follow with their features in phase 7. Addendum 2026-11: block supports, keywords and variations aligned with the core blocks; heading level in the toolbar; number settings bounded by `minimum` and `maximum` in `block.json` (decision 67). Addendum 2026-11: theme compatibility – template parts by area, button font sizes from the block, core buttons and pagination blocks, the field classes of the core comment form, SEO plugins print canonical and JSON-LD themselves, writing REST routes check in their permission callbacks (decision 69). Addendum 2026-11: per-block options of the core counterparts – date format, link target and `rel`, linking the author, heading on/off and level, label and button of the search fields, `midSize`, category hierarchy, empty categories and dropdown, rows of counts, statistics and profile fields (decision 70) |
| 6 Admin | Section 5 without the email parts, in blocks: 6a menu and settings tabs (5.2, 5.4, 5.6–5.11); 6b categories; 6c moderation list and IP screen; 6d points, user titles, user fields (5.13); 6e dashboard and tools | Every Q2A option mapped and tested; E2E tests for admin flows | Done: profile and users screens in phase 3; 6a done (settings screen, also through `/wp/v2/settings`); 6b done (categories screen, also through the REST API); 6c done (moderation list and IP addresses, also through the REST API); 6d done (points, user titles and user fields, also through the REST API); 6e done (dashboard, dashboard widget and tools, also through the REST API). A setting gets a field once its feature works. Addendum 2026-11: page sizes of hot, unanswered, tag and search lists, the answer form shown right away or behind an Answer button, texts above the ask, answer and comment forms, user titles with authors and the matching of related questions; settings replaced by block placement or without a feature removed; submitted values without a field are dropped (decision 68). Addendum to the review of 2026-11-06: the extra question field (decision 71); `pages_prev_next` and the avatar sizes are block attributes as in core (decisions 70 and 72). Addendum: the Reply buttons of comments (`show_c_reply_buttons`) and tag suggestions while typing (`do_complete_tags`) (decision 73) |
| 7 Communication | Emails and templates, email settings (5.3), notifications, private messages, wall, favorites, updates, notices, newsletter (5.12), in blocks: 7a mail foundation, notifications, email settings tab, welcome text; 7b template editor; 7c favorites, updates with the tool to refill events, notices; 7d private messages and wall; 7e feedback, newsletter, unsubscribe (feedback and newsletter removed in 1.1.0, decision 92). Each block brings the REST endpoints, docs, and the privacy exporter and eraser of its data | Mails captured and asserted in tests; export and erasure tested per block; each block follows its core model in all parts (decision 52) | 7a to 7e done |
| 8 Privacy and tooling | Section 11: privacy policy text, exporters and erasers of posts, votes, flags and profile data (those of phase 7 data come with phase 7), IP retention; registration text, terms with stored consent and blocked user names (5.4); WP-CLI, Site Health; in blocks: 8a privacy policy text and IP retention; 8b exporters and erasers; 8c registration; 8d WP-CLI; 8e Site Health | Export/erasure tested; retention cron tested | 8a done (decision 76); 8b done (decision 77); 8c done (decision 78); 8d done (decision 79); 8e done (decision 80) |
| 9 Translation and release | `.pot`, `de_DE`, `de_DE_formal`, `readme.txt`, screenshots, developer docs; in blocks: 9a gate and decisions; 9b translation loading and string freeze; 9c German translations; 9d readme; 9e screenshots; 9f developer docs; 9g version 1.0.0 and release archive; 9h closing run and tag; 9i submission | Plugin Check without findings; reproducible release ZIP | 9a to 9h done (decisions 85 to 90; closing run of 2026-12-02 green, see `docs/review.md`); 1.0.0 released on 2026-12-05 and 1.0.1 on 2026-12-09; 9i (submission) open; F-25 fixed (`Contributors: ramon-kaes`) |
| 10 Extensions | Selection from section 10 | | Open |

---

## 14. Decisions log

| # | Decision | Date |
| --- | --- | --- |
| 1 | Minimum WordPress version 6.7 (`register_block_template()`) | 2026-10-13 |
| 2 | Ship both German language packs: `de_DE` (informal) and `de_DE_formal` (formal) | 2026-10-13 |
| 3 | One admin "Posts" list (modelled on the core Comments screen) replaces the separate Q2A moderation pages | 2026-10-13 |
| 4 | Privacy by design and by default, see section 11 | 2026-10-13 |
| 5 | Email templates editable in the backend | 2026-10-13 |
| 6 | All repository documentation and code comments in English | 2026-10-13 |
| 7 | No plugin CSS; styling comes from the block theme | 2026-10-13 |
| 8 | Full compliance with WordPress core guidelines | 2026-10-13 |
| 9 | PHP namespace `EasyQ\` (capitalized, as recommended by the PHP coding standards handbook) | 2026-10-13 |
| 10 | Site-wide counts are invalidated and recalculated on read instead of being updated incrementally | 2026-10-13 |
| 11 | The post type `NOTE` is kept for close reasons | 2026-10-13 |
| 12 | Category changes update posts and counts right away instead of needing a separate recalculation | 2026-10-13 |
| 13 | Approval and confirmation apply to new registrations only; existing users are treated as approved and confirmed | 2026-10-13 |
| 14 | Posting questions, answers and comments needs an account by default (privacy) | 2026-10-13 |
| 15 | WordPress administrators always keep `easyq_manage`, whatever the role mapping says | 2026-10-13 |
| 16 | Favorites, notices, wall and message endpoints come with their features in phase 7 | 2026-10-13 |
| 17 | Frontend forms work without JavaScript and are sent to the REST API internally (same checks), followed by a redirect with a message | 2026-10-13 |
| 18 | Blocks reuse core class names and core block style handles (buttons, search, pagination, post template, post terms) and the core flex layout support, so the theme styles them | 2026-10-13 |
| 19 | Views are counted once per visitor and hour using a salted hash in a transient; no IP address is stored | 2026-10-13 |
| 20 | The users list "by points" shows users who took part (as in Q2A); on multisite, users of other sites get a profile only once they took part here | 2026-10-26 |
| 21 | Uploaded avatars are cropped to a square, stored in the Media Library and replaced or deleted with the user's choice; the avatar is stored per site. Removed in 1.1.0 (decision 92) | 2026-10-26 |
| 22 | The account page is excluded from search engines; profile sections have their own canonical address | 2026-10-26 |
| 23 | Q&A pages are added to menus as variations of the core Navigation Link block instead of a REST search handler, which the link search does not query | 2026-10-26 |
| 24 | User profiles are left out of the sitemaps unless the site owner enables `sitemap_users` (privacy by default; Q2A lists them by default) | 2026-10-26 |
| 25 | Feeds are not available when visitors may not view the Q&A area; they name each author as core's feeds do (first without author names, changed on the owner's word of 2026-11-21: as close to core as possible, F-234) | 2026-10-26 |
| 26 | The rewrite rules are rebuilt whenever they change (hash of the rules), not only when the base slug changes, so updates that add routes work without saving the permalinks | 2026-10-26 |
| 27 | Classic themes get the same block templates, rendered between the theme's header and footer, instead of separate PHP templates | 2026-10-26 |
| 28 | Answer and comment forms are sent in the background to the regular form handler and the page is updated with the Interactivity Router, so both ways share one implementation | 2026-10-26 |
| 29 | Counts in question lists keep their width through core flex child sizing, and text areas use `cols="45"` like the core comment form, so themes without form styles stay usable without plugin CSS | 2026-10-26 |
| 30 | Block settings with a Q2A counterpart default to the site setting (empty or 0) instead of copying its value, so changing the site setting later reaches every block that was not changed | 2026-10-27 |
| 31 | Minimum PHP version 8.2: about two thirds of WordPress sites run PHP 8.2 or later, only about a sixth 8.4 or later (wordpress.org statistics, October 2026); PHP 8.2 gets security fixes until December 2026; reviewed on 2026-12-16, the owner keeps 8.2: the minimum follows what the code needs and what sites run, not the support of PHP, and the engine improvements of newer versions reach easyQ on any site that runs them. It is reviewed again with each major version. PHP 8.1 has none since December 2025. The code needs no feature newer than PHP 8.1 | 2026-10-27 |
| 32 | CI runs on GitHub Actions only, now that the repository is public: runs are free, pull requests from contributors are checked, and Plugin Check uses the official action on the release archive | 2026-10-27 |
| 33 | `allow_no_category` and `allow_no_sub_category` are checked on the server for every way a question gets a category; Q2A enforces `allow_no_sub_category` only in its category picker. A question may always keep the category it has | 2026-10-28 |
| 34 | Moving the questions of a category to another category also tells the search providers, as moving a single question does | 2026-10-28 |
| 35 | The Q&A level of each role and the deletion of all data on uninstall can only be changed by users with `manage_options`; other users who manage easyQ do not see these fields. Otherwise they could make whole roles administrators, which Q2A does not let administrators do | 2026-10-28 |
| 36 | The moderation list shows visible posts to every moderator, but posts awaiting approval and hidden posts only where the moderator may handle them, as Q2A checks for each post. `easyq_moderate` also covers users who may only delete hidden posts, who may open the Q2A page `admin/hidden` | 2026-10-29 |
| 37 | The IP address screen does not show the host name: Q2A looks it up with `gethostbyaddr()`, which is a request to a name server | 2026-10-29 |
| 38 | Deleting a question through the REST API responds with `deleted` and the deleted item instead of a 404 for the missing question; the form then goes to the start page (since decision 51 with `previous`, as core) | 2026-10-29 |
| 39 | Saving the points settings recalculates the points of all users at once, with set-based statements, instead of the separate batch run of Q2A | 2026-10-29 |
| 40 | User titles are part of the points settings and edited as one table; a title can be removed by clearing it | 2026-10-29 |
| 41 | A new user field takes its name from the label if none is given, as in Q2A; the name cannot change later, as it is part of the user meta key | 2026-10-29 |
| 42 | The easyQ menu opens with the dashboard; moderators, who may not see it, get the Posts screen as the first entry | 2026-10-29 |
| 43 | The tools run in batches without stored state: each call returns the step and the last item, which the next call passes back. The search index, the counts of posts and the hotness are recalculated by question or post ID | 2026-10-29 |
| 44 | Deleting hidden posts needs a confirmation on the tools screen, as it cannot be undone; Q2A starts it with one click | 2026-10-29 |
| 45 | The settings tabs follow the layout of the core settings screens instead of one row per setting: only core markup and classes, plus a small script that disables points minimums that do not apply instead of hiding them, as core does, so nothing moves while the page loads (without JavaScript they stay enabled) | 2026-10-29 |
| 46 | The forms (ask, answer, comment, edit, close, profile) use the markup of the comment form block (`wp-block-post-comments-form` around a `comment-form` form) and load its style handle, because themes style text fields only inside core blocks; with it, each theme shows them like its comment form. Selects stay as core leaves them: no core block and none of the default themes style them, so they look like the core category and archive dropdowns; a theme that sets the `select` element in `theme.json` styles them | 2026-10-29 |
| 47 | The vote buttons sit in a buttons block (`wp-block-buttons`) like every core button, because themes such as Astra style outline buttons only there | 2026-10-29 |
| 48 | Classic themes show the Q&A pages with their own page template and a page that stands in for the Q&A page, as bbPress does, instead of only between header and footer; the theme prints the title. Measured with Astra, GeneratePress, Kadence, OceanWP and Hello Elementor (replaces the layout part of decision 27) | 2026-10-29 |
| 49 | The start page and the questions page are two pages, as in Question2Answer: the start page lists the recent questions and answers (`page_size_home`, new setting), `questions/` the questions with their sort orders. They had been one page with the sort orders of `questions/`, without the list of questions and answers; the navigation names them Q&A and Questions, as Q2A does | 2026-10-29 |
| 50 | Closing a question opens the question page in the state `close` (`?easyq_close={id}`), and the form appears below the question text with a cancel link, as Q2A does with `state=close`; it was a fold-out form inside the row of action buttons, which pushed the buttons aside | 2026-10-29 |
| 51 | The REST controllers follow `WP_REST_Controller` strictly: one controller per resource (posts, categories and tags, IP addresses now apart), `get_item_schema()` cached in `$this->schema` with `add_additional_fields_schema()`, `prepare_item_for_response()` with `register_rest_field()` and `filter_response_by_context()`, contexts on every property and a `context` argument on reading routes, `deleted` with `previous` after deleting. The edit and close states of the question page are handled like core's `replytocom`: not indexed, linked with `rel="nofollow"`, cancel links back to the post | 2026-10-29 |
| 52 | Phase 7 is split into 7a to 7e, each with a core model followed in all its parts: `wp_notify_postauthor()` and `wp_notify_moderator()` for notifications (filters for recipients, subject, text and headers, `switch_to_user_locale()`, decoded site name, `From` and `Reply-To`), `wp_new_user_notification_email` and `wp_new_user_notification_email_admin` for registration mails, the Settings API and a list table for the template editor, `WP_REST_Controller` for new endpoints, comments for the wall, `wp_send_user_request()` with its request keys for double opt-in, `wp_schedule_single_event()` for newsletter batches | 2026-11-04 |
| 53 | Email placeholders use core's `###NAME###` format instead of Q2A's `^name`; edited templates are stored in one option, without a table of their own; mails are plain text as in Q2A and core, HTML only through a filter | 2026-11-04 |
| 54 | The privacy exporters and erasers of favorites, events, messages and wall posts come with their blocks in phase 7, not in phase 8, so that no personal data exists without them | 2026-11-04 |
| 55 | Of the user settings (5.4), notices go to 7c and the welcome text to 7a; registration text, terms with stored consent and blocked user names go to phase 8, as the consent record belongs to the privacy work | 2026-11-04 |
| 56 | Until the captcha of phase 10, the feedback form is protected by a rate limit, a deliberate addition to Q2A, which only offers a captcha there. The limit stays now that captcha plugins hook into the form (decision 91). Removed in 1.1.0 with the form (decision 92) | 2026-11-04 |
| 57 | The tab Email holds all settings about emails, also `moderate_notify_admin` and `flagging_notify_*` from Q2A's Spam page and `register_notify_admin` from its Users page. `feedback_enabled` and `email_privacy` follow with the feedback form in 7e, as a setting gets its field once it works | 2026-11-04 |
| 58 | Rows of a list or post use core's columns, as the comment template of Twenty Twenty-Three does: a fixed column beside a free one, stacked on phones. Only `wp-block-column` lets long words break inside flex rows; titles take `wp-block-post-title` and related questions `wp-block-latest-posts` for the same reason. Tags stay on one line where the theme says so: Twenty Twenty-Five sets `white-space: nowrap` on `.wp-block-post-terms a`, for core's own terms block as well | 2026-11-05 |
| 59 | Buttons with the outline style are rendered through the core button block, whose style variation support adds the class and styles that make them outlined in every theme. On classic themes, whose blocks easyQ renders before the head, those styles are printed in the footer after the global styles, as in core | 2026-11-05 |
| 60 | The templates set a hierarchy of sizes by default, with the `fontSize` attribute and the presets of the theme as core patterns do, no CSS of their own: list titles `medium`; votes, tags, sort links, breadcrumbs, authors, comments and related questions `small`. Users change them in the Site Editor | 2026-11-05 |
| 61 | Favorites use `POST` and `DELETE /favorites`, and the button adds them with the markup of the vote button. One page lists questions, users, tags and categories, each list paged on its own instead of Q2A's sub-pages. Favorites are private; only the user sees them | 2026-11-05 |
| 62 | Updates port the streams of Q2A with their limits (5 events per question, 50 per stream, shared streams from 10 followers on), driven by the events. Unlike Q2A, streams are trimmed by time and ID, as events of the same second would otherwise go together, and deleted posts and users leave the streams at once | 2026-11-05 |
| 63 | Notices follow Q2A: for first-time visitors with the cookie `easyq_noticed`, which is set only after dismissing a notice or being logged in on a Q&A page, for new users until dismissed, and for single users in `usernotices`, added with `Services::notices()->add()` as Q2A has no form for them. The texts allow the HTML of posts | 2026-11-05 |
| 64 | Walls and private messages share the messages table as in Q2A and follow its rules: authors delete their wall post until someone else posts after it; a private message is gone once both sides deleted it; without the message history messages are only emailed. Lists take the markup of the core comment template. Deleting a user, or erasing their data, deletes the messages they wrote or received and the posts on their wall | 2026-11-06 |
| 65 | The feedback form follows Q2A and `wp_notify_moderator()`: a plain mail to the site owner with `Reply-To` set to the sender. The browser of the sender is left out of the mail, as nobody needs it to answer; the IP address stays for abuse. A rate limit of its own protects the form, next to the captcha a plugin may add (decisions 56 and 91). Nothing of the feedback is stored but the counts of the limit. Removed in 1.1.0 (decision 92) | 2026-11-06 |
| 66 | The newsletter goes only to users who subscribed on their account page and confirmed by email, unlike Q2A, which mails everyone who did not opt out. The confirmation does not use `wp_send_user_request()` as decision 52 planned: core only allows its own two request types (`_wp_privacy_action_request_types()`, without a filter). It follows core's confirmation of a new email address instead: a random key, stored only as a hash, with the expiry of core's request keys; it is confirmed with a button, as mail scanners open links. The time of the consent is kept. Sending runs in batches of `mailing_per_minute` by `wp_schedule_single_event()`. Removed in 1.1.0 (decision 92) | 2026-11-06 |
| 67 | Every block declares the block supports of its core counterpart (`post-title`, `post-terms`, `post-template`, `comments`, `group`, `avatar` and others): anchor, gradients, the full typography set, border, text alignment on text blocks, block gap on flex rows, alignment on containers; `get_block_wrapper_attributes()` renders them, so nothing changes in the render code. Keywords on every block, variations for the question and user lists, the heading level in the toolbar as on core headings | 2026-11-06 |
| 68 | Phase 6 addendum: the Q2A settings `page_size_hot_qs`, `page_size_una_qs`, `page_size_tag_qs`, `page_size_search`, `show_a_form_immediate`, `show_custom_ask`/`_answer`/`_comment` with their texts, `show_user_titles` and `match_related_qs` get fields and readers, with the Q2A defaults. `voting_on_q_page_only`, `show_when_created`, `show_view_counts` and `show_view_count_q_page` are removed, as placing the blocks does their job, and `allow_view_q_bots`, as there is no bot detection; stored values vanish with the next save. The answer button opens the form in place with JavaScript and through `?easyq_answer={id}` without, which is not indexed, like the edit and close states. Settings without a field change only through `Options::update()` or WP-CLI, with the type of their default; submitted values for them are dropped | 2026-11-06 |
| 69 | Theme compatibility follows only official WordPress mechanisms and correctly built block themes: block templates use the template part of each area that `theme.json` declares (the slug `header` or `footer` only without one), the first one listed, which is the part the theme's own index template uses in all block themes of the test environment, also where variants follow (Twenty Twenty-Two, Twenty Twenty-Five); a test compares the two for every installed block theme; buttons take the font size of their block as class or inline style through the style engine, as the typography support of core does, instead of a fixed `has-small-font-size`, so the layouts set `fontSize: small` on votes and actions and themes without a `small` preset keep their button size; other buttons sit in a rendered core buttons block, the message lists use the pagination block, and form fields carry the classes of the core comment form (`comment-form-comment`, `-author`, `-email`, `-cookies-consent`, `comment-notes`, `p.form-submit.wp-block-button`). Canonical and JSON-LD go through the filter `easyq_print_seo_meta`, off when Yoast SEO or Rank Math is active. Every button keeps the style variation CSS that core prints for each outline button block; that is core behaviour and stays. Profile field values and the time of the last post are stored per site, like the other user meta; values stored before are not moved, as there is no live site yet | 2026-11-06 |
| 70 | Block options that a core block has take its attribute name, default and markup: `format` with the date format picker of the core Date block (empty for the site format, passed to `wp_date()`), `linkTarget` as toggle “Open in new tab” and `rel` as on the core Title, `isLink`, `showTitle` and `level` as on the core Comments Title, `label`, `showLabel`, `buttonText` and `buttonPosition` with the classes of the core Search block, `midSize` of the core Page Numbers, `showHierarchy`, `showEmpty` and `displayAsDropdown` of the core Terms List. Differences: the target is only written for a new tab (core also writes `_self`); labels and button texts are plain text (core allows HTML); the search fields have no icon button and no width; the category dropdown is a form with a button that sends the route as query variables, so it works without the script core uses; the messages block has a heading only in a conversation. Blocks with several rows choose them with `rows`, an array of keys in the order of the block; without the attribute the profile fields block shows all fields, also those added later | 2026-11-06 |
| 71 | The extra question field follows Q2A's `extra_field_*`: off by default; while on, the ask and edit forms of questions have a text field labelled with the prompt (a general label if it is empty), stored as post meta `easyq_extra` like `qa_q_extra`; while off, submitted values are ignored and stored ones stay. Question pages show it with its label only if `extra_field_display` is on, through the block `easyq/post-extra`, a dedicated block because a bound paragraph cannot hide itself while the field is off or empty; the binding source `easyq/post` offers the key `extra` with the same rule. The REST API takes `extra` when asking and editing and returns it as `rendered` (empty unless pages show it) and `raw` (edit context); lists load the values with one query | 2026-11-06 |
| 72 | Avatar sizes follow core, which has no site setting for them (Settings → Discussion only turns avatars on and off): they are the `avatarSize` attributes of the author and avatar blocks, which replace Q2A's seven `avatar_*_size` settings. The defaults are those of the core counterparts: 48 on the author block as on Post Author, 96 on the avatar block as on Avatar; on the question page answers show 40 as core's comment template | 2026-11-06 |
| 73 | Phase 6 addendum: `show_c_reply_buttons` and `do_complete_tags` work as in Q2A. A comment gets a Reply button (rule `reply_button` of `Permissions::post_rules()`) while its question or answer offers comments; it opens that post's comment form, as Q2A's button toggles the form of the parent. Without JavaScript it is a link with `?easyq_comment={id}` and the anchor of the form, which is not indexed, like the Answer button; with JavaScript the Interactivity API opens the form, moves the focus into it and keeps `aria-expanded` in step through the shared state `commentForms`, also when the form is closed by its summary. Tag suggestions use a `<datalist>` instead of Q2A's list of links below the field: browsers show and announce it as the suggestions of the field, and choosing one completes the word being typed while keeping the tags before it. The script asks the existing `GET /easyq/v1/tags?search=` for up to `page_size_ask_tags` popular tags with the typed prefix, instead of Q2A loading all tags into the page; without JavaScript the field stays a plain text field. Tag and category terms carry the class `taxonomy-easyq-tag` or `taxonomy-easyq-category`, as core adds `taxonomy-{name}` to its Post Terms block (decision 18) | 2026-11-06 |
| 74 | A list block that renders without a `queryId`, e.g. a pattern referenced in a theme file, gets one from `Lists::next_id()` through `render_block_data` (1000 upwards, in rendering order), so its template, pagination and "no results" blocks share it and two such lists page on their own; the editor assigns IDs from 100, the templates use 1 to 3. The tag suggestions call the public `GET /tags` without the REST nonce, so a cached page with a stale nonce still gets them | 2026-11-07 |
| 75 | Every block that is not tied to a parent block has an inserter preview, as 85 core blocks do; core leaves it out only on blocks inside another block (Post Template, Comment Template, the pagination parts). Like core's post blocks, whose `example` is `{}` or `{ viewportWidth: 350 }`, the preview shows the editor placeholder of the block when there is no question or user; the post and user blocks with a core counterpart take its `viewportWidth`. A test fails on a block without keywords or without a preview | 2026-11-08 |
| 76 | Phase 8 is built in the blocks 8a to 8e. 8a: stored IP addresses are removed once a day, scheduled on `init` like `wp_schedule_delete_old_privacy_export_files()` and cleared on deactivation and on uninstall of every site; the counters of the rate limits only count within their hour, so they go with the next run. The suggested privacy policy text describes the current settings instead of every option, in the markup of the suggested text of core | 2026-11-10 |
| 77 | 8b: posts, votes, flags and profiles get exporters and erasers after those of core comments and the core user exporter. Posts keep their content and lose their author by default, as core comments and `qa_delete_user()` do; the site owner can choose to delete the posts nobody else replied to (`erase_posts`), as a moderator could. Votes and flags are deleted as by `qa_delete_user()`. Points, level, approval or block and email settings belong to the account, which core keeps as well; the erasure reports them as retained. The vote removal of `User_Events::remove_data()` becomes `remove_votes()` for both | 2026-11-13 |
| 78 | 8c: the registration settings of Q2A work on the registration form of `wp-login.php`: the text above the form, the profile fields, a required terms checkbox and, with a newsletter, an unticked opt-in that starts the double opt-in. Blocked usernames, blocked IP addresses and the hourly limit of registrations are checked in `registration_errors`. The login limit counts failed logins only, unlike Q2A, which counts every attempt on its login page: apps and offices behind one address log in often with the right password, and core's own login screen has no such limit. The consent to the terms is proof and stays with the account on erasure. The network sign-up of multisite (`wp-signup.php`) gets the limits, the blocked IP addresses and the blocked usernames; the text, the profile fields, the terms and the newsletter stay on the registration form of a site, as the sign-up creates users for the whole network before they belong to a site. Addendum after the security review: Q2A shows the handle, WordPress the display name, so blocked words are also checked in the display name and nickname that users set on their profile screen or through the REST API. The limits and blocked IP addresses on core's login and registration, and the newsletter opt-in, were removed in 1.1.0 (decision 92) | 2026-11-14 |
| 79 | 8d: `wp easyq recalc [<tool>...] [--all] [--yes]` runs the batches of the tools screen (`Tools::run()`) to the end, so large sites can recalculate without a browser. The tools are named with hyphens, as WP-CLI commands are, and checked by the synopsis; they run in the order of the tools screen, whatever order they are given in. `--all` leaves out `delete-hidden`, which asks once before it starts, as the checkbox on the screen does, unless `--yes` is given. There is no capability check, as core commands have none: WP-CLI runs with the rights of the server, and `--user` sets who runs the tools. On multisite the site is chosen with `--url`, as with core commands. A progress bar shows each step with items, and the object cache is cleared after each batch, as core commands do on long runs. Statistics stay on the dashboard; there are no further subcommands | 2026-11-14 |
| 80 | 8e: Site Health gets three direct tests, so the weekly scheduled check of core runs them too: the database tables (critical if the stored schema version is older than the plugin's or `dbDelta()` would still change a table; the changes are listed), the permalinks (recommended with plain permalinks, as the Q&A addresses then consist of query parameters) and the read-only mode (recommended while it is on, as core does for discouraged search engines). The Info tab gets an easyQ section with the versions, the size of the tables, the counts, the address, the search provider and the settings that matter for support. There is no test of scheduled events, as core reports missed and late ones, those of easyQ included, and none of the search index, which has no reliable signal: a title without indexable words looks unindexed, and other search providers keep their own index | 2026-11-14 |
| 81 | The forms of the Q&A pages answer a failure with the page itself, in the same request, as `wp-login.php` answers a failed login: the message, the field errors and what the user typed live in that request only (`Flash::keep()`), also after an expired nonce, and each form that appears once per post shows only its own. A refused request stores nothing. A success redirects, and only its message is stored for the next page, in a transient under a token of letters and digits that is read with its case. Forms sent in the background get that page as HTML and show it with the Interactivity Router. Replaces the redirect with a stored message after failures (F-5, F-6, F-16, F-17) | 2026-11-15 |
| 82 | The read-only mode follows the maintenance mode of Q2A (`qa-include/app/page.php`) in what it refuses: every change by users who do not manage easyQ, favorites, deleting, feedback, notices and the links that stop emails included. It is checked once, in `rest_request_before_callbacks` for every request of the easyQ API that is not GET, HEAD or OPTIONS, so the forms and new routes are covered, and in the Q&A section of the profile screen, which is shown disabled. Unlike Q2A, reading stays open (F-12) | 2026-11-15 |
| 83 | Profiles follow core, not Q2A, which shows every account: as `WP_REST_Users_Controller` shows users, a profile, its wall and its page are public once the user took part in the Q&A area (a row of points, which only an action there writes); until then only the user and those who may list or edit users see them. The date of the registration is in the edit context of the REST API and in the row "Member for" only for them (F-13) | 2026-11-15 |
| 84 | Avatar uploads stay a feature, as in Q2A, without the core capability `upload_files`, but the setting is off by default, unlike Q2A (`avatar_allow_upload` is 1 there), so a site owner allows uploads to the Media Library on purpose. The attachment is the file the image editor saved, also when `image_editor_output_format` maps it to another type, and the original with its metadata is deleted (F-34). Removed in 1.1.0 (decision 92) | 2026-11-15 |
| 85 | Decision 31 reviewed before the release: the minimum stays PHP 8.2. Security fixes of PHP 8.2 end in December 2026, but the code needs nothing newer than PHP 8.1, and raising the minimum would leave about a third of WordPress sites without updates; it is reviewed again with the next minor version | 2026-12-01 |
| 86 | Decision 2 is met through translate.wordpress.org: `de_DE` and `de_DE_formal` are imported there and reach sites as language packs, which core loads just in time from `wp-content/languages/plugins/` (`_load_textdomain_just_in_time()`, `load_script_textdomain()` in `wp-includes/l10n.php`). Nothing is bundled: `load_plugin_textdomain()` is discouraged since WordPress 4.6 (Plugin Check warns), and bundled JSON files would take precedence over newer language packs. `languages/easyq.pot` and `Domain Path` stay for translators outside WordPress.org | 2026-12-01 |
| 87 | The first release is 1.0.0, tagged `1.0.0` as core and the Subversion `tags/` folder name versions; `@since` names 1.0.0, the first published version, since 0.1.0 was never released | 2026-12-01 |
| 88 | The slug `easyq` is asked for when the plugin is submitted, so that it matches the text domain | 2026-12-01 |
| 89 | Screenshots in English, made reproducibly with Playwright in the test environment; screenshots, icon and banner live in `.wordpress-org/`, which the release archive leaves out; the first version goes to Subversion by hand, later ones through a GitHub Action on the tag | 2026-12-01 |
| 90 | Before the release, the round over the whole matrix of 2026-11-17 to 2026-11-19 and the cross-check of 2026-11-22 count as the round the review rules ask for; phase 9 reviews the rows it touches and ends with a full closing run on the release candidate | 2026-12-01 |
| 91 | easyQ has no captcha and no rich editor of its own. A captcha plugin hooks into the forms to ask, answer and comment as into core's comment form (the feedback form went in 1.1.0, decision 92), with an action before the button (`easyq_{type}_form`) and a filter that may refuse with a `WP_Error` (`easyq_{type}_errors`), from the forms and the REST API alike; core's registration and lost password forms keep their own hooks. A rich editor is planned as a separate add-on plugin; 1.0.0 uses the plain textarea of core's comment form (F-335) | 2026-12-05 |
| 92 | easyQ takes over no job that WordPress controls itself or for which the admin uses a WordPress plugin (owner's rule of 2026-12-11). Removed in 1.1.0 by the owner's word of the same day: the login limit and the blocked IP addresses on core's login and registration (decision 78; the blocked IP addresses still stop posts and votes on the Q&A pages), the rewritten new-user emails of core and the switched-off admin notification, the newsletter, the own sender address and name of the emails, the feedback form, and the avatar upload (decision 84; profile pictures come from core's `get_avatar()`, from Gravatar or an avatar plugin; uploaded images stay in the Media Library). Kept: the canonical link and the structured data of the Q&A pages, which core's `rel_canonical()` does not cover (filter `easyq_print_seo_meta`). The update to 1.1.0 removes the options, user meta, transients and scheduled events of the removed features | 2026-12-11 |
| 93 | The author of a post a moderator hides or rejects is told, and why (owner's word of 2026-12-16, F-496; Question2Answer, core and bbPress say nothing, Discourse sends a message with the reason). Hiding and rejecting take an optional reason of at most 1000 characters: `reason` together with `status: hidden` in the REST API, and in the admin a page that asks for it before the posts are hidden, after the page of `wp-admin/comment.php` that shows a comment before it is marked as spam. The reason is kept as post meta `easyq_hide_reason` until the post is shown again, shown with the status of the post and in the REST API to those who see the hidden post (its author and who may hide it), exported with the personal data of the author and removed when they are erased. The emails `hidden` and `rejected` go to the account of the author whether or not it asked for emails about answers, as they are no notification one subscribes to, and for a post without an account to the address left and confirmed for notifications; the setting `notify_author_hidden` on the Email tab turns them off. No email when the author hides their own post, when the system hides it (erasure), or when a button hides all posts of a user or an IP address, which is a measure against spam. On the Q&A pages the Hide and Reject buttons of a post of someone else open the page in the state `hide` (`?easyq_hide={id}`) with the same field below the post, as the Close button does (decision 50); the button of the author's own post hides at once. Whether this meets Article 17 of the Digital Services Act is for the site owner to have checked. | 2026-12-31 |
| 94 | The translations kept for translate.wordpress.org are German (informal and formal), Spanish (Spain), French, Italian, Japanese and Portuguese (Brazil) (owner's word of 2027-01-01). The Dutch, Polish, Russian, Simplified Chinese and Turkish files of 2026-12-05 were removed: each language has to follow every new string and needs a native speaker to approve it, and the owner keeps the languages he plans for. Other languages come from translators on translate.wordpress.org, as for any plugin | 2027-01-01 |
