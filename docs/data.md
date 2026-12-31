# Data

What easyQ stores, where, and how it goes away. The mapping from the tables of
Question2Answer is in [feature-mapping.md](feature-mapping.md#1-data-model); the
personal data and their export and erasure are in section 11 there. `Docs_Test`
holds that this page names every table and every option the uninstaller removes.

## Tables

Each site has its own tables, with the table prefix of the site and `easyq_`
(`EasyQ\Database\Schema`). They are created with `dbDelta()` on activation, on a
new site of a network where easyQ is active for the network, and on the first
request after an update; the option `easyq_db_version` holds the version of the
schema. Site Health reports tables that are missing or out of date.

Every index of `easyq_posts` begins with the column a query narrows first, and none
is the start of another (`Schema_Test`). The count and the list of questions without
a selected answer read `type_selected_child_id`, which also holds `closed_by_id`, so
the count reads the index alone: answers and comments have no selected answer either,
so the index `selected_child_id` would read every post (F-371; it stays for the
selected answers of a user).

Each post keeps what the posts screen sorts by, as core keeps `comment_post_ID` and
`comment_author` on its comments (F-471, schema 6): `question_id` is the question the post
belongs to (a question itself, an answer its parent, a comment the question of its parent,
also under an answer, a note the question it closes), `author_key` the name the screen
shows (the display name of the account, else the name of an author without one, else
empty). The indexes `type_question_id` and `type_author_key` end with the date, so the
screen reads the first posts of each type in the order of the column. Every write keeps
both: a new post, a changed parent, type or author name, a claimed post, erased personal
data, a deleted user (with an heir or without), and a changed display name
(`profile_update`), on every site of a network where easyQ has its tables; a large network
(`wp_is_large_network()`) updates the current site only, and the tool Recount posts
recomputes both columns on the others. The upgrade to schema 6 fills them for every post.

| Table | Content |
| --- | --- |
| `easyq_posts` | Questions, answers and comments with their state, counts, votes and hotness; notes with the reason a question was closed |
| `easyq_postmeta` | Metadata of posts (metadata API, type `easyq_post`): the extra field of a question (`easyq_extra`), the confirmation of an address for notifications (`easyq_notify_confirmed`, `easyq_notify_asked`) and, since 1.1.0, the reason a hidden or rejected post was hidden for (`easyq_hide_reason`), which is exported with the personal data of the author and removed when they are erased |
| `easyq_categories` | Categories, up to four levels, with their counts |
| `easyq_categorymeta` | Metadata of categories (type `easyq_category`) |
| `easyq_posttags` | The tags of each question |
| `easyq_tagmeta` | Metadata of tags (type `easyq_tag`) |
| `easyq_words` | Words of the search index |
| `easyq_titlewords` | Which words are in the title of which question |
| `easyq_contentwords` | Which words are in the text of which post |
| `easyq_tagwords` | Which words are in the tags of which question |
| `easyq_uservotes` | Votes and flags of users on posts |
| `easyq_userpoints` | Points and statistics of each user who took part, and the number of their answers under shown questions, which the list of a user's answers shows as its total |
| `easyq_userlevels` | Levels of users in categories |
| `easyq_userfields` | The fields of the user profiles |
| `easyq_userfavorites` | Favorite questions, users, tags and categories |
| `easyq_usernotices` | Notices for single users |
| `easyq_userevents` | Events of the updates page of each user: their own posts, and the questions, users, tags and categories they follow while those have few followers |
| `easyq_sharedevents` | Events of questions, users, tags and categories that the updates pages share: an entity with many followers keeps one stream for all of them instead of one per follower (`easyq_updates_threshold`) |
| `easyq_messages` | Private messages and wall posts |
| `easyq_userlimits` | Counters of the rate limits per user |
| `easyq_iplimits` | Counters of the rate limits per IP address |
| `easyq_cookies` | Visitor cookies of posts without an account |

## Options

| Option | Content |
| --- | --- |
| `easyq_settings_<section>` | The settings of one tab, e.g. `easyq_settings_general`; all registered with the Settings API and in `/wp/v2/settings` |
| `easyq_db_version` | Version of the schema |
| `easyq_email_templates` | Email templates changed by the site owner |
| `easyq_counts` | Kept counts of the site (dashboard, views of the posts screen, sitemap of users, lists), recalculated after a change |
| `easyq_counts_changed` | Mark of the last change of the counts; a count taken before it is not read again |
| `easyq_rewrite_rules_hash` | Fingerprint of the rewrite rules of the Q&A addresses |
| `easyq_removal` | Progress of removing the data from a network (network option) |
| `easyq_db_upgrade_failed` | Time of the last upgrade of the schema that left work for `dbDelta()`; the next try waits an hour |
| `easyq_tools_run` | Lock of the tool that runs, with its token and the time of its last batch; gone when the run ends, taken over after five minutes without a batch |
| `easyq_updates_threshold` | Number of followers from which an entity moves to its shared stream (10 at first); it grows with the shared streams a follower reads |
| `easyq_sites` | The sites of a network on which easyQ created its tables, so that only their tables are ever dropped (network option) |
| `easyq_deleted_sites_swept` | Time of the last daily run that removed the tables of sites deleted from the network without easyQ (network option) |

Transients start with `easyq_`.

## User meta and post meta

Values that belong to a site, such as the values of profile fields, are user meta
with the table prefix of the site in front, as core keeps capabilities
(`EasyQ\Users\Site_Meta`): `wp_easyq_field_<name>` on a single site,
`wp_2_easyq_field_<name>` on site 2 of a network. Values of a user for all sites
start with `easyq_`, such as `easyq_posts_per_page`, the rows per page the user chose in
Screen Options of the posts screen, as core keeps `edit_post_per_page`. easyQ 1.0 marked an avatar uploaded to the Media Library with the
post meta `_easyq_avatar_user` (`Installer::REMOVED_ATTACHMENT_META`); the image stays,
the mark goes with the update to 1.1.0.

## Scheduled events

| Hook | Runs |
| --- | --- |
| `easyq_delete_old_ips` | Daily: removes stored IP addresses after the retention period |

It is cleared on deactivation, together with `easyq_newsletter_batch`, the event of the newsletter of easyQ 1.0, which a site may still have scheduled (`Installer::REMOVED_CRON_HOOKS`).

## Upgrade to 1.1.0

Schema version 5 removes, once per site, what easyQ 1.0 stored for the features removed in
1.1.0 (decision 92 of the [feature mapping](feature-mapping.md)): settings without a field
leave their sections, the options `Installer::REMOVED_OPTIONS` and the transients starting
with `Installer::REMOVED_TRANSIENT_PREFIX` are deleted, as are the user meta
`Installer::REMOVED_USER_META` of the site, the edited texts of the templates
`Installer::REMOVED_TEMPLATES`, the counts of the rate limits
`Installer::REMOVED_LIMITS`, the post meta `_easyq_avatar_user` and the scheduled batches of the newsletter. Images
uploaded as avatars stay in the Media Library. It also decodes the entities easyQ 1.0 stored in the
edited email templates (`sanitize_text_field()` wrote a lone `<` as `&lt;`), from the first
`&lt;` of a text on, as the templates are stored as typed since 1.1.0 and escaped where
they are shown.

## Uninstall

Deleting the plugin keeps everything unless the site owner chose "Delete all Q&A
data when the plugin is deleted" (easyQ → Settings → General). Then `uninstall.php`
drops the tables and removes the options, transients, user meta, the avatar post
meta of easyQ 1.0 and the scheduled events above (`EasyQ\Uninstaller`). On a
network each site decides for its own data; a large network removes it first
under Network Admin → Plugins → Remove Q&A Data, five sites a request.
