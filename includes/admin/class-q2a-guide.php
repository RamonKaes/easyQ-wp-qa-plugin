<?php
/**
 * Guide for sites that come from Question2Answer.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Settings\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Says on every screen of easyQ where the admin pages and options of Question2Answer 1.8.8
 * went: one map of every option, rendered as the help tab "Coming from Question2Answer",
 * which core's help tabs show the same way (`WP_Screen::add_help_tab()`).
 *
 * An option is a setting of easyQ (`field`, by default the same name in the section of
 * its page), a place in WordPress (`wp`), a block setting (`block`), dropped or not in
 * this version with the reason (`dropped`), or one that no admin page of Question2Answer
 * shows (`internal`, not listed). `Q2A_Guide_Test` checks the map against a snapshot of the
 * options of Question2Answer and the settings and blocks easyQ registers.
 *
 * @since 1.0.0
 */
final class Q2A_Guide {

	/**
	 * ID of the help tab.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const TAB = 'easyq-q2a';

	/**
	 * Settings section of each admin page of Question2Answer whose options keep their name.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	public const SECTIONS = array(
		'general'     => 'general',
		'emails'      => 'emails',
		'users'       => 'users',
		'viewing'     => 'viewing',
		'lists'       => 'lists',
		'posting'     => 'posting',
		'permissions' => 'permissions',
		'feeds'       => 'feeds',
		'spam'        => 'spam',
		'points'      => 'points',
	);

	/**
	 * Options that do not keep their name in the section of their page: kind and target.
	 *
	 * A `field` is `section.key`; a `block` is `block name.attribute or support.label`, the
	 * label being a key of block_settings(); `wp` is a key of places(); `dropped` a key of
	 * reasons(); `internal` a reason for the code, as nobody sees the option.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, array{0: 'field'|'wp'|'block'|'dropped'|'internal', 1: string}>
	 */
	public const MAP = array(
		// Admin → General.
		'site_title'                            => array( 'wp', 'site_title' ),
		'site_url'                              => array( 'wp', 'site_url' ),
		'neat_urls'                             => array( 'wp', 'permalinks' ),
		'site_language'                         => array( 'wp', 'language' ),
		'site_theme'                            => array( 'wp', 'theme' ),
		'site_theme_mobile'                     => array( 'wp', 'theme' ),
		'site_text_direction'                   => array( 'wp', 'text_direction' ),
		'site_maintenance'                      => array( 'field', 'general.read_only' ),
		// Admin → Emails.
		'smtp_active'                           => array( 'wp', 'mail' ),
		'smtp_address'                          => array( 'wp', 'mail' ),
		'smtp_port'                             => array( 'wp', 'mail' ),
		'smtp_secure'                           => array( 'wp', 'mail' ),
		'smtp_authenticate'                     => array( 'wp', 'mail' ),
		'smtp_username'                         => array( 'wp', 'mail' ),
		'smtp_password'                         => array( 'wp', 'mail' ),
		'from_email'                            => array( 'wp', 'mail' ),
		// Admin → Users.
		'allow_login_email_only'                => array( 'wp', 'login_email' ),
		'allow_change_usernames'                => array( 'wp', 'usernames' ),
		'register_notify_admin'                 => array( 'dropped', 'new_user_emails' ),
		'show_custom_welcome'                   => array( 'dropped', 'new_user_emails' ),
		'custom_welcome'                        => array( 'dropped', 'new_user_emails' ),
		'suspend_register_users'                => array( 'wp', 'registration' ),
		'avatar_allow_gravatar'                 => array( 'wp', 'avatars' ),
		'avatar_default_show'                   => array( 'wp', 'avatars' ),
		'avatar_allow_upload'                   => array( 'wp', 'avatar_upload' ),
		'avatar_store_size'                     => array( 'wp', 'avatar_upload' ),
		'max_rate_ip_uploads'                   => array( 'wp', 'avatar_upload' ),
		'max_rate_user_uploads'                 => array( 'wp', 'avatar_upload' ),
		'avatar_profile_size'                   => array( 'block', 'easyq/user-avatar.avatarSize.avatar_size' ),
		'avatar_users_size'                     => array( 'block', 'easyq/user-avatar.avatarSize.avatar_size' ),
		'avatar_q_page_q_size'                  => array( 'block', 'easyq/post-author.avatarSize.avatar_size' ),
		'avatar_q_page_a_size'                  => array( 'block', 'easyq/post-author.avatarSize.avatar_size' ),
		'avatar_q_page_c_size'                  => array( 'block', 'easyq/post-author.avatarSize.avatar_size' ),
		'avatar_q_list_size'                    => array( 'block', 'easyq/post-author.avatarSize.avatar_size' ),
		'avatar_message_list_size'              => array( 'dropped', 'message_avatars' ),
		// Admin → Layout.
		'logo_show'                             => array( 'wp', 'logo' ),
		'logo_url'                              => array( 'wp', 'logo' ),
		'logo_width'                            => array( 'wp', 'logo' ),
		'logo_height'                           => array( 'wp', 'logo' ),
		'show_custom_sidebar'                   => array( 'wp', 'site_editor' ),
		'custom_sidebar'                        => array( 'wp', 'site_editor' ),
		'show_custom_sidepanel'                 => array( 'wp', 'site_editor' ),
		'custom_sidepanel'                      => array( 'wp', 'site_editor' ),
		'show_custom_header'                    => array( 'wp', 'site_editor' ),
		'custom_header'                         => array( 'wp', 'site_editor' ),
		'show_custom_footer'                    => array( 'wp', 'site_editor' ),
		'custom_footer'                         => array( 'wp', 'site_editor' ),
		'show_custom_in_head'                   => array( 'dropped', 'head' ),
		'custom_in_head'                        => array( 'dropped', 'head' ),
		'show_custom_home'                      => array( 'wp', 'site_editor' ),
		'custom_home_heading'                   => array( 'wp', 'site_editor' ),
		'custom_home_content'                   => array( 'wp', 'site_editor' ),
		'show_home_description'                 => array( 'wp', 'seo' ),
		'home_description'                      => array( 'wp', 'seo' ),
		// Admin → Viewing.
		'q_urls_remove_accents'                 => array( 'wp', 'accents' ),
		'show_view_counts'                      => array( 'block', 'easyq/post-view-count..place' ),
		'show_view_count_q_page'                => array( 'block', 'easyq/post-view-count..place' ),
		'voting_on_q_page_only'                 => array( 'block', 'easyq/post-votes.showButtons.vote_buttons' ),
		'show_when_created'                     => array( 'block', 'easyq/post-date..place' ),
		'use_microdata'                         => array( 'dropped', 'microdata' ),
		'minify_html'                           => array( 'dropped', 'minify' ),
		'page_size_related_qs'                  => array( 'block', 'easyq/related-questions.count.questions' ),
		'pages_prev_next'                       => array( 'block', 'easyq/query-pagination.midSize.links' ),
		// Admin → Lists.
		'columns_tags'                          => array( 'block', 'easyq/tags.layout.layout' ),
		'columns_users'                         => array( 'block', 'easyq/user-template.layout.layout' ),
		'search_module'                         => array( 'field', 'lists.search_provider' ),
		// Admin → Posting.
		'editor_for_qs'                         => array( 'dropped', 'editor' ),
		'editor_for_as'                         => array( 'dropped', 'editor' ),
		'editor_for_cs'                         => array( 'dropped', 'editor' ),
		// Admin → Permissions.
		'allow_view_q_bots'                     => array( 'dropped', 'bots' ),
		'permit_view_new_users_page_points'     => array( 'dropped', 'never_shown' ),
		'permit_view_special_users_page_points' => array( 'dropped', 'never_shown' ),
		// Admin → Spam.
		'captcha_module'                        => array( 'dropped', 'captcha' ),
		'captcha_on_anon_post'                  => array( 'dropped', 'captcha' ),
		'captcha_on_feedback'                   => array( 'dropped', 'feedback_form' ),
		'captcha_on_register'                   => array( 'dropped', 'captcha' ),
		'captcha_on_reset_password'             => array( 'dropped', 'captcha' ),
		'captcha_on_unapproved'                 => array( 'dropped', 'captcha' ),
		'captcha_on_unconfirmed'                => array( 'dropped', 'captcha' ),
		'max_rate_ip_registers'                 => array( 'dropped', 'login_limits' ),
		'max_rate_ip_logins'                    => array( 'dropped', 'login_limits' ),
		'feedback_enabled'                      => array( 'dropped', 'feedback_form' ),
		'email_privacy'                         => array( 'dropped', 'feedback_form' ),
		'moderate_notify_admin'                 => array( 'field', 'emails.moderate_notify_admin' ),
		'flagging_notify_first'                 => array( 'field', 'emails.flagging_notify_first' ),
		'flagging_notify_every'                 => array( 'field', 'emails.flagging_notify_every' ),
		// Admin → Mailing.
		'mailing_enabled'                       => array( 'wp', 'newsletter' ),
		'mailing_from_name'                     => array( 'wp', 'newsletter' ),
		'mailing_from_email'                    => array( 'wp', 'newsletter' ),
		'mailing_subject'                       => array( 'wp', 'newsletter' ),
		'mailing_body'                          => array( 'wp', 'newsletter' ),
		'mailing_per_minute'                    => array( 'wp', 'newsletter' ),
		// Admin → Caching.
		'caching_enabled'                       => array( 'dropped', 'cache' ),
		'caching_driver'                        => array( 'dropped', 'cache' ),
		'caching_q_start'                       => array( 'dropped', 'cache' ),
		'caching_q_time'                        => array( 'dropped', 'cache' ),
		'caching_catwidget_time'                => array( 'dropped', 'cache' ),
		// Admin → Categories and user titles.
		'allow_no_category'                     => array( 'field', 'posting.allow_no_category' ),
		'allow_no_sub_category'                 => array( 'field', 'posting.allow_no_sub_category' ),
		'points_to_titles'                      => array( 'field', 'points.user_titles' ),
		// Not on an admin page.
		'cache_acount'                          => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_ccount'                          => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_flaggedcount'                    => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_qcount'                          => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_queuedcount'                     => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_uapprovecount'                   => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_unaqcount'                       => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_unselqcount'                     => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_unupaqcount'                     => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'cache_userpointscount'                 => array( 'internal', 'Count; easyQ counts on read (decision 10).' ),
		'caching_qlist_time'                    => array( 'internal', 'Cache of Question2Answer; WordPress has the object cache.' ),
		'form_security_salt'                    => array( 'internal', 'Form codes; WordPress has nonces and its salts.' ),
		'max_copy_user_updates'                 => array( 'internal', 'Fixed limit of the updates streams (decision 62).' ),
		'max_store_user_updates'                => array( 'internal', 'Fixed limit of the updates streams (decision 62).' ),
		'nav_ask'                               => array( 'internal', 'Navigation links of Admin → Pages; the Navigation block decides.' ),
		'nav_qa_not_home'                       => array( 'internal', 'Navigation links of Admin → Pages; the Navigation block decides.' ),
		'nav_questions'                         => array( 'internal', 'Navigation links of Admin → Pages; the Navigation block decides.' ),
		'nav_tags'                              => array( 'internal', 'Navigation links of Admin → Pages; the Navigation block decides.' ),
		'nav_unanswered'                        => array( 'internal', 'Navigation links of Admin → Pages; the Navigation block decides.' ),
		'nav_users'                             => array( 'internal', 'Navigation links of Admin → Pages; the Navigation block decides.' ),
		'show_a_c_links'                        => array( 'internal', 'Hidden option of the theme; the post actions block shows the links.' ),
	);

