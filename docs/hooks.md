# easyQ hooks and extension points

This document lists the public actions, filters and interfaces of easyQ. Hook
names and parameters are part of the public API and only change with a major
version.

## Events

Every change to questions, answers, comments and votes is reported as an event.
Each event fires two actions:

- an action of its own, e.g. `easyq_post_question`, with the arguments `( array $params, EasyQ\Actor $actor )`,
  named as core names its actions: written out, verb first, and `before_` and `deleted_`
  around a deletion, as `before_delete_post` and `deleted_post`
- `easyq_event` with the arguments `( string $event, array $params, EasyQ\Actor $actor )`,
  where `$event` is the name Question2Answer gives the event, e.g. `q_post`

`$actor` describes who caused the event: `$actor->user_id` (WordPress user ID or
null), `$actor->cookie_id` (anonymous visitor cookie or null) and `$actor->ip`
(IP address of the request or null). Automatic changes, e.g. hiding a post after
too many flags, use an actor without user, cookie and IP address.

```php
add_action(
	'easyq_post_question',
	static function ( array $params, EasyQ\Actor $actor ): void {
		// $params['post_id'], $params['title'], $params['tags'], …
	},
	10,
	2
);
```

The event names that `easyq_event` passes are those of Question2Answer, so existing
knowledge and event logs carry over; the tables name both.

What core reports itself has no action of easyQ: registering (`user_register`), logging
in and out (`wp_login`, `wp_logout`), setting and resetting a password
(`wp_set_password`, `after_password_reset`) and saving a profile in WordPress
(`profile_update`). Question2Answer's `u_register`, `u_login`, `u_logout`, `u_password`,
`u_reset` and `u_edit` are these actions of core.

### Questions

| Action | Event | When | Notable parameters |
| --- | --- | --- | --- |
| `easyq_post_question` | `q_post` | A question was published, also after approval (then with `delayed`) | `post_id`, `parent_id` (follow-on answer), `title`, `content`, `format`, `text`, `tags`, `category_id`, `extra`, `name`, `notify`, `delayed` |
| `easyq_queue_question` | `q_queue` | A new question waits for moderation | as `q_post` |
| `easyq_edit_question` | `q_edit` | A question was edited | `post_id`, `title`, `content`, `format`, `text`, `tags`, `extra`, `name`, `old`, `silent`, `title_changed`, `content_changed`, `tags_changed` |
| `easyq_requeue_question` | `q_requeue` | A question went back to moderation | `post_id`, `old`, … |
| `easyq_approve_question` | `q_approve` | A queued question was approved | `post_id`, `old`, … |
| `easyq_reject_question` | `q_reject` | A queued question was rejected (hidden) | `post_id`, `old`, `reason` (text given for the author, empty without one; since 1.1.0), … |
| `easyq_hide_question` | `q_hide` | A question was hidden | `post_id`, `old`, `reason` (as `q_reject`), … |
| `easyq_reshow_question` | `q_reshow` | A hidden question was shown again | `post_id`, `old`, … |
| `easyq_close_question` | `q_close` | A question was closed | `post_id`, `old`, `reason` (`duplicate`, `other`, `answer-selected`), `original_id`, `note` |
| `easyq_reopen_question` | `q_reopen` | A closed question was reopened | `post_id`, `old` |
| `easyq_move_question` | `q_move` | A question moved to another category | `post_id`, `old`, `category_id`, `old_category_id` |
| `easyq_claim_question` | `q_claim` | An anonymous question was assigned to a user | `post_id`, `parent_id`, `old` |
| `easyq_before_delete_question` | `q_delete_before` | A question is about to be deleted | `post_id`, `old` |
| `easyq_deleted_question` | `q_delete` | A question was deleted | `post_id`, `old` |
| `easyq_upvote_question`, `easyq_downvote_question`, `easyq_unvote_question` | `q_vote_up`, `q_vote_down`, `q_vote_nil` | A vote on a question was set or removed | `post_id`, `user_id` (author), `vote`, `old_vote` |
| `easyq_flag_question`, `easyq_unflag_question`, `easyq_clear_question_flags` | `q_flag`, `q_unflag`, `q_clearflags` | A question was flagged, unflagged, or all flags were cleared | `post_id`, `old`, `flag_count`, `question_id` |

### Answers

