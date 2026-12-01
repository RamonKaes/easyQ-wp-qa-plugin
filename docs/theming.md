# Theming

easyQ brings no stylesheet. Every Q&A page is a block template made of easyQ blocks
and core blocks, and the theme decides how it looks, as for any other template. This
page says where the templates come from and how a site or a theme changes them.
The blocks themselves are listed in [blocks.md](blocks.md).

## Block templates

easyQ registers one block template per Q&A page with `register_block_template()`
(WordPress 6.7), under the slugs below (`EasyQ\Frontend\Templates`). On a request
for a Q&A address, easyQ hands the slug to `locate_block_template()`, so core's
order applies: a template the site owner saved in the Site Editor comes first,
then a file `templates/<slug>.html` of the theme (or child theme), then the
template of easyQ. `Docs_Test` holds that this list names every template.

| Slug | Page |
| --- | --- |
| `easyq-home` | Start page of the Q&A area |
| `easyq-questions` | All questions, sorted |
| `easyq-hot` | Hot questions |
| `easyq-unanswered` | Questions without answers |
| `easyq-tag` | Questions of a tag |
| `easyq-category` | Questions of a category |
| `easyq-search` | Search results |
| `easyq-question` | One question with its answers and comments |
| `easyq-ask` | The form to ask a question |
| `easyq-tags` | All tags |
| `easyq-categories` | All categories |
| `easyq-activity` | Recent activity |
| `easyq-answers` | Recent answers |
| `easyq-comments` | Recent comments |
| `easyq-users` | All users |
| `easyq-user` | A user profile |
| `easyq-user-questions` | The questions of a user |
| `easyq-user-answers` | The answers of a user |
| `easyq-user-activity` | The activity of a user |
| `easyq-user-wall` | The wall of a user |
| `easyq-messages` | The private messages of the user |
| `easyq-message` | A conversation of private messages |
| `easyq-feedback` | The feedback form |
| `easyq-favorites` | The favorites of the user |
| `easyq-updates` | The updates of the user |
| `easyq-unsubscribe` | Unsubscribing from emails |
| `easyq-account` | Account settings of the user |

To change a page for one site, open Appearance → Editor → Templates and edit the
template whose name starts with "Q&A:". To ship a design with a theme, copy the
template from the Site Editor (⋮ → Copy all blocks) into `templates/<slug>.html` of
the theme. The templates use the header and footer template parts of the theme by
their area, so they fit themes that name their parts differently.

## Patterns

easyQ registers block patterns in the category "Questions and answers"
(`EasyQ\Blocks\Patterns`): a
start page, a question page and a profile, offered when a matching template is
created, and compact lists of recent questions and top users for sidebars and
footers. Themes can register patterns of their own for the easyQ blocks in the
usual way, with `register_block_pattern()` or a file in `patterns/`.

## Styles

Each easyQ block declares the block supports of its core counterpart: colors,
typography, spacing and borders, set in the block's settings or for all blocks of a
type under Styles → Blocks, and stored by the theme in `theme.json`
(`styles.blocks["easyq/question-query"]`). Buttons of easyQ use the core button
classes (`wp-element-button`, `wp-block-button__link`) and therefore the button
styles of the theme; forms use the field classes of core's comment form. A theme
that styles core blocks and the comment form styles easyQ as well.

## Classic themes

Classic themes cannot load block templates. For them easyQ renders the blocks of
the template and prints them as the content of a page, which the theme shows with
its own page template, its containers and sidebars. A classic theme can take over
the whole page with a file `easyq/classic.php`, which prints
`EasyQ\Frontend\Templates::classic_html()` where the content belongs.