	/**
	 * Options of Question2Answer that its admin pages show, by page, in the order of the pages.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, list<string>>
	 */
	public const OPTIONS = array(
		'general'     => array(
			'site_title',
			'site_url',
			'neat_urls',
			'site_language',
			'site_theme',
			'site_theme_mobile',
			'site_text_direction',
			'tags_or_categories',
			'site_maintenance',
		),
		'emails'      => array(
			'from_email',
			'feedback_email',
			'notify_admin_q_post',
			'feedback_enabled',
			'email_privacy',
			'smtp_active',
			'smtp_address',
			'smtp_port',
			'smtp_secure',
			'smtp_authenticate',
			'smtp_username',
			'smtp_password',
		),
		'users'       => array(
			'show_notice_visitor',
			'notice_visitor',
			'show_custom_register',
			'custom_register',
			'show_register_terms',
			'register_terms',
			'show_notice_welcome',
			'notice_welcome',
			'show_custom_welcome',
			'custom_welcome',
			'allow_login_email_only',
			'allow_change_usernames',
			'register_notify_admin',
			'suspend_register_users',
			'block_bad_usernames',
			'allow_private_messages',
			'show_message_history',
			'page_size_pms',
			'allow_user_walls',
			'page_size_wall',
			'avatar_allow_gravatar',
			'avatar_allow_upload',
			'avatar_store_size',
			'avatar_default_show',
			'avatar_profile_size',
			'avatar_users_size',
			'avatar_q_page_q_size',
			'avatar_q_page_a_size',
			'avatar_q_page_c_size',
			'avatar_q_list_size',
			'avatar_message_list_size',
		),
		'layout'      => array(
			'logo_show',
			'logo_url',
			'logo_width',
			'logo_height',
			'show_custom_sidebar',
			'custom_sidebar',
			'show_custom_sidepanel',
			'custom_sidepanel',
			'show_custom_header',
			'custom_header',
			'show_custom_footer',
			'custom_footer',
			'show_custom_in_head',
			'custom_in_head',
			'show_custom_home',
			'custom_home_heading',
			'custom_home_content',
			'show_home_description',
			'home_description',
		),
		'viewing'     => array(
			'q_urls_title_length',
			'q_urls_remove_accents',
			'do_count_q_views',
			'show_view_counts',
			'show_view_count_q_page',
			'recalc_hotness_q_view',
			'voting_on_qs',
			'voting_on_q_page_only',
			'voting_on_as',
			'voting_on_cs',
			'votes_separated',
			'show_url_links',
			'links_in_new_window',
			'show_when_created',
			'show_full_date_days',
			'show_user_titles',
			'show_user_points',
			'show_post_update_meta',
			'show_compact_numbers',
			'use_microdata',
			'minify_html',
			'sort_answers_by',
			'show_selected_first',
			'page_size_q_as',
			'show_a_form_immediate',
			'show_fewer_cs_from',
			'show_fewer_cs_count',
			'show_c_reply_buttons',
			'match_related_qs',
			'page_size_related_qs',
			'pages_prev_next',
		),
		'lists'       => array(
			'page_size_home',
			'page_size_activity',
			'page_size_qs',
			'page_size_hot_qs',
			'page_size_una_qs',
			'page_size_tag_qs',
			'page_size_tags',
			'columns_tags',
			'page_size_users',
			'columns_users',
			'search_module',
			'page_size_search',
			'hot_weight_q_age',
			'hot_weight_a_age',
			'hot_weight_answers',
			'hot_weight_votes',
			'hot_weight_views',
		),
		'posting'     => array(
			'do_close_on_select',
			'allow_close_questions',
			'allow_close_own_questions',
			'allow_self_answer',
			'allow_multi_answers',
			'follow_on_as',
			'comment_on_qs',
			'comment_on_as',
			'allow_anonymous_naming',
			'editor_for_qs',
			'editor_for_as',
			'editor_for_cs',
			'show_custom_ask',
			'custom_ask',
			'extra_field_active',
			'extra_field_prompt',
			'extra_field_display',
			'extra_field_label',
			'show_custom_answer',
			'custom_answer',
			'show_custom_comment',
			'custom_comment',
			'min_len_q_title',
			'max_len_q_title',
			'min_len_q_content',
			'min_num_q_tags',
			'max_num_q_tags',
			'tag_separator_comma',
			'min_len_a_content',
			'min_len_c_content',
			'notify_users_default',
			'block_bad_words',
			'do_ask_check_qs',
			'match_ask_check_qs',
			'page_size_ask_check_qs',
			'do_example_tags',
			'match_example_tags',
			'do_complete_tags',
			'page_size_ask_tags',
		),
		'permissions' => array(
			'permit_view_q_page',
			'allow_view_q_bots',
			'permit_post_q',
			'permit_post_q_points',
			'permit_post_a',
			'permit_post_a_points',
			'permit_post_c',
			'permit_post_c_points',
			'permit_vote_q',
			'permit_vote_q_points',
			'permit_vote_a',
			'permit_vote_a_points',
			'permit_vote_c',
			'permit_vote_c_points',
			'permit_vote_down',
			'permit_vote_down_points',
			'permit_retag_cat',
			'permit_retag_cat_points',
			'permit_edit_q',
			'permit_edit_q_points',
			'permit_edit_a',
			'permit_edit_a_points',
			'permit_edit_c',
			'permit_edit_c_points',
			'permit_edit_silent',
			'permit_edit_silent_points',
			'permit_close_q',
			'permit_close_q_points',
			'permit_select_a',
			'permit_select_a_points',
			'permit_anon_view_ips',
			'permit_anon_view_ips_points',
			'permit_view_voters_flaggers',
			'permit_view_voters_flaggers_points',
			'permit_flag',
			'permit_flag_points',
			'permit_moderate',
			'permit_moderate_points',
			'permit_hide_show',
			'permit_hide_show_points',
			'permit_delete_hidden',
			'permit_delete_hidden_points',
			'permit_post_wall',
			'permit_post_wall_points',
			'permit_view_new_users_page',
			'permit_view_new_users_page_points',
			'permit_view_special_users_page',
			'permit_view_special_users_page_points',
		),
		'feeds'       => array(
			'feed_for_questions',
			'feed_for_qa',
			'feed_for_activity',
			'feed_for_hot',
			'feed_for_unanswered',
			'feed_for_tag_qs',
			'feed_per_category',
			'feed_for_search',
			'feed_number_items',
			'feed_full_text',
		),
		'spam'        => array(
			'confirm_user_emails',
			'confirm_user_required',
			'moderate_users',
			'captcha_on_register',
			'captcha_on_reset_password',
			'captcha_on_anon_post',
			'captcha_on_unapproved',
			'captcha_on_unconfirmed',
			'captcha_on_feedback',
			'captcha_module',
			'moderate_anon_post',
			'moderate_unapproved',
			'moderate_unconfirmed',
			'moderate_by_points',
			'moderate_points_limit',
			'moderate_edited_again',
			'moderate_notify_admin',
			'moderate_update_time',
			'flagging_of_posts',
			'flagging_notify_first',
			'flagging_notify_every',
			'flagging_hide_after',
			'block_ips_write',
			'max_rate_ip_registers',
			'max_rate_ip_logins',
			'max_rate_ip_qs',
			'max_rate_user_qs',
			'max_rate_ip_as',
			'max_rate_user_as',
			'max_rate_ip_cs',
			'max_rate_user_cs',
			'max_rate_ip_votes',
			'max_rate_user_votes',
			'max_rate_ip_flags',
			'max_rate_user_flags',
			'max_rate_ip_uploads',
			'max_rate_user_uploads',
			'max_rate_ip_messages',
			'max_rate_user_messages',
		),
		'caching'     => array(
			'caching_enabled',
			'caching_driver',
			'caching_q_start',
			'caching_q_time',
			'caching_catwidget_time',
		),
		'mailing'     => array(
			'mailing_enabled',
			'mailing_from_name',
			'mailing_from_email',
			'mailing_subject',
			'mailing_body',
			'mailing_per_minute',
		),
		'points'      => array(
			'points_post_q',
			'points_select_a',
			'points_per_q_voted_up',
			'points_per_q_voted_down',
			'points_q_voted_max_gain',
			'points_q_voted_max_loss',
			'points_post_a',
			'points_a_selected',
			'points_per_a_voted_up',
			'points_per_a_voted_down',
			'points_a_voted_max_gain',
			'points_a_voted_max_loss',
			'points_per_c_voted_up',
			'points_per_c_voted_down',
			'points_c_voted_max_gain',
			'points_c_voted_max_loss',
			'points_vote_up_q',
			'points_vote_down_q',
			'points_vote_up_a',
			'points_vote_down_a',
			'points_multiple',
			'points_base',
		),
		'categories'  => array(
			'allow_no_category',
			'allow_no_sub_category',
		),
		'usertitles'  => array(
			'points_to_titles',
		),
	);

