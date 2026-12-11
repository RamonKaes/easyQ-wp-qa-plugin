<?php
/**
 * Rendering of form blocks.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Blocks\Render;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Render;
use EasyQ\Frontend\Flash;
use EasyQ\Frontend\Form_Handler;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\URLs;
use EasyQ\Mail\Notifications;
use EasyQ\Mail\Unsubscribe;
use EasyQ\Messages\Messages;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Posts\Content_Renderer;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\REST\Post_Input;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Avatars;
use EasyQ\Users\User_Fields;
use EasyQ\Util\Number;
use EasyQ\Util\Text;
use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the forms to ask, answer, comment, edit, close and search.
 *
 * The forms are plain HTML forms that work without JavaScript; they use core
 * class names so the theme styles them.
 *
 * @since 1.0.0
 */
final class Forms {

	/**
	 * Forms that show their errors themselves, next to the fields.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const INLINE_NOTICES = array( 'ask', 'answer', 'comment', 'edit', 'account', 'wall', 'message', 'feedback', 'unsubscribe', 'newsletter_confirm' );

	/**
	 * Forms on the question page that are sent in the background and update the page in place.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const IN_PLACE = array( 'answer', 'comment' );

	/**
	 * Class of the comment form block, whose styles and theme styles the forms take on.
	 *
	 * Themes style fields only inside core blocks; this class and the block's style
	 * handle in `block.json` give the forms the look of the theme's comment form.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const FORM_CLASS = 'wp-block-post-comments-form';

	/**
	 * Query variable that opens the close form of a question.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const CLOSE_VAR = 'easyq_close';

	/**
	 * Query variable that opens the edit form of a post.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const EDIT_VAR = 'easyq_edit';

	/**
	 * Query variable that opens the answer form of a question when it is not shown right away.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const ANSWER_VAR = 'easyq_answer';

	/**
	 * Query variable that opens the comment form of a question or answer, for the Reply buttons of comments.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const COMMENT_VAR = 'easyq_comment';

	/**
	 * Query variable that preselects a category on the ask form, as `cat` of Question2Answer
	 * (`qa-include/pages/ask.php`). Named as the field of the form and the parameter of the
	 * REST API: `cat` is a public query variable of core (`WP::$public_query_vars`).
	 *
	 * @since 1.0.2
	 *
	 * @var string
	 */
	public const CATEGORY_VAR = 'category';

	/**
	 * Renders the form to ask a question.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function ask_form(): string {
		$viewer = Block_Context::viewer();
		$reason = Services::permissions()->error( 'permit_post_q', $viewer );
		if ( null !== $reason ) {
			return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), self::permission_message( $reason ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Prefills the title from the ask box; cleaned as a title is stored (Text::plain_text()), escaped in field().
		$title = isset( $_GET['title'] ) && is_string( $_GET['title'] ) ? Text::plain_text( wp_unslash( $_GET['title'] ) ) : Flash::value( 'ask', 'title' );

		$checks = self::title_checks( $title );
		$fields = self::custom_text( 'ask' )
			. ( null === $checks
				? self::field( 'ask', 'title', __( 'Your question in one sentence', 'easyq' ), 'text', $title, array( 'required' => 'required' ) )
				// The field and the list below it are one region of the store, which the change of the title updates.
				: '<div data-wp-interactive="easyq">' . self::field(
					'ask',
					'title',
					__( 'Your question in one sentence', 'easyq' ),
					'text',
					$title,
					array(
						'required'           => 'required',
						'data-wp-on--change' => 'actions.checkTitle',
					)
				) . $checks['questions'] . '</div>' )
			. self::field( 'ask', 'content', __( 'More information for the question', 'easyq' ), 'textarea', Flash::value( 'ask', 'content' ) );

		if ( Post_Input::uses_extra_field() ) {
			$fields .= self::field( 'ask', 'extra', self::extra_label(), 'text', Flash::value( 'ask', 'extra' ) );
		}

		if ( Post_Input::uses_categories() && array() !== Services::categories()->all() ) {
			// A category in the address is selected until the form was sent, as `ask?cat=` of Question2Answer.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preselects a category.
			$asked    = Number::id( isset( $_GET[ self::CATEGORY_VAR ] ) && is_string( $_GET[ self::CATEGORY_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::CATEGORY_VAR ] ) ) : null );
			$selected = Flash::kept( 'ask', 'category' ) ?? ( $asked > 0 && null !== Services::categories()->find( $asked ) ? (string) $asked : '' );
			$fields  .= self::category_field( $selected );
		}

		if ( Post_Input::uses_tags() ) {
			$hint    = Options::get_bool( 'posting', 'tag_separator_comma' ) ? __( 'Separate tags with commas.', 'easyq' ) : __( 'Separate tags with spaces; use hyphens to combine words.', 'easyq' );
			$fields .= self::tag_field( 'ask', Flash::value( 'ask', 'tags' ), $hint ) . ( $checks['tags'] ?? '' );
		}

		$fields .= self::author_fields( 'ask', __( 'Email me if my question is answered or commented on', 'easyq' ) )
			. self::added_fields( 'question', 0 );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The answer a new question follows on from.
		$follow = Number::id( isset( $_GET['follow'] ) && is_string( $_GET['follow'] ) ? sanitize_text_field( wp_unslash( $_GET['follow'] ) ) : null );

		return self::form( 'ask', 0, $fields, __( 'Ask the question', 'easyq' ), $follow > 0 ? array( 'follow' => $follow ) : array() );
	}

	/**
	 * Returns what the ask form shows for its title: the questions that may be the same, below
	 * the title, and example tags, below the tag field, as the ask page of Question2Answer
	 * (`qa-include/pages/ask.php`, `qa-include/ajax/asktitle.php`).
	 *
	 * The server fills both for the title the page starts with (from the ask box, or after a
	 * failed submission), where Question2Answer asks on load; src/view asks again through
	 * `GET /questions/similar` when the title changes.
	 *
	 * @since 1.0.2
	 *
	 * @param string $title Title the form starts with.
	 * @return array{questions: string, tags: string}|null The two regions, or null if both checks are off.
	 */
	private static function title_checks( string $title ): ?array {
		$check    = Options::get_bool( 'posting', 'do_ask_check_qs' );
		$examples = Post_Input::uses_tags() && Options::get_bool( 'posting', 'do_example_tags' );
		if ( ! $check && ! $examples ) {
			return null;
		}

		$similar   = Services::search()->similar( $title, Block_Context::viewer()->user_id );
		$renderer  = Services::content_renderer();
		$questions = array_map(
			static fn ( Post $question ): array => array(
				'link'  => URLs::question( $question ),
				'title' => $renderer->text( (string) $question->title ),
			),
			$similar['questions']
		);
		Render::rest_state();
		wp_interactivity_state(
			'easyq',
			array(
				'similarQuestions' => $questions,
				'hasSimilar'       => array() !== $questions,
				'exampleTags'      => $similar['tags'],
				'hasExampleTags'   => array() !== $similar['tags'],
				'similarFound'     => __( 'Questions that may be the same were found below the title.', 'easyq' ),
			)
		);

		// The links open a new tab, as in Question2Answer (`qa_html_theme_base::q_ask_similar()` in qa-theme-base.php), so that what was typed stays.
		$list = ! $check ? '' : sprintf(
			'<div data-wp-bind--hidden="!state.hasSimilar"%s><p>%s</p><ul><template data-wp-each="state.similarQuestions" data-wp-each-key="context.item.link"><li><a data-wp-bind--href="context.item.link" target="_blank"><span data-wp-text="context.item.title"></span><span class="screen-reader-text"> %s</span></a></li></template></ul></div>',
			array() === $questions ? ' hidden' : '',
			esc_html__( 'Before proceeding, please check that your question was not asked already:', 'easyq' ),
			esc_html__( '(opens in a new tab)', 'easyq' )
		);

		$label = Render::unique_id( 'easyq-ask-example-tags' );
		$tags  = ! $examples ? '' : sprintf(
			'<div data-wp-interactive="easyq" %s role="group" aria-labelledby="%s" data-wp-bind--hidden="!state.hasExampleTags"%s><p id="%s">%s</p>%s</div>',
			wp_interactivity_data_wp_context( array( 'comma' => Options::get_bool( 'posting', 'tag_separator_comma' ) ) ),
			esc_attr( $label ),
			array() === $similar['tags'] ? ' hidden' : '',
			esc_attr( $label ),
			esc_html__( 'Example tags:', 'easyq' ),
			// The button of the template carries a text, as core's Button block renders none without
			// (`render_block_core_button()`); each tag replaces it.
			Render::buttons(
				'<template data-wp-each="state.exampleTags">' . Render::outline_button(
					'<div class="wp-block-button is-style-outline"><button type="button" class="wp-block-button__link wp-element-button" data-wp-on--click="actions.addExampleTag" data-wp-text="context.item">&hellip;</button></div>'
				) . '</template>'
			)
		);

		return array(
			'questions' => $list,
			'tags'      => $tags,
		);
	}

