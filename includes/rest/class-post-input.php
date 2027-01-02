<?php
/**
 * Post input of the REST API.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Actor;
use EasyQ\Posts\Content_Renderer;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Visitor_Cookie;
use EasyQ\Util\Text;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the fields of new and edited posts.
 *
 * @since 1.0.0
 */
final class Post_Input {

	/**
	 * Returns the argument definitions shared by all post types.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $required Whether the content is required.
	 * @return array<string, array<string, mixed>>
	 */
	public static function content_args( bool $required ): array {
		return array(
			'content'  => array(
				'description'       => __( 'Content of the post.', 'easyq' ),
				'type'              => 'string',
				'required'          => $required,
				'validate_callback' => array( self::class, 'validate_text' ),
			),
			'format'   => array(
				'description' => __( 'Content format: empty for plain text, or html.', 'easyq' ),
				'type'        => 'string',
				'enum'        => array( '', 'html' ),
				'default'     => '',
			),
			'notify'   => array(
				'description' => __( 'Whether the author wants to be notified about responses.', 'easyq' ),
				'type'        => 'boolean',
			),
			'email'    => array(
				'description' => __( 'Email address for notifications of anonymous authors.', 'easyq' ),
				'type'        => 'string',
				'format'      => 'email',
			),
			'name'     => array(
				'description'       => __( 'Name of an anonymous author.', 'easyq' ),
				'type'              => 'string',
				'validate_callback' => array( self::class, 'validate_text' ),
			),
			'remember' => array(
				'description' => __( 'Whether an anonymous author may be remembered in this browser with a cookie, to edit the post later. Needed when the site asks before it sets the comment cookies (show_comments_cookies_opt_in).', 'easyq' ),
				'type'        => 'boolean',
			),
		);
	}

