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
```

## Upgrade notice

At most 300 characters.

```text
= 1.1.0 =
Removes the newsletter, feedback form, avatar upload, own email sender, login limits and new-user emails: WordPress and its plugins do these jobs. Their settings and data are deleted on update; uploaded pictures stay in the Media Library.
```