| Action | Event | When | Notable parameters |
| --- | --- | --- | --- |
| `easyq_post_answer` | `a_post` | An answer was published, also after approval (then with `delayed`) | `post_id`, `parent_id`, `content`, `format`, `text`, `category_id`, `name`, `notify`, `delayed` |
| `easyq_queue_answer` | `a_queue` | A new answer waits for moderation | as `a_post` |
| `easyq_edit_answer` | `a_edit` | An answer was edited | `post_id`, `parent_id`, `content`, `format`, `text`, `name`, `old`, `silent`, `content_changed` |
| `easyq_requeue_answer`, `easyq_approve_answer`, `easyq_reject_answer`, `easyq_hide_answer`, `easyq_reshow_answer` | `a_requeue`, `a_approve`, `a_reject`, `a_hide`, `a_reshow` | Moderation and visibility changes | `post_id`, `old`, `reason` for `a_reject` and `a_hide` (as `q_reject`), … |
| `easyq_select_answer`, `easyq_unselect_answer` | `a_select`, `a_unselect` | An answer was selected as best answer, or the selection was removed | `parent_id` (question), `post_id` (answer) |
| `easyq_convert_answer_to_comment` | `a_to_c` | An answer was converted into a comment | `post_id`, `parent_id`, `parent_type`, `question_id`, `old`, `silent`, `content_changed` |
| `easyq_claim_answer` | `a_claim` | An anonymous answer was assigned to a user | `post_id`, `parent_id`, `old` |
| `easyq_before_delete_answer`, `easyq_deleted_answer` | `a_delete_before`, `a_delete` | An answer is deleted | `post_id`, `parent_id`, `old` |
| `easyq_upvote_answer`, `easyq_downvote_answer`, `easyq_unvote_answer` | `a_vote_up`, `a_vote_down`, `a_vote_nil` | Votes on answers | as for questions |
| `easyq_flag_answer`, `easyq_unflag_answer`, `easyq_clear_answer_flags` | `a_flag`, `a_unflag`, `a_clearflags` | Flags on answers | as for questions |

### Comments

| Action | Event | When | Notable parameters |
| --- | --- | --- | --- |
| `easyq_post_comment` | `c_post` | A comment was published, also after approval (then with `delayed`) | `post_id`, `parent_id`, `parent_type`, `question_id`, `thread` (IDs of the earlier visible comments on the same parent), `content`, `format`, `text`, `category_id`, `name`, `notify`, `delayed` |
| `easyq_queue_comment` | `c_queue` | A new comment waits for moderation | as `c_post` |
| `easyq_edit_comment` | `c_edit` | A comment was edited | `post_id`, `parent_id`, `parent_type`, `question_id`, `content`, `old`, `silent`, `content_changed` |
| `easyq_requeue_comment`, `easyq_approve_comment`, `easyq_reject_comment`, `easyq_hide_comment`, `easyq_reshow_comment` | `c_requeue`, `c_approve`, `c_reject`, `c_hide`, `c_reshow` | Moderation and visibility changes | `post_id`, `old`, `reason` for `c_reject` and `c_hide` (as `q_reject`), … |
| `easyq_claim_comment` | `c_claim` | An anonymous comment was assigned to a user | `post_id`, `parent_id`, `old` |
| `easyq_before_delete_comment`, `easyq_deleted_comment` | `c_delete_before`, `c_delete` | A comment is deleted | `post_id`, `parent_id`, `parent_type`, `question_id`, `old` |
| `easyq_upvote_comment`, `easyq_downvote_comment`, `easyq_unvote_comment` | `c_vote_up`, `c_vote_down`, `c_vote_nil` | Votes on comments | as for questions |
| `easyq_flag_comment`, `easyq_unflag_comment`, `easyq_clear_comment_flags` | `c_flag`, `c_unflag`, `c_clearflags` | Flags on comments | as for questions |

`old` is the `EasyQ\Posts\Post` before the change.

### Users