	/**
	 * Admin pages of Question2Answer and where each opens: an easyQ screen (see screens())
	 * or, with an empty screen, the key of places() given second.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	public const PAGES = array(
		'stats'       => array( 'dashboard', '' ),
		'recalc'      => array( 'tools', '' ),
		'general'     => array( 'settings-general', '' ),
		'emails'      => array( 'settings-emails', '' ),
		'users'       => array( 'settings-users', '' ),
		'usertitles'  => array( 'titles', '' ),
		'userfields'  => array( 'user-fields', '' ),
		'layout'      => array( '', 'site_editor' ),
		'widgets'     => array( '', 'widgets' ),
		'posting'     => array( 'settings-posting', '' ),
		'viewing'     => array( 'settings-viewing', '' ),
		'lists'       => array( 'settings-lists', '' ),
		'categories'  => array( 'categories', '' ),
		'permissions' => array( 'settings-permissions', '' ),
		'pages'       => array( '', 'pages' ),
		'feeds'       => array( 'settings-feeds', '' ),
		'points'      => array( 'points', '' ),
		'spam'        => array( 'settings-spam', '' ),
		'caching'     => array( '', 'cache' ),
		'mailing'     => array( '', 'newsletter' ),
		'plugins'     => array( '', 'plugins' ),
		'moderate'    => array( 'posts', '' ),
		'flagged'     => array( 'posts', '' ),
		'hidden'      => array( 'posts', '' ),
		'approve'     => array( '', 'approve' ),
		'ip'          => array( 'ip', '' ),
		'lang-emails' => array( 'email-templates', '' ),
		'user'        => array( 'user-level', '' ),
		'username'    => array( '', 'usernames' ),
	);

	/**
	 * Returns the names of the admin pages of Question2Answer, as its admin shows them.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function page_names(): array {
		return array(
			'stats'       => _x( 'Admin → Stats', 'Question2Answer admin', 'easyq' ),
			'recalc'      => _x( 'Admin → Stats: database tools', 'Question2Answer admin', 'easyq' ),
			'general'     => _x( 'Admin → General', 'Question2Answer admin', 'easyq' ),
			'emails'      => _x( 'Admin → Emails', 'Question2Answer admin', 'easyq' ),
			'users'       => _x( 'Admin → Users', 'Question2Answer admin', 'easyq' ),
			'usertitles'  => _x( 'Admin → Users: user titles', 'Question2Answer admin', 'easyq' ),
			'userfields'  => _x( 'Admin → Users: user fields', 'Question2Answer admin', 'easyq' ),
			'layout'      => _x( 'Admin → Layout', 'Question2Answer admin', 'easyq' ),
			'widgets'     => _x( 'Admin → Layout: widgets', 'Question2Answer admin', 'easyq' ),
			'posting'     => _x( 'Admin → Posting', 'Question2Answer admin', 'easyq' ),
			'viewing'     => _x( 'Admin → Viewing', 'Question2Answer admin', 'easyq' ),
			'lists'       => _x( 'Admin → Lists', 'Question2Answer admin', 'easyq' ),
			'categories'  => _x( 'Admin → Categories', 'Question2Answer admin', 'easyq' ),
			'permissions' => _x( 'Admin → Permissions', 'Question2Answer admin', 'easyq' ),
			'pages'       => _x( 'Admin → Pages', 'Question2Answer admin', 'easyq' ),
			'feeds'       => _x( 'Admin → RSS feeds', 'Question2Answer admin', 'easyq' ),
			'points'      => _x( 'Admin → Points', 'Question2Answer admin', 'easyq' ),
			'spam'        => _x( 'Admin → Spam', 'Question2Answer admin', 'easyq' ),
			'caching'     => _x( 'Admin → Caching', 'Question2Answer admin', 'easyq' ),
			'mailing'     => _x( 'Admin → Mailing', 'Question2Answer admin', 'easyq' ),
			'plugins'     => _x( 'Admin → Plugins', 'Question2Answer admin', 'easyq' ),
			'moderate'    => _x( 'Admin → Moderate', 'Question2Answer admin', 'easyq' ),
			'flagged'     => _x( 'Admin → Flagged', 'Question2Answer admin', 'easyq' ),
			'hidden'      => _x( 'Admin → Hidden', 'Question2Answer admin', 'easyq' ),
			'approve'     => _x( 'Admin → Approve users', 'Question2Answer admin', 'easyq' ),
			'ip'          => _x( 'Page of an IP address (ip/…)', 'Question2Answer admin', 'easyq' ),
			'lang-emails' => _x( 'Language file of the emails (qa-lang-emails.php)', 'Question2Answer admin', 'easyq' ),
			'user'        => _x( 'User page: level and blocking', 'Question2Answer admin', 'easyq' ),
			'username'    => _x( 'Account page: changing the username', 'Question2Answer admin', 'easyq' ),
		);
	}

	/**
	 * Returns the labels of the options of Question2Answer, as its admin shows them, with `<`
	 * and `>` as entities (esc_html() keeps them).
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'site_title'                            => _x( 'Q&A site name', 'Question2Answer admin', 'easyq' ),
			'site_url'                              => _x( 'Preferred site URL', 'Question2Answer admin', 'easyq' ),
			'neat_urls'                             => _x( 'URL structure', 'Question2Answer admin', 'easyq' ),
			'site_language'                         => _x( 'Site language', 'Question2Answer admin', 'easyq' ),
			'site_theme'                            => _x( 'Site theme', 'Question2Answer admin', 'easyq' ),
			'site_theme_mobile'                     => _x( 'Theme for mobiles', 'Question2Answer admin', 'easyq' ),
			'site_text_direction'                   => _x( 'Site text direction', 'Question2Answer admin', 'easyq' ),
			'tags_or_categories'                    => _x( 'Question classification', 'Question2Answer admin', 'easyq' ),
			'site_maintenance'                      => _x( 'Take site down for temporary maintenance', 'Question2Answer admin', 'easyq' ),
			'from_email'                            => _x( 'Sender address for messages from site', 'Question2Answer admin', 'easyq' ),
			'feedback_email'                        => _x( 'Email address for admin messages - not shown to users', 'Question2Answer admin', 'easyq' ),
			'notify_admin_q_post'                   => _x( 'Email this address when a question is posted', 'Question2Answer admin', 'easyq' ),
			'feedback_enabled'                      => _x( 'Provide a page for users to send feedback', 'Question2Answer admin', 'easyq' ),
			'email_privacy'                         => _x( 'Privacy note for email addresses - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'smtp_active'                           => _x( 'Send email via SMTP instead of local mail', 'Question2Answer admin', 'easyq' ),
			'smtp_address'                          => _x( 'SMTP server address', 'Question2Answer admin', 'easyq' ),
			'smtp_port'                             => _x( 'SMTP server port', 'Question2Answer admin', 'easyq' ),
			'smtp_secure'                           => _x( 'SMTP secure connection', 'Question2Answer admin', 'easyq' ),
			'smtp_authenticate'                     => _x( 'Send SMTP username and password', 'Question2Answer admin', 'easyq' ),
			'smtp_username'                         => _x( 'SMTP username', 'Question2Answer admin', 'easyq' ),
			'smtp_password'                         => _x( 'SMTP password', 'Question2Answer admin', 'easyq' ),
			'show_notice_visitor'                   => _x( 'Notice at top for first time visitors - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'notice_visitor'                        => _x( 'Notice at top for first time visitors - HTML allowed (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_register'                  => _x( 'Custom message on registration form - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'custom_register'                       => _x( 'Custom message on registration form - HTML allowed (text box)', 'Question2Answer admin', 'easyq' ),
			'show_register_terms'                   => _x( 'Terms & Conditions checkbox on registration form - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'register_terms'                        => _x( 'Terms & Conditions checkbox on registration form - HTML allowed (text box)', 'Question2Answer admin', 'easyq' ),
			'show_notice_welcome'                   => _x( 'Notice at top for new registered users - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'notice_welcome'                        => _x( 'Notice at top for new registered users - HTML allowed (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_welcome'                   => _x( 'Custom message in email sent to new registered users', 'Question2Answer admin', 'easyq' ),
			'custom_welcome'                        => _x( 'Custom message in email sent to new registered users (text box)', 'Question2Answer admin', 'easyq' ),
			'allow_login_email_only'                => _x( 'Only log in by email address (not username)', 'Question2Answer admin', 'easyq' ),
			'allow_change_usernames'                => _x( 'Allow users with posts to change their username', 'Question2Answer admin', 'easyq' ),
			'register_notify_admin'                 => _x( 'Email me when a new user registers', 'Question2Answer admin', 'easyq' ),
			'suspend_register_users'                => _x( 'Temporarily suspend new user registrations', 'Question2Answer admin', 'easyq' ),
			'block_bad_usernames'                   => _x( 'Disallowed usernames - separate by spaces or commas', 'Question2Answer admin', 'easyq' ),
			'allow_private_messages'                => _x( 'Enable private messaging between users', 'Question2Answer admin', 'easyq' ),
			'show_message_history'                  => _x( 'Store and display private message history', 'Question2Answer admin', 'easyq' ),
			'page_size_pms'                         => _x( 'Private messages per page', 'Question2Answer admin', 'easyq' ),
			'allow_user_walls'                      => _x( 'Enable wall posts on user profiles', 'Question2Answer admin', 'easyq' ),
			'page_size_wall'                        => _x( 'Wall posts per page', 'Question2Answer admin', 'easyq' ),
			'avatar_allow_gravatar'                 => _x( 'Allow Gravatar avatars', 'Question2Answer admin', 'easyq' ),
			'avatar_allow_upload'                   => _x( 'Allow users to upload avatars', 'Question2Answer admin', 'easyq' ),
			'avatar_store_size'                     => _x( 'Maximum size for storing avatars', 'Question2Answer admin', 'easyq' ),
			'avatar_default_show'                   => _x( 'Default avatar', 'Question2Answer admin', 'easyq' ),
			'avatar_profile_size'                   => _x( 'Avatar size on user profile page', 'Question2Answer admin', 'easyq' ),
			'avatar_users_size'                     => _x( 'Avatar size on top users page', 'Question2Answer admin', 'easyq' ),
			'avatar_q_page_q_size'                  => _x( 'Avatar size on questions', 'Question2Answer admin', 'easyq' ),
			'avatar_q_page_a_size'                  => _x( 'Avatar size on answers', 'Question2Answer admin', 'easyq' ),
			'avatar_q_page_c_size'                  => _x( 'Avatar size on comments', 'Question2Answer admin', 'easyq' ),
			'avatar_q_list_size'                    => _x( 'Avatar size on question lists', 'Question2Answer admin', 'easyq' ),
			'avatar_message_list_size'              => _x( 'Avatar size on message lists', 'Question2Answer admin', 'easyq' ),
			'logo_show'                             => _x( 'Show a logo image in the page header', 'Question2Answer admin', 'easyq' ),
			'logo_url'                              => _x( 'URL of logo - absolute or relative to Q2A root', 'Question2Answer admin', 'easyq' ),
			'logo_width'                            => _x( 'Logo width', 'Question2Answer admin', 'easyq' ),
			'logo_height'                           => _x( 'Logo height', 'Question2Answer admin', 'easyq' ),
			'show_custom_sidebar'                   => _x( 'Custom HTML in sidebar box on every page', 'Question2Answer admin', 'easyq' ),
			'custom_sidebar'                        => _x( 'Custom HTML in sidebar box on every page (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_sidepanel'                 => _x( 'Custom HTML in side panel on every page', 'Question2Answer admin', 'easyq' ),
			'custom_sidepanel'                      => _x( 'Custom HTML in side panel on every page (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_header'                    => _x( 'Custom HTML at top of every page', 'Question2Answer admin', 'easyq' ),
			'custom_header'                         => _x( 'Custom HTML at top of every page (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_footer'                    => _x( 'Custom HTML at bottom of every page', 'Question2Answer admin', 'easyq' ),
			'custom_footer'                         => _x( 'Custom HTML at bottom of every page (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_in_head'                   => _x( 'Custom HTML in <head> section of every page', 'Question2Answer admin', 'easyq' ),
			'custom_in_head'                        => _x( 'Custom HTML in <head> section of every page (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_home'                      => _x( 'Custom content in home page instead of Q&A', 'Question2Answer admin', 'easyq' ),
			'custom_home_heading'                   => _x( 'Home page heading', 'Question2Answer admin', 'easyq' ),
			'custom_home_content'                   => _x( 'Home page content - HTML allowed', 'Question2Answer admin', 'easyq' ),
			// The element is named as text, escaped as the void elements of the plugin are closed.
			'show_home_description'                 => _x( 'Include &lt;meta&gt; description for home page', 'Question2Answer admin', 'easyq' ),
			'home_description'                      => _x( 'Include &lt;meta&gt; description for home page (text box)', 'Question2Answer admin', 'easyq' ),
			'q_urls_title_length'                   => _x( 'Question title length in URLs', 'Question2Answer admin', 'easyq' ),
			'q_urls_remove_accents'                 => _x( 'Remove accents from question URLs', 'Question2Answer admin', 'easyq' ),
			'do_count_q_views'                      => _x( 'Count the number of question views', 'Question2Answer admin', 'easyq' ),
			'show_view_counts'                      => _x( 'Show view count in question lists', 'Question2Answer admin', 'easyq' ),
			'show_view_count_q_page'                => _x( 'Show view count on question pages', 'Question2Answer admin', 'easyq' ),
			'recalc_hotness_q_view'                 => _x( 'Recalculate hotness on every question page view', 'Question2Answer admin', 'easyq' ),
			'voting_on_qs'                          => _x( 'Allow voting on questions', 'Question2Answer admin', 'easyq' ),
			'voting_on_q_page_only'                 => _x( 'Allow voting on question page only', 'Question2Answer admin', 'easyq' ),
			'voting_on_as'                          => _x( 'Allow voting on answers', 'Question2Answer admin', 'easyq' ),
			'voting_on_cs'                          => _x( 'Allow voting on comments', 'Question2Answer admin', 'easyq' ),
			'votes_separated'                       => _x( 'Show separate up and down votes', 'Question2Answer admin', 'easyq' ),
			'show_url_links'                        => _x( 'Detect and link URLs in posts', 'Question2Answer admin', 'easyq' ),
			'links_in_new_window'                   => _x( 'Open linked URLs in a new window', 'Question2Answer admin', 'easyq' ),
			'show_when_created'                     => _x( 'Show age of user posts', 'Question2Answer admin', 'easyq' ),
			'show_full_date_days'                   => _x( 'Show full date after', 'Question2Answer admin', 'easyq' ),
			'show_user_titles'                      => _x( 'Show titles next to usernames', 'Question2Answer admin', 'easyq' ),
			'show_user_points'                      => _x( 'Show points next to usernames', 'Question2Answer admin', 'easyq' ),
			'show_post_update_meta'                 => _x( 'Show edits/updates in post meta', 'Question2Answer admin', 'easyq' ),
			'show_compact_numbers'                  => _x( 'Show compact numbers (e.g. 1.3k)', 'Question2Answer admin', 'easyq' ),
			'use_microdata'                         => _x( 'Use schema.org microdata', 'Question2Answer admin', 'easyq' ),
			'minify_html'                           => _x( 'Minify HTML', 'Question2Answer admin', 'easyq' ),
			'sort_answers_by'                       => _x( 'Sort answers by', 'Question2Answer admin', 'easyq' ),
			'show_selected_first'                   => _x( 'Move selected answer to the top', 'Question2Answer admin', 'easyq' ),
			'page_size_q_as'                        => _x( 'Maximum answers per page', 'Question2Answer admin', 'easyq' ),
			'show_a_form_immediate'                 => _x( 'Show answer form immediately', 'Question2Answer admin', 'easyq' ),
			'show_fewer_cs_from'                    => _x( 'Partially hide comments if more than', 'Question2Answer admin', 'easyq' ),
			'show_fewer_cs_count'                   => _x( 'If partially hidden, show most recent', 'Question2Answer admin', 'easyq' ),
			'show_c_reply_buttons'                  => _x( 'Show reply button on comments', 'Question2Answer admin', 'easyq' ),
			'match_related_qs'                      => _x( 'Related questions matching', 'Question2Answer admin', 'easyq' ),
			'page_size_related_qs'                  => _x( 'Maximum related questions', 'Question2Answer admin', 'easyq' ),
			'pages_prev_next'                       => _x( 'Links to previous/next pages', 'Question2Answer admin', 'easyq' ),
			'page_size_home'                        => _x( 'Length of Q&A page', 'Question2Answer admin', 'easyq' ),
			'page_size_activity'                    => _x( 'Length of All Activity page', 'Question2Answer admin', 'easyq' ),
			'page_size_qs'                          => _x( 'Length of Questions page', 'Question2Answer admin', 'easyq' ),
			'page_size_hot_qs'                      => _x( 'Length of Hot! page', 'Question2Answer admin', 'easyq' ),
			'page_size_una_qs'                      => _x( 'Length of Unanswered page', 'Question2Answer admin', 'easyq' ),
			'page_size_tag_qs'                      => _x( 'Questions on each tag page', 'Question2Answer admin', 'easyq' ),
			'page_size_tags'                        => _x( 'Length of Tags page', 'Question2Answer admin', 'easyq' ),
			'columns_tags'                          => _x( 'Columns on Tags page', 'Question2Answer admin', 'easyq' ),
			'page_size_users'                       => _x( 'Length of Users page', 'Question2Answer admin', 'easyq' ),
			'columns_users'                         => _x( 'Columns on Users page', 'Question2Answer admin', 'easyq' ),
			'search_module'                         => _x( 'Use search module', 'Question2Answer admin', 'easyq' ),
			'page_size_search'                      => _x( 'Search results per page', 'Question2Answer admin', 'easyq' ),
			'hot_weight_q_age'                      => _x( 'Question is new', 'Question2Answer admin', 'easyq' ),
			'hot_weight_a_age'                      => _x( 'Question has a new answer', 'Question2Answer admin', 'easyq' ),
			'hot_weight_answers'                    => _x( 'Question has many answers', 'Question2Answer admin', 'easyq' ),
			'hot_weight_votes'                      => _x( 'Question has many up votes', 'Question2Answer admin', 'easyq' ),
			'hot_weight_views'                      => _x( 'Question has many views', 'Question2Answer admin', 'easyq' ),
			'do_close_on_select'                    => _x( 'Close questions with a selected answer', 'Question2Answer admin', 'easyq' ),
			'allow_close_questions'                 => _x( 'Allow questions to be manually closed', 'Question2Answer admin', 'easyq' ),
			'allow_close_own_questions'             => _x( 'Allow users to close their own questions', 'Question2Answer admin', 'easyq' ),
			'allow_self_answer'                     => _x( 'Allow users to answer their own question', 'Question2Answer admin', 'easyq' ),
			'allow_multi_answers'                   => _x( 'Allow multiple answers per user', 'Question2Answer admin', 'easyq' ),
			'follow_on_as'                          => _x( 'Allow questions to be related to answers', 'Question2Answer admin', 'easyq' ),
			'comment_on_qs'                         => _x( 'Allow comments on questions', 'Question2Answer admin', 'easyq' ),
			'comment_on_as'                         => _x( 'Allow comments on answers', 'Question2Answer admin', 'easyq' ),
			'allow_anonymous_naming'                => _x( 'Allow anonymous posters to specify their name', 'Question2Answer admin', 'easyq' ),
			'editor_for_qs'                         => _x( 'Default editor for questions', 'Question2Answer admin', 'easyq' ),
			'editor_for_as'                         => _x( 'Default editor for answers', 'Question2Answer admin', 'easyq' ),
			'editor_for_cs'                         => _x( 'Default editor for comments', 'Question2Answer admin', 'easyq' ),
			'show_custom_ask'                       => _x( 'Custom message on ask form - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'custom_ask'                            => _x( 'Custom message on ask form - HTML allowed (text box)', 'Question2Answer admin', 'easyq' ),
			'extra_field_active'                    => _x( 'Custom field for extra information on ask form', 'Question2Answer admin', 'easyq' ),
			'extra_field_prompt'                    => _x( 'Custom field for extra information on ask form (text box)', 'Question2Answer admin', 'easyq' ),
			'extra_field_display'                   => _x( 'Show the extra information on question pages', 'Question2Answer admin', 'easyq' ),
			'extra_field_label'                     => _x( 'Show the extra information on question pages (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_answer'                    => _x( 'Custom message on answer form - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'custom_answer'                         => _x( 'Custom message on answer form - HTML allowed (text box)', 'Question2Answer admin', 'easyq' ),
			'show_custom_comment'                   => _x( 'Custom message on comment form - HTML allowed', 'Question2Answer admin', 'easyq' ),
			'custom_comment'                        => _x( 'Custom message on comment form - HTML allowed (text box)', 'Question2Answer admin', 'easyq' ),
			'min_len_q_title'                       => _x( 'Minimum length of question title', 'Question2Answer admin', 'easyq' ),
			'max_len_q_title'                       => _x( 'Maximum length of question title', 'Question2Answer admin', 'easyq' ),
			'min_len_q_content'                     => _x( 'Minimum length of question body', 'Question2Answer admin', 'easyq' ),
			'min_num_q_tags'                        => _x( 'Minimum number of tags', 'Question2Answer admin', 'easyq' ),
			'max_num_q_tags'                        => _x( 'Maximum number of tags', 'Question2Answer admin', 'easyq' ),
			'tag_separator_comma'                   => _x( 'Use comma as the only tag separator', 'Question2Answer admin', 'easyq' ),
			'min_len_a_content'                     => _x( 'Minimum length of answer', 'Question2Answer admin', 'easyq' ),
			'min_len_c_content'                     => _x( 'Minimum length of comment', 'Question2Answer admin', 'easyq' ),
			'notify_users_default'                  => _x( 'Check email notification box by default', 'Question2Answer admin', 'easyq' ),
			'block_bad_words'                       => _x( 'Censored words - separate by spaces or commas', 'Question2Answer admin', 'easyq' ),
			'do_ask_check_qs'                       => _x( 'Check for similar questions when asking', 'Question2Answer admin', 'easyq' ),
			'match_ask_check_qs'                    => _x( 'Similar questions matching', 'Question2Answer admin', 'easyq' ),
			'page_size_ask_check_qs'                => _x( 'Maximum similar questions to show', 'Question2Answer admin', 'easyq' ),
			'do_example_tags'                       => _x( 'Show example tags based on question', 'Question2Answer admin', 'easyq' ),
			'match_example_tags'                    => _x( 'Example tags matching', 'Question2Answer admin', 'easyq' ),
			'do_complete_tags'                      => _x( 'Show matching tags while typing', 'Question2Answer admin', 'easyq' ),
			'page_size_ask_tags'                    => _x( 'Maximum tag hints to show', 'Question2Answer admin', 'easyq' ),
			'permit_view_q_page'                    => _x( 'Viewing question pages', 'Question2Answer admin', 'easyq' ),
			'allow_view_q_bots'                     => _x( 'Allow search engines to view question pages', 'Question2Answer admin', 'easyq' ),
			'permit_post_q'                         => _x( 'Asking questions', 'Question2Answer admin', 'easyq' ),
			'permit_post_q_points'                  => _x( 'Asking questions – points', 'Question2Answer admin', 'easyq' ),
			'permit_post_a'                         => _x( 'Answering questions', 'Question2Answer admin', 'easyq' ),
			'permit_post_a_points'                  => _x( 'Answering questions – points', 'Question2Answer admin', 'easyq' ),
			'permit_post_c'                         => _x( 'Adding comments', 'Question2Answer admin', 'easyq' ),
			'permit_post_c_points'                  => _x( 'Adding comments – points', 'Question2Answer admin', 'easyq' ),
			'permit_vote_q'                         => _x( 'Voting on questions', 'Question2Answer admin', 'easyq' ),
			'permit_vote_q_points'                  => _x( 'Voting on questions – points', 'Question2Answer admin', 'easyq' ),
			'permit_vote_a'                         => _x( 'Voting on answers', 'Question2Answer admin', 'easyq' ),
			'permit_vote_a_points'                  => _x( 'Voting on answers – points', 'Question2Answer admin', 'easyq' ),
			'permit_vote_c'                         => _x( 'Voting on comments', 'Question2Answer admin', 'easyq' ),
			'permit_vote_c_points'                  => _x( 'Voting on comments – points', 'Question2Answer admin', 'easyq' ),
			'permit_vote_down'                      => _x( 'Voting posts down', 'Question2Answer admin', 'easyq' ),
			'permit_vote_down_points'               => _x( 'Voting posts down – points', 'Question2Answer admin', 'easyq' ),
			'permit_retag_cat'                      => _x( 'Recategorizing any question / Retagging any question', 'Question2Answer admin', 'easyq' ),
			'permit_retag_cat_points'               => _x( 'Recategorizing any question / Retagging any question – points', 'Question2Answer admin', 'easyq' ),
			'permit_edit_q'                         => _x( 'Editing any question', 'Question2Answer admin', 'easyq' ),
			'permit_edit_q_points'                  => _x( 'Editing any question – points', 'Question2Answer admin', 'easyq' ),
			'permit_edit_a'                         => _x( 'Editing any answer', 'Question2Answer admin', 'easyq' ),
			'permit_edit_a_points'                  => _x( 'Editing any answer – points', 'Question2Answer admin', 'easyq' ),
			'permit_edit_c'                         => _x( 'Editing any comment', 'Question2Answer admin', 'easyq' ),
			'permit_edit_c_points'                  => _x( 'Editing any comment – points', 'Question2Answer admin', 'easyq' ),
			'permit_edit_silent'                    => _x( 'Editing posts silently', 'Question2Answer admin', 'easyq' ),
			'permit_edit_silent_points'             => _x( 'Editing posts silently – points', 'Question2Answer admin', 'easyq' ),
			'permit_close_q'                        => _x( 'Closing any question', 'Question2Answer admin', 'easyq' ),
			'permit_close_q_points'                 => _x( 'Closing any question – points', 'Question2Answer admin', 'easyq' ),
			'permit_select_a'                       => _x( 'Selecting answer for any question', 'Question2Answer admin', 'easyq' ),
			'permit_select_a_points'                => _x( 'Selecting answer for any question – points', 'Question2Answer admin', 'easyq' ),
			'permit_anon_view_ips'                  => _x( 'Viewing IPs of anonymous posts', 'Question2Answer admin', 'easyq' ),
			'permit_anon_view_ips_points'           => _x( 'Viewing IPs of anonymous posts – points', 'Question2Answer admin', 'easyq' ),
			'permit_view_voters_flaggers'           => _x( 'Viewing who voted or flagged posts', 'Question2Answer admin', 'easyq' ),
			'permit_view_voters_flaggers_points'    => _x( 'Viewing who voted or flagged posts – points', 'Question2Answer admin', 'easyq' ),
			'permit_flag'                           => _x( 'Flagging posts', 'Question2Answer admin', 'easyq' ),
			'permit_flag_points'                    => _x( 'Flagging posts – points', 'Question2Answer admin', 'easyq' ),
			'permit_moderate'                       => _x( 'Approving or rejecting posts', 'Question2Answer admin', 'easyq' ),
			'permit_moderate_points'                => _x( 'Approving or rejecting posts – points', 'Question2Answer admin', 'easyq' ),
			'permit_hide_show'                      => _x( 'Hiding or showing any post', 'Question2Answer admin', 'easyq' ),
			'permit_hide_show_points'               => _x( 'Hiding or showing any post – points', 'Question2Answer admin', 'easyq' ),
			'permit_delete_hidden'                  => _x( 'Deleting hidden posts', 'Question2Answer admin', 'easyq' ),
			'permit_delete_hidden_points'           => _x( 'Deleting hidden posts – points', 'Question2Answer admin', 'easyq' ),
			'permit_post_wall'                      => _x( 'Posting on user walls', 'Question2Answer admin', 'easyq' ),
			'permit_post_wall_points'               => _x( 'Posting on user walls – points', 'Question2Answer admin', 'easyq' ),
			'permit_view_new_users_page'            => _x( 'Viewing the newest users page', 'Question2Answer admin', 'easyq' ),
			'permit_view_new_users_page_points'     => _x( 'Viewing the newest users page – points', 'Question2Answer admin', 'easyq' ),
			'permit_view_special_users_page'        => _x( 'Viewing the special users page', 'Question2Answer admin', 'easyq' ),
			'permit_view_special_users_page_points' => _x( 'Viewing the special users page – points', 'Question2Answer admin', 'easyq' ),
			'feed_for_questions'                    => _x( 'Feed for recent questions', 'Question2Answer admin', 'easyq' ),
			'feed_for_qa'                           => _x( 'Feed for recent questions and answers', 'Question2Answer admin', 'easyq' ),
			'feed_for_activity'                     => _x( 'Feed for recent activity', 'Question2Answer admin', 'easyq' ),
			'feed_for_hot'                          => _x( 'Feed for hot questions', 'Question2Answer admin', 'easyq' ),
			'feed_for_unanswered'                   => _x( 'Feed for unanswered questions', 'Question2Answer admin', 'easyq' ),
			'feed_for_tag_qs'                       => _x( 'Feed for each tag\'s questions', 'Question2Answer admin', 'easyq' ),
			'feed_per_category'                     => _x( 'Individual feeds per category', 'Question2Answer admin', 'easyq' ),
			'feed_for_search'                       => _x( 'Feeds for search results', 'Question2Answer admin', 'easyq' ),
			'feed_number_items'                     => _x( 'Maximum length of feeds', 'Question2Answer admin', 'easyq' ),
			'feed_full_text'                        => _x( 'Include full text in feeds', 'Question2Answer admin', 'easyq' ),
			'confirm_user_emails'                   => _x( 'Request confirmation of user emails', 'Question2Answer admin', 'easyq' ),
			'confirm_user_required'                 => _x( 'All new users must confirm their email', 'Question2Answer admin', 'easyq' ),
			'moderate_users'                        => _x( 'Enable moderation (approval) of users', 'Question2Answer admin', 'easyq' ),
			'captcha_on_register'                   => _x( 'Use captcha for user registration', 'Question2Answer admin', 'easyq' ),
			'captcha_on_reset_password'             => _x( 'Use captcha on reset password form', 'Question2Answer admin', 'easyq' ),
			'captcha_on_anon_post'                  => _x( 'Use captcha for anonymous posts', 'Question2Answer admin', 'easyq' ),
			'captcha_on_unapproved'                 => _x( 'Use captcha if user not yet approved', 'Question2Answer admin', 'easyq' ),
			'captcha_on_unconfirmed'                => _x( 'Use captcha if email not confirmed', 'Question2Answer admin', 'easyq' ),
			'captcha_on_feedback'                   => _x( 'Use captcha on feedback form', 'Question2Answer admin', 'easyq' ),
			'captcha_module'                        => _x( 'Use captcha module', 'Question2Answer admin', 'easyq' ),
			'moderate_anon_post'                    => _x( 'Use moderation for anonymous posts', 'Question2Answer admin', 'easyq' ),
			'moderate_unapproved'                   => _x( 'Use moderation if user not yet approved', 'Question2Answer admin', 'easyq' ),
			'moderate_unconfirmed'                  => _x( 'Use moderation if email not confirmed', 'Question2Answer admin', 'easyq' ),
			'moderate_by_points'                    => _x( 'Use moderation for users with few points', 'Question2Answer admin', 'easyq' ),
			'moderate_points_limit'                 => _x( 'Use moderation for users with less than', 'Question2Answer admin', 'easyq' ),
			'moderate_edited_again'                 => _x( 'Re-moderate posts after editing', 'Question2Answer admin', 'easyq' ),
			'moderate_notify_admin'                 => _x( 'Email me when a post needs moderation', 'Question2Answer admin', 'easyq' ),
			'moderate_update_time'                  => _x( 'Time to show on moderated posts', 'Question2Answer admin', 'easyq' ),
			'flagging_of_posts'                     => _x( 'Allow posts to be flagged', 'Question2Answer admin', 'easyq' ),
			'flagging_notify_first'                 => _x( 'Email me if a post receives', 'Question2Answer admin', 'easyq' ),
			'flagging_notify_every'                 => _x( 'Email me again after every additional', 'Question2Answer admin', 'easyq' ),
			'flagging_hide_after'                   => _x( 'Automatically hide posts which reach', 'Question2Answer admin', 'easyq' ),
			'block_ips_write'                       => _x( 'Blocked IP addresses - separate by spaces or commas', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_registers'                 => _x( 'Rate limit for user registrations', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_logins'                    => _x( 'Rate limit for logging in', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_qs'                        => _x( 'Rate limit for asking questions', 'Question2Answer admin', 'easyq' ),
			'max_rate_user_qs'                      => _x( 'Maximum questions per user per hour', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_as'                        => _x( 'Rate limit for adding answers', 'Question2Answer admin', 'easyq' ),
			'max_rate_user_as'                      => _x( 'Maximum answers per user per hour', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_cs'                        => _x( 'Rate limit for posting comments', 'Question2Answer admin', 'easyq' ),
			'max_rate_user_cs'                      => _x( 'Maximum comments per user per hour', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_votes'                     => _x( 'Rate limit for voting', 'Question2Answer admin', 'easyq' ),
			'max_rate_user_votes'                   => _x( 'Maximum votes per user per hour', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_flags'                     => _x( 'Rate limit for flagging posts', 'Question2Answer admin', 'easyq' ),
			'max_rate_user_flags'                   => _x( 'Maximum flags per user per hour', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_uploads'                   => _x( 'Rate limit for uploading files', 'Question2Answer admin', 'easyq' ),
			'max_rate_user_uploads'                 => _x( 'Maximum uploads per user per hour', 'Question2Answer admin', 'easyq' ),
			'max_rate_ip_messages'                  => _x( 'Rate limit for private and wall messages', 'Question2Answer admin', 'easyq' ),
			'max_rate_user_messages'                => _x( 'Maximum private messages per user per hour', 'Question2Answer admin', 'easyq' ),
			'caching_enabled'                       => _x( 'Enable caching', 'Question2Answer admin', 'easyq' ),
			'caching_driver'                        => _x( 'Caching driver', 'Question2Answer admin', 'easyq' ),
			'caching_q_start'                       => _x( 'Start caching questions after', 'Question2Answer admin', 'easyq' ),
			'caching_q_time'                        => _x( 'Cache question pages for', 'Question2Answer admin', 'easyq' ),
			'caching_catwidget_time'                => _x( 'Cache category widget for', 'Question2Answer admin', 'easyq' ),
			'mailing_enabled'                       => _x( 'Enable mass mailings to all users', 'Question2Answer admin', 'easyq' ),
			'mailing_from_name'                     => _x( 'From name', 'Question2Answer admin', 'easyq' ),
			'mailing_from_email'                    => _x( 'From email address', 'Question2Answer admin', 'easyq' ),
			'mailing_subject'                       => _x( 'Subject line', 'Question2Answer admin', 'easyq' ),
			'mailing_body'                          => _x( 'Body text', 'Question2Answer admin', 'easyq' ),
			'mailing_per_minute'                    => _x( 'Maximum mailing rate', 'Question2Answer admin', 'easyq' ),
			'points_post_q'                         => _x( 'Posting a question', 'Question2Answer admin', 'easyq' ),
			'points_select_a'                       => _x( 'Selecting an answer for your question', 'Question2Answer admin', 'easyq' ),
			'points_per_q_voted_up'                 => _x( 'Per up vote on your question', 'Question2Answer admin', 'easyq' ),
			'points_per_q_voted_down'               => _x( 'Per down vote on your question', 'Question2Answer admin', 'easyq' ),
			'points_q_voted_max_gain'               => _x( 'Limit from up votes on each question', 'Question2Answer admin', 'easyq' ),
			'points_q_voted_max_loss'               => _x( 'Limit from down votes on each question', 'Question2Answer admin', 'easyq' ),
			'points_post_a'                         => _x( 'Posting an answer', 'Question2Answer admin', 'easyq' ),
			'points_a_selected'                     => _x( 'Having your answer selected as the best', 'Question2Answer admin', 'easyq' ),
			'points_per_a_voted_up'                 => _x( 'Per up vote on your answer', 'Question2Answer admin', 'easyq' ),
			'points_per_a_voted_down'               => _x( 'Per down vote on your answer', 'Question2Answer admin', 'easyq' ),
			'points_a_voted_max_gain'               => _x( 'Limit from up votes on each answer', 'Question2Answer admin', 'easyq' ),
			'points_a_voted_max_loss'               => _x( 'Limit from down votes on each answer', 'Question2Answer admin', 'easyq' ),
			'points_per_c_voted_up'                 => _x( 'Per up vote on your comment', 'Question2Answer admin', 'easyq' ),
			'points_per_c_voted_down'               => _x( 'Per down vote on your comment', 'Question2Answer admin', 'easyq' ),
			'points_c_voted_max_gain'               => _x( 'Limit from up votes on each comment', 'Question2Answer admin', 'easyq' ),
			'points_c_voted_max_loss'               => _x( 'Limit from down votes on each comment', 'Question2Answer admin', 'easyq' ),
			'points_vote_up_q'                      => _x( 'Voting up a question', 'Question2Answer admin', 'easyq' ),
			'points_vote_down_q'                    => _x( 'Voting down a question', 'Question2Answer admin', 'easyq' ),
			'points_vote_up_a'                      => _x( 'Voting up an answer', 'Question2Answer admin', 'easyq' ),
			'points_vote_down_a'                    => _x( 'Voting down an answer', 'Question2Answer admin', 'easyq' ),
			'points_multiple'                       => _x( 'Multiply all points', 'Question2Answer admin', 'easyq' ),
			'points_base'                           => _x( 'Add for all users', 'Question2Answer admin', 'easyq' ),
			'allow_no_category'                     => _x( 'Allow questions with no category', 'Question2Answer admin', 'easyq' ),
			'allow_no_sub_category'                 => _x( 'Allow questions with a category but no sub-category', 'Question2Answer admin', 'easyq' ),
			'points_to_titles'                      => _x( 'User titles', 'Question2Answer admin', 'easyq' ),
		);
	}

	/**
	 * Returns the screens of easyQ that the guide names, by key.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function screens(): array {
		/* translators: %s: name of a screen in the easyQ menu. */
		$menu    = __( 'easyQ → %s', 'easyq' );
		$screens = array(
			'dashboard'       => sprintf( $menu, __( 'Dashboard', 'easyq' ) ),
			'posts'           => sprintf( $menu, __( 'Posts', 'easyq' ) ),
			'ip'              => __( 'easyQ → Posts, opened from an IP address', 'easyq' ),
			'categories'      => sprintf( $menu, __( 'Categories', 'easyq' ) ),
			'points'          => sprintf( $menu, __( 'Points', 'easyq' ) ),
			'titles'          => sprintf( $menu, __( 'User Titles', 'easyq' ) ),
			'user-fields'     => sprintf( $menu, __( 'User Fields', 'easyq' ) ),
			'email-templates' => sprintf( $menu, __( 'Email Templates', 'easyq' ) ),
			'tools'           => sprintf( $menu, __( 'Tools', 'easyq' ) ),
			'user-level'      => __( 'Users → All Users, row action “Q&A Level”, and the section “Questions and answers” of each profile', 'easyq' ),
		);
		foreach ( Fields::tabs() as $tab => $title ) {
			/* translators: %s: name of a tab of the easyQ settings. */
			$screens[ 'settings-' . $tab ] = sprintf( __( 'easyQ → Settings → %s', 'easyq' ), $title );
		}

