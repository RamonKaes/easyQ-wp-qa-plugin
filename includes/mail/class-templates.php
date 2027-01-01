<?php
/**
 * Email templates.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Mail;

use EasyQ\Capabilities;
use EasyQ\Frontend\Routes;
use EasyQ\Util\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the texts of the emails: the defaults, taken from the Question2Answer language
 * file `qa-lang-emails.php`, and the texts edited by the site owner.
 *
 * Placeholders use the format of core's own emails, e.g. `###SITENAME###`. The defaults
 * are translated when they are read, so read them in the language of the recipient.
 * Edited texts win; on multilingual sites they go through the string translation hooks.
 * They are stored as typed and escaped where they are shown, as the emails are plain text.
 *
 * @since 1.0.0
 */
final class Templates {

	/**
	 * Option with the edited templates; also the settings group of the form.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const OPTION = 'easyq_email_templates';

	/**
	 * Placeholders of every email.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const COMMON = array( '###SITENAME###', '###SITEURL###', '###USERNAME###', '###EMAIL###' );

	/**
	 * Further placeholders per template.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string[]>
	 */
	private const PLACEHOLDERS = array(
		'a_commented'     => array( '###AUTHOR###', '###COMMENT###', '###CONTEXT###', '###URL###' ),
		'a_followed'      => array( '###AUTHOR###', '###QUESTION_TITLE###', '###ANSWER###', '###URL###' ),
		'a_selected'      => array( '###AUTHOR###', '###ANSWER###', '###QUESTION_TITLE###', '###URL###' ),
		'c_commented'     => array( '###AUTHOR###', '###COMMENT###', '###CONTEXT###', '###URL###' ),
		'flagged'         => array( '###AUTHOR###', '###FLAGS###', '###POST###', '###URL###', '###ADMIN_URL###' ),
		'hidden'          => array( '###POST###', '###REASON###', '###URL###' ),
		'moderate'        => array( '###AUTHOR###', '###POST###', '###URL###', '###ADMIN_URL###' ),
		'private_message' => array( '###AUTHOR###', '###MESSAGE###', '###URL###' ),
		'q_answered'      => array( '###AUTHOR###', '###ANSWER###', '###QUESTION_TITLE###', '###URL###' ),
		'q_commented'     => array( '###AUTHOR###', '###COMMENT###', '###CONTEXT###', '###URL###' ),
		'q_posted'        => array( '###AUTHOR###', '###QUESTION_TITLE###', '###QUESTION###', '###URL###' ),
		'rejected'        => array( '###POST###', '###REASON###', '###URL###' ),
		'remoderate'      => array( '###AUTHOR###', '###POST###', '###URL###', '###ADMIN_URL###' ),
		'u_approved'      => array( '###URL###' ),
		'wall_post'       => array( '###AUTHOR###', '###MESSAGE###', '###URL###' ),
	);

