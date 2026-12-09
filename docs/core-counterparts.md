# Core counterparts

WordPress is the measure of easyQ: a screen, a route or a block is built the way core
builds the nearest thing of its own. This file names that nearest thing for every admin
screen, every REST controller and every block, so that a review knows what to lay next
to it. `Core_Counterparts_Test` reads the three sets from the plugin and fails when one
of them has no row here, when a row names something the plugin does not have, and when a
file or block of core named here is not in the WordPress the tests run on.

"none" is an answer as well, with the reason: such a part has no model in core, and the
general rules of [review.md](review.md) apply to it.

## Admin screens

Every class under `includes/admin/` that hooks itself in. The files are those of core
whose markup, texts, capabilities, nonces and notices the screen follows.

| Class | Core | What to compare |
| --- | --- | --- |
| `Categories_Screen` | `wp-admin/edit-tags.php`, `wp-admin/edit-tag-form.php`, `wp-admin/includes/class-wp-terms-list-table.php` | List with the form to add beside it, the edit form, search, bulk delete |
| `Dashboard_Screen` | `wp-admin/index.php`, `wp-admin/includes/dashboard.php` | Figures as "At a Glance", the dashboard widget |
| `Email_Templates_Screen` | `wp-admin/edit.php`, `wp-admin/options.php` | A list of things to edit, saved through the Settings API |
| `Network_Removal_Screen` | `wp-admin/network/upgrade.php` | A few sites per request, the page loads the next step itself |
| `Points_Screen` | `wp-admin/options-discussion.php` | A settings form with rows of related fields |
| `Posts_Screen` | `wp-admin/edit-comments.php`, `wp-admin/includes/class-wp-comments-list-table.php` | Views with counts, row actions with a nonce each, bulk actions, the notice after an action |
| `Profile_Screen` | `wp-admin/user-edit.php` | A section of the profile, saved with the profile |
| `Settings_Screen` | `wp-admin/options-discussion.php`, `wp-admin/options-reading.php`, `wp-admin/options.php` | Sections, fieldsets, dependent fields, `settings_errors()` |
| `Tools_Screen` | `wp-admin/network/upgrade.php`, `wp-admin/ms-delete-site.php` | Work in steps without JavaScript; the checkbox before what cannot be undone |
| `User_Fields_Screen` | `wp-admin/edit-tags.php`, `wp-admin/edit-tag-form.php`, `wp-admin/includes/class-wp-terms-list-table.php` | As the categories: the list, the form beside it, the edit form, bulk delete |
| `User_Levels_Screen` | `wp-admin/users.php`, `wp-admin/user-edit.php` | Changing the role of a user: `promote_user`, the nonce, the redirect |
| `Users_Screen` | `wp-admin/users.php`, `wp-admin/includes/class-wp-users-list-table.php` | Columns, views, bulk actions and notices added to core's own list |

## REST controllers

Every class that serves a route of `easyq/v1`. The files are under
`wp-includes/rest-api/endpoints/`.

| Class | Core | What to compare |
| --- | --- | --- |
| `Questions_Controller` | `class-wp-rest-posts-controller.php` | Collection parameters, `context`, `raw` and `rendered`, 201 with `Location`, deleting with `force` |
| `Answers_Controller` | `class-wp-rest-comments-controller.php` | Children of a post, their status |
| `Comments_Controller` | `class-wp-rest-comments-controller.php` | As the answers |
| `Posts_Controller` | `class-wp-rest-comments-controller.php` | Moderation: the list by status, changing the status with `PATCH` |
| `Categories_Controller` | `class-wp-rest-terms-controller.php` | Hierarchy, `force` and `reassign` when deleting |
| `Tags_Controller` | `class-wp-rest-terms-controller.php` | `search`, `count` |
| `Users_Controller` | `class-wp-rest-users-controller.php` | `me`, what others may see of a user, `rest_user_invalid_id` |
| `User_Fields_Controller` | `class-wp-rest-terms-controller.php` | A list the managers edit |
| `Email_Templates_Controller` | `class-wp-rest-settings-controller.php` | Stored texts, the default when nothing is stored |
| `Favorites_Controller` | `class-wp-rest-application-passwords-controller.php` | A list that belongs to one user: create, list, delete |
| `Messages_Controller` | `class-wp-rest-comments-controller.php` | Texts between users, who may read and delete them |
| `Notices_Controller` | `class-wp-rest-application-passwords-controller.php` | Things of one user that only go away by `DELETE` |
| `Tools_Controller` | `class-wp-rest-site-health-controller.php` | Operations of the managers that return a result, not a resource |
| `IPs_Controller` | none | Core blocks no addresses; the rules of the routes hold (`REST_Roles_Test`) |
| `Feedback_Controller` | none | Core sends no mail over REST |
| `Newsletter_Controller` | none | Core sends no mailing to its users |
| `Unsubscribe_Controller` | none | The model is RFC 8058, not core |

