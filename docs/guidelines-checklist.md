# WordPress guidelines checklist

How easyQ meets the WordPress developer documentation, chapter by chapter. Checked
on 2026-10-29 against WordPress 7.1.4. Checked again on 2026-11-14 for the REST API,
the forms, the admin screens, the settings and the uploads (rows A, B, F, G and I of
[review.md](review.md)), against the handbooks and against core; the evidence is in
the evidence section of that day. Checked on 2026-11-15 for the rows C, D, E, H and
J to Q; their chapter and evidence follow at the end. Checked on 2026-11-17 for the
whole matrix: the rows that changed name their findings. A **Met** without evidence
there counts as not checked.

Sources:

- [Plugin Handbook](https://developer.wordpress.org/plugins/)
- [Code Reference](https://developer.wordpress.org/reference/)
- [Common APIs Handbook](https://developer.wordpress.org/apis/),
  [REST API Handbook](https://developer.wordpress.org/rest-api/),
  [Block Editor Handbook](https://developer.wordpress.org/block-editor/)
- [Developer Blog](https://developer.wordpress.org/news/) and
  [dev notes](https://make.wordpress.org/core/tag/dev-notes/) for recent changes

Status: **Met**, **Open** (with the phase it belongs to), **Not used** (easyQ has
nothing the chapter applies to), **Kept** (a deliberate choice, with the reason and
the word of the site owner). A status with **F-n** names an open finding in
[findings.md](findings.md).

Automated checks cover part of this on every change: PHPCS with the WordPress Coding
Standards (escaping, sanitizing, nonces, prepared SQL, i18n), Plugin Check, PHPStan,
axe, every Q&A page at 320 pixels and the buttons against the core block in 21 themes,
PHP messages on the pages, the number of queries of every list, named hook callbacks, the options an uninstalled site keeps, the documents against the
code, and known vulnerabilities of the dependencies.

## Plugin basics

| Rule | Status | Where |
| --- | --- | --- |
| Header: name, description under 140 characters, version, `Requires at least`, `Requires PHP`, license, text domain, domain path | Met | `easyq.php`; Plugin Check reads the header; `Docs_Test` holds the version against the other places that name it |
| Prefix of at least four letters for everything global | Met | Namespace `EasyQ`; options, transients, meta, capabilities, hooks, blocks, REST namespace, cookies `easyq_`; PHPCS `PrefixAllGlobals` |
| Only the main file and `uninstall.php` in the root; other files in folders | Met | `includes/`, `blocks/`, `src/`, `languages/`; tooling files are left out of the release archive (`.gitattributes`); `Docs_Test` (every path of the root is either shipped or left out of the archive, once) |
| `ABSPATH` check in files with code outside classes | Met (`Direct_Access_Test`, since F-215 on 2026-11-20) | Every PHP file; `uninstall.php` checks `WP_UNINSTALL_PLUGIN` |
| Admin code loaded with `is_admin()`, capabilities still checked | Met | `includes/class-plugin.php`, each screen checks its capability; `Admin_Capabilities_Test` |
| Activation creates tables and defaults | Met | `Database\Installer::activate()`, network-wide on multisite; `Installer_Test`, `Multisite_Installer_Test` |
| Deactivation removes temporary data only, never content | Met | `Installer::deactivate()` deletes the rewrite rules; flushing in the same request would add the easyQ rules again; `IP_Retention_Test` (the scheduled events go, the tables stay) |
| Uninstall in `uninstall.php` with the `WP_UNINSTALL_PLUGIN` check; deletes options, tables and meta, on every site | Met | `uninstall.php`, `Uninstaller` (only when the site owner chose to delete the data); on a network, the sites easyQ installed, five a request beforehand under Network Admin → Plugins → Remove Q&A Data as `network/upgrade.php` (`Network_Removal_Test`) |
| Paths and URLs through `plugins_url()` and friends, nothing hardcoded | Met | `\EasyQ\PLUGIN_FILE`, `plugins_url()`; `Core_Structure_Test` (every script from `plugins_url()` and the build folder) |

## Security

| Rule | Status | Where |
| --- | --- | --- |
| Capability checks with `current_user_can()` for every action | Met | REST `permission_callback`s, admin screens, `Capabilities` (meta capabilities); `REST_Roles_Test`, `Admin_Capabilities_Test`, `Capabilities_Test` |
| Refusals worded and shown as in core | Met (F-270; `Admin_Guards_Test::test_a_refusal_has_the_page_of_core`, `test_every_refusal_of_the_admin_and_every_general_refusal_is_worded_as_in_core`) | A refused screen or change stops with core's page (`Admin\Refusal::stop()`: `<h1>You need a higher level of permission.</h1><p>Sorry, you are not allowed to …</p>`, 403, as `wp-admin/options.php`, `edit-tags.php`); the general sentence of the REST API, the forms and the messages is core's "Sorry, you are not allowed to do that." (`WP_REST_Server`) |
| Sanitize input, validate before saving | Met | Settings API through `sanitize_option_{option}` with a named callback, REST argument schemas, services validate; the forms hand on what was typed and the REST API sanitizes (F-5); `Settings_Test`, `Form_Handler_Test`, `Post_Validator_Test` |
| Escape late, on output | Met | PHPCS `EscapeOutput` |
| Nonces on forms and links that change something | Met | Admin forms and row actions, site forms, each per action and post as core's `delete-comment_{id}` (`Form_Handler::nonce_action()`, `easyq-post-{action}_{id}`); REST uses the core `wp_rest` nonce. Evidence: `Form_Handler_Test`, `Posts_Screen_Test`, `Users_Screen_Test` |
| SQL only through `$wpdb->prepare()` | Met | PHPCS `PreparedSQL`, fixed SQL with placeholders |
| Redirects with `wp_safe_redirect()` | Met | No `wp_redirect()` in the code; PHPCS `SafeRedirect` |

## Hooks

| Rule | Status | Where |
| --- | --- | --- |
| Own hooks prefixed, named as core names its hooks and documented | Met (F-281; `Docs_Test`: every filter applied and every hook of others fired, `Events::HOOKS` against the document, the names written out with `before_` as a prefix, no name of core's own, every listener on a hook that is fired, the dynamic hook documented as core documents its own; `User_Events_Test`: what core reports fires no action of easyQ again) | `easyq_*`, [hooks.md](hooks.md), doc blocks at each hook |

## Privacy

| Rule | Status | Where |
| --- | --- | --- |
| Suggested privacy policy text (`wp_add_privacy_policy_content()`) | Met (`Policy_Text_Test` reads the promises against the code) | `EasyQ\Privacy\Policy_Text` on `admin_init`, in the markup of the suggested text of core, following the settings (section 11 of the [feature mapping](feature-mapping.md)); `Policy_Text_Test` |
| Personal data exporter and eraser | Met (`Personal_Data_Test`): every kind of data in pages of 500, everything stored is exported | `EasyQ\Privacy\Privacy`, `Post_Data` and `Profile_Data` after `wp_comments_personal_data_exporter()` and `_eraser()`: posts, votes, flags, profile, favorites, updates, notices, messages, wall posts and the newsletter, 500 posts per page; `Personal_Data_Test`, `Privacy_Test` (decisions 54 and 77) |
| Users visible to visitors as core shows them | Met | `User_Query::is_shown()` after `WP_REST_Users_Controller::get_item_permissions_check()`: public once a user took part; the registration date in the edit context only (`shows_registration()`), also for the row "Member for" of the profile block. Evidence: `Users_REST_Test`, `User_Blocks_Test`, counter-checks in the commit of F-13 |
| No tracking, privacy by default, collect only what is needed | Met | No external requests; IP addresses optional shortened and removed after `ip_retention_days` (`IP_Retention_Test`) |
| Consent recorded where it is asked | Met | Newsletter (time of the confirmed opt-in) and the registration terms (`Users\Registration`: time and text), both exported; the registration form adds its parts through `register_form` and `registration_errors` (`Registration_Test`). On a network the sign-up of `wp-signup.php` asks for the same fields and terms (`signup_extra_fields`, `wpmu_validate_user_signup`), keeps them in the sign-up meta and saves them when the account is activated (`wpmu_activate_user`); evidence: `Registration_Test` on the multisite suite |

## Administration menus

| Rule | Status | Where |
| --- | --- | --- |
| Top-level menu only if needed | Met | easyQ has nine screens; a single page would belong under Settings; Read on 2026-12-07: nine entries under one menu (`add_submenu_page()` in `includes/admin/`) |
| Capability per screen | Met | `easyq_manage`, Posts from `easyq_moderate`; `Admin_Capabilities_Test` |
| Menu icon | Kept | `dashicons-format-chat`. Core paints a menu icon in the colors of the admin color scheme only as `data:image/svg+xml;base64,` (`wp-admin/menu-header.php`, `wp-admin/js/svg-painter.js`), which needs `base64_encode()`, discouraged by the coding standards; other data URIs show as a plain image. Registered icon names need WordPress 7.2, above the minimum of 6.7. Checked on 2026-11-15 |

## Settings

| Rule | Status | Where |
| --- | --- | --- |
| Settings API: `register_setting()` with `default`, sections, fields, `options.php`, `add_settings_error()` for a value that cannot be saved | Met | `Settings\Registry`, `Settings\Fields::problem()`, `Admin\Settings_Screen`; evidence: `Settings_Test` (every field that can refuse a value, read from the sections) |
| Layout of the core settings screens | Met | Sections with headings; related settings in one row with a fieldset (Settings → Discussion); dependent fields disabled, not hidden (Settings → Reading); `Settings_Test`, `settings.spec.js` |
| Design system of 7.1 (`@wordpress/theme`, `--wpds-*` tokens, `ThemeProvider`) | Not used | It styles React interfaces built from `@wordpress/components`; the classic admin styles (`forms.css`, `common.css`, `list-tables.css`) do not use it. easyQ's screens are Settings API and list table pages with core classes; the editor controls come from `@wordpress/components` and take the tokens from core |

## Metadata, post types and taxonomies

| Rule | Status | Where |
| --- | --- | --- |
| User meta prefixed and site specific on multisite | Met | `Users\Site_Meta`, also for profile field values and the time of the last post; `User_Fields_Test`, `User_Levels_Test` |
| Custom post types and taxonomies | Kept | Custom tables instead (decided 2026-10-13). The handbook explains post types but neither requires them nor rules out tables; `dbDelta()` is the core way to create them. The Q&A data needs indexed columns for its lists (hot, unanswered, votes, per category), per-user votes and flags, points, rate limits and a word index; as post meta these would be unindexed joins. In exchange, core screens, export, revisions and plugins that only know posts do not cover the Q&A content; easyQ provides its own screens, sitemaps, feeds and a search provider interface, and the privacy tools follow in phase 8. See the [feature mapping](feature-mapping.md), section 1 |

## Users

| Rule | Status | Where |
| --- | --- | --- |
| Check capabilities, not roles | Met | Meta capabilities in `map_meta_cap`; easyQ adds no roles; `Capabilities_Test` |

## Email

| Rule | Status | Where |
| --- | --- | --- |
| `wp_mail()`, filters and language per recipient as in `wp_notify_postauthor()` | Met (`Newsletter_Run_Test::test_every_email_passes_the_filters_of_easyq`: `Mailer` is the only caller of `wp_mail()`, the newsletter and both confirmations pass `easyq_send_email`; `Notifications_Test` for the placeholders, F-179 and F-182 fixed on 2026-11-18) | `Mail\Mailer` (`switch_to_user_locale()`, decoded site name, `blog_charset`), filters in [hooks.md](hooks.md) |
| Emails about new users are core's own (decision 92) | Met | easyQ hooks no filter of `wp_new_user_notification()`; `Removed_Features_Test::test_wordpress_writes_and_sends_its_own_emails_about_new_users` |
| Editable texts through the Settings API | Met | `Mail\Templates` with `register_setting()`, `Admin\Email_Templates_Screen` with `settings_fields()`, list through `WP_List_Table`; `Email_Templates_Test` |
| Stop emails with one click | Met for the emails about posts and the newsletter; emails about messages and the wall link the account page (`List-Unsubscribe`, RFC 2369), core sends no such emails; headers a filter returns as lines keep `List-Unsubscribe` (`Filter_Values_Test`) | Signed link to a page with a form, `List-Unsubscribe` and `List-Unsubscribe-Post` (RFC 8058) |
| `Reply-To` of the author, as core's comment emails | Kept | Addresses stay private on a Q&A site; Q2A sets none there either |

## HTTP API

| Rule | Status | Where |
| --- | --- | --- |
| Requests through the HTTP API | Not used | easyQ makes no external requests; the dashboard has no version check and the IP screen no host name lookup |

## JavaScript

| Rule | Status | Where |
| --- | --- | --- |
| Enqueue on the right hook, only on the screen that needs it | Met | Settings and tools scripts on their `load-` hook; blocks through `block.json`; `Core_Structure_Test` (neither script is enqueued on another screen) |
| Dependencies and version from the build, in the footer with a loading strategy | Met | `Util\Assets`, `in_footer` and `defer`; `Core_Structure_Test` (dependencies and version of every script against its `asset.php`, footer, `defer` for the scripts of the screens) |
| Bundled WordPress libraries instead of own copies | Met | `wp-api-fetch`, `wp-i18n`, React from core (`react-jsx-runtime`); `@wordpress/html-entities` for entities (F-365); `Core_Structure_Test` (every import is a package of WordPress, every dependency a script core registers) |
| Script translations | Met (`Translation_Loading_Test`) | `wp_set_script_translations()` with handle and text domain only, as `register_block_script_handle()` calls it: `load_script_textdomain()` reads a folder it is given before `WP_LANG_DIR`, so a file in the plugin would win over a newer language pack. Only `src/editor` and `src/tools` have strings; the interactivity module has none, since `wp_set_script_module_translations()` exists from WordPress 7.0 only. Measured on 2026-12-01: `wp i18n make-pot` over the release archive, as WordPress.org imports it, finds every string of the editor in `build/editor.js` (115 of 115) and of the tools in `build/tools.js` (4 of 4), so the language packs have a JSON file for both scripts |

## Cron

| Rule | Status | Where |
| --- | --- | --- |
| Schedule on activation, clear on deactivation | Met (`Newsletter_Run_Test`, `IP_Retention_Test`); a large network cleans the current site only, as core skips large networks | Newsletter batches as single events (`wp_schedule_single_event()`), and the daily removal of IP addresses (`wp_schedule_event()` on `init`, like `wp_schedule_delete_old_privacy_export_files()`), cleared on deactivation and uninstall, on every site of a network that is not large, and a sending is ended with its event; `IP_Retention_Test` finds every `CRON_HOOK` and checks both |
| Costly counts and network jobs as core runs them | Met (F-279; `Dashboard_Tools_Screens_Test::test_the_dashboard_counts_users_only_where_core_does`, `Multisite_Installer_Test::test_the_daily_run_looks_for_deleted_sites_once_a_day_for_the_network`) | The dashboard calls `count_users()` only when `wp_is_large_user_count()` is false, as `WP_Users_List_Table::get_views()`; the daily run looks for the data of deleted sites once a day for the network (`Uninstaller::sweep_deleted_sites()`, network option `easyq_deleted_sites_swept`), as core runs `update_network_counts` once a network |

## Internationalization

| Rule | Status | Where |
| --- | --- | --- |
| Text domain `easyq` as a literal, placeholders, translator comments, plurals, context | Met for what PHPCS checks; F-31; context read on 2026-12-01 (F-309, F-310) | PHPCS i18n sniffs; every string with a placeholder has a translator comment (read in `languages/easyq.pot`); a word that is a verb in one place and a noun in another has a context (`Translation_Loading_Test`) |
| `load_plugin_textdomain()` | Not used (decision 86; `Translation_Loading_Test`) | Translations come from translate.wordpress.org as language packs, which core loads when a string of the text domain is first used (`_load_textdomain_just_in_time()` in `wp-includes/l10n.php`, from `WP_LANG_DIR/plugins` first); the plugin bundles none, only `languages/easyq.pot`. `load_plugin_textdomain()` is discouraged since 4.6 (Plugin Check, `DiscouragedFunctions`) |

## Plugin directory

| Rule | Status | Where |
| --- | --- | --- |
| Guidelines 1–18 (GPL, readable code, no tracking, no third-party code, no forced credits, no dashboard hijacking, bundled libraries) | F-25 for guideline 16; the others as in the last section | — |
| `readme.txt` with `Contributors` | Met (F-25 fixed on 2026-12-02; `Docs_Test`) | `Contributors: ramon-kaes`, the WordPress.org username of the owner (profiles.wordpress.org/ramon-kaes, display name Ramon Kaes); the readme follows the standard of the directory (`Docs_Test`: headers, sections, short description, tags, version, upgrade notice); the readme parser of WordPress.org warns about nothing, Plugin Check finds nothing |

## REST API

| Rule | Status | Where |
| --- | --- | --- |
| Namespace `vendor/v1`, routes on `rest_api_init` | Met | `easyq/v1`, `REST\REST_API`; `Core_Structure_Test`, `Docs_Test` |
| `permission_callback` on every route | Met (`REST_Paths_Test`, `REST_Roles_Test`) | Every route checks in its permission callback; the reading routes of a post check that it exists and is visible, as `get_item_permissions_check()` of core (F-150) |
| Arguments with types and validation; `WP_Error` with a status | Met; F-30 | Argument schemas, `REST\REST_Errors`; `REST_Schemas_Test`, `REST_Roles_Test` |
| Controllers extend `WP_REST_Controller` | Met | `REST\Controller`; `Core_Structure_Test` (every handler of the server) |
| Response schema for each endpoint | Met | Every route names its schema in `register_rest_route()`; a test checks real responses of all routes against them, both types and undocumented properties; `REST_Schemas_Test` |
| Controller pattern of `WP_REST_Controller` | F-26 to F-30 | One controller per resource; `get_item_schema()` cached with `add_additional_fields_schema()`, `get_public_item_schema()` for the routes, `prepare_item_for_response()` with `register_rest_field()` and `filter_response_by_context()`, `context` on every property and reading route, `deleted` with `previous` (decision 51) |
| Page states like `replytocom` | Met | Edit and close states: `wp_robots_no_robots()`, `rel="nofollow"`, cancel links back to the post (decision 51); `Page_Meta_Test`, `Blocks_Test` |

## Blocks

| Rule | Status | Where |
| --- | --- | --- |
| `block.json` with the current `apiVersion`, namespace and text domain | Met | `apiVersion` 3 for all 53 blocks; `Core_Structure_Test` (against `core/paragraph` of the running WordPress) |
| Component props `__next40pxDefaultSize` and `__nextHasNoMarginBottom` | Kept | Without effect since WordPress 7.1, but needed from 6.7 to 7.0; remove once the minimum is 7.1 |
| Editor canvas is always an iframe (7.1) | Met | No script of the editor reads the global `document` or `window`; `Core_Structure_Test` (F-365) |
| Frontend markup styled by the theme, no plugin stylesheet | Met | Core block classes and style handles; forms take on the comment form block, so text fields, buttons and checkboxes look as in the theme's comment form ([feature mapping](feature-mapping.md), decision 46). Selects keep the browser look, as in core. The breadcrumbs take the style of core/breadcrumbs from WordPress 7.0; before it they stand in a line with core's separator "/", no CSS of their own (F-271, `Blocks_Test::test_breadcrumbs_follow_core_breadcrumbs` without the handle of core) |
| Buttons in a buttons block, as core places them | Met | Vote buttons, post actions and favorites through the layout support of their blocks; other buttons rendered through the core buttons block; form submit fields as `p.form-submit.wp-block-button`, as the comment form block (decisions 47, 69); `Blocks_Test` |
| Reflow at 320 pixels (WCAG 1.4.10) | Met | Core columns break long words (decision 58); the E2E run loads every page in 21 themes; `themes.spec.js`, `settings.spec.js` |
| Outline buttons as in core | Met | Rendered through the core button block; the E2E run compares them with it in 21 themes (decision 59); `themes.spec.js` |
| Classic themes | Met | The theme's own page template shows the Q&A pages, with its title, containers and sidebars (decision 48); `Routing_Test`, `themes.spec.js` |

## Admin list tables

| Rule | Status | Where |
| --- | --- | --- |
| Core list table markup, primary column as row header | Met | `WP_List_Table` subclasses with the screen of the page, the column headers computed by core (`get_default_primary_column_name()`), views from `get_views_links()`. Evidence: `Admin_Capabilities_Test`, `Posts_Screen_Test` |
| Short row header name (`get_primary_column_aria_label()`, 7.1) | Met | Posts, categories, user fields and email templates lists; `Posts_Screen_Test` (the posts list) |

## Chapters added on 2026-11-14

| Rule | Status | Where |
| --- | --- | --- |
| REST: links of a resource (`_links`, `prepare_links()`) and filters of the response (`rest_prepare_{type}`) | Met | `REST\Controller`: links prepared as core prepares them and added when `_fields` asks for them; `easyq_rest_prepare_{object}` filters every response (`Filter_Values_Test`) |
| REST: pagination as core (`X-WP-Total`, `X-WP-TotalPages`, `Link`, 400 beyond the last page) | Met | `REST\Controller::paginated()`: both totals, `Link` with `prev` and `next`, `rest_{object}_invalid_page_number` beyond the last page, `rest_post_invalid_page_number` for posts as core (F-268); the totals of a search are a lower bound (F-147, ledger); `REST_Roles_Test` |
| REST: items deleted with `DELETE` and changed with `PUT`/`PATCH` at their own route, `force` where nothing can be trashed | Met (F-267) | Questions, answers and comments are deleted with `DELETE` and `force` and change their `status` (hide, approve, reject, show again), selection, closing and author with `PATCH`, as `WP_REST_Comments_Controller` (`register_routes()`, `handle_status_param()`); users, IP addresses and the newsletter change their fields with `PATCH`, a favorite has its own route. Categories, user fields and wall posts ask for `force` too; dismissing a notice, removing a favorite or the flags of a post, deleting a message from one's own box and resetting an email template remove nothing for good. The routes that `POST` something else are listed with the reason (`REST_Roles_Test::OPERATIONS`). Evidence: `REST_Roles_Test::test_deletes_and_changes_of_status_are_delete_and_patch_as_in_core()` and `test_routes_that_delete_for_good_ask_for_force()` read the routes from the server |
| REST: `context` on every reading route, `rest_forbidden_context` | Met | `REST\Controller` adds `context` to the reading routes; the edit context needs the right to edit (`edit_context_error()`); `REST_Roles_Test`, `REST_Schemas_Test` |
| REST: 201 with `Location` on create, 401 for visitors and 403 for users, 404 for what is missing, refusals with core's code for what they do | Met (F-268) | `REST\Controller`, `REST\REST_Errors::permission()`: a refusal has core's code for the method and a message for the resource (`rest_cannot_read`/`_view`, `_create`, `_edit`/`_update`, `_delete`), `rest_{object}_login_required` for visitors who may do it once logged in (as `rest_comment_login_required`), `rest_not_logged_in` only on the own items of a user (as `/wp/v2/users/me`), `rest_forbidden` only for tasks without an item; `rest_post_invalid_id`, `rest_user_invalid_id`, `rest_term_invalid` for what is missing. Evidence: `REST_Roles_Test::test_refusals_have_the_code_of_core_for_their_method()` sends every method of every route as a visitor and a subscriber, `REST_Paths_Test` |
| REST: `_fields` and `register_rest_field()` | Met | `REST\Controller` (`get_fields_for_response()`, `add_additional_fields_to_object()`); `REST_Schemas_Test` |
| Forms: handled on `template_redirect`, `wp_safe_redirect()` and `exit` | Met | `Frontend\Form_Handler`; `Form_Handler_Test` |
| Forms: whole sentences for translators | Met | `includes/blocks/render/class-forms.php`; the activity of a post is one sentence per kind (`Posts\Activity_Item::sentence()`); `Blocks_Test`, `Activity_Query_Test` |
| Forms: nonce action as specific as possible; required fields marked as the comment form does (`wp_required_field_indicator()`, `wp_required_field_message()`); fields kept after a failure, also on the registration form | Met | `Frontend\Form_Handler`, `includes/blocks/render/class-forms.php`, `Users\Registration`; a failure shows the page again (decision 81). Evidence: `Blocks_Test`, `Registration_Test` |
| Registration: `register_form`, `registration_errors`, `user_register`; markup of `wp-login.php` | Met on a single site | `Users\Registration`; `Registration_Test`, `registration.spec.js` |
| Registration on a multisite: `signup_extra_fields`, `wpmu_validate_user_signup` | Met | `Users\Registration` on both hooks and `add_signup_meta`, activated on the site the sign-up came from (`wpmu_activate_user`, and `wpmu_activate_blog` for a sign-up with a site, whose site form carries the input on through `signup_hidden_fields` and whose second stage is validated again); `Users\Blocked_Names` and `Limits\Account_Limits` cover the sign-up as well (`Registration_Test`, `Model_Paths_Test`) |
| Uploads: `wp_handle_upload()` with the allowed types, `wp_get_image_editor()` and the file its `save()` writes, `wp_delete_file()`, no direct file functions | Met | `Users\Avatars`; evidence: `Users_REST_Test`, `Avatars_Test` |
| Avatar uploads without `upload_files` | Kept, decided by the site owner of the project on 2026-11-15 | Question2Answer lets every user upload an avatar, and so do common avatar plugins; the image is the user's own and goes with them (F-20). The setting is off by default (decision 84), so a site owner allows it on purpose |
| Uploads: capability `upload_files` | Kept, see the row above | Login, the setting and a confirmed email address while addresses are confirmed (F-163) instead |
| Avatars through `pre_get_avatar_data` | Met | `Users\Avatars`; `Avatars_Test` |
| Admin notices through `wp_admin_notice()` | Met | Every notice of the screens; field errors stay next to their fields; `Admin_Design_Test`, `Categories_Screen_Test` |
| List screens: hidden headings (`set_screen_reader_content()`), columns in Screen Options, clean address after a filter | Met | The four list tables are built when their screen loads, as in `wp-admin/edit.php`; the posts screen drops `_wpnonce` and `_wp_http_referer` after a filter. Evidence: `Admin_Capabilities_Test` |
| Header of list screens and required fields as core marks them | Met (F-280; `Admin_Capabilities_Test::test_every_list_screen_has_the_header_of_core_and_marks_required_fields_as_core`) | The four list screens print `<h1 class="wp-heading-inline">` and `<hr class="wp-header-end">`, after which `common.js` puts the notices (`wp-admin/edit-tags.php`, `edit.php`); required text fields carry `aria-required="true"` and the class `form-required`, checked on the server, as `edit-tags.php`, `edit-tag-form.php` and `user-new.php` |
| Users list of core: columns, views, bulk actions through the hooks of core | Met | `Admin\Users_Screen` (`User_Moderation_Test`, `Users_Admin_Screens_Test`) |
| Profile screen: the four hooks with `edit_user` | Met | `Admin\Profile_Screen` (`Profile_Screen_Test`) |
| Rank on a site changed as roles are: `promote_user` and membership (`wp-admin/users.php`, case `promote`), from a row action of the users list | Met | `Admin\User_Levels_Screen` (`User_Levels_Screen_Test`, also on a network) |
| Help tabs as the core screens have them | Met | The tabs of the comparable core screen on each screen with a `load()` handler (`Admin\Help`): an overview of several paragraphs; "Screen Content" and "Available Actions" for lists (`wp-admin/users.php`, `wp-admin/edit-comments.php`); a tab for adding or editing for forms (`wp-admin/edit-tags.php`, "Adding Categories"); one tab per settings tab for its options (`wp-admin/options-reading.php`); a tab on core's users list for what easyQ adds there; the help sidebar of core's screens with links to the repository only (F-336). Evidence: `Help_Test`, `Admin_Capabilities_Test` |
| No inline styles, no duplicate IDs | Met | The newsletter buttons are one form; delete and move buttons have names of their own. Evidence: `Admin_Capabilities_Test` (no `style` attribute under `includes/admin/`) |
| Inline documentation: `@since` on classes, methods, properties, constants and hooks | Met | `Inline_Docs_Test` reads every declaration and every hook (F-366) |
| Readme: a plugin that is ready, source and build named | Met (`Docs_Test`) | `readme.txt`: no "not ready", "Source code and build" names the repository and `npm ci && npm run build`, "External services" names Gravatar as core loads it |
| Readme at most 10k | Met (F-316 fixed on 2026-12-02; `Docs_Test`) | "How your readme.txt works": a file larger than 10k may result in errors; `readme.txt` has 9,917 bytes, `Docs_Test` allows 10,000 |
| Pre-review as the Plugin Review Team (2026-12-02) | Met (F-316; read, see review.md) | Detailed Plugin Guidelines and Common issues read on 2026-12-02 against the plugin and the release archive: slug `easyq` free, no trademark at the start of the name, no own external request, no tracking, notices only on easyQ's screens after an action, `uninstall.php` guarded, `ABSPATH` in every PHP file but the generated `build/*.asset.php`, no HEREDOC, assets of the owner, archive without tests or tool configuration |
| WP-CLI, Site Health, privacy tools | Read on 2026-11-15, see "Chapters added on 2026-11-15" | `CLI\Command`, `Health\Site_Health`, `Privacy\Privacy` |

## Evidence of 2026-11-14

What the rows marked **Met** rest on, for the rows A, B, F, G and I of the review. Core
is WordPress 7.1.4; a file without a path prefix of the plugin is a file of core.

| Row | Rule set by | Evidence in the plugin | Held by |
| --- | --- | --- | --- |
| Header | Plugin Handbook, Header Requirements | `easyq.php`: all fields, description of 84 characters | Plugin Check |
| Prefix | Plugin Handbook, Best Practices (at least four letters) | Namespace `EasyQ`, `easyq_` everywhere, the result arguments of the screens included, which `removable_query_args` removes | PHPCS `PrefixAllGlobals` |
| `ABSPATH` check | Best Practices; Common Issues, "Direct file access" | Every PHP file of the plugin; `uninstall.php` checks `WP_UNINSTALL_PLUGIN` | `Direct_Access_Test` reads every file; Plugin Check did not report the one that lacked it (F-215) |
| Uninstall | Plugin Handbook, Uninstall Methods | `uninstall.php`, `Uninstaller` | `Uninstaller_Test` |
| Capability for every action | REST API Handbook, Adding Custom Endpoints; `wp-admin/options.php` (capability of the option page) | A `permission_callback` on each of the 41 routes; the handlers of the screens check `easyq_manage`; `option_page_capability_{group}` in `Settings\Registry` and `Mail\Templates` | Mutations of 2026-11-14 (red for 22 checks, green for 5: F-15, F-24) |
| Sanitizing | Common Issues, "Sanitize" | Named keys with a sanitizer each in `Frontend\Form_Handler`; `sanitize_callback` of every setting | PHPCS `ValidatedSanitizedInput` |
| Escaping | PHP Coding Standards | Every `phpcs:ignore` for output in rows B, F and G was read: the value is escaped where it is built | PHPCS `EscapeOutput` |
| Nonces | Common APIs, Nonces | `check_admin_referer()` in every `load-` handler; site forms verify before they act: an expired form only hands what was typed back to its page, in the same request | Mutations (red for posts, users, profile, forms, registration; green for the newsletter buttons) |
| Redirects | `wp-comments-post.php` | `wp_safe_redirect()` and `exit`; `wp_validate_redirect()` for the return address | `Form_Handler_Test::test_does_not_return_to_other_sites` (mutation red) |
| Settings API | Plugin Handbook, Settings API; `wp-admin/options.php` | `settings_fields()`, `do_settings_sections()`, `submit_button()`, `settings_errors()`; registered on `init` because `show_in_rest` needs the setting outside the admin | `Settings_Test` |
| Layout of the settings | `wp-admin/options-discussion.php`, `options-general.php` | Fieldset with a hidden legend, `aria-describedby` on descriptions, tabs with `aria-current` | `Settings_Test` (mutation red), axe |
| Capabilities, not roles | Plugin Handbook, Users | No role name in the five rows | PHPCS `WordPress.WP.Capabilities` |
| REST namespace and hook | REST API Handbook, Adding Custom Endpoints | Namespace of the plugin with `v1`, routes on `rest_api_init` in `REST\REST_API` | `REST_Roles_Test` reads the routes |
| REST schema | REST API Handbook, Schema | `$schema` and `title` in `REST\Schemas` and `REST\Post_Schema` | `REST_Schemas_Test` (mutation red; the list of responses is by hand) |
| Scripts on the screens | Common Issues, "Use wp_enqueue commands" | Enqueued from the `load-` hook of the settings and tools screens, no inline script | — (read) |
| Dashboard widget | Common APIs, Dashboard Widgets; guideline 11 | `wp_add_dashboard_widget()` on `wp_dashboard_setup`, capability checked | `Dashboard_Tools_Screens_Test` (mutation red) |
| Guidelines 1, 5, 7, 8, 11, 12, 13, 15, 17 | Detailed Plugin Guidelines | GPL in header, readme and `LICENSE`; no locked features; no request and no remote script in the five rows; one widget that can be hidden; five tags; `wp-api-fetch` and `wp-i18n` from core; one version in header and readme; "Question2Answer" in descriptions only | Plugin Check for part; the rest read |
| Guidelines 4 and 16 | Detailed Plugin Guidelines | `src/` ships next to `build/`, and the readme names the repository and the build; the readme no longer says the plugin is not ready | `Docs_Test` |

Not checked against a source in this round: the row on the design system of 7.1, the
Kept rows on custom tables and on `Reply-To`, and every section the five rows do not
touch (blocks, cron, email, hooks, JavaScript of the blocks).

## Chapters added on 2026-11-15

Read for the rows C, D, E, H and J to Q of the review, against the handbooks and core.

| Rule | Status | Where |
| --- | --- | --- |
| Rewrite API: rules on `init`, flushed only when they change, public query variables | Met | `Frontend\Router` (hash of the rules); `Routing_Test` |
| Robots through `wp_robots`, `wp_robots_no_robots()` for pages that open a form | Met | `Frontend\Page_Meta`; `Page_Meta_Test` |
| Canonical address with the comment page, as `wp_get_canonical_url()` adds `cpage` | Met (`Page_State_Test`) | `Frontend\Page_Meta` |
| A page out of range or of a hidden post answers 404 | Met (`Page_State_Test`, `Visibility_Test`) | `Frontend\Router`, `Frontend\Templates` |
| Login redirect as `auth_redirect()` | Met | `Frontend\Templates::require_login()`; `favorites.spec.js` (a visitor lands on `wp-login.php`) |
| Block metadata: `$schema`, `apiVersion` 3, namespaced name, text domain, category, keywords; `parent` and `ancestor` for child blocks; block supports instead of own options | Met | `blocks/*/block.json`; `Core_Structure_Test`, `Blocks_Test` (keywords, example) |
| `supports.interactivity` on blocks that print directives | Met (`Rendering_Test` renders every block alone, as an administrator with comments on and in edit mode, and looks for any directive) | Each block with directives declares the flag and names its region (`data-wp-interactive`), also where it stands outside the question |
| `supports.interactivity.clientNavigation` and `viewScriptModule` of every block | Met (`Rendering_Test` reads every block of the registry: each supports client navigation as `wp-includes/blocks/query.php` reads it, and each with directives has `easyq-view` in `view_script_module_ids`; `in-place.spec.js` sends a comment form in a list of questions in place) | As core's blocks: those without directives declare `{ "clientNavigation": true }`, so an enhanced Query keeps its pagination; those with directives load the module of the store themselves (`viewScriptModule`, as core/search) |
| Block context instead of globals | Met | `providesContext` and `usesContext`; the router is the fallback where core falls back to the global post; `Core_Structure_Test` (no block reads the global post) |
| Block bindings: label, `get_value_callback`, `uses_context`, values escaped as core; only what the viewer may read | Form Met; F-61 | `Blocks\Blocks` |
| Patterns: `register_block_pattern()` on `init`, category, translated titles | Met | `Blocks\Patterns`; `Patterns_Test` |
| Block templates through `register_block_template()` and `locate_block_template()` | Met | `Frontend\Templates`; `Page_Meta_Test`, `Routing_Test` |
| Attributes serialized with `serialize_block_attributes()` | Met (`Rendering_Test`) | `Blocks\Layouts::json()` |
| State the server renders matches the state after hydration (`aria-pressed`) | Met, derived state on the server (`Rendering_Test`) | `includes/blocks/render/` |
| Unique IDs on a page | Met (`Rendering_Test`: every block twice) | `includes/blocks/render/` |
| Editor controls accessible, pickers that search | Pickers search (`Search_Args_REST_Test`, `editor.spec.js`); accessibility read, not checked by axe | `src/editor/` |
| HTML of users: comments with the allow-list core gives commenters, questions and answers with the post filter without `data-wp-*`; `wp_rel_ugc()` on links | Met (`User_HTML_Test`, `Rendering_Test`) | `Posts\Content_Renderer` |
| JSON in a `<script>` element with `JSON_HEX_TAG` (`wp_print_inline_script_tag()`) | Met (`Rendering_Test`) | `Frontend\Page_Meta` |
| Cookies: prefixed name, `COOKIEPATH` and `COOKIE_DOMAIN`, `secure` from the scheme of `home_url()`, renewed when used, asked for as `show_comments_cookies_opt_in` asks | Met (`Cookies_IP_Test`): a name per site of a network, `secure` as `wp_set_comment_cookies()`, renewed with every post, the visitor cookie only with consent while the site asks; the notice cookie, set when a visitor dismisses the notice or for logged-in users, holds no identifier and asks no consent; the form key `easyq_key` (`Visitor_Key_Test`), a session cookie set with the first form a visitor can send, binds their nonces through `nonce_user_logged_out` and asks no consent | `Users\Visitor_Cookie`, `Notices\Notices`, `Users\Visitor_Key` |
| Client IP from `REMOTE_ADDR`, a proxy only through a filter; shortened as `wp_privacy_anonymize_ip()` | Met (`Cookies_IP_Test`): a list from the filter gives its last address, the one the proxy appended (F-176), mapped IPv4 addresses are IPv4, requests without an address share one limit | `Util\IP` |
| Links built from `home_url()` or the permalink, not from `HTTP_HOST` | Met (`Cookies_IP_Test`) | `includes/blocks/render/class-forms.php` |
| Mass mailing: language per recipient, batches that survive a broken request, recipients still members | Met (`Newsletter_Run_Test`: one batch at a time, position written before sending) | `Newsletter\Newsletter` |
| WP-CLI: synopsis with options and examples, `WP_CLI::confirm()` with `--yes`, `WP_CLI::error()`, progress bar, `wp_clear_object_cache()`, registered only under `WP_CLI` | Met (`Tools_Test` compares the synopsis with `Tools::STEPS`) | `CLI\Command` |
| Site Health: result as core builds it, direct tests, private fields marked `private`, actions that work on a network | Met (`Site_Health_Test`): the address `private`, the missing tables named, and an action that creates or updates the tables of the site it is shown on, also on a network | `Health\Site_Health` |
| Privacy tools: exporter and eraser through the filters, pages of a fixed size for every kind of data, addresses compared as core compares them, everything stored is exported | Met (`Personal_Data_Test`) | `Privacy\Privacy`, `Post_Data`, `Profile_Data` |
| Multisite lifecycle: network activation site by site as `network/upgrade.php` upgrades a network (the current site in the request, every other on its own next request; spam, deleted and archived sites serve no requests and are left alone); data of a deleted site removed with the site | Met (`Lifecycle_Test`, `Multisite_Installer_Test`): the current site in the request, every other on its own next request; user meta of deleted sites removed with the site and on uninstall; tables and meta of a site deleted while easyQ was not loaded removed by the daily run, only for sites easyQ installed (`Installer::installed_sites()`), never by a pattern of names, as core drops by the list of a site's tables (`wp_uninitialize_site()`) | `Database\Installer`, `Uninstaller` |
| Upgrade path: the version saved only when the schema is in place; defaults not brought back | Met (`Lifecycle_Test`) | `Database\Installer` |
| Feeds through `add_feed()`, the hooks and fields of `feed-rss2.php`, conditional requests | Met (`Feeds_Test`): `rss_tag_pre`, `rss2_ns`, `rss2_head`, `rss2_item`, `lastBuildDate`, `sy:` with the filters of core, `ETag` and `Last-Modified` with 304, no characters XML forbids | `Feeds\Feeds` |
| Sitemaps: `WP_Sitemaps_Provider`, registered with `wp_register_sitemap_provider()`, the filters of the core providers, no empty terms, users with posts | Met (`Sitemap_Provider_Test`): registered on `wp_sitemaps_init`, `easyq_sitemaps_pre_url_list` and `easyq_sitemaps_entry` as the filters of the core providers, `wp_sitemaps_max_urls` | `Frontend\Sitemap_Provider` |
| Values returned by filters checked before use, as core does with `rest_ensure_response()` and friends | Met (`Filter_Values_Test`: every filter callback of the plugin hands on a value of another type unchanged; headers as lines, defaults left out, results of search providers) | `docs/hooks.md` |
| Every hook documented, the filters of others easyQ applies included | Met (`Docs_Test`) | `docs/hooks.md` |

## Evidence of 2026-11-15

What the rows marked **Met** in the chapter above rest on. Core is WordPress 7.1.4.

| Row | Rule set by | Evidence in the plugin | Held by |
| --- | --- | --- | --- |
| Rewrite API | Plugin Handbook, Rewrite API; `flush_rewrite_rules()` | `Router::add_rewrite_rules()`, `maybe_flush_rules()` | `Routing_Test` |
| Robots | `wp-includes/robots-template.php` | `Page_Meta::robots()` | `Page_Meta_Test` (pages that open a form) |
| Login redirect | `wp-includes/pluggable.php`, `auth_redirect()` | `Templates::require_login()` | — (read; a mutation of the check stays green) |
| Block metadata | Block Editor Handbook, Metadata and Supports | 53 files of `blocks/` | `Blocks_Test` (reads the registry) |
| Block context, patterns, templates | Block Editor Handbook; `register_block_template()` | `Blocks\Patterns`, `Frontend\Templates` | `Patterns_Test`, `patterns.spec.js`, `Blocks_Test` |
| Client IP | `wp-includes/comment.php` (`REMOTE_ADDR`), `wp_privacy_anonymize_ip()` | `Util\IP` | `Limits_Test` (anonymized addresses share a limit) |
| WP-CLI | Commands Cookbook; internal API `WP_CLI::confirm()`, `WP_CLI::error()` | `CLI\Command` | `tests/e2e/cli.spec.js` |
| Site Health form | `wp-admin/includes/class-wp-site-health.php` | `Health\Site_Health` | `Site_Health_Test`, `site-health.spec.js` |
| Privacy tools form | Plugin Handbook, privacy exporter and eraser; `wp-admin/includes/privacy-tools.php` | `Privacy\Privacy` | `Personal_Data_Test`, `Privacy_Test` |
| `add_feed()` | Code Reference | `Feeds::add_feed()` | `Feeds_Test`, e2e |

Not checked against a source in this round: the editor with a screen reader, right to
left, and the rule sets for widgets of classic themes.


## Admin design (2026-12-05)

Checked on 2026-12-05 against the core screens of WordPress (source 7.1.4: `wp-admin/*.php`,
`common.css`, `forms.css`, `list-tables.css`; screens on 7.1.5), the Plugin Handbook (Administration Menus,
Settings API, Admin Notices), the Button guidelines of `@wordpress/components`, the
Accessibility Coding Standards and the Detailed Plugin Guidelines, on every screen of
easyQ, each settings tab, the users list and the profile screen, at 1280 and 600 pixels
(screenshots before and after in the notes of the session, outside the repository).

| Rule | Status | Where and evidence |
| --- | --- | --- |
| Top-level menu: position, icon, capability | Met | Position 26 after Comments (25), `dashicons-format-chat`, `easyq_moderate`/`easyq_manage` (`Admin_Capabilities_Test::test_every_menu_entry_asks_for_a_capability_of_easyq`); the icon row above stays Kept |
| Page header: `<h1>` in `wrap`; list screens `h1.wp-heading-inline` and `hr.wp-header-end` | Met (F-280) | As `edit-tags.php`, `edit-comments.php`, `options-general.php`; `Admin_Capabilities_Test::test_every_list_screen_has_the_header_of_core_and_marks_required_fields_as_core` |
| One primary button per screen | Met (F-330; `Admin_Design_Test::test_each_screen_has_at_most_one_primary_button`) | "Each layout should contain a single prominently-placed primary button" (Button, `@wordpress/components`); core's settings screens have one, `submit_button()`. The newsletter buttons are secondary beside "Save Changes" |
| Button labels in title case | Met (F-331; `Admin_Design_Test::test_every_button_of_the_screens_is_labeled_in_title_case_as_core_labels_its_buttons`) | As core's buttons: "Save Changes" (`submit_button()`), "Update User" (`user-edit.php`), "Download Export File" (`export.php`), "Send Request" (`erase-personal-data.php`) |
| Empty lists worded as core's | Met (F-332; `Categories_Screen_Test::test_the_list_says_when_there_is_no_category_and_the_move_page_names_questions_without_one`, `Users_Admin_Screens_Test::test_the_list_of_fields_says_when_there_is_none`) | "No categories found." as the label `not_found` of core's categories (`wp-includes/class-wp-taxonomy.php`, `get_default_labels()`), "No user fields found." and "No posts found." in the same words |
| Result notices: success or error, dismissible; persistent warnings not | Met (F-333; `Admin_Design_Test::test_the_result_of_a_newsletter_action_is_a_dismissible_notice_of_its_kind`) | `wp_admin_notice()` with `dismissible` as `edit-comments.php` (line 425) and `edit-tags.php` (line 361); the warning about questions without a category stays until they are moved |
| Settings: `form-table`, `nav-tab-wrapper` with `aria-current`, fieldsets with hidden legends, `p.description` tied with `aria-describedby`, widths `small-text`/`regular-text`/`large-text` | Met | `Admin\Settings_Screen`; `Settings_Test`, axe in `settings.spec.js` |
| Help tabs and help sidebar as core's screens | Met | The tabs of the comparable core screen (`Admin\Help`, F-336), then "Coming from Question2Answer" on every screen and settings tab (`Admin\Q2A_Guide`), sidebar of core with links to the repository; `Help_Test`, `Admin_Capabilities_Test`, `Q2A_Guide_Test` |
| Confirmation of what cannot be undone | Met | A required checkbox beside the button, as core's `ms-delete-site.php` ("I'm sure I want to permanently delete my site"): deleting a category, a user field and the hidden posts; `Categories_Screen_Test`, `Users_Admin_Screens_Test`, `tools.spec.js` |
| Responsive at 782 pixels, colors of the admin color scheme, Dashicons | Met | Only core classes and no stylesheet of easyQ (`Admin_Capabilities_Test::test_the_admin_markup_brings_no_style_of_its_own`, `test_no_rendered_admin_screen_brings_a_style_of_its_own`); the screenshots at 600 pixels show core's mobile list tables and forms |
| No hijacking of the admin, no ads, notices limited | Met | Detailed Plugin Guidelines 11: no notice outside the screens of easyQ, no upsell, no dashboard notice; the dashboard widget only for moderators; `Users_Screen_Test` (the one notice outside easyQ's screens follows an action of easyQ) |
| List screens: search and bulk actions as core's | Met (F-334; `Categories_Screen_Test::test_the_list_has_the_search_and_the_bulk_action_delete_of_core`, `test_the_bulk_action_delete_asks_once_where_the_questions_go`, `test_the_bulk_action_of_the_list_needs_its_nonce_and_the_right_to_manage`, and the same three of `Users_Admin_Screens_Test` for the user fields) | As `edit-tags.php`: `search_box()` in a `search-form` above the list, "Search results for" in the header, the list in `posts-filter` with the bulk action Delete and core's nonce `bulk-{plural}`; no check box for a category with subcategories, as core gives none to a term it cannot delete (`WP_Terms_List_Table::column_cb()`). The bulk action leads to a page that names what goes and asks once, as `users.php` before it deletes users: where the questions of the categories go, and the check box of a single deletion |

Not checked in this round: the screens right to left and with a screen reader; the
screenshots show the left-to-right layout only.