| Action | Event | When | Notable parameters |
| --- | --- | --- | --- |
| `easyq_confirm_user_email` | `u_confirmed` | A user confirmed their email address | `user_id` |
| `easyq_profile_update` | `u_save` | A user saved their own Q&A profile (`/users/me`, the account page); a profile saved in WordPress is core's `profile_update` | `user_id` |
| `easyq_set_user_level` | `u_level` | The Q&A level of a user changed, also by approval | `user_id`, `level`, `old_level`, `category_id` (category levels) |
| `easyq_block_user`, `easyq_unblock_user` | `u_block`, `u_unblock` | A user was blocked or unblocked | `user_id` |
| `easyq_before_delete_user_data`, `easyq_deleted_user_data` | `u_delete_before`, `u_delete` | The Q&A data of a deleted user is removed from a site, before and after; their posts stay, without author or with the user chosen to receive them. Core's `delete_user` and `deleted_user` do not stand for these: on a network easyQ removes the data on every site where it is installed when the user is deleted from the network. A user deleted while easyQ was not loaded (on a network from its screens, which load the plugins of the main site only) is caught up by the daily run of each site, after the deletion, with the system as the actor | `user_id` |

### Favorites

| Action | Event | When | Parameters |
| --- | --- | --- | --- |
| `easyq_favorite_question`, `easyq_unfavorite_question` | `q_favorite`, `q_unfavorite` | A user added or removed a question | `post_id` |
| `easyq_favorite_user`, `easyq_unfavorite_user` | `u_favorite`, `u_unfavorite` | A user added or removed another user | `user_id` |
| `easyq_favorite_tag`, `easyq_unfavorite_tag` | `tag_favorite`, `tag_unfavorite` | A user added or removed a tag | `word_id`, `tag` |
| `easyq_favorite_category`, `easyq_unfavorite_category` | `cat_favorite`, `cat_unfavorite` | A user added or removed a category | `category_id` |

### Walls and private messages

| Action | Event | When | Parameters |
| --- | --- | --- | --- |
| `easyq_post_on_wall` | `u_wall_post` | A user posted on a wall | `user_id` (owner of the wall), `message_id`, `content`, `format`, `text` |
| `easyq_deleted_wall_post` | `u_wall_delete` | A wall post was deleted | `message_id`, `old` (`EasyQ\Messages\Message`) |
| `easyq_send_message` | `u_message` | A private message was sent | `user_id` (recipient), `message_id` (null without the message history), `message` |

### Search

| Action | Event | When | Parameters |
| --- | --- | --- | --- |
| `easyq_search_questions` | `search` | The search page or `GET /questions?search=` searched; once for a query and offset of a request. The checks of the ask form and the feeds do not fire it | `query`, `start` |

### IP addresses

| Action | Event | When | Notable parameters |
| --- | --- | --- | --- |
| `easyq_block_ip`, `easyq_unblock_ip` | `ip_block`, `ip_unblock` | An IP address was blocked or unblocked on the moderation screen or through the REST API | `ip` |

## Filters