	/**
	 * Renders the form for users to edit their Q&A profile.
	 *
	 * Email address, password and name are edited in the WordPress profile.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function account(): string {
		$viewer = Block_Context::viewer();
		if ( null === $viewer->user_id ) {
			return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), self::permission_message( 'login' ) );
		}

		$fields = '';
		foreach ( Services::user_fields()->all() as $field ) {
			$name  = Form_Handler::PROFILE_FIELD_PREFIX . $field->name;
			$value = '' === Flash::value( 'account', $name ) ? Services::user_fields()->value( $viewer->user_id, $field ) : Flash::value( 'account', $name );
			$type  = match ( true ) {
				$field->is_multi_line() => 'textarea',
				$field->is_link()       => 'url',
				default                 => 'text',
			};

			$fields .= self::field( 'account', $name, $field->display_label(), $type, $value, array( 'maxlength' => (string) User_Fields::MAX_VALUE_LENGTH ) );
		}

		if ( Options::get_bool( 'users', 'avatar_allow_upload' ) ) {
			// Until the email address is confirmed, the form says so instead, as Question2Answer hides the upload.
			$fields .= Avatars::needs_confirmation( $viewer->user_id )
				? sprintf( '<p>%s</p>', esc_html__( 'You can upload a profile picture once you have confirmed your email address.', 'easyq' ) )
				: self::avatar_fields( $viewer->user_id );
		}

		$fields .= sprintf(
			'<input type="hidden" name="notifications" value="0" /><p><label><input type="checkbox" name="notifications" value="1"%s /> %s</label></p>',
			checked( Notifications::enabled( $viewer->user_id ), true, false ),
			esc_html__( 'Send me the emails I asked for about my posts', 'easyq' )
		);

		if ( Options::get_bool( 'newsletter', 'mailing_enabled' ) ) {
			$state   = Newsletter::state( $viewer->user_id );
			$fields .= sprintf(
				'<input type="hidden" name="newsletter" value="0" /><p><label><input type="checkbox" name="newsletter" value="1"%s /> %s</label>%s</p>',
				checked( '' !== $state, true, false ),
				esc_html__( 'Send me the newsletter', 'easyq' ),
				'pending' === $state ? ' ' . esc_html__( '(waiting for your confirmation by email)', 'easyq' ) : ''
			);
		}
		if ( Options::get_bool( 'users', 'allow_private_messages' ) ) {
			$fields .= sprintf(
				'<input type="hidden" name="messages" value="0" /><p><label><input type="checkbox" name="messages" value="1"%s /> %s</label></p>',
				checked( Messages::accepts_messages( $viewer->user_id ), true, false ),
				esc_html__( 'Allow other users to send me private messages', 'easyq' )
			);
		}
		if ( Options::get_bool( 'users', 'allow_user_walls' ) ) {
			$fields .= sprintf(
				'<input type="hidden" name="wall" value="0" /><p><label><input type="checkbox" name="wall" value="1"%s /> %s</label></p>',
				checked( Messages::accepts_wall_posts( $viewer->user_id ), true, false ),
				esc_html__( 'Allow other users to post on my wall', 'easyq' )
			);
		}

		$fields .= sprintf(
			'<p><a href="%s">%s</a></p>',
			esc_url( get_edit_profile_url( $viewer->user_id ) ),
			esc_html__( 'Change your name, email address or password', 'easyq' )
		);

		return self::form( 'account', 0, $fields, __( 'Save profile', 'easyq' ), array() );
	}

	/**
	 * Renders the feedback form, as `pages/feedback.php`.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function feedback_form(): string {
		$viewer = Block_Context::viewer();
		$reason = Services::feedback()->error( $viewer );
		if ( 'off' === $reason ) {
			return '';
		}
		if ( null !== $reason ) {
			return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), self::permission_message( $reason ) );
		}

		$user     = null === $viewer->user_id ? false : get_userdata( $viewer->user_id );
		$value    = static fn ( string $field, string $fallback ): string => '' === Flash::value( 'feedback', $field ) ? $fallback : Flash::value( 'feedback', $field );
		$previous = wp_get_referer();

		$fields = self::field(
			'feedback',
			'message',
			/* translators: %s: site name. */
			sprintf( __( 'Your feedback or suggestion for %s', 'easyq' ), get_bloginfo( 'name' ) ),
			'textarea',
			Flash::value( 'feedback', 'message' ),
			array(
				'rows'     => '8',
				'required' => 'required',
			)
		);
		$fields .= self::field( 'feedback', 'easyq_author', __( 'Your name (optional)', 'easyq' ), 'text', $value( 'easyq_author', false === $user ? '' : $user->display_name ), array( 'autocomplete' => 'name' ) );
		$fields .= self::field( 'feedback', 'email', __( 'Your email address (optional)', 'easyq' ), 'email', $value( 'email', false === $user ? '' : $user->user_email ), array( 'autocomplete' => 'email' ), Options::get_string( 'emails', 'email_privacy' ) );
		$fields .= self::added_fields( 'feedback', 0 );

		return self::form( 'feedback', 0, $fields, __( 'Send feedback', 'easyq' ), array( 'previous' => false === $previous ? '' : $previous ) );
	}

	/**
	 * Renders the form to stop the emails about a post, opened from a link in such an email.
	 *
	 * Opening the page changes nothing, as mail programs and scanners open links in emails.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function unsubscribe(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The token or key in the address is checked instead.
		$newsletter = isset( $_GET['newsletter'] ) && is_string( $_GET['newsletter'] ) ? sanitize_key( $_GET['newsletter'] ) : '';
		$user       = Number::id( isset( $_GET['user'] ) && is_string( $_GET['user'] ) ? sanitize_text_field( wp_unslash( $_GET['user'] ) ) : null );
		$secret     = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ( isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Opening the page changes nothing, as mail programs and scanners open links in emails.
		if ( 'confirm' === $newsletter ) {
			return self::form(
				'newsletter_confirm',
				0,
				sprintf( '<p>%s</p>', esc_html__( 'Do you want to get the newsletter?', 'easyq' ) ),
				__( 'Confirm the newsletter', 'easyq' ),
				array(
					'user' => $user,
					'key'  => $secret,
				)
			);
		}
		if ( 'stop' === $newsletter ) {
			if ( ! Newsletter::verify( $user, $secret ) ) {
				return sprintf( '<p %s>%s</p>', get_block_wrapper_attributes(), esc_html__( 'This link is not valid.', 'easyq' ) );
			}

			return self::form(
				'unsubscribe',
				0,
				sprintf( '<p>%s</p>', esc_html__( 'Do you want to stop the newsletter?', 'easyq' ) ),
				__( 'Stop the newsletter', 'easyq' ),
				array(
					'user'  => $user,
					'token' => $secret,
				)
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The token in the address is checked instead.
		$id    = Number::id( isset( $_GET['post'] ) && is_string( $_GET['post'] ) ? sanitize_text_field( wp_unslash( $_GET['post'] ) ) : null );
		$token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token in the address is checked below.
		$confirm = isset( $_GET['notify'] ) && 'confirm' === $_GET['notify'];
		if ( ! ( $confirm ? Unsubscribe::verify_confirm( Services::posts()->find( $id ), $token ) : Unsubscribe::verify( (int) $id, $token ) ) ) {
			return sprintf( '<p %s>%s</p>', get_block_wrapper_attributes(), esc_html__( 'This link is not valid.', 'easyq' ) );
		}

		if ( $confirm ) {
			return self::form(
				'unsubscribe',
				0,
				sprintf( '<p>%s</p>', esc_html__( 'Do you want emails about the answers and comments to this post?', 'easyq' ) ),
				__( 'Confirm the emails', 'easyq' ),
				array(
					'post'   => $id,
					'token'  => $token,
					'notify' => 'confirm',
				)
			);
		}

		return self::form(
			'unsubscribe',
			0,
			sprintf( '<p>%s</p>', esc_html__( 'Do you want to stop the emails about this post?', 'easyq' ) ),
			__( 'Stop the emails', 'easyq' ),
			array(
				'post'  => $id,
				'token' => $token,
			)
		);
	}

	/**
	 * Returns the avatar upload of the account form.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function avatar_fields( int $user_id ): string {
		$current = (string) get_avatar( $user_id, 96, '', __( 'Your current avatar', 'easyq' ) );
		$remove  = null === Avatars::attachment_id( $user_id ) ? '' : sprintf(
			'<p><label><input type="checkbox" name="remove_avatar" value="1" /> %s</label></p>',
			esc_html__( 'Remove the uploaded image and use the default avatar', 'easyq' )
		);

		return sprintf( '<p>%s</p>', $current )
			. self::field(
				'account',
				'avatar',
				__( 'Upload a new avatar', 'easyq' ),
				'file',
				'',
				array( 'accept' => implode( ',', array_values( Avatars::MIME_TYPES ) ) ),
				__( 'JPEG, PNG, GIF or WebP. The image is cropped to a square.', 'easyq' )
			)
			. $remove;
	}

	/**
	 * Tells whether the form of a failed submission is on the page to show its error and what
	 * was typed: the answer form while the question may be answered, the comment form while
	 * its post is shown and may be commented on. A tab that stayed open while the question was
	 * closed or the post hidden sends to a page without the form.
	 *
	 * @since 1.0.0
	 *
	 * @param array{form: string, target: int} $flash Message of the failed submission.
	 * @return bool
	 */
	public static function shows_its_error( array $flash ): bool {
		if ( ! in_array( $flash['form'], array( 'answer', 'comment' ), true ) ) {
			return true;
		}

		$post   = Services::posts()->find( $flash['target'] );
		$viewer = Block_Context::viewer();
		if ( null === $post || ! Services::permissions()->shows( $post, $viewer ) ) {
			return false;
		}

		return (bool) Services::permissions()->post_rules( $post, $viewer )[ 'answer' === $flash['form'] ? 'answer_button' : 'comment_button' ];
	}

	/**
	 * Renders the form to answer the question.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function answer_form( array $attributes, string $content, WP_Block $block ): string {
		$question = Block_Context::post( $block );
		if ( null === $question || Post::QUESTION !== $question->type ) {
			return '';
		}

		if ( ! Render::rules( $question )['answer_button'] ) {
			return '';
		}

		$reason = Services::permissions()->error( 'permit_post_a', Block_Context::viewer(), $question );
		$body   = null === $reason
			? self::form(
				'answer',
				$question->id,
				self::custom_text( 'answer' )
				. self::field( 'answer', 'content', __( 'Your answer', 'easyq' ), 'textarea', Flash::value( 'answer', 'content' ), array( 'required' => 'required' ) )
				. self::author_fields( 'answer', __( 'Email me if my answer is selected or commented on', 'easyq' ) )
				. self::added_fields( 'answer', $question->id ),
				_x( 'Answer', 'verb', 'easyq' ),
				array()
			)
			: self::permission_message( $reason );

		$heading = Render::heading( $attributes, __( 'Your answer', 'easyq' ) );
		$id      = Render::unique_id( 'easyq-answer-form' );
		if ( null !== $reason || self::answer_form_open( $question ) ) {
			return sprintf( '<section %s>%s%s</section>', get_block_wrapper_attributes( array( 'id' => $id ) ), $heading, $body );
		}
		$body_id = Render::unique_id( 'easyq-answer-body' );

		// An Answer button opens the form: without JavaScript as a link to the page with the form, with
		// JavaScript in place, see src/view. The heading belongs to the form and appears with it.
		$button = Render::link_button(
			add_query_arg( self::ANSWER_VAR, $question->id, URLs::question( $question ) ) . '#easyq-answer-form',
			_x( 'Answer', 'verb', 'easyq' ),
			true,
			'aria-controls="' . esc_attr( $body_id ) . '" aria-expanded="false" data-wp-on--click="actions.openAnswer" data-wp-bind--aria-expanded="context.answerOpen"'
		);

		return sprintf(
			'<section %s data-wp-interactive="easyq" %s>%s<div id="%s" hidden data-wp-bind--hidden="!context.answerOpen" data-wp-watch="callbacks.focusAnswer">%s%s</div></section>',
			// The address of the Answer button, also when the block has an anchor: core prints one `id`, and this one wins.
			get_block_wrapper_attributes( array( 'id' => $id ) ),
			wp_interactivity_data_wp_context( array( 'answerOpen' => false ) ),
			// A plain wrapper, as the flex layout of the buttons block would override `hidden`.
			'<div data-wp-bind--hidden="context.answerOpen">' . Render::buttons( $button ) . '</div>',
			esc_attr( $body_id ),
			$heading,
			$body
		);
	}

	/**
	 * Whether the answer form is shown right away, as `show_a_form_immediate` says.
	 *
	 * As in Question2Answer, "if no answers" does not count for the author of the question.
	 * The form also opens when the page asks for it, or after a failed submission.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $question Question.
	 * @return bool
	 */
	private static function answer_form_open( Post $question ): bool {
		if ( self::requested( self::ANSWER_VAR ) === $question->id || '' !== Flash::error( 'answer', 'content' ) || '' !== Flash::value( 'answer', 'content' ) ) {
			return true;
		}

		return match ( Options::get_string( 'viewing', 'show_a_form_immediate' ) ) {
			'always' => true,
			'never'  => false,
			default  => 0 === $question->answer_count && ! Render::rules( $question )['by_user'],
		};
	}

	/**
	 * Returns the site owner's text above a form, from the posting settings.
	 *
	 * @since 1.0.0
	 *
	 * @param string $form `ask`, `answer` or `comment`.
	 * @return string
	 */
	private static function custom_text( string $form ): string {
		$text = Options::get_bool( 'posting', 'show_custom_' . $form ) ? trim( Options::get_string( 'posting', 'custom_' . $form ) ) : '';

		return '' === $text ? '' : sprintf( '<div>%s</div>', Content_Renderer::kses_post( $text ) );
	}

	/**
	 * Renders the form to comment on the post from context.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function comment_form( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post || ! in_array( $post->type, array( Post::QUESTION, Post::ANSWER ), true ) ) {
			return '';
		}

		$rules = Render::rules( $post );
		if ( ! $rules['comment_button'] ) {
			return '';
		}

		$reason = Services::permissions()->error( 'permit_post_c', Block_Context::viewer(), $post );
		$body   = null === $reason
			? self::form(
				'comment',
				$post->id,
				self::custom_text( 'comment' )
				. self::field( 'comment', 'content', __( 'Your comment', 'easyq' ), 'textarea', Flash::value( 'comment', 'content', $post->id ), array( 'required' => 'required' ), '', 'easyq-comment-' . $post->id, $post->id )
				. self::author_fields( 'comment', __( 'Email me if a comment is added after mine', 'easyq' ), 'easyq-comment-' . $post->id, $post->id )
				. self::added_fields( 'comment', $post->id ),
				__( 'Add comment', 'easyq' ),
				array()
			)
			: self::permission_message( $reason );

		// The Reply buttons of the comments open the form through the shared state, see `comment_key()`.
		$key = self::comment_key( $post->id );
		// Open after a failed comment on this post, whose page this request shows again.
		$open = self::requested( self::COMMENT_VAR ) === $post->id || null !== Flash::of( 'comment', $post->id );
		wp_interactivity_state( 'easyq', array( 'commentForms' => array( $key => $open ) ) );

		return sprintf(
			'<details %s%s data-wp-bind--open="state.commentForms.%s" data-wp-on--toggle="actions.toggleComment" data-wp-watch="callbacks.focusComment">%s</details>',
			// A region of its own where it stands outside the question, e.g. below an answer.
			get_block_wrapper_attributes(
				array(
					'class'               => 'wp-block-details',
					// The Reply buttons and the view script find the form by it, so it stands in the place of an anchor.
					'id'                  => 'easyq-comment-form-' . $post->id,
					'data-wp-interactive' => 'easyq',
				)
			),
			$open ? ' open' : '',
			esc_attr( $key ),
			sprintf( '<summary>%s</summary>%s', esc_html__( 'Add a comment', 'easyq' ), $body )
		);
	}

	/**
	 * Returns what plugins add to a form before its button, such as a captcha, as core lets them
	 * add to its registration form (`register_form`) and its comment form (`comment_form`).
	 *
	 * The filter `easyq_{$type}_errors` checks what they add before the post is saved or the
	 * feedback is sent (`Controller::insert_errors()`).
	 *
	 * @since 1.0.0
	 *
	 * @param string $type    `question`, `answer`, `comment` or `feedback`.
	 * @param int    $post_id Question the answer is for, post the comment is for; 0 for a question and for feedback.
	 * @return string HTML.
	 */
	private static function added_fields( string $type, int $post_id ): string {
		ob_start();
		/**
		 * Fires in the form to ask a question, answer, comment or send feedback, and in the form
		 * that edits a question, answer or comment, before its button.
		 *
		 * The dynamic portion of the hook name, `$type`, is `question`, `answer`, `comment` or `feedback`.
		 *
		 * @since 1.0.0
		 *
		 * @param int $post_id Question the answer is for, post the comment is for; 0 for a question and for feedback.
		 */
		do_action( "easyq_{$type}_form", $post_id );

		return (string) ob_get_clean();
	}

	/**
	 * Returns the key of a comment form in the interactive state `commentForms`, which says whether it is open.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Question or answer of the form.
	 * @return string
	 */
	public static function comment_key( int $post_id ): string {
		return 'c' . $post_id;
	}

	/**
	 * Returns the Reply button of a comment, which opens the comment form of its parent as in Question2Answer.
	 *
	 * Without JavaScript it is a link to the page with the form open, as the Answer button;
	 * with JavaScript it opens the form in place.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $parent_post Question or answer the comment belongs to.
	 * @param Post $comment     Comment the button belongs to; its author names the target, as
	 *                          core's "Reply to %s" (`get_comment_reply_link()`).
	 * @return string
	 */
	public static function reply_button( Post $parent_post, Post $comment ): string {
		$key = self::comment_key( $parent_post->id );

		return Render::link_button(
			// The address of the post without its anchor, as the anchor of the form follows.
			add_query_arg( self::COMMENT_VAR, $parent_post->id, strtok( URLs::post( $parent_post ), '#' ) ) . '#easyq-comment-form-' . $parent_post->id,
			_x( 'Reply', 'verb', 'easyq' ),
			true,
			sprintf(
				'aria-label="%5$s" aria-controls="easyq-comment-form-%1$d" aria-expanded="%2$s" data-wp-bind--aria-expanded="state.commentForms.%3$s" data-wp-on--click="actions.openComment" %4$s',
				$parent_post->id,
				self::requested( self::COMMENT_VAR ) === $parent_post->id ? 'true' : 'false',
				esc_attr( $key ),
				wp_interactivity_data_wp_context( array( 'commentForm' => $key ) ),
				/* translators: %s: comment author name. */
				esc_attr( sprintf( __( 'Reply to %s', 'easyq' ), Render::author_name( $comment ) ) )
			)
		);
	}

	/**
	 * Renders a field that starts asking a question.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	public static function ask_box( array $attributes ): string {
		$placeholder = is_string( $attributes['placeholder'] ?? null ) && '' !== $attributes['placeholder'] ? $attributes['placeholder'] : __( 'What is your question?', 'easyq' );

		// The category of the page goes along, as the ask box widget of Question2Answer passes it
		// (`qa-include/plugins/qa-widget-ask-box.php`): of a category page, or of the question shown.
		$route    = Block_Context::router()->current();
		$category = $route?->category()->id ?? $route?->question()?->category_id;
		$action   = null !== $category && Post_Input::uses_categories() ? add_query_arg( self::CATEGORY_VAR, $category, Routes::url( 'ask' ) ) : Routes::url( 'ask' );

		return self::single_field_form( $action, 'title', $attributes, __( 'Ask a question', 'easyq' ), $placeholder, __( 'Ask', 'easyq' ), '' );
	}

	/**
	 * Renders the search field for questions.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	public static function search( array $attributes ): string {
		$placeholder = is_string( $attributes['placeholder'] ?? null ) ? $attributes['placeholder'] : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shows the current search terms.
		$value = Query_Resolver::search_term();

		return self::single_field_form( Routes::url( 'search' ), 'q', $attributes, __( 'Search questions', 'easyq' ), $placeholder, _x( 'Search', 'submit button', 'easyq' ), $value, 'search' );
	}

	/**
	 * Returns the form to edit a post.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $post Post.
	 * @return string
	 */
	public static function edit_form( Post $post ): string {
		$fields = '';
		// After a failed save the form shows what the user typed, also a field they emptied.
		$value = static fn ( string $field, string $saved ): string => Flash::kept( 'edit', $field, $post->id ) ?? $saved;

		// Who may only retag or recategorize a question gets the form with those two fields, as in
		// Question2Answer (`qa_page_q_edit_q_form()`, where the title is static and the content is left out).
		$editable = Render::rules( $post )['editable'];
		$question = Post::QUESTION === $post->base_type();

		if ( $question && $editable ) {
			$fields .= self::field( 'edit', 'title', __( 'Title', 'easyq' ), 'text', $value( 'title', (string) $post->title ), array( 'required' => 'required' ), '', '', $post->id );
		}

		// The order of Question2Answer: title, category, content, extra, tags.
		if ( $question && Post_Input::uses_categories() && array() !== Services::categories()->all() ) {
			$fields .= self::category_field( $value( 'category', (string) $post->category_id ), $post );
		}

		if ( $editable ) {
			$fields .= self::field( 'edit', 'content', __( 'Content', 'easyq' ), 'textarea', $value( 'content', (string) $post->content ), array(), '', '', $post->id );
		}

		if ( $question && $editable && Post_Input::uses_extra_field() ) {
			$fields .= self::field( 'edit', 'extra', self::extra_label(), 'text', $value( 'extra', Post_Service::extra( $post ) ), array(), '', '', $post->id );
		}

		if ( $question && Post_Input::uses_tags() ) {
			$fields .= self::tag_field( 'edit', $value( 'tags', implode( Options::get_bool( 'posting', 'tag_separator_comma' ) ? ', ' : ' ', $post->tag_list() ) ), '', $post->id );
		}

		$viewer = Block_Context::viewer();
		// The author without an account names themselves again, as when posting.
		if ( $editable && Post_Input::may_rename( $post, $viewer ) ) {
			$fields .= self::field( 'edit', 'easyq_author', __( 'Your name (optional)', 'easyq' ), 'text', $value( 'easyq_author', (string) $post->author_name ), array( 'autocomplete' => 'name' ), '', '', $post->id );
		}
		// The author decides again about the emails, as on the edit forms of Question2Answer
		// (`qa_set_up_notify_fields()` in pages/question-post.php). The hidden field sends the
		// cleared box, as the settings screens of core send theirs.
		if ( $editable && Render::rules( $post )['by_user'] ) {
			$kept    = Flash::kept( 'edit', 'notify', $post->id );
			$fields .= sprintf(
				'<p class="comment-form-cookies-consent"><input type="hidden" name="notify" value="0" /><label><input type="checkbox" name="notify" value="1"%s /> %s</label></p>',
				checked( null === $kept ? null !== $post->notify : '1' === $kept, true, false ),
				esc_html(
					match ( $post->base_type() ) {
						Post::QUESTION => __( 'Email me if my question is answered or commented on', 'easyq' ),
						Post::ANSWER   => __( 'Email me if my answer is selected or commented on', 'easyq' ),
						default        => __( 'Email me if a comment is added after mine', 'easyq' ),
					}
				)
			);
			if ( null === $viewer->user_id ) {
				$fields .= self::field( 'edit', 'email', __( 'Email address for notifications', 'easyq' ), 'email', $value( 'email', null === $post->notify || '@' === $post->notify ? '' : $post->notify ), array( 'autocomplete' => 'email' ), '', '', $post->id );
			}
		}
		if ( null !== $viewer->user_id && user_can( $viewer->user_id, 'easyq_edit_silently' ) ) {
			$fields .= sprintf(
				'<p><label><input type="checkbox" name="silent" value="1"%s /> %s</label></p>',
				checked( '' !== $value( 'silent', '' ), true, false ),
				esc_html__( 'Do not show that the post was edited', 'easyq' )
			);
		}

		// Back to the post, as core's link to cancel a reply goes back to the comment form.
		$cancel = sprintf( '<a href="%s">%s</a>', esc_url( remove_query_arg( self::EDIT_VAR ) . '#easyq-post-' . $post->id ), esc_html__( 'Cancel', 'easyq' ) );

		// What plugins add, such as a captcha, as on the form of a new post (F-440).
		$fields .= match ( $post->base_type() ) {
			Post::QUESTION => self::added_fields( 'question', 0 ),
			Post::ANSWER   => self::added_fields( 'answer', (int) $post->parent_id ),
			default        => self::added_fields( 'comment', (int) $post->parent_id ),
		};

		return self::form( 'edit', $post->id, $fields, __( 'Save changes', 'easyq' ), array(), $cancel );
	}

	/**
	 * Returns the form that turns an answer into a comment, shown below its edit form, as the edit
	 * form of an answer in Question2Answer offers it (`qa_page_q_edit_a_form()`): on the question,
	 * or on an answer given before it, where each may get comments. The last of them is selected.
	 *
	 * A form of its own, sent to the same request as `POST /answers/{id}/convert`, so that it
	 * needs no script to show and hide the choice.
	 *
	 * @since 1.0.2
	 *
	 * @param Post $answer Answer.
	 * @return string The form, or an empty string if the viewer may not convert the answer or nothing may get the comment.
	 */
	public static function convert_form( Post $answer ): string {
		$viewer   = Block_Context::viewer();
		$question = Post::ANSWER === $answer->type ? Services::post_service()->question_of( $answer ) : null;
		if ( null === $question || ! Render::rules( $answer )['editable'] || null !== Services::permissions()->error( 'permit_post_c', $viewer, $answer ) ) {
			return '';
		}

		$renderer = Services::content_renderer();
		$targets  = array();
		if ( Services::permissions()->post_rules( $question, $viewer )['commentable'] ) {
			/* translators: %s: title of the question. */
			$targets[ $question->id ] = sprintf( __( 'On question: %s', 'easyq' ), Text::shorten_line( $renderer->text( (string) $question->title ), 80 ) );
		}
		foreach ( Services::posts()->answers_of( $question->id ) as $other ) {
			if ( $other->id !== $answer->id && $other->created < $answer->created && ! $other->is_hidden() && Services::permissions()->post_rules( $other, $viewer, $question )['commentable'] ) {
				/* translators: %s: beginning of the answer. */
				$targets[ $other->id ] = sprintf( __( 'On answer: %s', 'easyq' ), Text::shorten_line( trim( html_entity_decode( wp_strip_all_tags( $renderer->html( (string) $other->content, $other->format, Post::ANSWER ), true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), 80 ) );
			}
		}
		if ( array() === $targets ) {
			return '';
		}

		$kept     = Flash::kept( 'action', 'parent', $answer->id );
		$selected = null !== $kept && isset( $targets[ Number::id( $kept ) ] ) ? Number::id( $kept ) : (int) array_key_last( $targets );
		$id       = Render::unique_id( 'easyq-convert-' . $answer->id . '-parent' );
		$options  = '';
		foreach ( $targets as $target => $label ) {
			$options .= sprintf( '<option value="%d"%s>%s</option>', $target, selected( $selected, $target, false ), esc_html( $label ) );
		}

		$fields = sprintf(
			'<p><label for="%1$s">%2$s</label><br /><select id="%1$s" name="parent" aria-describedby="%1$s-note">%3$s</select><br /><span id="%1$s-note" class="description">%4$s</span></p>',
			esc_attr( $id ),
			esc_html__( 'Convert this answer into a comment on:', 'easyq' ),
			$options,
			array() === Services::posts()->children( $answer->id )
				? esc_html__( 'This conversion cannot be reversed.', 'easyq' )
				: esc_html__( 'This conversion cannot be reversed and will also move the comments of this answer.', 'easyq' )
		);

		return self::form( 'action', $answer->id, $fields, __( 'Convert to comment', 'easyq' ), array( 'easyq_action' => 'convert' ) );
	}

	/**
	 * Returns the label of the extra question field.
	 *
	 * Question2Answer shows the prompt of the setting as it is; a field needs a label, so an
	 * empty prompt falls back to a general one.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function extra_label(): string {
		$prompt = trim( Options::get_string( 'posting', 'extra_field_prompt' ) );

		return '' === $prompt ? __( 'Extra information', 'easyq' ) : $prompt;
	}

	/**
	 * Returns the form to close a question, shown below the question once its close button was used.
	 *
	 * As in Question2Answer, the close button opens the question page in the state `close`
	 * (`?easyq_close={id}`), so the form needs no JavaScript.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $question Question.
	 * @return string
	 */
	public static function close_form( Post $question ): string {
		$id     = 'easyq-close-' . $question->id;
		$fields = self::field( 'action', 'note', __( 'Reason for closing', 'easyq' ), 'textarea', Flash::value( 'action', 'note', $question->id ), array(), '', $id, $question->id )
			. self::field( 'action', 'duplicate_of', __( 'Or: number of the question this one duplicates', 'easyq' ), 'number', Flash::value( 'action', 'duplicate_of', $question->id ), array( 'min' => '1' ), '', $id, $question->id );
		$cancel = sprintf( '<a href="%s">%s</a>', esc_url( remove_query_arg( self::CLOSE_VAR ) . '#easyq-post-' . $question->id ), esc_html__( 'Cancel', 'easyq' ) );

		return sprintf(
			'<section id="%1$s" aria-labelledby="%1$s-title"><h2 id="%1$s-title">%2$s</h2>%3$s</section>',
			esc_attr( $id ),
			esc_html__( 'Close this question', 'easyq' ),
			self::form( 'action', $question->id, $fields, __( 'Close question', 'easyq' ), array( 'easyq_action' => 'close' ), $cancel )
		);
	}

	/**
	 * Whether the current request asks for the close form of a question.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $question Question.
	 * @return bool
	 */
	public static function closing( Post $question ): bool {
		return self::requested( self::CLOSE_VAR ) === $question->id;
	}

	/**
	 * Whether the current request asks for the edit form of a post.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $post Post.
	 * @return bool
	 */
	public static function editing( Post $post ): bool {
		return self::requested( self::EDIT_VAR ) === $post->id;
	}

	/**
	 * Whether the current request opens a form in place, like core's `replytocom`.
	 *
	 * Such addresses are not indexed, as core does not index the addresses of comment replies.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function opens_a_form(): bool {
		return null !== self::requested( self::CLOSE_VAR ) || null !== self::requested( self::EDIT_VAR ) || null !== self::requested( self::ANSWER_VAR ) || null !== self::requested( self::COMMENT_VAR );
	}

	/**
	 * Returns the post ID a query variable asks for.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Query variable.
	 * @return int|null
	 */
	private static function requested( string $name ): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which post shows a form.
		$value = Number::id( isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : null );

		return $value > 0 ? $value : null;
	}

	/**
	 * Returns a form with fields and a submit button.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $form    Form name.
	 * @param int                  $post_id Post the form relates to; 0 for none.
	 * @param string               $fields  Field HTML.
	 * @param string               $label   Button label.
	 * @param array<string, mixed> $hidden  Further hidden fields.
	 * @param string               $after   HTML after the button, e.g. a cancel link.
	 * @return string
	 */
	public static function form( string $form, int $post_id, string $fields, string $label, array $hidden, string $after = '' ): string {
		$hidden_html = Form_Handler::hidden_fields( $form, $post_id, is_string( $hidden['easyq_action'] ?? null ) ? $hidden['easyq_action'] : '' );
		if ( $post_id > 0 ) {
			$hidden_html .= sprintf( '<input type="hidden" name="easyq_post" value="%d" />', $post_id );
		}
		foreach ( $hidden as $name => $value ) {
			$hidden_html .= sprintf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $name ), esc_attr( is_scalar( $value ) ? (string) $value : '' ) );
		}

		// The markup of the comment form block, so that the theme styles the fields as it styles that form.
		$wrapper = in_array( $form, array( 'ask', 'account', 'unsubscribe', 'feedback', 'newsletter_confirm' ), true ) ? get_block_wrapper_attributes( array( 'class' => self::FORM_CLASS ) ) : sprintf( 'class="%s"', self::FORM_CLASS );
		// As the core comment form says what its marker means.
		if ( str_contains( $fields, 'required="required"' ) ) {
			$fields = sprintf( '<p class="comment-notes">%s</p>', wp_required_field_message() ) . $fields;
		}
		$notice   = self::form_notice( $form, $post_id );
		$in_place = in_array( $form, self::IN_PLACE, true );
		if ( $in_place ) {
			wp_interactivity_state(
				'easyq',
				array(
					// What src/view says when the server gives no usable answer; a message of the server replaces it.
					'formFailed' => __( 'The server did not answer as expected. What you wrote is still in the form; please check the page and try again.', 'easyq' ),
					'formError'  => static fn (): string => '',
				)
			);
			// Where src/view shows that error: before the button, hidden until then.
			$fields .= '<p data-wp-bind--hidden="!state.formError" hidden><strong data-wp-text="state.formError"></strong></p>';
		}

		return sprintf(
			'<div %s><form method="post" class="comment-form"%s%s>%s%s%s<p class="form-submit wp-block-button"><button type="submit" class="wp-block-button__link wp-element-button">%s</button></p>%s</form></div>',
			$wrapper,
			'account' === $form ? ' enctype="multipart/form-data"' : '',
			$in_place ? ' data-wp-on--submit="actions.submit" ' . wp_interactivity_data_wp_context( array( 'formKey' => $form . '-' . $post_id ) ) : '',
			$notice,
			$hidden_html,
			$fields,
			esc_html( $label ),
			$after
		);
	}

	/**
	 * Returns a labeled form field with its error message.
	 *
	 * @since 1.0.0
	 *
	 * @param string                $form       Form name.
	 * @param string                $name       Field name.
	 * @param string                $label      Label.
	 * @param string                $type       Input type, or `textarea`.
	 * @param string                $value      Value.
	 * @param array<string, string> $attributes Further attributes.
	 * @param string                $hint       Help text.
	 * @param string                $id_prefix  Prefix of the field ID, to keep IDs unique when a form appears several times.
	 * @param int|null              $target     Post of a form that appears once per post, so that only its own errors show.
	 * @return string
	 */
	public static function field( string $form, string $name, string $label, string $type, string $value, array $attributes = array(), string $hint = '', string $id_prefix = '', ?int $target = null ): string {
		$id    = Render::unique_id( ( '' === $id_prefix ? 'easyq-' . $form : $id_prefix ) . '-' . $name );
		$error = Flash::error( $form, $name, $target );
		$attrs = '';

		$described = array();
		if ( '' !== $hint ) {
			$described[] = $id . '-hint';
		}
		if ( '' !== $error ) {
			$described[]                = $id . '-error';
			$attributes['aria-invalid'] = 'true';
		}
		if ( array() !== $described ) {
			$attributes['aria-describedby'] = implode( ' ', $described );
		}

		// The size of core's comment field, unless the form gives its own (F-461: twice was invalid).
		if ( 'textarea' === $type ) {
			$attributes += array(
				'cols' => '45',
				'rows' => '8',
			);
		}
		foreach ( $attributes as $attribute => $attribute_value ) {
			$attrs .= sprintf( ' %s="%s"', esc_attr( $attribute ), esc_attr( $attribute_value ) );
		}

		$input = 'textarea' === $type
			? sprintf( '<textarea id="%s" name="%s"%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), $attrs, esc_textarea( $value ) )
			: sprintf( '<input type="%s" id="%s" name="%s" value="%s"%s />', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), $attrs );

		// The classes of the fields of the core comment form, which themes style.
		$class = match ( true ) {
			'textarea' === $type => 'comment-form-comment',
			'email' === $type    => 'comment-form-email',
			'easyq_author' === $name => 'comment-form-author',
			default              => '',
		};

		return sprintf(
			'<p%s><label for="%s">%s</label> %s%s%s</p>',
			'' === $class ? '' : ' class="' . $class . '"',
			esc_attr( $id ),
			// The marker of the core comment form for required fields.
			esc_html( $label ) . ( isset( $attributes['required'] ) ? ' ' . wp_required_field_indicator() : '' ),
			$input,
			'' === $hint ? '' : sprintf( '<small id="%s-hint">%s</small>', esc_attr( $id ), esc_html( $hint ) ),
			'' === $error ? '' : sprintf( '%s<strong id="%s-error" role="alert">%s</strong>', '' === $hint ? '' : '<br />', esc_attr( $id ), esc_html( $error ) )
		);
	}

	/**
	 * Returns the tag field of the ask and edit forms, with suggestions while typing if `do_complete_tags` is on.
	 *
	 * As Question2Answer completes the word being typed from the existing tags, the script asks
	 * `GET /easyq/v1/tags?search=` for it and offers the field's text with each matching tag
	 * through a `<datalist>`, which browsers show and announce as the suggestions of the field.
	 * Without JavaScript it is a plain text field.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $form  `ask` or `edit`.
	 * @param string   $value Current tags.
	 * @param string   $hint  Hint below the field.
	 * @param int|null $target Post of the edit form, null for the ask form.
	 * @return string
	 */
	private static function tag_field( string $form, string $value, string $hint = '', ?int $target = null ): string {
		if ( ! Options::get_bool( 'posting', 'do_complete_tags' ) ) {
			return self::field( $form, 'tags', __( 'Tags', 'easyq' ), 'text', $value, array(), $hint, '', $target );
		}

		Render::rest_state();
		$list = Render::unique_id( 'easyq-' . $form . '-tags-list' );
		$html = self::field(
			$form,
			'tags',
			__( 'Tags', 'easyq' ),
			'text',
			$value,
			array(
				'list'              => $list,
				'autocomplete'      => 'off',
				'data-wp-on--input' => 'actions.suggestTags',
			),
			$hint,
			'',
			$target
		);

		$context  = wp_interactivity_data_wp_context(
			array(
				'comma'       => Options::get_bool( 'posting', 'tag_separator_comma' ),
				'count'       => Options::get_int( 'posting', 'page_size_ask_tags' ),
				'suggestions' => array(),
			)
		);
		$datalist = sprintf( '<datalist id="%s"><template data-wp-each="context.suggestions"><option data-wp-bind--value="context.item"></option></template></datalist>', esc_attr( $list ) );

		// The field's paragraph becomes the interactive region, so that the list next to the field updates.
		return preg_replace( '~^<p~', '<p data-wp-interactive="easyq" ' . $context, substr( $html, 0, -4 ) . $datalist . '</p>', 1 ) ?? $html;
	}

	/**
	 * Returns the category selection of the ask form or of the edit form of a question.
	 *
	 * @since 1.0.0
	 * @since 1.0.2 The parameter `$question` was added.
	 *
	 * @param string    $selected Selected category ID.
	 * @param Post|null $question Question being edited, or null on the ask form.
	 * @return string
	 */
	private static function category_field( string $selected, ?Post $question = null ): string {
		$form   = null === $question ? 'ask' : 'edit';
		$target = $question?->id;
		// A question keeps the category it has, whatever the settings ask of a new choice
		// (`Categories::check_choice()`), as in Question2Answer (`qa_page_q_edit_q_form()`).
		$kept       = null === $question ? '' : (string) $question->category_id;
		$categories = Services::categories();
		$options    = sprintf( '<option value="">%s</option>', esc_html__( '— Select a category —', 'easyq' ) );
		// Categories with subcategories are shown for orientation, but only offered if allowed.
		$parents_allowed = Options::get_bool( 'posting', 'allow_no_sub_category' );

		foreach ( $categories->tree() as [ $category, $depth ] ) {
			$options .= sprintf(
				'<option value="%d"%s%s>%s%s</option>',
				$category->id,
				selected( $selected, (string) $category->id, false ),
				disabled( ! $parents_allowed && (string) $category->id !== $kept && array() !== $categories->children( $category->id ), true, false ),
				esc_html( str_repeat( '— ', $depth ) ),
				esc_html( $category->title )
			);
		}

		$error = Flash::error( $form, 'category', $target );
		$id    = Render::unique_id( 'easyq-' . $form . '-category' );

		$required = ! Options::get_bool( 'posting', 'allow_no_category' ) && ( null === $question || null !== $question->category_id );

		// Core does not style selects, unlike text fields, so the select keeps its own line here.
		// A required select carries the marker of the core comment form, as the text fields do.
		return sprintf(
			'<p><label for="%6$s">%1$s</label><br /><select id="%6$s" name="category"%2$s%3$s>%4$s</select>%5$s</p>',
			esc_html__( 'Category', 'easyq' ) . ( $required ? ' ' . wp_required_field_indicator() : '' ),
			$required ? ' required="required"' : '',
			'' === $error ? '' : ' aria-invalid="true" aria-describedby="' . esc_attr( $id ) . '-error"',
			$options,
			'' === $error ? '' : sprintf( '<br /><strong id="%s-error" role="alert">%s</strong>', esc_attr( $id ), esc_html( $error ) ),
			esc_attr( $id )
		);
	}

	/**
	 * Returns the notification and anonymous author fields.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $form      Form name.
	 * @param string   $notify    Label of the notification checkbox.
	 * @param string   $id_prefix Prefix of the field IDs.
	 * @param int|null $target    Post of a form that appears once per post.
	 * @return string
	 */
	private static function author_fields( string $form, string $notify, string $id_prefix = '', ?int $target = null ): string {
		$viewer = Block_Context::viewer();
		$kept   = Flash::kept( $form, 'notify', $target );
		$html   = sprintf(
			'<p class="comment-form-cookies-consent"><label><input type="checkbox" name="notify" value="1"%s /> %s</label></p>',
			checked( null === $kept ? Options::get_bool( 'posting', 'notify_users_default' ) : '' !== $kept, true, false ),
			esc_html( $notify )
		);

		if ( null === $viewer->user_id ) {
			$html .= self::field( $form, 'email', __( 'Email address for notifications', 'easyq' ), 'email', Flash::value( $form, 'email', $target ), array( 'autocomplete' => 'email' ), '', $id_prefix, $target );

			if ( Options::get_bool( 'posting', 'allow_anonymous_naming' ) ) {
				// As core's comment form fills the fields of a guest (`comment_form()`, WCAG 1.3.5).
				$html .= self::field( $form, 'easyq_author', __( 'Your name (optional)', 'easyq' ), 'text', Flash::value( $form, 'easyq_author', $target ), array( 'autocomplete' => 'name' ), '', $id_prefix, $target );
			}

			$privacy = get_privacy_policy_url();
			$html   .= sprintf(
				'<p class="comment-notes"><small>%s</small></p>',
				'' === $privacy
					? esc_html__( 'Posting without an account stores a cookie in your browser, so you can edit your post later.', 'easyq' )
					: wp_kses(
						sprintf(
							/* translators: %s: address of the privacy policy. */
							__( 'Posting without an account stores a cookie in your browser, so you can edit your post later. See the <a href="%s">privacy policy</a>.', 'easyq' ),
							esc_url( $privacy )
						),
						array( 'a' => array( 'href' => true ) )
					)
			);

			// As the comment form of core asks before it sets the comment cookies.
			if ( get_option( 'show_comments_cookies_opt_in' ) ) {
				$id    = Render::unique_id( ( '' === $id_prefix ? 'easyq-' . $form : $id_prefix ) . '-remember' );
				$html .= sprintf(
					'<p class="comment-form-cookies-consent"><input type="checkbox" id="%1$s" name="remember" value="1"%2$s /> <label for="%1$s">%3$s</label></p>',
					esc_attr( $id ),
					checked( '' !== (string) Flash::kept( $form, 'remember', $target ), true, false ),
					esc_html__( 'Remember me in this browser, so I can edit my post later.', 'easyq' )
				);
			}
		}

		return $html;
	}

	/**
	 * Returns the message after a failed or successful submission of a form.
	 *
	 * @since 1.0.0
	 *
	 * @param string $form    Form name.
	 * @param int    $post_id Post the form relates to; 0 for none.
	 * @return string
	 */
	private static function form_notice( string $form, int $post_id ): string {
		$flash = Flash::of( $form, $post_id );
		if ( null === $flash || 'error' !== $flash['type'] ) {
			return '';
		}

		return sprintf( '<p role="alert"><strong>%s</strong></p>', esc_html( $flash['message'] ) );
	}

	/**
	 * Returns why the viewer cannot use a form, with login and registration links where they help.
	 *
	 * @since 1.0.0
	 *
	 * @param string $reason Permission error reason.
	 * @return string
	 */
	public static function permission_message( string $reason ): string {
		// The page asked for, on the host of the site, as core links the permalink (not `HTTP_HOST`).
		$origin  = (string) preg_replace( '~^(https?://[^/]+).*$~', '$1', home_url() );
		$current = $origin . ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' );

		if ( 'login' === $reason ) {
			// Whole sentences with their links, as the handbook asks, and as core words the comment form.
			$sentence = get_option( 'users_can_register' )
				/* translators: 1: address of the login page, 2: address of the registration page. */
				? sprintf( __( '<a href="%1$s">Log in</a> or <a href="%2$s">register</a> to take part.', 'easyq' ), esc_url( wp_login_url( $current ) ), esc_url( wp_registration_url() ) )
				/* translators: %s: address of the login page. */
				: sprintf( __( '<a href="%s">Log in</a> to take part.', 'easyq' ), esc_url( wp_login_url( $current ) ) );

			// With the class of the comment form of core (`comment_form()`), which themes style.
			return sprintf( '<p class="must-log-in">%s</p>', wp_kses( $sentence, array( 'a' => array( 'href' => true ) ) ) );
		}

		$message = match ( $reason ) {
			'confirm'   => __( 'Please confirm your email address to take part.', 'easyq' ),
			'approve'   => __( 'Your account must be approved by a moderator before you can take part.', 'easyq' ),
			'userblock' => __( 'Your account is blocked.', 'easyq' ),
			'ipblock'   => __( 'Posting is not possible from your IP address.', 'easyq' ),
			'limit'     => __( 'You have reached the limit for this hour. Please try again later.', 'easyq' ),
			default     => __( 'Sorry, you are not allowed to do that.', 'easyq' ),
		};

		return sprintf( '<p>%s</p>', esc_html( $message ) );
	}

	/**
	 * Renders a form with one field as the Search block of core renders its form: its classes,
	 * its width, its icon button and its expanding field, and the colors, the typography, the
	 * border, the shadow and the dimensions on the field and the button instead of the form
	 * (`render_block_core_search()`, `styles_for_block_core_search()` in wp-includes/blocks/search.php).
	 *
	 * @since 1.0.0
	 * @since 1.0.2 Takes the width, the icon button, the button without a field and the element of
	 *              core's block, and sets the design tools where core sets them.
	 *
	 * @param string               $action      Address the form is sent to.
	 * @param string               $name        Name of the field.
	 * @param array<string, mixed> $attributes  Block attributes.
	 * @param string               $label       Default label.
	 * @param string               $placeholder Placeholder.
	 * @param string               $button      Default button text.
	 * @param string               $value       Value of the field.
	 * @param string               $role        Landmark role of the form, e.g. `search`.
	 * @return string
	 */
	private static function single_field_form( string $action, string $name, array $attributes, string $label, string $placeholder, string $button, string $value, string $role = '' ): string {
		$id     = wp_unique_id( 'easyq-field-' );
		$hidden = '';

		// Without pretty permalinks, the route is part of the query string and must survive a GET form.
		$query = (string) wp_parse_url( $action, PHP_URL_QUERY );
		if ( '' !== $query ) {
			wp_parse_str( $query, $params );
			foreach ( $params as $param => $param_value ) {
				$hidden .= sprintf( '<input type="hidden" name="%s" value="%s" />', esc_attr( (string) $param ), esc_attr( is_string( $param_value ) ? $param_value : '' ) );
			}
		}

		$label    = is_string( $attributes['label'] ?? null ) && '' !== $attributes['label'] ? $attributes['label'] : $label;
		$button   = is_string( $attributes['buttonText'] ?? null ) && '' !== $attributes['buttonText'] ? $attributes['buttonText'] : $button;
		$position = in_array( $attributes['buttonPosition'] ?? null, array( 'button-inside', 'no-button', 'button-only' ), true ) ? (string) $attributes['buttonPosition'] : 'button-outside';
		$inside   = 'button-inside' === $position;
		$only     = 'button-only' === $position;

		// What core's functions read, in the types they expect: a value of another type changes nothing.
		$core                   = $attributes;
		$core['buttonPosition'] = $position;
		$core['buttonUseIcon']  = ! empty( $attributes['buttonUseIcon'] );
		$core['buttonText']     = $button;
		$core['showLabel']      = (bool) ( $attributes['showLabel'] ?? true );
		$width                  = Number::int_in_range( $attributes['width'] ?? null, 1, 10000 );
		$unit                   = in_array( $attributes['widthUnit'] ?? null, array( '%', 'px' ), true ) ? $attributes['widthUnit'] : null;
		unset( $core['width'], $core['widthUnit'] );
		if ( null !== $width && null !== $unit ) {
			$core['width']     = $width;
			$core['widthUnit'] = $unit;
		}
		if ( ! is_array( $core['style'] ?? array() ) ) {
			unset( $core['style'] );
		}

		$text       = static fn ( mixed $value ): string => is_string( $value ) ? trim( $value ) : '';
		$styles     = (array) styles_for_block_core_search( $core );
		$colors     = $text( get_color_classes_for_block_core_search( $core ) );
		$typography = $text( get_typography_classes_for_block_core_search( $core ) );
		$border     = $text( get_border_color_classes_for_block_core_search( $core ) );
		$css        = array();
		foreach ( array( 'label', 'wrapper', 'input', 'button' ) as $part ) {
			$css[ $part ] = 1 === preg_match( '/^style="(.*)"$/s', $text( $styles[ $part ] ?? '' ), $found ) ? html_entity_decode( $found[1], ENT_QUOTES ) : '';
		}

		// The shadow where core's block puts it since WordPress 7.0: on the wrapper of a button inside, otherwise on the field and the button.
		$shadow = Render::shadow_style( $attributes );
		if ( '' !== $shadow && ! str_contains( implode( '', $css ), 'box-shadow' ) ) {
			foreach ( $inside ? array( 'wrapper' ) : array( 'input', 'button' ) as $part ) {
				$css[ $part ] .= $shadow;
			}
		}
		$style = static fn ( string $part ): string => '' === $css[ $part ] ? '' : sprintf( ' style="%s"', esc_attr( safecss_filter_attr( $css[ $part ] ) ) );

		$label_classes = array( 'wp-block-search__label' );
		if ( $core['showLabel'] ) {
			$label_classes[] = $typography;
		} else {
			$label_classes[] = 'screen-reader-text';
		}

		$input_classes   = array( 'wp-block-search__input', $inside ? '' : $border, $typography, 'no-button' === $position ? $colors : '' );
		$button_classes  = array( 'wp-block-search__button', $colors, $typography, $inside ? '' : $border, $core['buttonUseIcon'] ? 'has-icon' : '', wp_theme_get_element_class_name( 'button' ) );
		$wrapper_classes = array( 'wp-block-search__inside-wrapper', $inside ? $border : '' );
		$classes         = static fn ( string ...$names ): string => esc_attr( implode( ' ', array_filter( $names, static fn ( string $class_name ): bool => '' !== $class_name ) ) );

		// The icon of core's block.
		$inner = $core['buttonUseIcon']
			? '<svg class="search-icon" viewBox="0 0 24 24" width="24" height="24"><path d="M13 5c-3.3 0-6 2.7-6 6 0 1.4.5 2.7 1.3 3.7l-3.8 3.8 1.1 1.1 3.8-3.8c1 .8 2.3 1.3 3.7 1.3 3.3 0 6-2.7 6-6S16.3 5 13 5zm0 10.5c-2.5 0-4.5-2-4.5-4.5s2-4.5 4.5-4.5 4.5 2 4.5 4.5-2 4.5-4.5 4.5z"></path></svg>'
			: esc_html( $button );

		$form_directives   = '';
		$input_directives  = '';
		$button_directives = sprintf( ' aria-label="%s"', esc_attr( $button ) );
		$button_type       = 'submit';
		if ( $only ) {
			// The field that opens on the button is the view of core's block, in its store.
			wp_enqueue_script_module( '@wordpress/block-library/search/view' );
			$form_directives   = sprintf(
				' data-wp-interactive="core/search" %s data-wp-class--wp-block-search__searchfield-hidden="!context.isSearchInputVisible" data-wp-on--keydown="actions.handleSearchKeydown" data-wp-on--focusout="actions.handleSearchFocusout"',
				wp_interactivity_data_wp_context(
					array(
						'isSearchInputVisible' => false,
						'inputId'              => $id,
						'ariaLabelExpanded'    => $button,
						/* translators: Label of the button that opens a field. */
						'ariaLabelCollapsed'   => __( 'Expand the field', 'easyq' ),
					)
				)
			);
			$input_directives  = ' data-wp-bind--aria-hidden="!context.isSearchInputVisible" data-wp-bind--tabindex="state.tabindex" aria-hidden="true" tabindex="-1"';
			$button_directives = sprintf(
				' data-wp-bind--aria-label="state.ariaLabel" data-wp-bind--aria-controls="state.ariaControls" data-wp-bind--aria-expanded="context.isSearchInputVisible" data-wp-bind--type="state.type" data-wp-on--click="actions.openSearchInput" aria-label="%s" aria-controls="%s" aria-expanded="false"',
				esc_attr__( 'Expand the field', 'easyq' ),
				esc_attr( $id )
			);
			$button_type       = 'button';
		}

		$content = sprintf(
			'<label class="%s" for="%s"%s>%s</label><div class="%s"%s><input class="%s" type="%s" id="%s" name="%s" value="%s" placeholder="%s"%s%s required />%s%s</div>',
			$classes( ...$label_classes ),
			esc_attr( $id ),
			$style( 'label' ),
			esc_html( $label ),
			$classes( ...$wrapper_classes ),
			$style( 'wrapper' ),
			$classes( ...$input_classes ),
			'search' === $role ? 'search' : 'text',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $value ),
			esc_attr( $placeholder ),
			$style( 'input' ),
			$input_directives,
			// After the field, as core prints its hidden fields: the view of core focuses the first field of the wrapper.
			$hidden,
			'no-button' === $position ? '' : sprintf( '<button type="%s" class="%s"%s%s>%s</button>', $button_type, $classes( ...$button_classes ), $style( 'button' ), $button_directives, $inner )
		);

		$wrapper = get_block_wrapper_attributes( array( 'class' => 'wp-block-search ' . $text( classnames_for_block_core_search( $core ) ) ) );

		// The element of core's block: `search` where the attribute or the theme asks for it, else a form with the role.
		$tag_name = $attributes['tagName'] ?? '';
		if ( 'search' === $role && ( 'search' === $tag_name || ( '' === $tag_name && current_theme_supports( 'html5', 'search-element' ) ) ) ) {
			return sprintf( '<search %s%s><form method="get" action="%s">%s</form></search>', $wrapper, $form_directives, esc_url( $action ), $content );
		}

		return sprintf(
			'<form%s method="get" action="%s" %s%s>%s</form>',
			'' === $role ? '' : sprintf( ' role="%s"', esc_attr( $role ) ),
			esc_url( $action ),
			$wrapper,
			$form_directives,
			$content
		);
	}
}
