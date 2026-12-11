# WP-CLI

easyQ adds one command, `wp easyq recalc`, which runs the maintenance tools of
easyQ → Tools on the command line (`EasyQ\CLI\Command`). `Docs_Test` holds that
this page names every tool and flag of the command.

## `wp easyq recalc`

```text
wp easyq recalc [<tool>...] [--all] [--yes]
```

The tools run in small batches, as on the tools screen, and in the order of the
screen, whatever order they are given in. Each prints a progress bar and a line
when it is done.

| Tool | What it does |
| --- | --- |
| `recount-posts` | Counts the answers, votes and flags of every post again, with its hotness, what the posts screen sorts it by and the counts of the site |
| `reindex` | Rebuilds the search index, for searching and for related questions |
| `recalc-points` | Recalculates the points and statistics of every user, for ranks and titles |
| `recalc-categories` | Sets the category of every answer and comment from its question and counts the questions of each category |
| `refill-events` | Refills what the updates pages of users show from the posts that exist; the events already stored stay, as in Question2Answer |
| `delete-hidden` | Deletes every hidden question, answer and comment without answers or comments of its own; cannot be undone |

| Flag | Meaning |
| --- | --- |
| `--all` | Runs every tool except `delete-hidden` |
| `--yes` | Deletes hidden posts without asking |

The command runs as the site's tools do, with the same lock: a second run while
one is going (on the screen or the command line) stops with an error. It ends
with exit code 0 when every tool is done, and with 1 and an error message when
no tool is named, a tool is unknown, or a run fails.

## Multisite

Each site has its own tables, so the command works on one site, chosen with
`--url` as for every WP-CLI command:

```bash
wp easyq recalc --all --url=https://example.org/site-two/
wp site list --field=url | xargs -I % wp easyq recalc --all --url=%
```

## Examples

```bash
# Recount the posts and recalculate the points, for example after an import.
wp easyq recalc recount-posts recalc-points

# Delete hidden posts without answers or comments, without asking.
wp easyq recalc delete-hidden --yes
```