| Filter | Arguments | Purpose |
| --- | --- | --- |
| `easyq_default_settings` | `array $defaults` | Default values of all settings, keyed by section and setting. A setting the filter leaves out keeps the default of easyQ; the result is kept for the request while the callbacks of the filter stay the same |
| `easyq_routes` | `array $routes` | Add Q&A pages below the base slug, as a `page` module adds one to Question2Answer. Each entry is keyed by its route name (lowercase letters, digits, underscores) and has `path` (one part of the address: lowercase letters, digits, hyphens), `title`, the block markup of its `content` and optionally a `description`. The page gets the block template `easyq-{name}`, which a site owner can edit, and the address `EasyQ\Frontend\Routes::url( $name )`; `easyq/page-title` shows its title. A name or path easyQ uses itself and an incomplete entry are left out. Add the filter before `init`, where the templates and the rewrite rules are registered |
| `easyq_profile_fields` | `array $fields`, `WP_User\|null $user` (null while a visitor registers), `WP_REST_Request\|null $request` (null on the profile screen and the registration form) | The profile fields a user saves (`POST /users/me`, the account page, the profile screen of WordPress, the registration), keyed by the name of the field, before they are checked and saved; only the fields sent are kept, and only as text. With `easyq_profile_errors` the counterpart of `filter_profile()` of a `filter` module of Question2Answer |
| `easyq_profile_errors` | `WP_Error $errors` (empty), `array $fields`, `WP_User\|null $user`, `WP_REST_Request\|null $request` | Refuse the profile a user saves, on the same ways, as core's `user_profile_update_errors`: the code of an error is the name of its field. Nothing is saved while there is an error; on the profile screen and the registration form the messages join core's errors |
| `easyq_post_content` | `string $html`, `string $content` (as stored), `string $format` (`''` or `html`), `string $type` (`Q`, `A` or `C`) | The HTML of the content of a question, answer or comment wherever it is shown: the pages, `content.rendered` of the REST API, the feeds and the structured data, as core's `comment_text`. The HTML is already escaped or filtered; what a callback adds is printed as it returns it, and blocked words are censored after it |
| `easyq_email_templates` | `array $templates` (empty) | Add email templates of a plugin: they are listed and edited on the screen Email Templates, sent in the language of the recipient and pass `easyq_send_email`, `easyq_email_recipients` and `easyq_email_{name}`. Each entry is keyed by its name (lowercase letters, digits, underscores) and holds `subject`, `body`, `label` and optionally `audience` and `placeholders` (what each `###PLACEHOLDER###` of its own stands for). An incomplete entry and one named like a template of easyQ are left out. The plugin sends it with `( new EasyQ\Mail\Mailer() )->send( $name, $recipients, $placeholders )` |
| `easyq_search_providers` | `EasyQ\Search\Search_Provider[] $providers` | Add search engines; the built-in search is always kept under the ID `basic`, which no other provider can take. What a provider returns that is not an `EasyQ\Search\Search_Result`, and questions the user may not see, are left out |
| `easyq_classic_template_content` | `string $content`, `string $slug` | Block markup of a Q&A page in classic themes, e.g. `easyq-question`; block themes edit the templates in the Site Editor instead |
| `easyq_print_seo_meta` | `bool $print` | Whether easyQ prints the canonical address and the JSON-LD `QAPage` data of Q&A pages; false by default when Yoast SEO (`WPSEO_VERSION`) or Rank Math (`RANK_MATH_VERSION`) is active |
| `easyq_send_email` | `bool $send`, `string $name`, `EasyQ\Mail\Recipient $recipient` | Whether an email is sent; `$name` is the template, or `notify_confirm` for the email without a template |
| `easyq_email_recipients` | `EasyQ\Mail\Recipient[] $recipients`, `string $name` | Recipients of an email |
| `easyq_email_{name}` | `array $email` with `to`, `subject`, `message`, `headers` | An email before it is sent, like core's `wp_new_user_notification_email`; `{name}` is the template, e.g. `q_answered`. Also applies to `notify_confirm` |
| `easyq_sitemaps_pre_url_list` | `array\|null $url_list`, `string $object_subtype`, `int $page_num` | The entries of a page of a Q&A sitemap before they are loaded, as core's `wp_sitemaps_posts_pre_url_list`; `$object_subtype` is `questions`, `tags`, `categories` or `users` |
| `easyq_sitemaps_entry` | `array $entry`, `string $object_subtype`, `mixed $item` | An entry of a Q&A sitemap, as core's `wp_sitemaps_posts_entry`; `$item` is the question, the tag, the category or the user |
| `easyq_client_ip` | `string $ip` | IP address of the current request; easyQ trusts only `REMOTE_ADDR` by default. Sites behind a proxy return the client address from a trusted header here; of a list such as `X-Forwarded-For` only the last address counts, the one your proxy appended, since the client writes the others. Behind several proxies, return the address yourself |
| `easyq_rest_prepare_{object}` | `WP_REST_Response $response`, `mixed $item`, `WP_REST_Request $request` | The response of an item of the REST API, as core's `rest_prepare_{$post_type}`; `{object}` is the object type without `easyq-`, e.g. `question` or `user`, and `$item` the item, such as an `EasyQ\Posts\Post`, or its data where it is no object |

### Filters of others easyQ applies

easyQ applies these filters of core and of string translation plugins where it does the same as they do; callbacks get the same arguments as there.

| Filter | Where | Arguments |
| --- | --- | --- |
| `rss_update_period`, `rss_update_frequency` | The feeds, as `wp-includes/feed-rss2.php` | `string $duration`, `string $frequency` |
| `self_link` | The own address of a feed (`atom:link`), as `self_link()` in `wp-includes/feed.php` | `string $feed_link` |
| `wpml_translate_single_string` | Edited email templates, in the language of the recipient (WPML and Polylang) | `string $text`, `string $domain` (`easyq`), `string $name` |

easyQ registers the edited email templates with `wpml_register_single_string` (domain `easyq`, names `email_{name}_subject` and `email_{name}_body`), which WPML and Polylang read, and fires the hooks of the feeds of core: `rss_tag_pre`, `rss2_ns`, `rss2_head`, `rss2_item`.

