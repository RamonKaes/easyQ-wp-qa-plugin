# Blocks

Every block of easyQ, as `block.json` declares it. All blocks are rendered on the server
(`includes/blocks/`), share one editor script (`src/editor`) and, where they act without a
page load, the interactivity module (`src/view`). Their styles come from the theme: each block
declares the block supports of its core counterpart instead of a stylesheet. `Docs_Test` holds
that this list names every registered block and every attribute of each.

In the editor a block shows what the server renders for it. The editor asks the block
renderer of core (`/wp/v2/block-renderer/{name}`) and names the question and the user of its
block context in the request (`easyq_context`, with the keys `easyq/postId` and
`easyq/userId`); `EasyQ\Blocks\Editor_Preview` hands them to the block. A list shows its
first item, a question block the latest question, a user block the current user. A block with
nothing to show for them shows its title; the pagination, the message of an empty list and the
form to stop emails show an example, as they have no content outside of a page.

Block templates of the Q&A pages and the patterns arrange these blocks; see
[theming.md](theming.md). Block bindings are in [hooks.md](hooks.md#block-bindings).

## Containers

Blocks that load posts or users and hand them to the blocks inside them through block context.

### `easyq/answer-list`

**Answer List.** The answers of a question.

- Provides context: easyq/listId, easyq/answerOrder, easyq/answerSelectedFirst, easyq/answersPerPage
- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `queryId` | number | — |
| `order` | string (, votes, created) | `""` |
| `selectedFirst` | string (, yes, no) | `""` |
| `perPage` | number 0–100 | `0` |
| `showTitle` | boolean | `true` |
| `level` | number 1–6 | `2` |
| `tagName` | string (div, section, aside) | `section` |

### `easyq/comment-list`

**Comment List.** The comments on a question or answer.

- Provides context: easyq/commentsFewerFrom, easyq/commentsFewerCount
- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `showFewerFrom` | number 0–100 | `0` |
| `showFewerCount` | number 0–100 | `0` |
| `tagName` | string (div, section, aside) | `div` |

### `easyq/question-query`

**Question List.** A list of questions with its own layout. Shows the questions of the current page or a fixed selection.

- Provides context: easyq/listId, easyq/query, easyq/enhancedPagination
- Variations: `recent`, `hot`, `unanswered`, `activity`, `favorites`

| Attribute | Type | Default |
| --- | --- | --- |
| `queryId` | number | — |
| `query` | object | `{"source": "recent", "category": 0, "tag": "", "perPage": 0, "inherit": true}` |
| `tagName` | string (div, main, section, aside) | `div` |
| `enhancedPagination` | boolean | `false` |

### `easyq/user-query`

**User List.** A list of users with its own layout: top users by points, newest users or users with special levels.

- Provides context: easyq/listId, easyq/userQuery, easyq/enhancedPagination
- Variations: `points`, `newest`, `special`, `favorites`

| Attribute | Type | Default |
| --- | --- | --- |
| `queryId` | number | — |
| `query` | object | `{"sort": "points", "perPage": 0, "inherit": true}` |
| `tagName` | string (div, main, section, aside) | `div` |
| `enhancedPagination` | boolean | `false` |

Both lists offer the options core's Query Loop has under Advanced: the HTML element and
`enhancedPagination`, shown as "Reload full page". Without the reload the list is a region of
the Interactivity API router, as core's Query Loop (`render_block_core_query()`): its pagination
links load the next page into the list, the next and previous page are prefetched, and the first
link of the list gets the focus. A block inside that does not support client navigation turns
the reload back on in the editor, and on the page the router loads whole pages, as
`block_core_query_disable_enhanced_pagination()` does.

The containers, `easyq/post-content`, `easyq/question`, `easyq/user`, `easyq/messages` and
`easyq/user-wall` offer the HTML elements of their core counterpart (`tagName`); the default
is the element they rendered before. `easyq/question` and `easyq/user` take `templateLock` as
core's Group block, for patterns and templates that lock their inner blocks.

## Fields

Blocks that show a part of the post or user of their container; they read it from block context.

### `easyq/answer-form`

**Answer Form.** Form to answer the question.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `showTitle` | boolean | `true` |
| `level` | number 1–6 | `2` |

### `easyq/answer-template`

**Answer Template.** The layout of each answer.

- Parent: `easyq/answer-list`
- Uses context: easyq/postId, easyq/listId, easyq/answerOrder, easyq/answerSelectedFirst, easyq/answersPerPage

No attributes of its own.

### `easyq/breadcrumbs`

**Q&A Breadcrumbs.** Path to the current page: Q&A home, categories, question.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `separator` | string | `/` |
| `showHomeItem` | boolean | `true` |
| `showCurrentItem` | boolean | `true` |
| `showOnHomePage` | boolean | `false` |

### `easyq/comment-form`

**Comment Form.** Form to comment on a question or answer.

- Uses context: easyq/postId

No attributes of its own.

### `easyq/comment-template`

**Comment Template.** The layout of each comment.

- Parent: `easyq/comment-list`
- Uses context: easyq/postId, easyq/commentsFewerFrom, easyq/commentsFewerCount

No attributes of its own.

### `easyq/favorite-button`

**Favorite Button.** Adds the current question, user, tag or category to the favorites of the visitor.

- Uses context: easyq/postId, easyq/userId

No attributes of its own.

### `easyq/post-actions`

**Post Actions.** Buttons for the actions the visitor can perform: select, flag, hide, close and more.

- Uses context: easyq/postId

No attributes of its own.

### `easyq/post-activity`

**Post Activity.** What happened to a question, when and by whom, e.g. “answered 5 minutes ago by Alex”.

- Uses context: easyq/postId, easyq/activity

| Attribute | Type | Default |
| --- | --- | --- |
| `showAuthor` | boolean | `true` |
| `showPoints` | boolean | `true` |

### `easyq/post-answer-count`

**Answer Count.** Number of answers of a question.

- Uses context: easyq/postId

No attributes of its own.

### `easyq/post-author`

**Post Author.** Who wrote a post, with avatar, title and points.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `showAvatar` | boolean | `true` |
| `avatarSize` | number 16–200 | `48` |
| `showTitle` | boolean | `true` |
| `showPoints` | boolean | `true` |
| `isLink` | boolean | `true` |
| `textAlign` | string | — |
| `byline` | string | — |
| `showBio` | boolean | `false` |
| `linkTarget` | string (_self, _blank) | `_self` |

### `easyq/post-category`

**Question Category.** Category of a question, linked to its page.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `prefix` | string | `""` |
| `suffix` | string | `""` |

### `easyq/post-content`

**Post Content.** The content of a question, answer or comment.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `tagName` | string (div, main, section, article) | `div` |

### `easyq/post-date`

**Post Date.** When a post was written or last changed.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `showModified` | boolean | `true` |
| `display` | string (, relative, absolute) | `""` |
| `format` | string | `""` |
| `isLink` | boolean | `false` |

### `easyq/post-excerpt`

**Post Excerpt.** A short excerpt of a question, answer or comment.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `length` | number 20– | `200` |
| `moreText` | string | — |
| `showMoreOnNewLine` | boolean | `true` |

### `easyq/post-extra`

**Extra Field.** Extra information of a question, from the extra field of the ask form.

- Uses context: easyq/postId

No attributes of its own.

### `easyq/post-status`

**Post Status.** Shows whether a question is closed or an answer is selected, hidden or waiting for approval.

- Uses context: easyq/postId

No attributes of its own.

### `easyq/post-tags`

**Question Tags.** Tags of a question, linked to their pages.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `separator` | string | `, ` |
| `prefix` | string | `""` |
| `suffix` | string | `""` |

### `easyq/post-title`

**Question Title.** The title of a question.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `level` | number 1–6 | `2` |
| `isLink` | boolean | `false` |
| `linkTarget` | string (_self, _blank) | `_self` |
| `rel` | string | `""` |
| `levelOptions` | array | — |

### `easyq/post-view-count`

**View Count.** Number of views of a question.

- Uses context: easyq/postId

No attributes of its own.

### `easyq/post-votes`

**Votes.** Vote count with buttons to vote up and down, or the count alone.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `display` | string (, net, separated) | `""` |
| `showButtons` | boolean | `true` |

### `easyq/query-no-results`

**Q&A No Results.** Content shown when a list is empty.

- Ancestor: `easyq/question-query`, `easyq/answer-list`, `easyq/user-query`
- Uses context: easyq/listId

| Attribute | Type | Default |
| --- | --- | --- |
| `message` | string | `""` |

### `easyq/query-pagination`

**Q&A Pagination.** Links to the other pages of a question or answer list.

- Ancestor: `easyq/question-query`, `easyq/answer-list`, `easyq/user-query`
- Uses context: easyq/listId, easyq/enhancedPagination

| Attribute | Type | Default |
| --- | --- | --- |
| `showNumbers` | boolean | `true` |
| `arrow` | string (none, arrow, chevron) | `none` |
| `showLabel` | boolean | `true` |
| `midSize` | number 0–5 | `2` |

### `easyq/question-template`

**Question Template.** The layout of each question in a question list.

- Parent: `easyq/question-query`
- Uses context: easyq/listId, easyq/query

No attributes of its own.

### `easyq/related-questions`

**Related Questions.** Questions similar to the current question.

- Uses context: easyq/postId

| Attribute | Type | Default |
| --- | --- | --- |
| `count` | number 1–100 | `5` |
| `showTitle` | boolean | `true` |
| `level` | number 1–6 | `2` |
| `displayPostContent` | boolean | `false` |
| `displayPostContentRadio` | string (excerpt, full_post) | `excerpt` |
| `excerptLength` | number 10–100 | `55` |
| `displayAuthor` | boolean | `false` |
| `displayPostDate` | boolean | `false` |

The list is the core Latest Posts block for the related questions: its classes and its author,
date and excerpt of each item, or with `displayPostContentRadio` `full_post` the whole
question, so the style sheet of core and the rules of a theme for that block apply. Without a match the heading reads "No related questions found", as in
Question2Answer. To lay the related questions out with the blocks of a question, choose
"Related to the question of the page" as the questions of `easyq/question-query` (`query.source`
`related`); its page size is their number.

### `easyq/user-avatar`

**User Avatar.** The avatar of a user.

- Uses context: easyq/userId

| Attribute | Type | Default |
| --- | --- | --- |
| `avatarSize` | number 16–200 | `96` |
| `isLink` | boolean | `false` |
| `linkTarget` | string (_self, _blank) | `_self` |

### `easyq/user-fields`

**User Profile Fields.** The public profile fields of a user, such as their location.

- Uses context: easyq/userId

| Attribute | Type | Default |
| --- | --- | --- |
| `rows` | array | — |

### `easyq/user-name`

**User Name.** The display name of a user.

- Uses context: easyq/userId

| Attribute | Type | Default |
| --- | --- | --- |
| `isLink` | boolean | `true` |
| `linkTarget` | string (_self, _blank) | `_self` |

### `easyq/user-navigation`

**User Navigation.** Links to the sections of a user profile: profile, questions, answers and activity.

- Uses context: easyq/userId

No attributes of its own.

### `easyq/user-points`

**User Points.** The points of a user, optionally with their rank.

- Uses context: easyq/userId

| Attribute | Type | Default |
| --- | --- | --- |
| `showRank` | boolean | `false` |

### `easyq/user-stats`

**User Statistics.** Membership, points, posts and votes of a user.

- Uses context: easyq/userId

| Attribute | Type | Default |
| --- | --- | --- |
| `rows` | array | `["member", "level", "points", "questions", "answers", "comments", "votes_given", "votes_received"]` |

### `easyq/user-template`

**User Template.** The layout of each user in a user list.

- Parent: `easyq/user-query`
- Uses context: easyq/listId, easyq/userQuery

No attributes of its own.

### `easyq/user-title`

**User Title.** The title a user earned with their points.

- Uses context: easyq/userId

No attributes of its own.

### `easyq/user-wall`

**User Wall.** Posts on the wall of a user, with the form to post there.

- Uses context: easyq/userId

| Attribute | Type | Default |
| --- | --- | --- |
| `showTitle` | boolean | `true` |
| `level` | number 1–6 | `2` |
| `tagName` | string (div, section, aside) | `section` |

## Standalone blocks

Forms, lists and navigation that work anywhere on a Q&A page.

### `easyq/account`

**Account.** Form for visitors to edit their profile fields and the emails and messages they get.

No attributes of its own.

### `easyq/activity-count`

**Q&A Statistics.** Numbers of questions, answers, comments and users.

| Attribute | Type | Default |
| --- | --- | --- |
| `rows` | array | `["questions", "answers", "comments", "users"]` |

### `easyq/ask-box`

**Ask Box.** A short field that starts asking a question.

| Attribute | Type | Default |
| --- | --- | --- |
| `placeholder` | string | `""` |
| `label` | string | `""` |
| `showLabel` | boolean | `true` |
| `buttonText` | string | `""` |
| `buttonPosition` | string (button-outside, button-inside, no-button, button-only) | `button-outside` |
| `width` | number | |
| `widthUnit` | string (%, px) | |
| `buttonUseIcon` | boolean | `false` |

On a category page and on a question the box passes the category on, and the ask form
selects it (`?category={id}` on the address of the ask form, the `ask?cat=` of Question2Answer).

### `easyq/ask-form`

**Ask Form.** Form to ask a new question.

No attributes of its own.

### `easyq/categories`

**Q&A Categories.** Categories with the number of questions.

| Attribute | Type | Default |
| --- | --- | --- |
| `showCounts` | boolean | `true` |
| `showChildrenOfCurrent` | boolean | `false` |
| `favorites` | boolean | `false` |
| `showHierarchy` | boolean | `true` |
| `showEmpty` | boolean | `true` |
| `displayAsDropdown` | boolean | `false` |
| `showOnlyTopLevel` | boolean | `false` |
| `showAll` | boolean | `false` |
| `label` | string | `""` |
| `showLabel` | boolean | `true` |

The core Categories block for the categories of questions: one `ul` with the classes
`wp-block-categories` and `wp-block-categories-list` and the items of `wp_list_categories()`
(`cat-item`, `current-cat` with `aria-current`, `current-cat-parent`, `current-cat-ancestor`,
`ul.children`), or the dropdown with its label (`label`, `showLabel`), so the style sheet of
core and the rules of a theme for that block apply. As in the category navigation of
Question2Answer, `showAll` adds "All categories", the description of a category is the title
of its link, and a favorite of the visitor carries the class `is-favorite`. Without categories
the list holds "No categories" (`cat-item-none`) and the dropdown only its first option, as core's
block passes `show_option_none`.

### `easyq/messages`

**Private Messages.** Received or sent private messages, or the conversation with a user and the form to write to them.

| Attribute | Type | Default |
| --- | --- | --- |
| `showTitle` | boolean | `true` |
| `level` | number 1–6 | `2` |
| `tagName` | string (div, section, aside) | `div` |

### `easyq/notices`

**Q&A Notices.** Messages after submitting a form and hints for visitors.

No attributes of its own.

### `easyq/page-title`

**Q&A Page Title.** Title of the current Q&A page, e.g. the tag or category.

| Attribute | Type | Default |
| --- | --- | --- |
| `level` | number 1–6 | `1` |
| `levelOptions` | array | — |
| `showPrefix` | boolean | `true` |
| `showSearchTerm` | boolean | `true` |

### `easyq/question`

**Question.** Shows the question of the current page; the blocks inside show its parts.

| Attribute | Type | Default |
| --- | --- | --- |
| `questionId` | number | `0` |
| `tagName` | string (div, header, main, section, article, aside, footer) | `article` |
| `templateLock` | string or boolean (all, insert, contentOnly, false) | — |

### `easyq/search`

**Q&A Search.** Search field for questions.

| Attribute | Type | Default |
| --- | --- | --- |
| `placeholder` | string | `""` |
| `label` | string | `""` |
| `showLabel` | boolean | `true` |
| `buttonText` | string | `""` |
| `buttonPosition` | string (button-outside, button-inside, no-button, button-only) | `button-outside` |
| `width` | number | |
| `widthUnit` | string (%, px) | |
| `buttonUseIcon` | boolean | `false` |
| `tagName` | string (, search, form) | `""` |

### `easyq/sort-navigation`

**Question Sorting.** Links to sort the question list by recent activity, votes, answers and views.

No attributes of its own.

### `easyq/tag-cloud`

**Q&A Tag Cloud.** A cloud of popular tags, each sized by how often it is used.

| Attribute | Type | Default |
| --- | --- | --- |
| `numberOfTags` | number 1–100 | `45` |
| `showTagCounts` | boolean | `false` |
| `smallestFontSize` | string | `8pt` |
| `largestFontSize` | string | `22pt` |

The core Tag Cloud block for the tags of questions: its attributes, its styles (Default,
Outline), its design tools, its markup (`wp_generate_tag_cloud()`, with its filters and its
order by name) and its class `wp-block-tag-cloud`, so that the style sheet of core and the
rules of a theme for that block apply. Tags that hold a blocked word are left out, as in the
tag cloud widget of Question2Answer. The editor transforms it to and from `easyq/tags`.

### `easyq/tags`

**Q&A Tags.** Popular tags, linked to their questions.

| Attribute | Type | Default |
| --- | --- | --- |
| `perPage` | number 0–100 | `0` |
| `showCounts` | boolean | `true` |
| `favorites` | boolean | `false` |

### `easyq/unsubscribe`

**Stop Emails.** Form to stop the emails about a post, opened from a link in such an email.

No attributes of its own.

### `easyq/user`

**User.** Shows a user with the blocks inside: the user of the profile page or a chosen user.

| Attribute | Type | Default |
| --- | --- | --- |
| `userId` | number | `0` |
| `tagName` | string (div, header, main, section, article, aside, footer) | `div` |
| `templateLock` | string or boolean (all, insert, contentOnly, false) | — |