		return $screens;
	}

	/**
	 * Returns the places in WordPress that options and pages of Question2Answer moved to.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function places(): array {
		return array(
			'site_title'     => __( 'In WordPress: Settings → General, Site Title', 'easyq' ),
			'site_url'       => __( 'In WordPress: Settings → General, Site Address (URL)', 'easyq' ),
			'permalinks'     => __( 'In WordPress: Settings → Permalinks', 'easyq' ),
			'language'       => __( 'In WordPress: Settings → General, Site Language, and the language in each user’s profile', 'easyq' ),
			'theme'          => __( 'In WordPress: Appearance → Themes; a block theme fits every screen size', 'easyq' ),
			'text_direction' => __( 'In WordPress: follows the language of the site', 'easyq' ),
			'mail'           => __( 'In WordPress: WordPress sends the emails from its own address; for SMTP or another sender, use a plugin that sends email', 'easyq' ),
			'login_email'    => __( 'In WordPress: users log in with their username or their email address', 'easyq' ),
			'usernames'      => __( 'In WordPress: usernames cannot be changed; the public name is the “Display name” in each user’s profile', 'easyq' ),
			'registration'   => __( 'In WordPress: Settings → General, Membership, “Anyone can register”', 'easyq' ),
			'avatars'        => __( 'In WordPress: Settings → Discussion, Avatars', 'easyq' ),
			'avatar_upload'  => __( 'In WordPress: profile pictures come from Gravatar or from an avatar plugin, which lets users upload their own', 'easyq' ),
			'site_editor'    => __( 'In WordPress: Appearance → Editor, in the templates and template parts of the theme', 'easyq' ),
			'logo'           => __( 'In WordPress: the Site Logo block in Appearance → Editor', 'easyq' ),
			'seo'            => __( 'In WordPress: descriptions for search engines come from the theme or a plugin for search engines', 'easyq' ),
			'accents'        => __( 'In WordPress: addresses never contain accents', 'easyq' ),
			'widgets'        => __( 'In WordPress: blocks in Appearance → Editor', 'easyq' ),
			'pages'          => __( 'In WordPress: Pages, and the Navigation block in Appearance → Editor', 'easyq' ),
			'plugins'        => __( 'In WordPress: Plugins', 'easyq' ),
			'newsletter'     => __( 'In WordPress: a newsletter plugin, which asks for and keeps the consent of each subscriber', 'easyq' ),
			'approve'        => __( 'In WordPress: Users → All Users, view “Awaiting approval”', 'easyq' ),
			'cache'          => __( 'Nothing to set: easyQ uses the object cache of WordPress', 'easyq' ),
		);
	}

	/**
	 * Returns why options of Question2Answer have no setting in easyQ.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function reasons(): array {
		return array(
			'cache'           => __( 'Nothing to set: easyQ uses the object cache of WordPress', 'easyq' ),
			'minify'          => __( 'Dropped: a job for caching or optimization plugins', 'easyq' ),
			'head'            => __( 'Dropped: code in the head of every page belongs to the theme or a plugin', 'easyq' ),
			'bots'            => __( 'Dropped: search engines see what visitors see; the sitemaps and the search engine setting of WordPress decide what is indexed', 'easyq' ),
			'microdata'       => __( 'Always on: question pages carry structured data (JSON-LD)', 'easyq' ),
			'editor'          => __( 'Planned as a separate add-on plugin: 1.0.0 uses the plain text field of the comment form of WordPress', 'easyq' ),
			'captcha'         => __( 'Left to a captcha plugin: easyQ has none of its own; such a plugin adds its field to the forms to ask, answer and comment, and to the login and registration forms of WordPress, and decides when to ask', 'easyq' ),
			'never_shown'     => __( 'Dropped: Question2Answer never shows it, as these lists need a level, not points', 'easyq' ),
			'message_avatars' => __( 'Dropped: messages and wall posts are listed without avatars', 'easyq' ),
			'new_user_emails' => __( 'Left to WordPress: core writes and sends the emails about new users; a plugin changes their text or turns them off', 'easyq' ),
			'login_limits'    => __( 'Left to WordPress: easyQ does not change how users log in or register; limits of logins and registrations come from a security plugin', 'easyq' ),
			'feedback_form'   => __( 'Left to WordPress: easyQ has no feedback form; a contact form plugin sends messages to the site owner, with its own note on privacy', 'easyq' ),
		);
	}

	/**
	 * Returns the names of the block settings that options of Question2Answer became.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function block_settings(): array {
		return array(
			'avatar_size'  => __( 'Avatar size', 'easyq' ),
			'questions'    => __( 'Number of questions', 'easyq' ),
			'links'        => __( 'Number of links', 'easyq' ),
			'vote_buttons' => __( 'Show vote buttons', 'easyq' ),
			'layout'       => __( 'Layout', 'easyq' ),
			'place'        => __( 'placed in a template or not', 'easyq' ),
		);
	}

	/**
	 * Returns the kind and target of an option of Question2Answer, or null if it is unknown.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option Option name of Question2Answer.
	 * @param string $page   Its admin page, a key of PAGES.
	 * @return array{0: string, 1: string}|null
	 */
	public static function target( string $option, string $page ): ?array {
		if ( isset( self::MAP[ $option ] ) ) {
			return self::MAP[ $option ];
		}

		return isset( self::SECTIONS[ $page ] ) ? array( 'field', self::SECTIONS[ $page ] . '.' . $option ) : null;
	}

	/**
	 * Returns the easyQ screen of a settings field.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field `section.key`.
	 * @return string
	 */
	public static function field_screen( string $field ): string {
		[ $section, $key ] = explode( '.', $field, 2 );
		if ( 'points' === $section ) {
			return 'user_titles' === $key ? 'titles' : 'points';
		}

		return 'settings-' . $section;
	}

	/**
	 * Returns the admin page of each option of Question2Answer that an admin page shows,
	 * in the order of OPTIONS.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Option name => key of PAGES.
	 */
	public static function option_pages(): array {
		$pages = array();
		foreach ( self::OPTIONS as $page => $options ) {
			foreach ( $options as $option ) {
				$pages[ $option ] = $page;
			}
		}

		return $pages;
	}

	/**
	 * Adds the help tab to the current screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $screen Key of screens().
	 */
	public static function add_help_tab( string $screen ): void {
		get_current_screen()?->add_help_tab(
			array(
				'id'       => self::TAB,
				'title'    => __( 'Coming from Question2Answer', 'easyq' ),
				'content'  => self::content( $screen ),
				'priority' => 20,
			)
		);
	}

	/**
	 * Returns the content of the help tab of a screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $screen Key of screens().
	 * @return string
	 */
	public static function content( string $screen ): string {
		$names   = self::page_names();
		$screens = self::screens();
		$here    = array_keys( array_filter( self::PAGES, static fn ( array $page ): bool => $screen === $page[0] ) );

		$html = '';
		if ( 'dashboard' === $screen ) {
			$html .= '<p>' . esc_html__( 'Where the admin pages of Question2Answer are in WordPress:', 'easyq' ) . '</p><ul>';
			foreach ( self::PAGES as $page => [ $target, $place ] ) {
				$html .= self::item( $names[ $page ], '' !== $target ? $screens[ $target ] : self::places()[ $place ] );
			}
			$html .= '</ul>';
			// The pages without a screen of easyQ list their options here.
			$here = array_merge( $here, array_keys( array_filter( self::PAGES, static fn ( array $page ): bool => '' === $page[0] ) ) );
		} elseif ( array() !== $here ) {
			$html .= '<p>' . esc_html(
				sprintf(
					/* translators: %s: list of admin pages of Question2Answer. */
					__( 'The admin of Question2Answer had this here: %s.', 'easyq' ),
					wp_sprintf_l( '%l', array_map( static fn ( string $page ): string => $names[ $page ], $here ) )
				)
			) . '</p>';
		}

		$groups = array();
		foreach ( self::option_pages() as $option => $page ) {
			$target = self::target( $option, $page );
			if ( null === $target ) {
				// Not reachable: every option of OPTIONS has a target (Q2A_Guide_Test::test_every_option_of_question2answer_has_its_place_with_its_label()).
				continue;
			}
			$target_screen = 'field' === $target[0] ? self::field_screen( $target[1] ) : '';
			if ( in_array( $page, $here, true ) || $target_screen === $screen ) {
				$groups[ $page ][] = self::item( self::labels()[ $option ], self::where( $target, $screen ) );
			}
		}

		foreach ( $groups as $page => $items ) {
			$html .= '<p><strong>' . esc_html( $names[ $page ] ) . '</strong></p><ul>' . implode( '', $items ) . '</ul>';
		}

		if ( '' === $html ) {
			$html = '<p>' . esc_html__( 'Question2Answer had no admin page for this.', 'easyq' ) . '</p>';
		}

		return $html;
	}

	/**
	 * Returns one entry of the help tab.
	 *
	 * @since 1.0.0
	 *
	 * @param string $from What Question2Answer called it.
	 * @param string $to   Where it is now.
	 * @return string
	 */
	private static function item( string $from, string $to ): string {
		return '<li>' . sprintf(
			/* translators: 1: name in Question2Answer, 2: where it is now. */
			esc_html__( '%1$s → %2$s', 'easyq' ),
			'<strong>' . esc_html( $from ) . '</strong>',
			esc_html( $to )
		) . '</li>';
	}

	/**
	 * Returns where an option is now, as said on a screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array{0: string, 1: string} $target Kind and target.
	 * @param string                      $screen Key of the screen it is said on.
	 * @return string
	 */
	private static function where( array $target, string $screen ): string {
		[ $kind, $to ] = $target;
		if ( 'field' === $kind ) {
			[ $section, $key ] = explode( '.', $to, 2 );
			$field             = Fields::section( $section )[ $key ] ?? null;
			// The choice of search provider appears once a plugin adds another one.
			$label        = null === $field ? __( 'Search with, once a plugin adds another search provider', 'easyq' ) : ( $field['short'] ?? $field['label'] );
			$field_screen = self::field_screen( $to );

			/* translators: 1: a heading, such as the type of a post or a screen of easyQ, 2: what it heads, such as the start of the text of the post or the name of a setting there. */
			return $field_screen === $screen ? $label : sprintf( __( '%1$s: %2$s', 'easyq' ), self::screens()[ $field_screen ], $label );
		}
		if ( 'block' === $kind ) {
			[ $block, , $setting ] = explode( '.', $to );
			$type                  = \WP_Block_Type_Registry::get_instance()->get_registered( $block );

			/* translators: 1: name of a block, 2: name of its setting. */
			return sprintf( __( 'Block “%1$s” in Appearance → Editor: %2$s', 'easyq' ), null === $type ? $block : $type->title, self::block_settings()[ $setting ] );
		}

		return 'wp' === $kind ? self::places()[ $to ] : self::reasons()[ $to ];
	}
}