	/**
	 * Registers the edited templates as a setting.
	 *
	 * @since 1.0.0
	 */
	public static function register_setting(): void {
		$template = array(
			'type'       => 'object',
			'properties' => array(
				'subject' => array( 'type' => 'string' ),
				'body'    => array( 'type' => 'string' ),
			),
		);

		register_setting(
			self::OPTION,
			self::OPTION,
			array(
				'type'              => 'object',
				'label'             => __( 'Email templates', 'easyq' ),
				'description'       => __( 'Edited texts of the emails, keyed by template.', 'easyq' ),
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'       => 'object',
						'properties' => array_fill_keys( array_keys( self::defaults() ), $template ),
					),
				),
			)
		);

		add_filter( 'option_page_capability_' . self::OPTION, array( self::class, 'capability' ) );
	}

	/**
	 * Returns the capability to save the templates: users who manage easyQ, without managing the whole site.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function capability(): string {
		return Capabilities::MANAGE;
	}

	/**
	 * Sanitizes a change of the templates and merges it into the stored ones, as the form sends one template.
	 *
	 * A template of null, or equal to the default, is removed, so that the default applies.
	 *
	 * Subject and text are stored as typed, as easyQ stores other text users type (F-262), and
	 * escaped on output; the emails are plain text (`Mailer::headers()`), so a `<` or a tag is
	 * text in them. `sanitize_text_field()` and `sanitize_textarea_field()` would store a lone
	 * `<` as `&lt;` and remove every `<word>` and `%xx` (`_sanitize_text_fields()`); of their
	 * steps `Text::plain_text()` and `Text::plain_lines()` keep the others: valid UTF-8, no
	 * control characters, a subject of one line, trimmed.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Templates to change, keyed by name.
	 * @return array<string, array{subject: string, body: string}>
	 */
	public static function sanitize( mixed $input ): array {
		$stored = self::stored();
		if ( ! is_array( $input ) ) {
			return $stored;
		}

		$defaults = self::defaults();
		foreach ( array_intersect_key( $input, $defaults ) as $name => $template ) {
			if ( null === $template ) {
				unset( $stored[ $name ] );
				continue;
			}

			$subject = is_array( $template ) && is_string( $template['subject'] ?? null ) ? Text::plain_text( $template['subject'] ) : '';
			$body    = is_array( $template ) && is_string( $template['body'] ?? null ) ? Text::plain_lines( $template['body'] ) : '';
			if ( '' === $subject || '' === $body ) {
				self::settings_error( 'empty', __( 'An email needs a subject and a text. The template was not changed.', 'easyq' ), 'error' );
				continue;
			}

			$unknown = array_diff( self::placeholders_in( $subject . ' ' . $body ), self::placeholders( $name ) );
			if ( array() !== $unknown ) {
				/* translators: %s: placeholders, e.g. ###AUTHOR###. */
				self::settings_error( 'unknown', sprintf( __( 'The text was saved, but this template has no such placeholders, so they stay as they are in the email: %s', 'easyq' ), implode( ', ', $unknown ) ), 'warning' );
			}

			if ( $subject === $defaults[ $name ]['subject'] && $body === $defaults[ $name ]['body'] ) {
				unset( $stored[ $name ] );
				continue;
			}

			$stored[ $name ] = array(
				'subject' => $subject,
				'body'    => $body,
			);

			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The public hook of WPML, also handled by Polylang.
			do_action( 'wpml_register_single_string', 'easyq', "email_{$name}_subject", $subject );
			do_action( 'wpml_register_single_string', 'easyq', "email_{$name}_body", $body );
			// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}

		return $stored;
	}

	/**
	 * Returns the subject and body of a template.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Template name.
	 * @return array{subject: string, body: string}|null The template, or null if there is none with this name.
	 */
	public static function get( string $name ): ?array {
		$stored = self::stored()[ $name ] ?? null;
		if ( null === $stored ) {
			return self::defaults()[ $name ] ?? null;
		}

		return array(
			'subject' => self::translated( $stored['subject'], "email_{$name}_subject" ),
			'body'    => self::translated( $stored['body'], "email_{$name}_body" ),
		);
	}

	/**
	 * Whether a template has been edited.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Template name.
	 * @return bool
	 */
	public static function is_edited( string $name ): bool {
		return isset( self::stored()[ $name ] );
	}

	/**
	 * Saves a template.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name    Template name.
	 * @param string $subject Subject.
	 * @param string $body    Text.
	 * @return bool Whether the template has this text now; false if subject or text are empty.
	 */
	public static function save( string $name, string $subject, string $body ): bool {
		$before = self::get( $name );
		update_option(
			self::OPTION,
			array(
				$name => array(
					'subject' => $subject,
					'body'    => $body,
				),
			),
			false
		);

		return '' !== Text::plain_text( $subject ) && '' !== Text::plain_lines( $body ) && null !== $before;
	}

	/**
	 * Goes back to the default of a template.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Template name.
	 */
	public static function reset( string $name ): void {
		update_option( self::OPTION, array( $name => null ), false );
	}

	/**
	 * Returns the name of each template and who gets it.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{label: string, audience: string}>
	 */
	public static function info(): array {
		$author = __( 'Author of the post', 'easyq' );
		$owner  = __( 'Site owner', 'easyq' );
		$user   = __( 'The user', 'easyq' );

		$own = array(
			'q_answered'      => array(
				'label'    => __( 'Question answered', 'easyq' ),
				'audience' => $author,
			),
			'q_commented'     => array(
				'label'    => __( 'Comment on a question', 'easyq' ),
				'audience' => $author,
			),
			'a_commented'     => array(
				'label'    => __( 'Comment on an answer', 'easyq' ),
				'audience' => $author,
			),
			'c_commented'     => array(
				'label'    => __( 'Comment after a comment', 'easyq' ),
				'audience' => $author,
			),
			'a_selected'      => array(
				'label'    => __( 'Answer selected as the best', 'easyq' ),
				'audience' => $author,
			),
			'a_followed'      => array(
				'label'    => __( 'Related question to an answer', 'easyq' ),
				'audience' => $author,
			),
			'hidden'          => array(
				'label'    => __( 'Post hidden by a moderator', 'easyq' ),
				'audience' => $author,
			),
			'rejected'        => array(
				'label'    => __( 'Post rejected by a moderator', 'easyq' ),
				'audience' => $author,
			),
			'q_posted'        => array(
				'label'    => __( 'New question', 'easyq' ),
				'audience' => $owner,
			),
			'moderate'        => array(
				'label'    => __( 'Post waits for approval', 'easyq' ),
				'audience' => $owner,
			),
			'remoderate'      => array(
				'label'    => __( 'Edited post waits for approval', 'easyq' ),
				'audience' => $owner,
			),
			'flagged'         => array(
				'label'    => __( 'Flagged post', 'easyq' ),
				'audience' => $owner,
			),
			'private_message' => array(
				'label'    => __( 'Private message', 'easyq' ),
				'audience' => $user,
			),
			'wall_post'       => array(
				'label'    => __( 'Post on the wall', 'easyq' ),
				'audience' => $user,
			),
			'u_approved'      => array(
				'label'    => __( 'User approved', 'easyq' ),
				'audience' => $user,
			),
		);

		return $own + array_map(
			static fn ( array $template ): array => array(
				'label'    => $template['label'],
				'audience' => $template['audience'],
			),
			self::added()
		);
	}

	/**
	 * Returns the placeholders a template can use.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Template name.
	 * @return string[]
	 */
	public static function placeholders( string $name ): array {
		return array_merge( self::PLACEHOLDERS[ $name ] ?? array_keys( self::added()[ $name ]['placeholders'] ?? array() ), self::COMMON );
	}

	/**
	 * Returns what each placeholder stands for.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function placeholder_descriptions(): array {
		$own = array(
			'###SITENAME###'       => __( 'Name of the site', 'easyq' ),
			'###SITEURL###'        => __( 'Address of the questions and answers', 'easyq' ),
			'###USERNAME###'       => __( 'Name of the recipient', 'easyq' ),
			'###EMAIL###'          => __( 'Email address of the recipient', 'easyq' ),
			'###AUTHOR###'         => __( 'Who wrote the post or selected the answer', 'easyq' ),
			'###QUESTION_TITLE###' => __( 'Title of the question', 'easyq' ),
			'###QUESTION###'       => __( 'Text of the question', 'easyq' ),
			'###ANSWER###'         => __( 'Text of the answer', 'easyq' ),
			'###COMMENT###'        => __( 'Text of the comment', 'easyq' ),
			'###CONTEXT###'        => __( 'Title of the question or text of the answer the comment is on', 'easyq' ),
			'###POST###'           => __( 'Title and text of the post', 'easyq' ),
			'###FLAGS###'          => __( 'Number of flags', 'easyq' ),
			'###REASON###'         => __( 'Reason the moderator gave for hiding or rejecting the post', 'easyq' ),
			'###URL###'            => __( 'Address of the post or the profile', 'easyq' ),
			'###ADMIN_URL###'      => __( 'Address of the screen to review it', 'easyq' ),
			'###MESSAGE###'        => __( 'Text of the message or wall post', 'easyq' ),
		);

		// Those of the templates of other plugins; a placeholder of easyQ keeps its meaning.
		foreach ( self::added() as $template ) {
			$own += $template['placeholders'];
		}

		return $own;
	}

	/**
	 * Returns sample values of the placeholders, for the preview and the test email.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function samples(): array {
		$own = array(
			'###AUTHOR###'         => __( 'Alex Example', 'easyq' ),
			'###QUESTION_TITLE###' => __( 'How do I build a block theme?', 'easyq' ),
			'###QUESTION###'       => __( 'I want to create my own block theme. Where do I start?', 'easyq' ),
			'###ANSWER###'         => __( 'Start with the theme.json file and a templates folder.', 'easyq' ),
			'###COMMENT###'        => __( 'Thanks, that helps a lot.', 'easyq' ),
			'###CONTEXT###'        => __( 'Start with the theme.json file and a templates folder.', 'easyq' ),
			'###POST###'           => __( 'How do I build a block theme?', 'easyq' ),
			'###MESSAGE###'        => __( 'Hello! Could you help me with my block theme?', 'easyq' ),
			'###REASON###'         => __( 'The post advertises a product.', 'easyq' ),
			/* translators: %s: number of flags. */
			'###FLAGS###'          => sprintf( _n( '%s flag', '%s flags', 2, 'easyq' ), number_format_i18n( 2 ) ),
			'###URL###'            => Routes::url( 'home' ),
			'###ADMIN_URL###'      => admin_url(),
		);

		// A placeholder of another plugin shows what it stands for.
		foreach ( self::added() as $template ) {
			$own += $template['placeholders'];
		}

		return $own;
	}

	/**
	 * Returns the edited templates.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{subject: string, body: string}>
	 */
	private static function stored(): array {
		$stored = get_option( self::OPTION, array() );
		$valid  = array();
		foreach ( is_array( $stored ) ? $stored : array() as $name => $template ) {
			if ( is_string( $name ) && is_array( $template ) && is_string( $template['subject'] ?? null ) && is_string( $template['body'] ?? null ) ) {
				$valid[ $name ] = array(
					'subject' => $template['subject'],
					'body'    => $template['body'],
				);
			}
		}

		return $valid;
	}

	/**
	 * Returns an edited text in the current language, on sites with a string translation plugin.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @param string $key  Key of the string.
	 * @return string
	 */
	private static function translated( string $text, string $key ): string {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The public hook of WPML, also handled by Polylang.
		$translated = apply_filters( 'wpml_translate_single_string', $text, 'easyq', $key );

		return is_string( $translated ) ? $translated : $text;
	}

	/**
	 * Returns the placeholders in a text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function placeholders_in( string $text ): array {
		preg_match_all( '/###[A-Z_]+###/', $text, $matches );

		return array_values( array_unique( $matches[0] ) );
	}

	/**
	 * Adds a message for the settings form; outside the admin area, as for core's settings, there is none.
	 *
	 * Core sanitizes twice when an option is first saved, as `update_option()` calls `add_option()`,
	 * so a message is only added once.
	 *
	 * @since 1.0.0
	 *
	 * @param string $code    Message code.
	 * @param string $message Message.
	 * @param string $type    Message type.
	 */
	private static function settings_error( string $code, string $message, string $type ): void {
		if ( ! function_exists( 'add_settings_error' ) ) {
			return;
		}

		foreach ( get_settings_errors( self::OPTION ) as $error ) {
			if ( $code === $error['code'] && $message === $error['message'] ) {
				return;
			}
		}

		add_settings_error( self::OPTION, $code, $message, $type );
	}

	/**
	 * Returns the templates.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{subject: string, body: string}>
	 */
	public static function defaults(): array {
		$own = array(
			'a_commented'     => array(
				'subject' => __( 'Your ###SITENAME### answer has a new comment', 'easyq' ),
				'body'    => __( "Your answer on ###SITENAME### has a new comment by ###AUTHOR###:\n\n###COMMENT###\n\nYour answer was:\n\n###CONTEXT###\n\nYou may respond by adding your own comment:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'a_followed'      => array(
				'subject' => __( 'Your ###SITENAME### answer has a related question', 'easyq' ),
				'body'    => __( "Your answer on ###SITENAME### has a new related question by ###AUTHOR###:\n\n###QUESTION_TITLE###\n\nYour answer was:\n\n###ANSWER###\n\nClick below to answer the new question:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'a_selected'      => array(
				'subject' => __( 'Your ###SITENAME### answer has been selected!', 'easyq' ),
				'body'    => __( "Congratulations! Your answer on ###SITENAME### has been selected as the best by ###AUTHOR###:\n\n###ANSWER###\n\nThe question was:\n\n###QUESTION_TITLE###\n\nClick below to see your answer:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'c_commented'     => array(
				'subject' => __( 'Your ###SITENAME### comment has been added to', 'easyq' ),
				'body'    => __( "A new comment by ###AUTHOR### has been added after your comment on ###SITENAME###:\n\n###COMMENT###\n\nThe discussion is following:\n\n###CONTEXT###\n\nYou may respond by adding another comment:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'flagged'         => array(
				'subject' => __( '###SITENAME### has a flagged post', 'easyq' ),
				'body'    => __( "A post by ###AUTHOR### has received ###FLAGS###:\n\n###POST###\n\nClick below to see the post:\n\n###URL###\n\nClick below to review all flagged posts:\n\n###ADMIN_URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'hidden'          => array(
				'subject' => __( 'Your ###SITENAME### post has been hidden', 'easyq' ),
				'body'    => __( "A moderator has hidden your post on ###SITENAME###, so that others no longer see it:\n\n###POST###\n\nThe reason:\n\n###REASON###\n\nYou can still see your post here:\n\n###URL###\n\nIf you think this is a mistake, please contact the site owner.\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'moderate'        => array(
				'subject' => __( '###SITENAME### moderation', 'easyq' ),
				'body'    => __( "A post by ###AUTHOR### requires your approval:\n\n###POST###\n\nClick below to approve or reject the post:\n\n###URL###\n\nClick below to review all queued posts:\n\n###ADMIN_URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'private_message' => array(
				'subject' => __( 'Message from ###AUTHOR### on ###SITENAME###', 'easyq' ),
				'body'    => __( "You have been sent a private message by ###AUTHOR### on ###SITENAME###:\n\n###MESSAGE###\n\nClick below to reply or to see the profile of ###AUTHOR###:\n\n###URL###\n\nThank you,\n\n###SITENAME###\n\n\nTo block private messages, visit your account page.", 'easyq' ),
			),
			'q_answered'      => array(
				'subject' => __( 'Your ###SITENAME### question was answered', 'easyq' ),
				'body'    => __( "Your question on ###SITENAME### has been answered by ###AUTHOR###:\n\n###ANSWER###\n\nYour question was:\n\n###QUESTION_TITLE###\n\nIf you like this answer, you may select it as the best:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'q_commented'     => array(
				'subject' => __( 'Your ###SITENAME### question has a new comment', 'easyq' ),
				'body'    => __( "Your question on ###SITENAME### has a new comment by ###AUTHOR###:\n\n###COMMENT###\n\nYour question was:\n\n###CONTEXT###\n\nYou may respond by adding your own comment:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'q_posted'        => array(
				'subject' => __( '###SITENAME### has a new question', 'easyq' ),
				'body'    => __( "A new question has been asked by ###AUTHOR###:\n\n###QUESTION_TITLE###\n\n###QUESTION###\n\nClick below to see the question:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'rejected'        => array(
				'subject' => __( 'Your ###SITENAME### post was not approved', 'easyq' ),
				'body'    => __( "A moderator has reviewed your post on ###SITENAME### and did not approve it, so others do not see it:\n\n###POST###\n\nThe reason:\n\n###REASON###\n\nYou can still see your post here:\n\n###URL###\n\nIf you think this is a mistake, please contact the site owner.\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'remoderate'      => array(
				'subject' => __( '###SITENAME### moderation', 'easyq' ),
				'body'    => __( "An edited post by ###AUTHOR### requires your reapproval:\n\n###POST###\n\nClick below to approve or hide the edited post:\n\n###URL###\n\nClick below to review all queued posts:\n\n###ADMIN_URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'u_approved'      => array(
				'subject' => __( 'Your ###SITENAME### user has been approved', 'easyq' ),
				'body'    => __( "You can see your new user profile here:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
			'wall_post'       => array(
				'subject' => __( 'Post on your ###SITENAME### wall', 'easyq' ),
				'body'    => __( "###AUTHOR### has posted on your user wall at ###SITENAME###:\n\n###MESSAGE###\n\nYou may respond to the post here:\n\n###URL###\n\nThank you,\n\n###SITENAME###", 'easyq' ),
			),
		);

		return $own + array_map(
			static fn ( array $template ): array => array(
				'subject' => $template['subject'],
				'body'    => $template['body'],
			),
			self::added()
		);
	}

	/**
	 * Returns the templates other plugins add, so that their emails are edited on the screen of
	 * the templates, sent in the language of the recipient and stopped by the same filters as
	 * those of easyQ. An incomplete entry is left out, and a template of easyQ keeps its own
	 * texts whatever is added under its name.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, array{subject: string, body: string, label: string, audience: string, placeholders: array<string, string>}>
	 */
	private static function added(): array {
		/**
		 * Filters the email templates of other plugins.
		 *
		 * Each entry is keyed by the name of the template (lowercase letters, digits and
		 * underscores, 40 characters at most) and holds `subject` and `body` (the default
		 * texts, translated by the plugin), `label` (the name on the screen of the templates),
		 * `audience` (who gets it, optional) and `placeholders` (what each `###PLACEHOLDER###`
		 * of its own stands for, keyed by the placeholder, optional). The plugin sends the
		 * email with `send()` of `EasyQ\Mail\Mailer`.
		 *
		 * @since 1.1.0
		 *
		 * @param array<string, array<string, mixed>> $templates Templates keyed by name; empty unless a callback adds one.
		 */
		$added = apply_filters( 'easyq_email_templates', array() );
		$valid = array();
		foreach ( is_array( $added ) ? $added : array() as $name => $template ) {
			if ( ! is_string( $name ) || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $name ) || ! is_array( $template ) ) {
				continue;
			}

			$subject = $template['subject'] ?? null;
			$body    = $template['body'] ?? null;
			$label   = $template['label'] ?? null;
			if ( ! is_string( $subject ) || '' === trim( $subject ) || ! is_string( $body ) || '' === trim( $body ) || ! is_string( $label ) || '' === trim( $label ) ) {
				continue;
			}

			$placeholders = array();
			foreach ( is_array( $template['placeholders'] ?? null ) ? $template['placeholders'] : array() as $placeholder => $description ) {
				if ( is_string( $placeholder ) && is_string( $description ) && 1 === preg_match( '/^###[A-Z][A-Z0-9_]*###$/', $placeholder ) ) {
					$placeholders[ $placeholder ] = $description;
				}
			}

			$valid[ $name ] = array(
				'subject'      => $subject,
				'body'         => $body,
				'label'        => $label,
				'audience'     => is_string( $template['audience'] ?? null ) ? $template['audience'] : '',
				'placeholders' => $placeholders,
			);
		}

		return $valid;
	}
}