	/**
	 * Refuses bytes in a text that are no UTF-8: they cannot be stored, and dropping them
	 * silently would store an empty post as a success. In a list or an object, such as tags
	 * or profile fields, every text is checked. The schema is checked as well, by the default
	 * sanitizer of core (`rest_parse_request_arg()`).
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return true|WP_Error
	 */
	public static function validate_text( mixed $value ): bool|WP_Error {
		// As `wp_check_invalid_utf8()` checks without mbstring; `wp_is_valid_utf8()` came with WordPress 6.9.
		if ( is_string( $value ) && 1 !== preg_match( '//u', $value ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'The text has characters that are not valid. Please type it again.', 'easyq' ) );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				foreach ( array( $key, $item ) as $part ) {
					$valid = self::validate_text( $part );
					if ( true !== $valid ) {
						return $valid;
					}
				}
			}
		}

		return true;
	}

	/**
	 * Returns the arguments of an edited post: those of a new post without the name of an
	 * anonymous author, which an edit keeps.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function edit_args(): array {
		$args = self::content_args( required: false );
		// As core builds the arguments of an update (`get_endpoint_args_for_item_schema()` with
		// `EDITABLE`): no defaults, so a field left out keeps its stored value. The name stays for
		// the author without an account, see edited_name().
		unset( $args['remember'], $args['format']['default'] );

		return $args;
	}

	/**
	 * Returns the name an author without an account gives when editing their post, as
	 * Question2Answer offers the field to them (`qa-include/pages/question-post.php`), or null to
	 * keep the stored name.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @param Post            $post    The post as stored.
	 * @param Actor           $actor   Who edits.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return string|null
	 */
	public static function edited_name( WP_REST_Request $request, Post $post, Actor $actor ): ?string {
		$name = $request->get_param( 'name' );
		if ( ! is_string( $name ) || ! self::may_rename( $post, $actor ) ) {
			return null;
		}

		return Text::plain_text( $name );
	}

	/**
	 * Tells whether an actor may give the name of a post when editing it: its author without an
	 * account, while authors without an account may name themselves.
	 *
	 * @since 1.0.0
	 *
	 * @param Post  $post  Post.
	 * @param Actor $actor Who edits.
	 * @return bool
	 */
	public static function may_rename( Post $post, Actor $actor ): bool {
		return null === $actor->user_id && null === $post->user_id && Options::get_bool( 'posting', 'allow_anonymous_naming' ) && Services::permissions()->is_by( $post, $actor );
	}

	/**
	 * Returns the content of a request, filtered for its format and for the user who sends it.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array{content: string, format: string}
	 */
	public static function content( WP_REST_Request $request ): array {
		$format  = 'html' === $request->get_param( 'format' ) ? 'html' : '';
		$content = $request->get_param( 'content' );
		$content = is_string( $content ) ? wp_check_invalid_utf8( $content ) : '';

		return array(
			'content' => self::filtered( $content, $format ),
			'format'  => $format,
		);
	}

	/**
	 * Filters content for its format and for the user who sends it, as core asks the one who
	 * saves a comment (`kses_init_filters()` in wp-includes/kses.php).
	 *
	 * @since 1.1.0
	 *
	 * @param string $content Content.
	 * @param string $format  Content format: '' or 'html'.
	 * @return string
	 */
	private static function filtered( string $content, string $format ): string {
		return 'html' === $format ? Content_Renderer::kses( $content, current_user_can( 'unfiltered_html' ) ) : $content;
	}

	/**
	 * Returns the content of an edited post: each of content and format from the request
	 * if it has it, else as stored, and filtered for the resulting format.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @param Post            $post    The post as stored.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array{content: string, format: string}
	 */
	public static function edited( WP_REST_Request $request, Post $post ): array {
		$format  = $request->has_param( 'format' ) ? ( 'html' === $request->get_param( 'format' ) ? 'html' : '' ) : $post->format;
		$content = $request->has_param( 'content' ) ? $request->get_param( 'content' ) : (string) $post->content;
		$content = is_string( $content ) ? wp_check_invalid_utf8( $content ) : '';

		return array(
			'content' => self::filtered( $content, $format ),
			'format'  => $format,
		);
	}

	/**
	 * Returns the tags of a request, as an array or as text entered by a user.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Tags parameter.
	 * @return string[]
	 */
	public static function tags( mixed $value ): array {
		if ( is_array( $value ) ) {
			return Text::normalize_tags( array_map( static fn ( $tag ): string => is_scalar( $tag ) ? (string) $tag : '', $value ) );
		}

		return is_string( $value ) ? Text::parse_tags( $value, Options::get_bool( 'posting', 'tag_separator_comma' ) ) : array();
	}

	/**
	 * Returns the value of the extra question field of a request.
	 *
	 * As in Question2Answer, the value is only read while the field is active; otherwise it is
	 * left alone, and an edited question keeps the value it has.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return string|null Value, or null if the field is off or the request has none.
	 */
	public static function extra( WP_REST_Request $request ): ?string {
		$value = $request->get_param( 'extra' );
		if ( ! self::uses_extra_field() || ! is_string( $value ) ) {
			return null;
		}

		return Text::plain_text( $value );
	}

	/**
	 * Checks whether questions have the extra field.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function uses_extra_field(): bool {
		return Options::get_bool( 'posting', 'extra_field_active' );
	}

	/**
	 * Checks whether the site uses tags.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function uses_tags(): bool {
		return str_contains( Options::get_string( 'general', 'tags_or_categories' ), 't' );
	}

	/**
	 * Checks whether the site uses categories.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function uses_categories(): bool {
		return str_contains( Options::get_string( 'general', 'tags_or_categories' ), 'c' );
	}

	/**
	 * Describes the author of a new post.
	 *
	 * Anonymous authors get a visitor cookie, so they can edit and claim their post later.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor           $actor   The actor.
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array{actor: Actor, name: string|null, notify: string|null}
	 */
	public static function author( Actor $actor, WP_REST_Request $request ): array {
		$email  = $request->get_param( 'email' );
		$email  = is_string( $email ) ? sanitize_email( $email ) : null;
		$notify = $request->get_param( 'notify' );
		$notify = is_bool( $notify ) || is_int( $notify ) || is_string( $notify ) ? rest_sanitize_boolean( $notify ) : Options::get_bool( 'posting', 'notify_users_default' );

		if ( null !== $actor->user_id ) {
			return array(
				'actor'  => $actor,
				'name'   => null,
				'notify' => Post_Service::notify_value( $actor, $notify, null ),
			);
		}

		$remember = $request->get_param( 'remember' );
		$actor    = new Actor( null, Visitor_Cookie::ensure( $actor, is_bool( $remember ) || is_int( $remember ) || is_string( $remember ) ? rest_sanitize_boolean( $remember ) : false ), $actor->ip );
		$name     = $request->get_param( 'name' );
		$name     = is_string( $name ) && Options::get_bool( 'posting', 'allow_anonymous_naming' ) ? Text::plain_text( $name ) : '';

		return array(
			'actor'  => $actor,
			'name'   => '' === $name ? null : $name,
			'notify' => Post_Service::notify_value( $actor, $notify, $email ),
		);
	}

	/**
	 * Returns the fields for the validator.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request      $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @param array<string, mixed> $fields  Fields read so far.
	 * @return array<string, mixed>
	 */
	public static function validation_fields( WP_REST_Request $request, array $fields ): array {
		foreach ( array( 'notify', 'email', 'name' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$value = $request->get_param( $key );
				// The name as it is stored, so that its length is checked against the column.
				$fields[ $key ] = 'name' === $key && is_string( $value ) ? Text::plain_text( $value ) : $value;
			}
		}

		return $fields;
	}
}
