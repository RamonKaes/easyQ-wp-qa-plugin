=== easyQ Questions and Answers ===
Tags: questions, answers, q&a, community, forum
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A question and answer community built from blocks, with the features of Question2Answer.

== Description ==

easyQ Questions and Answers adds a question and answer community to your WordPress site. Visitors ask questions, the community answers, comments and votes, and the asker picks the best answer.

easyQ brings the proven feature set of the open source platform [Question2Answer](https://www.question2answer.org/) to WordPress, rebuilt the WordPress way: every Q&A page is a block template, every part of it a block, and your theme decides how it looks.

**easyQ is in early development and not ready for live sites yet.** Asking, answering, voting, moderation, profiles, all Q&A pages, the admin screens, points, user titles, user fields, the maintenance tools, emails and notifications, private messages, the user wall, favorites, the updates page, the newsletter, the suggested privacy policy text, the removal of IP addresses after a set number of days, the export and erasure of personal data, the registration settings, the WP-CLI command for the maintenance tools and the Site Health checks work. Translations follow in the next versions.

= Questions and answers =

* Questions with title, text, category and tags; answers and comments on both
* Up and down votes, best answer selection, related questions
* Question lists: recent, hot, unanswered, most votes, most answers, most views and recent activity
* Nested categories, a tag cloud and a full-text search with relevance ranking
* Editing, closing (as a duplicate or with a reason), hiding and restoring posts

= Community and moderation =

* Points for questions, answers, votes and best answers, with user ranks and titles
* User levels mapped to WordPress roles and capabilities
* Flags, an approval queue, user approval and blocking, rate limits, censored words
* A text, terms to accept and a newsletter opt-in on the registration form; blocked usernames and limits of registrations and failed logins per IP address
* Posting without an account, if you allow it
* User profiles with custom fields, uploaded avatars and activity lists
* Private messages, a wall on each profile, favorite questions, users, tags and categories, and a page of updates
* Email notifications with editable templates, a newsletter with confirmation by email, and a feedback form

= Made for WordPress =

* Over 50 blocks and block patterns, arranged and styled in the Site Editor
* No stylesheet of its own: the Q&A area takes on the look of your block theme; classic themes are supported too
* Voting, answering and commenting without page reloads, built on the Interactivity API
* RSS feeds, XML sitemaps, search engine metadata and Q&A links for the Navigation block
* Works with WordPress users, roles, avatars and media, and on multisite
* Accessible markup
* A REST API, documented hooks and a WP-CLI command for developers

= How easyQ is built =

easyQ is developed with the help of Claude, an AI assistant by Anthropic. Claude helps above all with code reviews, tests and documentation, which makes development much easier and a lot faster. Every change, whoever wrote it, has to pass the same checks before it is published: the WordPress coding standards, static analysis at the strictest level, unit, integration and end-to-end tests with accessibility checks, and the official Plugin Check.

= Privacy =

easyQ itself makes no requests to external services and does not track visitors. While the site shows avatars (Settings → Discussion, on by default), the profile pictures come from Gravatar, as core shows them for comments; the suggested privacy text then says so. It suggests text for your privacy policy that follows your settings, under Settings → Privacy. IP addresses are stored only to prevent abuse, optionally shortened, and removed after 30 days by default. Posting without an account stores a cookie, so the author can edit the post later; the forms point to your privacy policy. A form visitors can send, such as the feedback form, sets a session cookie that binds it to the browser, so that other sites cannot send it in the visitor's name; leave pages with such a form out of a shared page cache. Tools → Export Personal Data and Erase Personal Data include the posts, votes, flags, profiles, favorites, updates, notices, private messages and wall posts, and the newsletter subscriptions of easyQ; erased posts stay without their author, or are deleted if nobody else replied, as you choose. If new users accept your terms on registration, the time and the text are stored as proof.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/easyq/` or install it through the Plugins screen.
2. Activate the plugin through the Plugins screen. On multisite, activate it for a single site or the whole network.
3. Visit `/questions/` on your site.
4. Add the Q&A pages to your menu with the Navigation block and adjust their templates under Appearance → Editor → Templates.

== Frequently Asked Questions ==

= Does easyQ work with my theme? =

easyQ is made for block themes, such as Twenty Twenty-Five. Classic themes show the Q&A pages with their own page template, with their page title, containers and sidebars.

= Where do I change the settings? =

In the admin menu under easyQ → Settings. The tabs are General, Permissions, Email (notifications, feedback form and email templates), Users, Posting, Viewing, Lists, Feeds, Spam and Newsletter. Options of features that are still to come appear together with them.

= What do the tools do? =

Under easyQ → Tools you can recount the answers, votes and flags of all posts, rebuild the search index, recalculate points and categories, and refill what the updates pages of users show, for example after importing data. Another tool deletes all hidden posts that have no answers or comments of their own; it asks first, because this cannot be undone. Each tool runs in small steps with a progress bar, so it also works on large sites.

= Where do I moderate posts? =

In the admin menu under easyQ → Posts: one list of questions, answers and comments with the views All, Pending, Flagged, Hidden and Closed, like the Comments screen. The number of posts awaiting approval appears in the menu and the admin bar. A link at the IP address of an anonymous post shows all posts from that address and lets moderators block it.

= How do I change the points users get? =

In the admin menu under easyQ → Points. Saving recalculates the points of all users at once. The titles users earn with points are under easyQ → User Titles, and the fields of the user profiles under easyQ → User Fields.

= Where do I manage the categories? =

In the admin menu under easyQ → Categories, once the site uses categories (easyQ → Settings → General). Whether questions need a category or a subcategory is set on the Posting tab of the settings.

= Does easyQ delete my data when I delete the plugin? =

Only if you ask for it: with "Delete all Q&A data when the plugin is deleted" under easyQ → Settings → General, deleting the plugin removes the questions, answers, comments, votes, settings and user data of easyQ. Without it, they stay in the database. On a network, each site decides for its own data; on a large network, remove the data first under Network Admin → Plugins → Remove Q&A Data, five sites at a time, then deactivate and delete the plugin.

== Changelog ==

= 0.1.0 =
* Questions, answers, comments, votes, best answers, categories, tags and search.
* Points, user levels, user titles, moderation, flags, rate limits and user profiles with custom fields.
* Emails and notifications, private messages, user walls, favorites, the updates page, a newsletter and a feedback form.
* Block templates, over 50 blocks, block patterns, feeds, sitemaps and Navigation block links.
* Admin screens for settings, posts, categories, points, user titles, user fields, email templates and tools, and a dashboard.
* Export and erasure of the personal data of posts, votes, flags, profiles, messages, favorites, updates, notices and the newsletter, with the choice to keep posts without their author or delete them.
* Suggested privacy policy text and the removal of stored IP addresses after a set number of days.
* Registration text, terms with stored consent, newsletter opt-in and blocked usernames on the registration form; limits of registrations and failed logins per IP address.
* WP-CLI command `wp easyq recalc` that runs the maintenance tools.
* Site Health tests of the database tables, the permalinks and the read-only mode, and an easyQ section on the Info tab.
* Support for single sites and multisite networks.