## Fields and checks of plugins, such as a captcha

easyQ has no captcha of its own. A captcha plugin hooks into the forms to ask, answer
and comment as it hooks into core's comment and registration forms: an action
adds its field before the button (`easyq_{type}_form`), a filter checks it before the post is
saved (`easyq_{type}_errors`); `{type}` is `question`, `answer` or `comment`.

| Hook | Kind | Arguments | Like core's |
| --- | --- | --- | --- |
| `easyq_question_form`, `easyq_answer_form`, `easyq_comment_form` | Action | `int $post_id`: the question an answer is for, the post a comment is for, 0 for a question | `register_form`, `comment_form` |
| `easyq_question_errors`, `easyq_answer_errors`, `easyq_comment_errors` | Filter | `WP_Error $errors` (empty), `array $data` (the checked values: `title`, `content`, `format`, `tags`, `category_id` of a question; `question_id`, `content`, `format` of an answer; `parent_id`, `question_id`, `content`, `format` of a comment), `WP_REST_Request $request` | `registration_errors`; `pre_comment_approved`, which may return a `WP_Error` |

| `easyq_pre_question_approved`, `easyq_pre_answer_approved`, `easyq_pre_comment_approved` | Filter | `bool $approved` (what the settings say), `array $data` and `WP_REST_Request $request` as for the errors | `pre_comment_approved` |

A plugin that checks for spam can hold a post for a moderator instead of refusing it:
`easyq_pre_{type}_approved` runs after `easyq_{type}_errors`, for new and edited posts. False
makes the post wait for approval, true publishes it at once, whatever the settings say; a value
that is no boolean changes nothing.

The check runs for every new or edited question, answer and comment, from the
forms and from the REST API alike: the forms send their request to the REST API, and hand on the text fields a
plugin added, so that `$request->get_param()` reads them in both cases. It runs after the
checks of easyQ and before the post is saved. When the filter returns
errors, nothing is saved: the REST API answers with them (status 400 unless the error carries one, as core
answers a comment it refuses), and the form shows the first message and keeps what was
typed. Editing a question, answer or comment runs the same check, as Question2Answer filters
edits and core lets `wp_update_comment_data` refuse an edited comment: the edit form has the
fields of `easyq_{type}_form`, and `$data` then also holds the `id` of the edited post.

A plugin that brings an editor sends HTML from these forms with a field named `easyq_format`
and the value `html`: the forms hand it to the REST API as `format`, which filters the HTML as
core filters a comment (the tags of comments, the post filter for users with
`unfiltered_html`). More tags for everyone are core's to allow, through `wp_kses_allowed_html`
with the context `pre_comment_content`. Without the field a new post is plain text and an
edited post keeps its format.

```php
add_action( 'easyq_answer_form', static function ( int $question_id ): void {
	echo '<p><label for="my-captcha">Two plus two</label> <input type="text" id="my-captcha" name="my_captcha" /></p>';
} );
add_filter( 'easyq_answer_errors', static function ( WP_Error $errors, array $data, WP_REST_Request $request ): WP_Error {
	if ( '4' !== $request->get_param( 'my_captcha' ) ) {
		$errors->add( 'my_captcha', __( 'Please solve the sum.', 'my-plugin' ) );
	}
	return $errors;
}, 10, 3 );
```

Registration is core's own form (`wp-login.php?action=register`), to which easyQ adds its
fields through `register_form` and checks through `registration_errors`; a captcha plugin
for core's registration form works there unchanged.

## Points

| Action | Arguments | When |
| --- | --- | --- |
| `easyq_updated_user_points` | `int $user_id`, `int $points`, `int $before` | The points of a user changed through a post, a vote, a selected answer or bonus points; for badges and rankings. It does not fire when the totals of all users are calculated again in one statement, after a setting of the points changed |

## Capabilities

easyQ adds no roles. All capabilities are meta capabilities decided by the
permission settings, the user's Q&A level and status, so they can be checked
with `current_user_can()` and `user_can()` anywhere:

| Capability | Argument | Meaning |
| --- | --- | --- |
| `easyq_manage` | – | Manage the plugin settings (WordPress administrators and Q&A administrators) |
| `easyq_moderate` | – | Use the moderation screen: users who may approve, hide or delete hidden posts, in at least one category |
| `easyq_view_questions` | – | View question pages |
| `easyq_post_question` | – | Ask questions |
| `easyq_post_answer` | question ID | Answer the question |
| `easyq_post_comment` | post ID | Comment on the post |
| `easyq_edit_post` | post ID | Edit the post |
| `easyq_retag_question` | question ID | Change tags and category |
| `easyq_edit_silently` | – | Edit without the edit being shown |
| `easyq_select_answer` | question ID | Select the best answer |
| `easyq_vote_post`, `easyq_vote_down_post` | post ID | Vote, vote down |
| `easyq_flag_post`, `easyq_clear_flags` | post ID | Flag, clear all flags |
| `easyq_close_question`, `easyq_reopen_question` | question ID | Close, reopen |
| `easyq_moderate_post` | post ID | Approve or reject a queued post |
| `easyq_hide_post`, `easyq_reshow_post`, `easyq_delete_post` | post ID | Hide, show again, delete |
| `easyq_view_ips`, `easyq_view_voters` | – | See IP addresses of anonymous posts, see who voted and flagged |
| `easyq_post_wall` | – | Post on user walls |
| `easyq_view_new_users`, `easyq_view_special_users` | – | See the lists of new users and users with special levels |

Rate limits and blocked IP addresses are request specific and are checked by the
REST API and the blocks, not by capabilities.

## Block bindings

The binding source `easyq/post` lets core blocks show data of the current post
(from the context `easyq/postId`, or the question of the page). Supported keys:
`title`, `content`, `excerpt`, `url`, `author`, `date` and `extra` (the extra field of a
question; empty unless question pages show it).

```html
<!-- wp:heading {"metadata":{"bindings":{"content":{"source":"easyq/post","args":{"key":"title"}}}}} -->
<h2 class="wp-block-heading"></h2>
<!-- /wp:heading -->
```

The binding source `easyq/user` does the same for a user (from the context `easyq/userId`,
e.g. in a user list, or the user of a profile page), for those who may see the profile.
Supported keys: `name`, `url`, `avatar`, `points`, `title` (the user title earned with
points) and `description`.

## Interfaces

### `EasyQ\Search\Search_Provider`

A search engine. Every registered provider is informed when posts are indexed,
removed or moved; the provider selected in the settings answers searches. See
`includes/search/interface-search-provider.php`.

The built-in search finds questions by the words of titles, texts and tags, and by
the public name of their author: the `user_nicename` in the address of a profile, as
the WordPress integration of Question2Answer does, not the display name. The related
questions of a question page are not a search. They are read from the index of the
built-in search by the words of the title, the tags and the category
(`Services::search()->related()`), whichever provider answers the searches, as
Question2Answer asks no search module for them.

## Services

Extensions can use the plugin services through `EasyQ\Services`, for example:

```php
$question = EasyQ\Services::posts()->find( 42 );
$results  = EasyQ\Services::search()->search( 'block themes', 0, 10 );
```

| Accessor | Service |
| --- | --- |
| `Services::posts()` | `EasyQ\Posts\Post_Repository`: read posts |
| `Services::post_service()` | `EasyQ\Posts\Post_Service`: create, edit, moderate and delete posts |
| `Services::validator()` | `EasyQ\Posts\Post_Validator`: validate user input |
| `Services::votes()` | `EasyQ\Votes\Votes`: votes and flags |
| `Services::categories()` | `EasyQ\Categories\Categories`: categories |
| `Services::search()` | `EasyQ\Search\Search`: search and index |
| `Services::points()` | `EasyQ\Points\Points`: user points |
| `Services::limits()` | `EasyQ\Limits\Limits`: rate limits |
| `Services::user_levels()` | `EasyQ\Users\User_Levels`: Q&A levels of users |
| `Services::permissions()` | `EasyQ\Users\Permissions`: permission checks with reasons |
| `Services::user_fields()` | `EasyQ\Users\User_Fields`: profile fields |

Most services do not check permissions: posts, votes, categories, points and the others do
what they are asked, and the REST API and the blocks check first with
`Services::permissions()`. Some check what belongs to them: `Services::messages()` refuses
a message or a wall post the sender may not write (`message_error()`, `wall_error()`,
`can_delete_wall_post()`), and `Services::search()->search()` returns only the questions the
searching user may see.

## Notices for single users

`EasyQ\Services::notices()->add( $user_id, $content, $format, $tags )` shows a notice to a
user until they dismiss it. `$format` is `html` for the HTML of posts, or empty for plain text.
