# easyQ REST API

All endpoints live in the namespace `easyq/v1` of the WordPress REST API, e.g.
`https://example.com/wp-json/easyq/v1/questions`.

## Authentication

The API uses the WordPress REST API authentication:

- **Cookies with nonce** for requests from the site itself: send the `X-WP-Nonce`
  header with a nonce for the action `wp_rest`.
- **Application passwords** for other clients.

Visitors can read whatever the permission settings allow. A change without login
that the permissions allow (asking, answering or commenting where the site allows it)
also needs a nonce bound to the browser, as Question2Answer binds the codes
of its forms to the cookie `qa_key`: the nonce of the action `easyq_rest`, made with
the key of the session cookie `easyq_key` (through core's filter
`nonce_user_logged_out`), sent as the header `X-EasyQ-Nonce` or the parameter
`_easyq_nonce`. A page sets the cookie when it shows a visitor a form they can send,
and the forms send the nonce; a request from another site arrives without the cookie
and is refused with `rest_cookie_invalid_nonce`. Not asked: `POST /unsubscribe`,
whose emailed token is the proof, and `DELETE /notices/{id}`,
which stores nothing for a visitor. Other clients log in with an application password.

Anonymous authors (if the site allows anonymous posting) receive the cookie
`easyq_visitor` with a random number, so they can edit and later claim their posts.

## Schemas, contexts and fields

The controllers follow `WP_REST_Controller`, one controller per resource: posts,
questions, answers, comments, categories, tags, users, profile fields, IP addresses
and tools.

- The callbacks have the names of `WP_REST_Controller` (`get_items`, `get_item`,
  `create_item`, `update_item`, `delete_item`), every part of a path is described as an
  argument with its type, and the properties a route accepts are not read-only.
- Every route describes its response in a JSON schema; an `OPTIONS` request returns
  it, e.g. `OPTIONS /easyq/v1/categories`. Lists are described by the schema of one
  item. Deleting responds with `deleted` and the `previous` item, as core does.
- Every property names its contexts. Every reading route takes `context`: `view`
  (default), `embed` for the properties that identify an item, and `edit`, which adds
  the raw title and content of a post. As in core, the edit context is refused with
  `rest_forbidden_context` to those who may not edit: a post to those who may not edit
  it, the lists of posts to those who may not moderate, users to those who may not list
  them. User lists default to `embed`, without profile fields and counts.
- Lists take `page` and `per_page` and page as core does: `X-WP-Total` and
  `X-WP-TotalPages`, a `Link` header to the previous and next page, and `400
  rest_post_invalid_page_number` for a page beyond the last, named after the object as
  core names it (`post` for questions, answers and comments, `term` for categories and
  tags, `user`, `message`, `favorite`). Categories and comments are
  paginated too, ten per page by default, as core paginates terms and comments. Lists
  of settings, such as notices, profile fields and email templates, are complete, as
  core lists post types and statuses.
- As in core, an item is deleted with `DELETE` at its own route and changed with
  `PUT` or `PATCH` there, a change of its status included
  (`WP_REST_Comments_Controller`); no route is named after an action. A DELETE that
  deletes for good (questions, answers, comments, categories, profile fields, wall
  posts) asks for `force=true`, as core asks for terms, and answers `501
  rest_trash_not_supported` without it: hiding a post is a change of its `status`,
  not a trash. A DELETE that changes a state (a notice, a favorite, a template, a
  message hidden for one side, the flags of a post) takes none, as core's application
  passwords take none.
