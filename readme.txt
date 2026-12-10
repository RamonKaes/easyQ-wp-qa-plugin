=== easyQ Questions and Answers ===
Contributors: ramon-kaes
Tags: questions, answers, q&a, community, forum
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A question and answer community built from blocks, with the features of Question2Answer.

== Description ==

easyQ Questions and Answers adds a question and answer community to your WordPress site. Visitors ask questions, the community answers, comments and votes, and the asker picks the best answer.

easyQ brings the proven feature set of the open source platform [Question2Answer](https://www.question2answer.org/) to WordPress, rebuilt the WordPress way: every Q&A page is a block template, every part of it a block, and your theme decides how it looks.

Translations into German (informal and formal), Dutch, French, Italian, Japanese, Polish, Portuguese (Brazil), Russian, Simplified Chinese, Spanish and Turkish are prepared for translate.wordpress.org; help review them or add your language there.

= Questions and answers =

* Questions with title, text, category and tags; answers and comments on both
* Up and down votes, or the vote count alone; best answer selection, related questions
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

* Over 50 blocks and block patterns, arranged and styled in the Site Editor; each block offers the design tools of its core counterpart
* No stylesheet of its own: the Q&A area takes on the look of your block theme, with compact question lists; classic themes are supported too
* Right-to-left languages, as in core
* Voting, answering and commenting without page reloads, built on the Interactivity API
* RSS feeds, XML sitemaps, search engine metadata and Q&A links for the Navigation block
* Works with WordPress users, roles, avatars and media, and on multisite
* Accessible markup
* A REST API, documented hooks and a WP-CLI command for developers

= How easyQ is built =

easyQ is developed with the help of Claude, an AI assistant by Anthropic. Claude helps above all with code reviews, tests and documentation, which makes development much easier and a lot faster. Every change, whoever wrote it, has to pass the same checks before it is published: the WordPress coding standards, static analysis at the strictest level, unit, integration and end-to-end tests with accessibility checks, and the official Plugin Check.

= Privacy =

easyQ itself makes no requests to external services and does not track visitors. Profile pictures may come from Gravatar, as for comments in core (see External services). easyQ suggests text for your privacy policy that follows your settings, under Settings → Privacy. IP addresses are stored only to prevent abuse, optionally shortened, and removed after 30 days by default. Posting without an account stores a cookie, so the author can edit the post later; the forms point to your privacy policy. A form visitors can send, such as the feedback form, sets a session cookie that binds it to the browser, so that other sites cannot send it in the visitor's name; leave pages with such a form out of a shared page cache. Tools → Export Personal Data and Erase Personal Data include all Q&A data of easyQ, newsletter subscriptions too; erased posts stay without their author, or are deleted if nobody else replied, as you choose. If new users accept your terms on registration, the time and the text are stored as proof.

= Source code and build =

The source code is on GitHub: [RamonKaes/easyQ-wp-qa-plugin](https://github.com/RamonKaes/easyQ-wp-qa-plugin). The plugin ships the readable JavaScript sources in `src/` next to the built files in `build/`. To build them yourself, run `npm ci` and `npm run build` with Node.js 22.13 or later; the development guide is in the `README.md` of the repository.

== External services ==

easyQ itself sends no data to external services. It shows profile pictures through the avatar function of WordPress (`get_avatar()`), as WordPress does for comments. While avatars are shown (Settings → Discussion, on by default) and a user has not uploaded a picture to easyQ, WordPress loads the picture from Gravatar, a service of Automattic: the visitor's browser requests the image from `secure.gravatar.com` with a hash of the user's email address, on every page with a user's avatar. Gravatar's [terms of service](https://gravatar.com/legal/terms) and [privacy policy](https://automattic.com/privacy/) apply. Turn avatars off under Settings → Discussion, or choose a default avatar other than Gravatar's, to avoid these requests; the suggested privacy policy text of easyQ names Gravatar only while avatars are shown.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/easyq/` or install it through the Plugins screen.
2. Activate the plugin through the Plugins screen. On multisite, activate it for a single site or the whole network.
3. Visit `/questions/` on your site.
4. Add the Q&A pages to your menu with the Navigation block and adjust their templates under Appearance → Editor → Templates.

== Frequently Asked Questions ==

= Does easyQ work with my theme? =

easyQ is made for block themes, such as Twenty Twenty-Five. Classic themes show the Q&A pages with their own page template, with their page title, containers and sidebars.

= Where do I change the settings? =

In the admin menu under easyQ → Settings. The tabs are General, Permissions, Email, Users, Posting, Viewing, Lists, Feeds, Spam and Newsletter.

= What do the tools do? =

Under easyQ → Tools you can recount the answers, votes and flags of all posts, rebuild the search index, recalculate points and categories, and refill what the updates pages of users show, for example after importing data. Another tool deletes all hidden posts that have no answers or comments of their own; it asks first, because this cannot be undone. Each tool runs in small steps, so it also works on large sites.

= Where do I moderate posts? =

In the admin menu under easyQ → Posts: one list of questions, answers and comments with the views All, Pending, Flagged, Hidden and Closed, like the Comments screen. The number of posts awaiting approval appears in the menu and the admin bar. Moderators can list and block the posts of an IP address.

= How do I change the points users get? =

In the admin menu under easyQ → Points. Saving recalculates the points of all users at once. The titles users earn with points are under easyQ → User Titles, and the fields of the user profiles under easyQ → User Fields.

= Where do I manage the categories? =

In the admin menu under easyQ → Categories, once the site uses categories (easyQ → Settings → General). Whether questions need a category or a subcategory is set on the Posting tab of the settings.

= Does easyQ delete my data when I delete the plugin? =

Only on request: with "Delete all Q&A data when the plugin is deleted" under easyQ → Settings → General, deleting the plugin removes the questions, answers, comments, votes, settings and user data of easyQ. Uploaded profile pictures stay in the Media Library. Without it, all data stays. On a network, each site decides for itself; on a large network, remove the data first under Network Admin → Plugins → Remove Q&A Data, five sites at a time, then deactivate and delete the plugin.

= Is easyQ available in my language? =

easyQ is translated on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/easyq/); WordPress installs the translation of your site language automatically. Posts are not translated: they stay in the language their users write.

= Does easyQ help with the GDPR? =

easyQ stores only what the Q&A features need and gives you the tools described under Privacy above. Whether your site complies with the law depends on how you run it.

= What do I need to run easyQ? =

WordPress 6.7 or later, PHP 8.2 or later, pretty permalinks (Settings → Permalinks, anything but "Plain") and preferably a block theme. Site Health tells you when the permalinks or the database tables of easyQ need attention.

== Screenshots ==

1. The question list with categories, tags, votes and answer counts, in Twenty Twenty-Five.
2. A question with its answers, votes, the best answer and comments.
3. The form to ask a question.
4. A user profile with points, title, profile fields and activity.
5. The Q&A templates in the Site Editor, built from easyQ blocks with their settings.
6. One moderation list for questions, answers and comments, like the Comments screen.
7. The settings of easyQ, on one screen with tabs.
8. The dashboard of the Q&A area with its figures and the maintenance tools.

== Changelog ==

= 1.0.1 =
* Ready for WordPress 7.2.
* Faster on large sites; adds a database index.
* Limits hold under simultaneous requests.
* All changes: changelog.txt

== Upgrade Notice ==

= 1.0.1 =
Ready for WordPress 7.2 and faster on large sites. Adds a database index.
