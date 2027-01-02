<?php
/**
 * Help of the screens of easyQ.
 *
 * @package easyQ
 */

namespace EasyQ\Admin;

use EasyQ\Settings\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Gives every screen of easyQ the help core gives its screens: an overview of several
 * paragraphs and tabs for the tasks of the screen, such as "Screen Content" and "Available
 * Actions" of a list (`wp-admin/users.php`, `wp-admin/edit-comments.php`), "Adding Categories"
 * of a form (`wp-admin/edit-tags.php`) or the options that need words (`wp-admin/options-reading.php`),
 * and the sidebar "For more information:" with links to the documentation.
 *
 * @since 1.0.0
 */
final class Help {

	/**
	 * Address of the plugin, as in its header (`Plugin URI`).
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PLUGIN_URI = 'https://github.com/RamonKaes/easyQ-wp-qa-plugin';

	/**
	 * Adds the help tabs and the sidebar of a screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $screen Key of screens().
	 */
	public static function add( string $screen ): void {
		$current = get_current_screen();
		if ( null === $current ) {
			return;
		}

		foreach ( self::tabs( $screen ) as $id => [ $title, $paragraphs ] ) {
			$current->add_help_tab(
				array(
					'id'      => 'easyq-' . $id,
					'title'   => $title,
					'content' => self::paragraphs( $paragraphs ),
				)
			);
		}
		if ( isset( Q2A_Guide::screens()[ $screen ] ) ) {
			Q2A_Guide::add_help_tab( $screen );
		}
		self::sidebar( $screen );
	}

	/**
	 * Adds the help of easyQ to core's users list, after core's own tabs, for the columns, views
	 * and bulk actions easyQ adds there.
	 *
	 * @since 1.0.0
	 */
	public static function add_to_users_list(): void {
		get_current_screen()?->add_help_tab(
			array(
				'id'       => 'easyq-users',
				'title'    => __( 'Questions and Answers', 'easyq' ),
				'content'  => self::paragraphs( self::users_list() ),
				'priority' => 20,
			)
		);
	}

	/**
	 * Returns the keys of the screens with help.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function screens(): array {
		return array_merge( array_keys( Q2A_Guide::screens() ), array( 'network-removal' ) );
	}

	/**
	 * Returns the help tabs of a screen, the overview first.
	 *
	 * @since 1.0.0
	 *
	 * @param string $screen Key of screens().
	 * @return array<string, array{0: string, 1: string[]}> Title and paragraphs by the id of the tab, without its prefix.
	 */
	public static function tabs( string $screen ): array {
		if ( str_starts_with( $screen, 'settings-' ) ) {
			return self::settings( substr( $screen, strlen( 'settings-' ) ) );
		}

		return match ( $screen ) {
			'dashboard'       => self::dashboard(),
			'posts'           => self::posts(),
			'ip'              => self::posts() + self::ip(),
			'categories'      => self::categories(),
			'points'          => self::points(),
			'titles'          => self::titles(),
			'user-fields'     => self::user_fields(),
			'email-templates' => self::email_templates(),
			'tools'           => self::tools(),
			'user-level'      => self::user_level(),
			'network-removal' => self::network_removal(),
			default           => array(),
		};
	}

	/**
	 * Sets the help sidebar of the current screen, as core's: where to read more and where to
	 * ask (e.g. `wp-admin/edit-comments.php`). The links go to the repository of easyQ only.
	 *
	 * @since 1.0.0
	 *
	 * @param string $screen Key of screens().
	 */
	public static function sidebar( string $screen = '' ): void {
		$html = '<p><strong>' . esc_html__( 'For more information:', 'easyq' ) . '</strong></p>';
		foreach ( self::links( $screen ) as $path => $label ) {
			$html .= '<p><a href="' . esc_url( self::PLUGIN_URI . $path ) . '">' . esc_html( $label ) . '</a></p>';
		}
		get_current_screen()?->set_help_sidebar( $html );
	}