- A few routes `POST` something that is neither a new item nor a change of a field,
  as core has routes of their own for that (`/wp/v2/widget-types/{id}/encode`):
  `POST /answers/{id}/convert` (core never changes the type of an item),
  `POST /categories/{id}/reassign`, `POST /ips/{ip}/hide-all` and `POST /users/{id}/hide-all` (many items the
  server finds, where core's `/batch/v1` takes at most 25 listed by the client),
  `POST /email-templates/{name}/test` (an email, no change), `POST /unsubscribe` (the
  token of an emailed link instead of a login), and `POST /tools/{tool}` (a batch of a
  tool).
- Each item links itself, its collection, its author and the post it belongs to
  (`_links`, the last two embeddable), as core's controllers do, and plugins change a
  response with `easyq_rest_prepare_{object}` (`docs/hooks.md`).
- Plugins can add fields with `register_rest_field()` for the object types
  `easyq-question`, `easyq-answer`, `easyq-comment`, `easyq-post` (moderation list, votes
  and flags), `easyq-category`, `easyq-tag`, `easyq-user`, `easyq-user-field`,
  `easyq-ip`, `easyq-tool-batch`, `easyq-email-template`, `easyq-favorite`, `easyq-notice`, `easyq-message` and `easyq-unsubscribe`. `_fields` limits a response to some fields.

## Errors

Errors use the usual WordPress format with `code`, `message` and `data.status`.

| Code | Status | Meaning |
| --- | --- | --- |
| `rest_cannot_read`, `rest_cannot_view` | 401 or 403 | Reading refused: a single item, or a list, with a message for the resource; 401 for visitors, who may be allowed once logged in, 403 for users, as core decides (`rest_authorization_required_code()`) |
| `rest_cannot_create` | 401 or 403 | A new item refused, such as a question, an answer, a comment, a category, a private message |
| `rest_cannot_edit`, `rest_cannot_update` | 401 or 403 | A change refused: of a post (its text, status, selection, closing, author), a vote, a flag, a user, an address, a profile field, an email template; `rest_cannot_update` for categories, as core for terms |
| `rest_cannot_delete` | 401 or 403 | A deletion refused: a post, the flags of a post, a category, a profile field, a wall post, an email template |
| `rest_question_login_required`, `rest_answer_login_required`, `rest_comment_login_required`, `rest_vote_login_required`, `rest_flag_login_required`, `rest_wall_login_required`, `rest_message_login_required` | 401 | A visitor who may do this once logged in, as core answers `rest_comment_login_required` |
| `rest_not_logged_in` | 401 | Log in first, where a user acts on their own items: `/users/me`, favorites and private messages, as core on `/wp/v2/users/me` |
| `rest_cookie_invalid_nonce` | 403 | A change without login came without the nonce bound to the browser (see Authentication), with core's code for a nonce that fails its cookie check |
| `easyq_confirm` | 403 | Confirm the email address first |
| `easyq_approve` | 403 | The account must be approved first |
| `rest_forbidden` | 401 or 403 | Not allowed to run a task that changes no item: a tool, a test email, as core refuses a permission callback that returns false |
| `easyq_author` | 403 | Only the author can change the notification settings of a post |
| `easyq_userblock` | 403 | The user is blocked; a block stops changes, not reading, as in Q2A |
| `easyq_ipblock` | 403 | The IP address is blocked; like a blocked user, it may still read |
| `easyq_limit` | 429 | Rate limit reached for this hour |
| `easyq_duplicate` | 409 | The same content was just posted (`POST /questions`, `/questions/{id}/answers`, `/posts/{id}/comments`): a question with the words of title and content of one of the five newest visible questions, or of a waiting one of the same author, as in Question2Answer; an answer or comment with the words of one of the same author on the same post, as core refuses comments (`comment_duplicate`). A guest is the visitor cookie, or the address without it. Two equal requests at the same moment pass once |
| `easyq_changed` | 409 | Someone else changed the post first: a change of `status`, a conversion, a `DELETE` and the edit that sends a post back to moderation go through only if the post still has the status it was read with, so only the first of two moderators acting at once goes through and its events and emails happen once; a change of `selected_answer` goes through only if the selection is still the one the question was read with, so that the points of selected answers follow the answer that stays; an edit, a change of `category` and of `closed` answer so as well when another request deleted the post in between |
| `easyq_read_only` | 503 | The Q&A area is read-only: every request that changes something answers this before its own checks, unless the user manages easyQ; reading stays open |
| `rest_post_invalid_id`, `rest_user_invalid_id`, `rest_term_invalid` | 404 | A post (question, answer, comment), user or category that is missing or not visible to the user, with core's codes for them |
| `easyq_not_found` | 404 | Another item that is missing or not visible to the user: a user field, email template, IP address, notice or message, which core does not have |
| `rest_invalid_param` | 400 | Invalid input, as core answers invalid parameters: `data.params` holds a message per field, `data.details` its error |
| The code of a plugin | 400, or the status of the error | A plugin refused a new question, answer or comment through `easyq_question_errors`, `easyq_answer_errors` or `easyq_comment_errors`, such as a captcha; the error as the plugin made it, as core answers a comment that `pre_comment_approved` refuses (see `docs/hooks.md`). The fields the plugin checks are sent as further parameters of the request |

## Posts

Questions, answers and comments share one representation:

| Field | Description |
| --- | --- |
| `id` | Post ID |
| `type` | `question`, `answer`, `comment` or `note` |
| `status` | `normal`, `hidden` or `queued` |
| `reason` | Reason given for hiding or rejecting the post, empty without one; a hidden post is visible to its author and to those who may hide it, so they are who reads it (since 1.1.0) |
| `parent`, `question` | Parent post and the question the post belongs to |
| `link` | Address of the post on its question page, as the `link` of core's posts (since 1.0.2) |
| `date_gmt`, `modified_gmt` | Creation and last change in UTC (RFC 3339) |
| `author` | `id` (null for anonymous authors), `name`, `avatar`, `points` |
| `content` | `rendered` HTML, `format`; `raw` in the `edit` context for users who may edit |
| `excerpt` | Shortened plain text |
| `votes` | `up`, `down`, `net` and the current user's vote in `user`; `voters` (`id`, `name`, `vote`) for those who may view voters and flaggers (`permit_view_voters_flaggers`, by the level in the category of the post), else `null` |
| `flags` | `user` (flagged by the current user); `count` for moderators only; `flaggers` (`id`, `name`) for those who may view voters and flaggers, else `null` |
| `can` | Actions the current user can perform: `answer`, `comment`, `edit`, `retag`, `select`, `vote`, `vote_down`, `flag`, `unflag`, `clear_flags`, `close`, `reopen`, `moderate`, `hide`, `reshow`, `delete`, `claim`, `follow` |
| `ip` | IP address of anonymous authors, for users allowed to see it |

Questions also have `title` (`rendered`, and `raw` in the `edit` context), `tags`,
`category`, `answer_count`, `views`, `selected_answer`, `closed` and `closed_by`.

Newly created posts carry `queued: true` if they wait for moderation.

## Endpoints

### Questions

| Method and route | Description |
| --- | --- |
| `GET /questions` | List questions. Parameters: `source` (`recent`, `hot`, `votes`, `answers`, `views`, `unanswered`, `unselected`, `unupvoted`, or `favorites` for the favorites of the current user), `category` (includes subcategories), `tag`, `author`, `search` (words, best match first, as the search page finds them; the editor pickers use it), `page`, `per_page`. Totals in the `X-WP-Total` and `X-WP-TotalPages` headers; with `search` they are a lower bound (the results up to the page asked, and one more), as the search page of Question2Answer shows no total |
| `POST /questions` | Ask a question: `title`, `content`, `format` (empty for plain text or `html`; HTML is filtered as core filters a comment: the tags of comments, and the post filter for a user who may write unfiltered HTML (`unfiltered_html`); always without `data-wp-*` attributes, and with paragraphs for its lines where it is shown), `tags` (array, or text as entered by users), `category`, `notify`, `email`, `name` and `remember` (anonymous authors; `remember` is the consent to the visitor cookie while the site asks for it, `show_comments_cookies_opt_in`), `extra` (only while the extra field is on), `follow` (the answer the new question follows on from, as Question2Answer asks a related question) |
| `GET /questions/similar` | Similar questions and suggested tags for a `title`, as configured for the ask form |
| `GET /questions/{id}` | A question; `context=edit` adds the raw content for users who may edit. While the extra field is on, `extra` holds its value as `rendered` (empty unless question pages show it) and, in the edit context, `raw` |
| `POST`, `PUT` or `PATCH /questions/{id}` | Edit title, content, tags, category or, while the extra field is on, `extra`; `silent` hides the edit for users allowed to edit silently; `name` renames an author without an account, by that author, while such authors may give a name (as `pages/question-post.php`). Every field sent needs the right to edit, except `tags` and `category`, which the right to retag allows as well; a request without fields needs one of the two, as in core. `notify` and `email` change the notifications of the author and only the author may send them. The fields of the buttons of Question2Answer each need the rule of their button, as core checks single fields (`rest_cannot_assign_sticky`): `status`, `author` (see below), `selected_answer` (an answer of the question, `null` removes the selection) and `closed`: `true` with `duplicate_of` (the original question) or `note` (the reason), `false` to reopen |
| `DELETE /questions/{id}` | Delete a hidden question without answers, comments or duplicates for good, with `force=true`; responds with `deleted` and the `previous` question, as core responds |

### Answers

| Method and route | Description |
| --- | --- |
| `GET /questions/{id}/answers` | Answers sorted as configured, optionally with the selected answer first; `page`, `per_page` |
| `POST /questions/{id}/answers` | Answer: `content`, `format`, `notify`, `email`, `name`, and `remember` from authors without an account, as for questions |
| `GET /answers/{id}` | An answer |
| `POST`, `PUT` or `PATCH /answers/{id}` | Edit an answer: `content`, `format`, `silent`; `notify` and `email` by the author only, and `name` by an author without an account, as for questions; `status` and `author` as below |
| `DELETE /answers/{id}` | Delete a hidden answer without comments for good, with `force=true` |
| `POST /answers/{id}/convert` | Turn the answer into a comment on the question or, with `parent`, on another of its answers that may get comments; needs the right to edit the answer and to comment. Responds with the comment. A route of its own, since core never changes the type of an item (the type of its posts is read-only, and `WP_REST_Comments_Controller::update_item()` refuses another type with `rest_comment_invalid_type`) |

### Comments

| Method and route | Description |
| --- | --- |
| `GET /posts/{id}` | A question, answer or comment by its ID, with the fields of its type, or the closing note of a question (`closed_by`); `context=edit` adds the raw content for users who may edit it. Posts the user may not see answer `404`, and so does a post below one: a comment below a hidden answer is hidden with it on every route |
| `GET /posts/{id}/comments` | Comments on a question or answer, oldest first |
| `POST /posts/{id}/comments` | Comment: `content`, `format`, `notify`, `email`, `name`, and `remember` from authors without an account, as for questions |
| `GET /comments/{id}` | A comment |
| `POST`, `PUT` or `PATCH /comments/{id}` | Edit a comment: `content`, `format`, `silent`; `notify` and `email` by the author only, and `name` by an author without an account, as for questions; `status` and `author` as below |
| `DELETE /comments/{id}` | Delete a hidden comment for good, with `force=true` |

### Status and author

`PATCH` of a question, answer or comment changes its `status`, as core changes the
status of a comment (`WP_REST_Comments_Controller::handle_status_param()`), and, like
core, refuses a status the post has already:

| Change | Rule | Button of Question2Answer |
| --- | --- | --- |
| `status: hidden` | The right to hide the post, or, while it waits, to approve it | Hide, Reject |
| `reason` together with `status: hidden` | As `status: hidden`. Plain text of at most 1000 characters, kept with the post until it is shown again; without `status: hidden` the request is refused (`rest_invalid_param`) | none: Question2Answer gives no reason |
| `status: normal` of a post awaiting approval | The right to approve it | Approve |
| `status: normal` of a hidden post | The right to show it again; it waits for approval if the posts of the user are moderated, unless the user may show it at once | Show again |
| `author` with the ID of the current user | A post written without an account with the same visitor cookie, which the user could write now | Claim as mine |

`queued` is set by the server only.

When a moderator hides or rejects a post, its author is told by email with the reason
(templates `hidden` and `rejected`), unless the setting `notify_author_hidden` of the
section `emails` is off: at the address of the account, whether or not the account asked
for emails about answers, or, for a post written without an account, at the address left
and confirmed for notifications. No email is sent when the author hides their own post,
nor by the routes that hide all posts of a user or an IP address.

### Votes and flags

| Method and route | Description |
| --- | --- |
| `POST`, `PUT` or `PATCH /posts/{id}/vote` | The vote of the current user: `vote` `1`, `0` or `-1`; a setting of the user on the post, changed as core changes its settings (`/wp/v2/settings`). Questions, answers and comments only: a closing note changes only when its question is closed or reopened, so a vote, a flag or a change of it answers `404` |
| `POST`, `PUT` or `PATCH /posts/{id}/flag` | The flag of the current user: `flag` `true` or `false` |
| `DELETE /posts/{id}/flags` | Remove the flags of all users, as core removes all application passwords of a user at once |

Each responds with the post.

### Categories, tags and users

| Method and route | Description |
| --- | --- |
| `GET /categories` | All categories; `parent=0` for the top level, `parent={id}` for children |
| `GET /categories/{id}` | A category with its slug path |
| `POST /categories` | Add a category: `title`, optional `slug` (derived from the name, with a `category-…` fallback as in Q2A), `description`, `parent` (0 for the top level) and `position` (1 for first). Needs `easyq_manage` |
| `POST`, `PUT` or `PATCH /categories/{id}` | Change name, slug, description, parent or position; parameters that are not passed keep their value. A category that gets another parent goes to the end of its new siblings unless `position` is given. Every change is checked before any is stored. Needs `easyq_manage` |
| `DELETE /categories/{id}` | Delete a category without subcategories; `reassign` names the category that receives its posts (0 or omitted for none). Needs `easyq_manage` and, as core for terms, `force=true`: there is no trash, so without it `501 rest_trash_not_supported` |
| `POST /categories/{id}/reassign` | Move the posts directly in a category, not those in its subcategories, to the category `to` (0 for none); the ID 0 stands for posts without a category. Returns the number of moved questions. Needs `easyq_manage` |
| `GET /tags` | Tags by popularity; `search` completes a prefix, `page` and `per_page` paginate |
| `GET /users` | `sort`: users by points (`points`, those who took part), the newest users (`newest`), users with special levels (`special`) or the favorites of the current user (`favorites`); paginated, each with name, link, avatar, level, title and points. `newest` and `special` follow the permissions of the matching Q2A pages and list the profiles the viewer may open: users who took part, or every user for those who may list users (`list_users`), as core sorts users by their registration only for them. `search` finds users shown to the viewer by name, in the columns core searches for those who may not list users |
| `GET /users/{id}` | Public Q&A profile: name, avatar, level, title, points, rank, activity counts and the profile fields the viewer may see. As core shows users, a profile is public once its user took part in the Q&A area; until then only the user and those who may list or edit users see it, and others get `404`, here, on the wall and on the profile page. The date of the registration is in the edit context, which, as in core, only they may ask for (`rest_forbidden_context` otherwise). On multisite, users of other sites only have a profile once they took part |
| `POST`, `PUT` or `PATCH /users/{id}` | Approve (`awaiting_approval: false`), block or unblock (`blocked`) a user, as a moderator may on the profile page of Question2Answer: a user below the level of the moderator (any user for a super administrator, or for who may edit the user in WordPress), never oneself; approving only while new users are moderated (400 otherwise) and not while the user is blocked (403 `easyq_not_approvable`), blocking not for moderators and higher (403 `easyq_not_blockable`), as on the profile page of Question2Answer, unblocking at any level; a user the actor may not see is not found (404), as at every route of a user, unless the actor may moderate them. Core changes the roles of a user in the same way, as a field with a right of its own. Responds with the profile, which shows `awaiting_approval` and `blocked` to those who may change them. The profile page offers the same as buttons that work without JavaScript |
| `POST /users/{id}/hide-all` | Hide the visible posts and the posts awaiting approval of a user, as the button "Hide all posts" on the profile page of Q2A (`qa_db_get_user_visible_postids()`), each through `status: hidden` of its route and its checks; responds with the profile and the number in `hidden`. Needs what blocking the user needs and the permission to hide posts on the level of the whole site; the profile shows `can_hide_all` to those who may approve, block and unblock the user. The profile page offers it beside "Unblock user", as Q2A |
| `GET /users/me` | The profile of the current user, with all profile fields, including those hidden from others |
| `POST`, `PUT` or `PATCH /users/me` | As `/wp/v2/users/me`. Change the own profile: `fields` (object of field name and value), `notifications` (whether the user gets emails about their posts; only the current user sees this field), `messages` and `wall` (whether others may send the user private messages or post on their wall). Name, email address, password and the avatar are changed in the WordPress profile |

Unless the site allows it in the posting settings, a question needs a category once
categories exist, and that category must not have subcategories. This applies to
`POST /questions` and to `category` in `POST`, `PUT` or `PATCH /questions/{id}` (`null` removes
the category); a question may always keep the category it has.

### Favorites

| Method and route | Description |
| --- | --- |
| `GET /favorites` | The favorites of the logged in user: `type` (`question`, `user`, `tag`, `category`), `page`, `per_page`. Each item has `type`, `id`, `title` and `link` |
| `POST /favorites` | Add a favorite: `type`, and `id` with the ID, for tags the name; `201` with its route in `Location`. Adding it twice changes nothing. Your own user answers `400`, what does not exist `404` |
| `GET /favorites/{type}/{id}` | A favorite of the logged in user; `404` if it is none |
| `DELETE /favorites/{type}/{id}` | Remove a favorite; responds with `deleted` and `previous` |

### Walls and private messages

| Method and route | Description |
| --- | --- |
| `GET /users/{id}/wall` | Posts on the wall of a user, newest first, with `page` and `per_page`; `404` while walls are off |
| `POST /users/{id}/wall` | Post on a wall: `content`. Needs the permission of the settings; users can turn off posts by others on their wall |
| `DELETE /users/{id}/wall/{message}` | Delete a wall post for good, with `force=true` as for categories: the owner of the wall, the author until someone else posted after it, and moderators who may hide and delete posts |
| `GET /messages` | Private messages of the logged in user: `box` (`inbox`, `sent`), `page`, `per_page`; or `with` a user for the latest 20 between both, oldest first. `404` without the message history |
| `POST /messages` | Send a private message: `to`, a user whose profile the sender may see (else `404`, as for no user), `content`; `201`, without `Location`, since a message has no route to read it alone. It is emailed, and kept if the history is on; otherwise the response has `stored` false |
| `DELETE /messages/{id}` | Delete a message from your box; it is gone once both sides deleted it, so one request deletes nothing for good and takes no `force` |

### Notices

| Method and route | Description |
| --- | --- |
| `GET /notices` | The notices of the current user or visitor, with `id` and `content` as HTML |
| `DELETE /notices/{id}` | Dismiss a notice: its number, `welcome`, or `visitor`, which sets the cookie `easyq_noticed`. Only your own; others answer `404`. Answers `deleted` and the notice as it was in `previous`, as core's delete routes do |

### Emails

| Endpoint | Purpose |
| --- | --- |
| `GET /email-templates`, `GET /email-templates/{name}` | Texts of the emails with who gets them, whether they were edited, their placeholders and a preview (`easyq_manage`) |
| `POST`, `PUT` or `PATCH /email-templates/{name}` | Change `subject` and `body`; both are required, as an email needs them |
| `DELETE /email-templates/{name}` | Go back to the default text; responds with `deleted` and `previous` |
| `POST /email-templates/{name}/test` | Send the template with sample values to the current user; responds with `sent` and `to` |
| `POST /unsubscribe` | Stop the emails about a post: `post` and `token` from the email, without logging in. Mail programs post here for a one-click unsubscribe (RFC 8058), from the `List-Unsubscribe` header. With `notify=confirm` and the token of the confirmation email, which holds for the address it was sent to, the author of the post without an account confirms that address instead (double opt-in); no email goes to it before. A changed address is asked again: each address once per post, three at most, and at most once an hour whatever the post. The confirmation holds for every post of the same guest (visitor cookie) with that address; a later post with a confirmed address needs no request |

### Moderation

| Method and route | Description |
| --- | --- |
| `GET /posts` | Questions, answers and comments for moderators (`easyq_moderate`), newest first: `view` (`all`, `pending`, `flagged` with the most flags first, `hidden`, `closed`), `type` (`question`, `answer`, `comment`), `category` (includes subcategories), `author`, `ip`, `search` (title and text), `month` (`YYYYMM`), `page`, `per_page`. Posts awaiting approval and hidden posts are only listed where the user may handle them; with category levels, that is in those categories. With `ip`, only users who may see IP addresses (`easyq_view_ips`) may list, moderators included, as the page of an address in Q2A |
| `GET /ips/{ip}` | Whether an IP address is blocked, the rules of the block list that match it, and whether the user may block it (`can_block`) and hide its posts (`can_hide_all`). Needs `easyq_view_ips` |
| `POST`, `PUT` or `PATCH /ips/{ip}` | `blocked`: `true` adds the address to the block list of the spam settings, `false` removes every rule that matches it, including ranges and wildcards, as in Q2A, and responds with the removed rules in `removed`. Needs `easyq_view_ips` and the level Moderator in any category, as in Q2A |
| `POST /ips/{ip}/hide-all` | Hide the visible posts and the posts awaiting approval created from the address, as Q2A (`qa_db_get_ip_visible_postids()`), each through `status: hidden` of its route and its checks; responds with the number in `hidden`. Also needs the permission to hide posts |

Single posts are approved, hidden or deleted at their own routes (`PATCH` and
`DELETE /questions/{id}`, `/answers/{id}`, `/comments/{id}`).

### User fields

| Method and route | Description |
| --- | --- |
| `GET /user-fields` | The profile fields in order, each with `id`, `name`, `label`, `type` (`text`, `multi_line`, `link`), `permit` (who may see it), `on_register` and `position`. Needs `easyq_manage` |
| `POST /user-fields` | Add a field: `label`, optional `name` (derived from the label, as in Q2A), `type`, `permit`, `on_register`, `position` |
| `GET`; `POST`, `PUT` or `PATCH /user-fields/{id}` | A field; change label, type, visibility, registration form and position. Parameters that are not passed keep their value; the name cannot change |
| `DELETE /user-fields/{id}` | Delete a field and the values users entered, with `force=true` as for categories |

The values users enter are part of `/users/{id}` and `/users/me`.

### Tools

| Method and route | Description |
| --- | --- |
| `POST /tools/{tool}` | Run one batch of a maintenance tool: `recount_posts` (answers, votes, flags, hotness, the sort keys of the posts screen and the counts of the site), `reindex` (search index), `recalc_points`, `recalc_categories`, `refill_events` (what the updates pages of users show) or `delete_hidden` (hidden posts without answers or comments of their own). Pass `step`, `after`, `total`, `done` and `run` from the previous response, or nothing to start; repeat until `complete` is true. The items of a step are counted once, at its start. While a run goes on, another one is refused with 409, so two runs never write the same items twice; a run without a batch for five minutes is over. Each response also has `step_number` and `steps` for the progress. Needs `easyq_manage` |

### Settings

The settings shown on the easyQ settings screen are part of the core endpoint
`/wp/v2/settings` (`GET` and `POST`, capability `manage_options`), one object per
section: `easyq_settings_general`, `easyq_settings_permissions`, `easyq_settings_users`,
`easyq_settings_posting`, `easyq_settings_viewing`, `easyq_settings_lists`,
`easyq_settings_feeds`, `easyq_settings_spam`, `easyq_settings_points` and `easyq_settings_emails`,
and the email templates in `easyq_email_templates`. The points
include `user_titles`, an object of titles keyed by the points needed; changing a points
value recalculates the points of all users. An update may pass only some settings
of a section; the others keep their value. Unknown settings and values outside the
allowed range are refused with `rest_invalid_param`.
