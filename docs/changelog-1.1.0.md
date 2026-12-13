# Changelog and upgrade notice of 1.1.0

Prepared for the release; not yet in `readme.txt` or `changelog.txt`. Their
release rules (`Docs_Test`) start the changelog with the current version, which
is 1.0.2. When the version goes to 1.1.0, the entry below goes to the top of the
changelog of both files, and the upgrade notice to `readme.txt`.

## Changelog

```text
= 1.1.0 =
* easyQ takes over no job that WordPress controls itself or for which a site uses a WordPress plugin. Removed: the limits and blocked IP addresses on the login and registration of WordPress (a security plugin does this; the IP block for Q&A posts stays), the rewritten emails of WordPress about new users, the newsletter, the own sender address of the emails, the feedback form and the avatar upload. Profile pictures come from WordPress (Gravatar or an avatar plugin).
* The update removes the settings, options and user data of these features once per site. Profile pictures uploaded with easyQ 1.0 stay in the Media Library.
* Profile fields are stored as typed and escaped where they are shown; a value longer than its field is refused, not cut.
* The titles in the feeds are without tags, as WordPress writes them.
* Blocks offer the options of their WordPress counterparts: Breadcrumbs separator, home and current item; Post Author byline, bio, link target; Post Date and Excerpt link and "more" text; Page Title prefix and search term; the HTML element of containers and lists; page changes without reload in the lists of questions and users, as the Query Loop block.
* The lists of categories, user fields, emails and posts in the admin sort by the columns their WordPress lists sort by.
* The categories block says "No categories" without any, and its dropdown keeps the sort order of the list.
* A page behind the last one of a wall or a message box is not found (404).
* Moderators hide all posts of a blocked user, as in Question2Answer (button on the profile, `POST /users/{id}/hide-all`); hiding all posts of an IP address hides its queued posts too.
* The Points and User Titles screens keep what another tab saved meanwhile, as the settings tabs; the notice of a bulk action of the users list shows on the users screen only; the search subtitle of the posts screen sets the terms in bold; the bulk delete of user fields does not ask for fields deleted meanwhile.
* The subject of an email keeps an `&amp;` a user typed in a title.
* Email templates are stored as typed: a `<` stays a `<` in the form, the REST API and the email, and the update decodes the `&lt;` that easyQ 1.0 stored.
* Censored words, blocked usernames and blocked IP addresses take entries of at most 100 and 91 characters: a longer entry made every check warn and match nothing.
* The tool "Refill events" keeps the events the updates pages already hold, as Question2Answer, instead of emptying them first.
* The posts screen sorted by author or by question reads an index instead of the whole posts table: each post keeps its question and the name of its author (database update).
* On large sites the views of the posts screen, the sitemap of users and the activity lists read kept counts and indexes instead of every post; the first click on Date of the posts screen sorts oldest first, as core's comments list; the posts screen reflows at 320 pixels on WordPress 6.7; a form sent to a query address of a page is answered there.
* `wp easyq recalc` says what is wrong: no tool named, or tools named together with `--all`.
```

## Upgrade notice

At most 300 characters.

```text
= 1.1.0 =
Removes the newsletter, feedback form, avatar upload, own email sender, login limits and new-user emails: WordPress and its plugins do these jobs. Their settings and data are deleted on update; uploaded pictures stay in the Media Library.
```