	/**
	 * Returns the links of the sidebar of a screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $screen Key of screens().
	 * @return array<string, string> Labels by the path below the address of the plugin.
	 */
	public static function links( string $screen ): array {
		$links = array( '#readme' => __( 'Documentation of easyQ', 'easyq' ) );
		if ( 'tools' === $screen ) {
			$links['/blob/main/docs/cli.md'] = __( 'Documentation on the WP-CLI command', 'easyq' );
		}
		if ( in_array( $screen, array( 'settings-general', 'network-removal' ), true ) ) {
			$links['/blob/main/docs/data.md'] = __( 'Documentation on the data of easyQ', 'easyq' );
		}
		if ( isset( Q2A_Guide::screens()[ $screen ] ) ) {
			$links['/blob/main/docs/feature-mapping.md'] = __( 'What easyQ took from Question2Answer', 'easyq' );
		}
		$links['/issues'] = __( 'Questions and problems', 'easyq' );

		return $links;
	}

	/**
	 * Returns paragraphs as HTML.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $paragraphs Plain text.
	 * @return string
	 */
	private static function paragraphs( array $paragraphs ): string {
		return implode( '', array_map( static fn ( string $text ): string => '<p>' . esc_html( $text ) . '</p>', $paragraphs ) );
	}

	/**
	 * Returns the help of the dashboard.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function dashboard(): array {
		return array(
			'overview'        => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'The dashboard counts the questions, answers and comments, and lists what waits for approval or was flagged, with links to the posts screen where you handle them.', 'easyq' ),
					__( 'Each count of posts is split into posts by users and posts by visitors without an account. Administrators of easyQ also see the counts of users, the version and the size of the tables of easyQ with a link to Site Health, and buttons to the settings and the tools.', 'easyq' ),
					__( 'Moderators find the same counts in the box “Questions and Answers” on the dashboard of WordPress, and the number of posts awaiting approval beside the menu item Posts and in the toolbar.', 'easyq' ),
				),
			),
			'getting-started' => array(
				__( 'Getting Started', 'easyq' ),
				array(
					__( 'The pages of the Q&A area exist as soon as easyQ is active. To lead visitors to them, edit the navigation of your theme in the Site Editor and add the links to the Q&A pages that the Navigation Link block offers, or insert the pattern “Q&A navigation”.', 'easyq' ),
					__( 'The look comes from your block theme. The templates of the Q&A pages are listed with the templates of the Site Editor, where you change them as any other template.', 'easyq' ),
					__( 'Create categories on the screen Categories if questions should be sorted, and choose on the tab Permissions of the settings who may ask, answer, comment and vote.', 'easyq' ),
					__( 'If users or posts must be approved, the number of users who wait shows beside the menu item easyQ and the number of posts beside Posts. The users list has the row actions Approve for Q&A, Block in Q&A and Unblock in Q&A.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the posts screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function posts(): array {
		return array(
			'overview'          => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'Moderate the questions, answers and comments of the Q&A area: approve or reject what waits, look at flagged posts, hide, show again or delete. The views filter by status, the search finds words in titles and texts.', 'easyq' ),
					__( 'The list holds the visible posts and, in the categories where your permissions allow it, the posts awaiting approval and the hidden posts. Who may approve, hide or delete posts is set on the Permissions tab of the settings.', 'easyq' ),
					__( 'Rejecting or hiding a post does not delete it: the post is hidden and can be shown again. Only hidden posts can be deleted permanently.', 'easyq' ),
					__( 'Before a post is hidden or rejected, a page asks for the reason. It is optional; the author sees it on the post and, unless the setting on the Email tab is off, is told by email.', 'easyq' ),
				),
			),
			'screen-content'    => array(
				__( 'Screen Content', 'easyq' ),
				array(
					__( 'The views above the list show all posts, the posts awaiting approval, the flagged posts, sorted by their number of flags, the hidden posts and the closed questions.', 'easyq' ),
					__( 'You can filter the list by the type of post, by category, with its subcategories, and by month. The link “All posts by this user” below an author lists the posts of that user. Screen Options sets how many posts a page lists.', 'easyq' ),
					__( 'The column Post shows the type and the state of each post, such as Pending, Hidden, Closed or its number of flags, and the beginning of its text; if you may see who flagged a post, they are named. For posts by visitors, users who may view IP addresses see the address, which lists all posts from it.', 'easyq' ),
				),
			),
			'available-actions' => array(
				__( 'Available Actions', 'easyq' ),
				array(
					__( 'Hovering over a row shows the actions you may take on that post: View; Approve and Reject while it awaits approval; Clear flags; Hide or Show again; Reopen for a closed question; and Delete permanently for a hidden post without answers or comments.', 'easyq' ),
					__( 'Approving makes a post visible. While “Date approved posts at the time of approval” is on (Settings → Spam), the post gets the time of its approval. A hidden question that other questions are closed as duplicates of cannot be deleted.', 'easyq' ),
					__( 'The bulk actions depend on the view: Approve and Reject for posts awaiting approval, Clear flags and Hide for flagged posts, Show again and Delete permanently for hidden posts, Reopen and Hide for closed questions.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the posts of an IP address.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function ip(): array {
		return array(
			'ip-address' => array(
				__( 'IP Address', 'easyq' ),
				array(
					__( 'Opened from an IP address, the screen lists the posts from that address and says whether it is blocked, and by which rules.', 'easyq' ),
					__( 'Moderators and administrators who may view IP addresses can block the address: it is added to the blocked IP addresses on the Spam tab of the settings, and visitors from it can read but not post or vote. Unblocking removes every rule that matches the address, also a range or wildcard that covers other addresses.', 'easyq' ),
					__( 'While the address is blocked, “Hide all posts from this IP address” hides its visible posts and those awaiting approval at once.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the categories screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function categories(): array {
		return array(
			'overview'          => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'Categories sort the questions. Each has a slug for its address and may have subcategories; deleting a category moves its questions to the category you choose.', 'easyq' ),
					__( 'Categories can be nested up to four levels deep. The Posting tab of the settings decides whether a question needs a category, and whether it may be asked in a category that has subcategories. If questions lack a category that the settings require, a notice links to a page that moves them.', 'easyq' ),
					__( 'The screen is in the menu while questions are organized by categories (Settings → General).', 'easyq' ),
				),
			),
			'screen-content'    => array(
				__( 'Screen Content', 'easyq' ),
				array(
					__( 'The list shows the categories as a tree, each subcategory below its parent with a dash. The number of questions links to the category on the site.', 'easyq' ),
					__( 'The search finds categories by name or slug and lists them without the tree.', 'easyq' ),
				),
			),
			'available-actions' => array(
				__( 'Available Actions', 'easyq' ),
				array(
					__( 'Hovering over a row shows Edit, Add subcategory, while the category is not on the fourth level, and View.', 'easyq' ),
					__( 'On its edit page, a category also gets its position among its siblings; a category moved to another parent goes to the end of its new siblings.', 'easyq' ),
					__( 'A category can be deleted once it has no subcategories. Its questions move to the category you choose, by default its parent, or to no category. The bulk action Delete asks once where the questions of all chosen categories go; categories with subcategories have no checkbox.', 'easyq' ),
				),
			),
			'adding'            => array(
				__( 'Adding Categories', 'easyq' ),
				array(
					__( 'Name is how the category appears on the site, up to 80 characters.', 'easyq' ),
					__( 'Slug is the part of the address of the category. It is made from the name if you leave it empty.', 'easyq' ),
					__( 'Parent Category puts the category below another one.', 'easyq' ),
					__( 'Description is optional and is shown in the list of categories.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the points screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function points(): array {
		return array(
			'overview' => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'Users earn points for posting, for votes on their posts and for selected answers. Saving changed values recalculates the points of all users.', 'easyq' ),
					__( 'The points of a user are the values on this screen, each times how often the user did it, multiplied by “Multiply all points by”, plus “Add for all users” and the bonus points set in their profile. The limits from votes cap what the votes on one post can add or take away.', 'easyq' ),
					__( 'Show Default Values fills in the values easyQ starts with; they apply once you save them.', 'easyq' ),
					__( 'Points can open permissions to users who have enough of them (Settings → Permissions), spare their posts from moderation (Settings → Spam) and earn them user titles.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the user titles screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function titles(): array {
		return array(
			'overview' => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'A user title is shown with the name of a user who reached its number of points, up to the next title.', 'easyq' ),
					__( 'Enter the points needed and the title; three empty rows take new titles. To remove a title, clear it. Of two titles with the same points, the first is kept.', 'easyq' ),
					__( 'Titles are shown with the authors of posts while “Show the titles of authors” is on (Settings → Viewing), and wherever a block shows them, such as on profiles.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the user fields screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function user_fields(): array {
		return array(
			'overview'          => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'Fields that users fill in on their profile, and optionally when they register. Who sees a field is set for each field.', 'easyq' ),
					__( 'Users fill in the fields in the section “Questions and answers” of their profile. A field is shown on the public profile when it is filled in and the visitor is among those it is visible to.', 'easyq' ),
					__( 'Name, email address, website and biography come from the profile of WordPress and need no field here.', 'easyq' ),
				),
			),
			'screen-content'    => array(
				__( 'Screen Content', 'easyq' ),
				array(
					__( 'The list shows each field with its label, name and type, who may see it and whether it is on the registration form. The search finds fields by label or name.', 'easyq' ),
				),
			),
			'available-actions' => array(
				__( 'Available Actions', 'easyq' ),
				array(
					__( 'Hovering over a row shows Edit. On the edit page you can change everything but the name, and set the position of the field.', 'easyq' ),
					__( 'Deleting a field, on its edit page or with the bulk action Delete, also deletes what users entered in it, once you confirm it.', 'easyq' ),
				),
			),
			'adding'            => array(
				__( 'Adding User Fields', 'easyq' ),
				array(
					__( 'Label is what users see.', 'easyq' ),
					__( 'Name identifies the field. It takes lowercase letters, digits, hyphens and underscores, is made from the label if you leave it empty, and cannot be changed later.', 'easyq' ),
					__( 'Type is one line of text, several lines of text or a web address.', 'easyq' ),
					__( 'Visible to sets who sees the field on the public profile, from anybody to administrators; approved users are a choice while new users need approval (Settings → Spam).', 'easyq' ),
					__( 'Show on the registration form asks for the field when someone registers.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the email templates screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function email_templates(): array {
		return array(
			'overview'       => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'The texts of the emails easyQ sends. Placeholders such as ###QUESTION_TITLE### take the details of each email; a test sends the text to you.', 'easyq' ),
					__( 'Emails about a post also carry links to stop such emails, which cannot be edited. Edited texts are used in every language, unless a translation plugin supplies others.', 'easyq' ),
					__( 'Which emails about posts and users go to the site owner is set on the Email tab of the settings.', 'easyq' ),
				),
			),
			'screen-content' => array(
				__( 'Screen Content', 'easyq' ),
				array(
					__( 'The list shows each email, who it goes to (the author of a post, the site owner or a user), its subject and whether its text was edited. Hovering over a row shows Edit.', 'easyq' ),
				),
			),
			'editing'        => array(
				__( 'Editing a Template', 'easyq' ),
				array(
					__( 'Subject and text may not be empty. The list below them names the placeholders this email knows; an unknown placeholder is saved with a warning and stays as typed in the email.', 'easyq' ),
					__( 'The preview shows the saved text with sample values. Send a Test Email sends it to your own address.', 'easyq' ),
					__( 'Reset to the Default Text appears once the text was edited and brings back the text easyQ starts with. A text saved the same as that one counts as not edited.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the tools screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function tools(): array {
		return array(
			'overview' => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'Recalculate counts, points and the search index after an import or a change of settings. Each tool runs in batches until it is done.', 'easyq' ),
					__( 'Only one tool runs at a time. While it runs, a bar shows its progress and the browser asks before you leave the page; a run that stopped is taken over after five minutes without a batch.', 'easyq' ),
					__( 'Without JavaScript, each click runs one batch; click Continue until the tool is done.', 'easyq' ),
					__( 'Delete hidden posts cannot be undone and asks you to confirm it first. The same tools run on the command line with WP-CLI.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the screen of the level of a user.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function user_level(): array {
		return array(
			'overview' => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'The level of a user in the Q&A area, their levels in categories and their bonus points. A level in a category also applies to its subcategories. You can give levels up to your own, not to yourself, as you change roles on the users list.', 'easyq' ),
					__( 'The level of a user is the highest of the level of their role (Settings → General), the level set here and, for approved users, Approved user. Super administrators of a network always have the highest level.', 'easyq' ),
					__( 'What each level may do is set on the Permissions tab of the settings; from Expert on, posts need no approval. Blocked users can get at most the level Editor.', 'easyq' ),
					__( 'Bonus points are added to the points the user earned.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the screen that removes the data of a network.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function network_removal(): array {
		return array(
			'overview' => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'Before you delete easyQ from a network, this screen removes its data, five sites at a time, as the network is upgraded. Only the sites whose administrators chose to delete the data on uninstall lose it; the other sites keep it. Once the removal starts, the Q&A area is off on every site of the network until you delete the plugin. If the removal stops, open this screen again to go on.', 'easyq' ),
					__( 'Stop turns the Q&A area on again. Once all sites are done, deactivate easyQ and delete it.', 'easyq' ),
				),
			),
		);
	}

	/**
	 * Returns the help of the users list of core.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	private static function users_list(): array {
		return array(
			__( 'easyQ adds the columns Q&A level and Points to the list. The level says whether a user awaits approval or is blocked.', 'easyq' ),
			__( 'Moderators find the views Awaiting approval and Blocked while there are such users, and the bulk actions Approve for Q&A, Block in Q&A and Unblock in Q&A. Moderators and users above them cannot be blocked; a blocked user of any level can be unblocked.', 'easyq' ),
			__( 'The row action Q&A Level sets the level of a user, their levels in categories and their bonus points. The section “Questions and answers” of a profile also lets moderators confirm the email address of a user, approve or block them.', 'easyq' ),
		);
	}

	/**
	 * Returns the help of a tab of the settings.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tab Key of Fields::tabs().
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function settings( string $tab ): array {
		$tabs = Fields::tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			return array();
		}
		$help = array(
			'overview' => array(
				__( 'Overview', 'easyq' ),
				array(
					__( 'The settings of the Q&A area, grouped in tabs. Permissions say who may ask, answer, vote and moderate; the other tabs set how the pages look and how easyQ treats spam and data.', 'easyq' ),
					__( 'The levels of the roles and what happens to the data of users and of the plugin can be changed only by administrators of the site. A number outside its range is set to the nearest allowed value, with a notice; a setting someone else saved after you opened the page is overwritten, with a warning.', 'easyq' ),
					__( 'You must click the Save Changes button at the bottom of the screen for new settings to take effect.', 'easyq' ),
				),
			),
		);

		$texts = match ( $tab ) {
			'general'     => array(
				__( 'Address of the Q&A area is the part of the address below which all Q&A pages are. Organize questions by decides whether questions have tags, categories, both or neither.', 'easyq' ),
				__( 'In read-only mode everybody can read, but only users who manage easyQ can post, vote or change anything.', 'easyq' ),
				__( 'Q&A level of each role gives the users of a role a level; a higher level set for a user wins.', 'easyq' ),
				__( 'Data: when you erase the personal data of a user under Tools → Erase Personal Data, their posts are kept without their name, or deleted where nobody else replied. Deleting all Q&A data when the plugin is deleted removes the tables, settings and user data of easyQ.', 'easyq' ),
			),
			'permissions' => array(
				__( 'Each permission says who may do something: anybody, registered users, users with a confirmed email address, approved users, or users from a level on, up to administrators. Each permission offers only the choices that fit it.', 'easyq' ),
				__( 'The choices with enough points need a number of points, which you enter beside them: users who have them count as registered, confirmed or approved users; users with fewer points need the level Expert.', 'easyq' ),
				__( 'Levels count in the category of a post: a user who is an expert in a category is one for its questions. Blocked users and blocked IP addresses are refused, and so are users without a confirmed email address while one is required (Settings → Spam).', 'easyq' ),
				__( 'The permissions under Moderation decide who works on the Posts screen: who approves waiting posts, hides and shows posts, deletes hidden posts, and sees IP addresses and who voted or flagged.', 'easyq' ),
			),
			'emails'      => array(
				__( 'Address of the site owner gets the emails to the site owner; if it is empty, they go to the administration email address.', 'easyq' ),
				__( 'Emails to the site owner tell about new questions, posts awaiting approval and flagged posts, from a number of flags and then again with every so many further flags. The texts of all emails are on the Email Templates screen.', 'easyq' ),
			),
			'users'       => array(
				__( 'Registration adds a text above the registration form of WordPress, a checkbox for the terms, whose consent is stored with its time and text, and usernames that cannot be registered.', 'easyq' ),
				__( 'Walls and private messages: with the inbox, private messages are kept and users find them on their messages page; without it, they are only sent by email.', 'easyq' ),
				__( 'Notices show their text to visitors on their first visit until they close it, and to new users.', 'easyq' ),
			),
			'posting'     => array(
				__( 'Questions, answers and comments: whether questions can be closed, whether users may answer their own questions or answer more than once, whether a related question can be asked from an answer, and on which posts comments are possible.', 'easyq' ),
				__( 'Authors: visitors may give a name with their posts, and the box for emails about replies can be ticked from the start. Categories: whether a question needs a category, and whether it may be asked in a category that has subcategories.', 'easyq' ),
				__( 'Length and tags set the shortest and longest texts and the number of tags. While asking, similar questions and suggested tags help; their matching, from Widest to Narrowest, says how closely they must match.', 'easyq' ),
				__( 'Texts above the forms are shown above the forms to ask, answer and comment. The extra field adds a field to the form to ask, and may show its answer on the question page.', 'easyq' ),
			),
			'viewing'     => array(
				__( 'Addresses: how many characters of its title the address of a question takes. Views are counted without storing IP addresses; updating the hotness on views lets hot questions follow their views at once.', 'easyq' ),
				__( 'Voting: separate up and down votes show both numbers instead of their difference.', 'easyq' ),
				__( 'Answers and comments: the order of answers, when the answer form is shown, and from how many comments on only the last ones are shown, with a link to the earlier ones.', 'easyq' ),
				__( 'Search engines: the profiles of users can join the sitemaps of WordPress. Some blocks have options of their own that override these settings.', 'easyq' ),
			),
			'lists'       => array(
				__( 'Items per page sets the length of each list. Search with appears only when another search provider is installed.', 'easyq' ),
				__( 'Hot questions: the weights say how much the age of a question, the age of its last answer, its answers, votes and views count. Changed weights apply to a question the next time it is answered, voted on or viewed, and to all questions after Tools → Recount posts.', 'easyq' ),
			),
			'feeds'       => array(
				sprintf(
					/* translators: %s: largest number of items of a feed. */
					__( 'Each switch turns one feed on or off; the pages of the Q&A area link to their feeds. Feed items sets how many items a feed has, at most %s, and whether they carry the full text.', 'easyq' ),
					number_format_i18n( (int) ( Fields::section( 'feeds' )['feed_number_items']['max'] ?? 0 ) )
				),
			),
			'spam'        => array(
				__( 'Users: new users can be asked to confirm their email address, and can be required to before they take part; permissions can then admit only confirmed users. New users can also need approval by a moderator, under Users → All Users.', 'easyq' ),
				__( 'Moderation: posts await approval when they come from visitors, from users awaiting approval, from users without a confirmed email address or from users with few points, as set here. Posts by experts and by users who may approve posts never wait. An edited post can wait again, and an approved post can get the time of its approval.', 'easyq' ),
				__( 'Flags: a post is hidden on its own once it has the number of flags set here.', 'easyq' ),
				__( 'IP addresses: blocked addresses can read but not post or vote. Enter an address such as 192.0.2.1, a wildcard such as 192.0.2.*, or a range such as 192.0.2.1-192.0.2.50, separated by commas. Stored addresses can be shortened, and are deleted after the number of days set here.', 'easyq' ),
				__( 'Rate limits: how often each IP address and each user may do something, per hour; the stricter of the two counts, and 0 blocks it. Posts on walls count as messages.', 'easyq' ),
			),
			// Not reachable: the tab is one of Fields::tabs(), checked above, and each has its texts (Help_Test).
			default       => array(),
		};
		$help[ 'settings-' . $tab ] = array( $tabs[ $tab ], $texts );

		return $help;
	}
}