## Blocks

Every block of the plugin. `Block_Supports_Test` holds the supports of a block against
its counterpart; the two lists are the same.

| Block | Core | Why none |
| --- | --- | --- |
| `easyq/post-title` | `core/post-title` | |
| `easyq/post-date` | `core/post-date` | |
| `easyq/post-author` | `core/post-author` | |
| `easyq/post-excerpt` | `core/post-excerpt` | |
| `easyq/post-content` | `core/post-content` | |
| `easyq/post-tags` | `core/post-terms` | |
| `easyq/post-category` | `core/post-terms` | |
| `easyq/question-query` | `core/query` | |
| `easyq/user-query` | `core/query` | |
| `easyq/question-template` | `core/post-template` | |
| `easyq/user-template` | `core/post-template` | |
| `easyq/query-pagination` | `core/query-pagination` | |
| `easyq/query-no-results` | `core/query-no-results` | |
| `easyq/search` | `core/search` | |
| `easyq/ask-box` | `core/search` | |
| `easyq/answer-list` | `core/comments` | |
| `easyq/comment-list` | `core/comments` | |
| `easyq/messages` | `core/comments` | |
| `easyq/user-wall` | `core/comments` | |
| `easyq/answer-template` | `core/comment-template` | |
| `easyq/comment-template` | `core/comment-template` | |
| `easyq/answer-form` | `core/post-comments-form` | |
| `easyq/comment-form` | `core/post-comments-form` | |
| `easyq/ask-form` | `core/post-comments-form` | |
| `easyq/feedback-form` | `core/post-comments-form` | |
| `easyq/unsubscribe` | `core/post-comments-form` | |
| `easyq/account` | `core/post-comments-form` | |
| `easyq/page-title` | `core/query-title` | |
| `easyq/categories` | `core/categories` | |
| `easyq/tag-cloud` | `core/tag-cloud` | Same attributes without `taxonomy`, same styles, markup, class and style sheet |
| `easyq/tags` | `core/tag-cloud` | |
| `easyq/user-avatar` | `core/avatar` | |
| `easyq/user-name` | `core/post-author-name` | |
| `easyq/breadcrumbs` | `core/breadcrumbs` | |
| `easyq/related-questions` | `core/latest-posts` | |
| `easyq/post-actions` | `core/buttons` | |
| `easyq/post-votes` | `core/buttons` | |
| `easyq/favorite-button` | `core/buttons` | |
| `easyq/question` | `core/group` | |
| `easyq/user` | `core/group` | |
| `easyq/post-answer-count` | `core/post-comments-count` | |
| `easyq/activity-count` | none | Core has no block for the numbers of a site |
| `easyq/notices` | none | Core shows the result of a form in the page it loads next, not in a block |
| `easyq/post-activity` | none | Core's posts have a date and an author, no last activity |
| `easyq/post-extra` | none | A field of Question2Answer |
| `easyq/post-status` | none | Core shows no status of a post to readers |
| `easyq/post-view-count` | none | Core counts no views of a post |
| `easyq/sort-navigation` | none | Core's queries are sorted in the editor, not by the reader |
| `easyq/user-fields` | none | Core has `core/post-author-biography` for one field, no list of fields |
| `easyq/user-navigation` | none | Core's author archive has no sections |
| `easyq/user-points` | none | Core has no points for its users |
| `easyq/user-stats` | none | Core has no figures of a user |
| `easyq/user-title` | none | Core has no titles users earn |
