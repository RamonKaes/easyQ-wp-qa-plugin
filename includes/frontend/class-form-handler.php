<?php
/**
 * Form submissions without JavaScript.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Frontend;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Render\Widgets;
use EasyQ\REST\Controller;
use EasyQ\REST\Post_Actions;
use EasyQ\REST\REST_Errors;
use EasyQ\Services;
use EasyQ\Users\Avatars;
use EasyQ\Users\Visitor_Key;
use EasyQ\Util\Number;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the forms of the Q&A blocks: asking, answering, commenting, voting and post actions.
 *
 * Every form is sent to the REST API internally, so the same permission checks,
 * validation and rate limits apply. Afterwards the visitor is redirected
 * (post/redirect/get) with a message.
 *
 * @since 1.0.0
 */
final class Form_Handler {

	/**
	 * Field with the form name.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const FIELD = 'easyq_form';

	/**
	 * Fields passed on to the REST API, per form.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string[]>
	 */
	private const FIELDS = array(
		'ask'                => array( 'title', 'content', 'tags', 'category', 'notify', 'email', 'easyq_author', 'remember', 'extra', 'follow' ),
		'answer'             => array( 'content', 'notify', 'email', 'easyq_author', 'remember' ),
		'comment'            => array( 'content', 'notify', 'email', 'easyq_author', 'remember' ),
		'edit'               => array( 'title', 'content', 'tags', 'category', 'extra', 'silent', 'easyq_author', 'notify', 'email' ),
		'vote'               => array( 'vote' ),
		'action'             => array( 'answer', 'duplicate_of', 'note', 'parent', 'category' ),
		'account'            => array( 'remove_avatar', 'notifications', 'messages', 'wall', 'newsletter' ),
		'unsubscribe'        => array( 'post', 'token', 'user', 'notify' ),
		'newsletter_confirm' => array( 'user', 'key' ),
		'favorite'           => array( 'type', 'id', 'favorite' ),
		'user_action'        => array(),
		'notice'             => array(),
		'wall'               => array( 'content' ),
		'wall_delete'        => array(),
		'message'            => array( 'content', 'to' ),
		'feedback'           => array( 'message', 'easyq_author', 'email', 'previous' ),
		'message_delete'     => array(),
	);

	/**
	 * Fields of the forms named otherwise than the parameter of the REST API they fill.
	 *
	 * The forms post to the page itself, and core takes its public query variables from a
	 * posted form as well (`WP::parse_request()`, wp-includes/class-wp.php:318-331): a field
	 * named `name` becomes the query variable of a post's slug, and one that differs from the
	 * address ends in "A variable mismatch has been detected.". Core's comment form can name the
	 * field `author` because it posts to `wp-comments-post.php`; `author` is a public query
	 * variable as well, so the name of a guest carries the prefix of the plugin, as the hidden
	 * fields do.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	private const PARAMS = array( 'easyq_author' => 'name' );

	/**
	 * Forms to which plugins may add fields through an action (`easyq_{$type}_form`), such as a
	 * captcha, which the filter `easyq_{$type}_errors` then checks.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const EXTENSIBLE = array( 'ask', 'answer', 'comment', 'feedback' );

	/**
	 * Fields of the handler itself, which no plugin adds.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const OWN = array( self::FIELD, '_easyq_nonce', '_wp_http_referer', 'easyq_post', 'easyq_action' );

	/**
	 * Forms a visitor sends without the key of the browser: the links of emails carry a token
	 * of their own, and dismissing a notice stores nothing but a cookie. Visitors see the vote
	 * buttons on every question but never vote (the least permission is a user): the REST API
	 * refuses them with the reason, and readers get no cookie for the buttons.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const UNBOUND = array( 'unsubscribe', 'newsletter_confirm', 'notice', 'vote' );

	/**
	 * Prefix of the profile field inputs of the account form.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PROFILE_FIELD_PREFIX = 'field_';

	/**
	 * Hooks the handler into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle' ), 5 );
	}

	/**
	 * Returns the hidden fields every form needs.
	 *
	 * @since 1.0.0
	 *
	 * @param string $form    Form name.
	 * @param int    $post_id Post, or user for a wall, the form is for; 0 for none.
	 * @param string $action  Action of the `action` form, such as `close`.
	 * @return string HTML.
	 */
	public static function hidden_fields( string $form, int $post_id = 0, string $action = '' ): string {
		// The nonce of a visitor holds only with the key of their browser (Visitor_Key), which
		// is set before the first form they can send.
		if ( ! in_array( $form, self::UNBOUND, true ) ) {
			Visitor_Key::ensure();
		}

		// Not wp_nonce_field(): its field has an ID, which repeats when a page has several forms.
		return sprintf( '<input type="hidden" name="%s" value="%s" />', esc_attr( self::FIELD ), esc_attr( $form ) )
			. sprintf( '<input type="hidden" name="_easyq_nonce" value="%s" />', esc_attr( wp_create_nonce( self::nonce_action( $form, $post_id, $action ) ) ) )
			. wp_referer_field( false );
	}

	/**
	 * Returns the nonce action of a form: as specific as core makes its own, for example
	 * `delete-comment_{id}`, so a nonce for one post and action holds for no other.
	 *
	 * @since 1.0.0
	 *
	 * @param string $form    Form name.
	 * @param int    $post_id Post, or user for a wall, the form is for; 0 for none.
	 * @param string $action  Action of the `action` form, such as `close`.
	 * @return string
	 */
	public static function nonce_action( string $form, int $post_id = 0, string $action = '' ): string {
		return 'easyq_' . $form . ( '' === $action ? '' : '-' . $action ) . ( $post_id > 0 ? '_' . $post_id : '' );
	}

	/**
	 * Says whether a nonce action belongs to a form sent without the key of the browser
	 * (UNBOUND), so that a key given between showing and sending does not expire it (F-441).
	 *
	 * @since 1.0.2
	 *
	 * @param string $nonce_action Nonce action, as nonce_action() builds it.
	 * @return bool
	 */
	public static function is_unbound_action( string $nonce_action ): bool {
		$forms = implode( '|', array_map( static fn ( string $form ): string => preg_quote( $form, '/' ), self::UNBOUND ) );

		return 1 === preg_match( '/^easyq_(?:' . $forms . ')(?:-[a-z0-9_-]+)?(?:_\d+)?$/', $nonce_action );
	}

	/**
	 * Says on a Q&A page that a request was too large for PHP, which then hands on no field at
	 * all, as Question2Answer checks (`qa_post_limit_exceeded()`); otherwise the request would
	 * end without a word.
	 *
	 * @since 1.0.0
	 */
	private static function report_too_large(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( $_SERVER['REQUEST_METHOD'] ) : '';
		$length = \EasyQ\Util\Number::int_in_range( isset( $_SERVER['CONTENT_LENGTH'] ) && is_string( $_SERVER['CONTENT_LENGTH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['CONTENT_LENGTH'] ) ) : null, 0 ) ?? 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only whether anything arrived is read.
		if ( 'post' !== $method || array() !== $_POST || $length <= wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) || null === \EasyQ\Blocks\Block_Context::router()->current() ) {
			return;
		}

		Flash::keep(
			/* translators: %s: largest size of a file, e.g. 2 MB. */
			sprintf( __( 'The form was too large to be sent. Files can be at most %s.', 'easyq' ), size_format( wp_max_upload_size() ) ),
			'',
			0
		);
	}

	/**
	 * Handles a submitted form and redirects after a successful submission.
	 *
	 * @since 1.0.0
	 */
	public function handle(): void {
		$url = $this->process();
		if ( null === $url ) {
			$this->refuse_without_page();
			return;
		}

		// Forms sent in the background (src/view) get the address as JSON and update the page in place.
		// After a failure they get the page itself, which they show in place.
		if ( isset( $_SERVER['HTTP_X_EASYQ_IN_PLACE'] ) ) {
			wp_send_json( array( 'url' => wp_validate_redirect( $url, home_url( '/' ) ) ) );
		}

		wp_safe_redirect( $url );
		// Not covered: exit ends the process of the test; the redirect before it is tested.
		exit;
	}

	/**
	 * Answers a failed form whose page is gone for the user, such as the answer form of a
	 * question that was hidden or deleted while the tab was open: the page would be the 404
	 * page, without the form, the message and what was typed.
	 *
	 * As core answers a comment on a post that takes none (`wp-comments-post.php`: `wp_die()`
	 * with the message and a back link), with what was typed to copy, as the notices show it
	 * for a form no longer on its page (F-224). A form sent in the background gets the message
	 * as JSON with the status, which src/view shows next to the form.
	 *
	 * @since 1.0.0
	 */
	private function refuse_without_page(): void {
		$flash = Flash::current();
		$route = Block_Context::router()->current();
		if ( null === $flash || 'error' !== $flash['type'] || null === $route || 'not_found' !== $route->name ) {
			return;
		}

		if ( isset( $_SERVER['HTTP_X_EASYQ_IN_PLACE'] ) ) {
			wp_send_json( array( 'message' => $flash['message'] ), 404 );
		}

		wp_die(
			'<p>' . esc_html( $flash['message'] ) . '</p>' . Widgets::kept_text( $flash ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in kept_text().
			esc_html__( 'The form could not be sent', 'easyq' ),
			array(
				'response'  => 404,
				'back_link' => true,
			)
		);
		// Not covered: wp_die() never returns.
	}

	/**
	 * Processes a submitted form.
	 *
	 * A failed submission returns null as well: the page of the form shows the message and
	 * the values `Flash::keep()` holds.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null The address to redirect to after a successful submission, or null.
	 */
	public function process(): ?string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is verified below, per form.
		if ( ! isset( $_POST[ self::FIELD ] ) || ! is_string( $_POST[ self::FIELD ] ) ) {
			self::report_too_large();
			return null;
		}

		$form = sanitize_key( wp_unslash( $_POST[ self::FIELD ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! isset( self::FIELDS[ $form ] ) ) {
			return null;
		}

		$nonce  = isset( $_POST['_easyq_nonce'] ) && is_string( $_POST['_easyq_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_easyq_nonce'] ) ) : '';
		$values = $this->values( $form );
		$target = $this->target();
		$action = isset( $_POST['easyq_action'] ) && is_string( $_POST['easyq_action'] ) ? sanitize_key( wp_unslash( $_POST['easyq_action'] ) ) : '';

		// A failure shows the page of the form again, in this request: nothing is stored, and
		// what the user typed stays in the form, also when the form has expired.
		$nonce_action = self::nonce_action( $form, $target, $action );
		if ( ! ( in_array( $form, self::UNBOUND, true ) ? false !== wp_verify_nonce( $nonce, $nonce_action ) : Visitor_Key::verify( $nonce, $nonce_action ) ) ) {
			Flash::keep( __( 'The form has expired. Please try again.', 'easyq' ), $form, $target, array(), $values );
			return null;
		}
		[ $method, $route ] = match ( $form ) {
			'ask'     => array( 'POST', '/questions' ),
			'answer'  => array( 'POST', '/questions/' . $target . '/answers' ),
			'comment' => array( 'POST', '/posts/' . $target . '/comments' ),
			'edit'    => array( 'PUT', $this->edit_route( $target ) ),
			'vote'    => array( 'POST', '/posts/' . $target . '/vote' ),
			'account' => array( 'POST', '/users/me' ),
			'unsubscribe' => array( 'POST', '/unsubscribe' ),
			'newsletter_confirm' => array( 'POST', '/newsletter/confirm' ),
			'wall'     => array( 'POST', '/users/' . $target . '/wall' ),
			'wall_delete' => array( 'DELETE', '/users/' . $target . '/wall/' . $this->message_id() ),
			'message'  => array( 'POST', '/messages' ),
			'feedback' => array( 'POST', '/feedback' ),
			'message_delete' => array( 'DELETE', '/messages/' . $this->message_id() ),
			'notice'   => array( 'DELETE', '/notices/' . ( isset( $_POST['easyq_notice'] ) && is_string( $_POST['easyq_notice'] ) ? sanitize_key( wp_unslash( $_POST['easyq_notice'] ) ) : '' ) ),
			'favorite' => $this->favorite_request( $values ),
			'user_action' => array( 'PATCH', '/users/' . $target ),
			default   => array( '', '' ),
		};

		// The buttons of a post send the request of the REST API that does the same.
		$params = $values;
		if ( 'action' === $form ) {
			$button = Post_Actions::request( $target, $action, $values );
			if ( null === $button ) {
				Flash::keep( REST_Errors::permission( 'level' )->get_error_message(), $form, $target, array(), $values );
				return null;
			}
			[ $method, $route, $params ] = $button;
		}
		// The buttons of a profile change a field of the user.
		if ( 'user_action' === $form ) {
			$params = match ( $action ) {
				'approve' => array( 'awaiting_approval' => false ),
				'block'   => array( 'blocked' => true ),
				'unblock' => array( 'blocked' => false ),
				default   => null,
			};
			if ( null === $params ) {
				Flash::keep( REST_Errors::permission( 'level' )->get_error_message(), $form, $target, array(), $values );
				return null;
			}
		}

		$request = new WP_REST_Request( $method, '/' . Controller::NAMESPACE . $route );
		// The REST API asks a visitor for the nonce bound to the browser, as of any client; the
		// form's own nonce was checked against the same key above.
		if ( ! is_user_logged_in() ) {
			$request->set_header( 'X-EasyQ-Nonce', wp_create_nonce( Visitor_Key::REST_ACTION ) );
		}
		foreach ( $params as $key => $value ) {
			// The choice "no category" of a form is empty; the REST API takes it as null.
			$request->set_param( self::PARAMS[ $key ] ?? $key, 'category' === $key && '' === $value ? null : $value );
		}
		// The delete button of a wall post deletes it for good, which the REST API asks to confirm.
		if ( 'wall_delete' === $form ) {
			$request->set_param( 'force', true );
		}

		if ( 'account' === $form ) {
			$values += $this->add_account_input( $request );
		}
		if ( in_array( $form, self::EXTENSIBLE, true ) ) {
			$this->add_added_fields( $form, $request );
		}

		$response = rest_do_request( $request );
		$data     = $response->get_data();

		$error = $response->as_error();
		if ( null !== $error ) {
			$data    = $error->get_error_data();
			$fields  = array();
			$missing = 'rest_missing_callback_param' === $error->get_error_code();
			$names   = array_flip( self::PARAMS );
			foreach ( is_array( $data ) && is_array( $data['params'] ?? null ) ? $data['params'] : array() as $field => $message ) {
				if ( is_string( $field ) && is_string( $message ) ) {
					$fields[ $names[ $field ] ?? $field ] = $message;
				} elseif ( $missing && is_string( $message ) ) {
					// Core lists the names of missing parameters, e.g. of a field sent as a list.
					$fields[ $names[ $message ] ?? $message ] = __( 'Please fill in this field.', 'easyq' );
				}
			}

			// The names core puts into the message of invalid or missing parameters mean nothing
			// to the user; the fields show their own messages.
			$message = 'rest_invalid_param' === $error->get_error_code() || $missing ? __( 'Please check the form.', 'easyq' ) : $error->get_error_message();
			Flash::keep( $message, $form, $target, $fields, $values );
			return null;
		}

		$id = is_array( $data ) && is_numeric( $data['id'] ?? null ) ? (int) $data['id'] : $target;
		// After deleting, as core responds with the `previous` post: its question, unless it was the question.
		$previous = is_array( $data ) && true === ( $data['deleted'] ?? false ) && is_array( $data['previous'] ?? null ) ? $data['previous'] : null;
		if ( null !== $previous && is_numeric( $previous['question'] ?? null ) && (int) $previous['question'] !== $target ) {
			$id = (int) $previous['question'];
		}
		$queued = is_array( $data ) && true === ( $data['queued'] ?? false );

		return $this->with_flash( $this->success_url( $form, $id, $this->back_url() ), Flash::code( $form, $queued ) );
	}

	/**
	 * Returns the request of the favorite button: adding to the collection, or removing the
	 * favorite at its own route.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $values Values of the form.
	 * @return array{0: string, 1: string}
	 */
	private function favorite_request( array $values ): array {
		if ( '1' === ( $values['favorite'] ?? '' ) ) {
			return array( 'POST', '/favorites' );
		}

		return array( 'DELETE', '/favorites/' . ( $values['type'] ?? '' ) . '/' . ( $values['id'] ?? '' ) );
	}

	/**
	 * Returns the message a delete button was for.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private function message_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called after the nonce of the form was verified.
		return Number::id( isset( $_POST['easyq_message'] ) && is_string( $_POST['easyq_message'] ) ? sanitize_text_field( wp_unslash( $_POST['easyq_message'] ) ) : null );
	}

	/**
	 * Returns the submitted values the REST API accepts for a form.
	 *
	 * @since 1.0.0
	 *
	 * @param string $form Form name.
	 * @return array<string, string>
	 */
	private function values( string $form ): array {
		$values = array();

		foreach ( self::FIELDS[ $form ] as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in process().
			if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ) {
				// The REST API validates and sanitizes each value, as it does for every other client: the
				// form hands on what the user typed, so that `x<y` or a percent-encoded address arrive whole.
				$values[ $field ] = wp_unslash( $_POST[ $field ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in process(); sanitized by the REST API.
			}
		}

		return $values;
	}

	/**
	 * Adds the fields a plugin added to a form, such as a captcha, to its request, as a client of
	 * the REST API sends them as further parameters: text fields only, not the fields of the form
	 * itself, and no parameter of the endpoint, of its path (such as the question an answer is
	 * for) or of its arguments, which the parameters of the request would otherwise replace.
	 *
	 * @since 1.0.0
	 *
	 * @param string          $form    Form name.
	 * @param WP_REST_Request $request Request to the REST API.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	private function add_added_fields( string $form, WP_REST_Request $request ): void {
		$own = array_merge( self::OWN, self::FIELDS[ $form ], array_keys( self::PARAMS ) );
		// The endpoint the request goes to, matched as core matches it (`WP_REST_Server::match_request_to_handler()`);
		// the arguments of its handlers include the parameters of its path.
		foreach ( rest_get_server()->get_routes( Controller::NAMESPACE ) as $route => $handlers ) {
			if ( 1 !== preg_match( '@^' . $route . '$@i', $request->get_route() ) ) {
				continue;
			}
			foreach ( is_array( $handlers ) ? $handlers : array() as $handler ) {
				if ( is_array( $handler ) && is_array( $handler['args'] ?? null ) ) {
					$own = array_merge( $own, array_keys( $handler['args'] ) );
				}
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called after the nonce of the form was verified.
		foreach ( $_POST as $key => $value ) {
			if ( ! is_string( $key ) || ! is_string( $value ) || in_array( $key, $own, true ) ) {
				continue;
			}
			// What the plugin that added the field checks, as it would check it in core's forms.
			$request->set_param( $key, wp_unslash( $value ) );
		}
	}

	/**
	 * Adds the profile fields and the uploaded avatar of the account form to a request.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request to the REST API.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array<string, string> Submitted profile field values keyed by input name, to fill the form again after errors.
	 */
	private function add_account_input( WP_REST_Request $request ): array {
		$fields = array();
		$inputs = array();
		foreach ( Services::user_fields()->all() as $field ) {
			$name = self::PROFILE_FIELD_PREFIX . $field->name;
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in process().
			if ( isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ) {
				// The field type decides how the value is sanitized; see User_Fields::set_value().
				$fields[ $field->name ] = wp_unslash( $_POST[ $name ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in process(); sanitized by `User_Fields::set_value()`.
				$inputs[ $name ]        = $fields[ $field->name ];
			}
		}
		$request->set_param( 'fields', $fields );

		// The entry is checked here; the REST API validates the file itself (wp_handle_sideload() with image types only).
		$file = Avatars::file_entry( $_FILES['avatar'] ?? null ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in process(); file_entry() checks every field.
		if ( null !== $file ) {
			// @phpstan-ignore argument.type (The stub of core wants the parts non-empty; with an upload error PHP sends the type and the temporary name empty, and `Avatars::upload()` reports the error.)
			$request->set_file_params( array( 'avatar' => $file ) );
		}

		return $inputs;
	}

	/**
	 * Returns the ID of the post a form relates to.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private function target(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in process().
		return Number::id( isset( $_POST['easyq_post'] ) && is_string( $_POST['easyq_post'] ) ? sanitize_text_field( wp_unslash( $_POST['easyq_post'] ) ) : null );
	}

	/**
	 * Returns the REST route to edit a post.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private function edit_route( int $id ): string {
		$post = Services::posts()->find( $id );

		return match ( $post?->base_type() ) {
			'Q'     => '/questions/' . $id,
			'A'     => '/answers/' . $id,
			default => '/comments/' . $id,
		};
	}

	/**
	 * Returns where to go after a successful submission.
	 *
	 * @since 1.0.0
	 *
	 * @param string $form Form name.
	 * @param int    $id   ID of the created or changed post.
	 * @param string $back Address of the form page.
	 * @return string
	 */
	private function success_url( string $form, int $id, string $back ): string {
		if ( 'account' === $form ) {
			return Routes::url( 'account' );
		}

		if ( 'unsubscribe' === $form || 'newsletter_confirm' === $form ) {
			return Routes::url( 'home' );
		}

		if ( in_array( $form, array( 'favorite', 'notice', 'wall', 'wall_delete', 'message', 'message_delete', 'feedback' ), true ) ) {
			return $back;
		}

		$post     = Services::posts()->find( $id );
		$question = null === $post ? null : Services::post_service()->question_of( $post );

		// After a question was deleted, its page no longer exists.
		if ( null === $post && 'action' === $form ) {
			return Routes::url( 'home' );
		}

		if ( null === $question || 'vote' === $form ) {
			return $back . ( null === $post ? '' : '#easyq-post-' . $post->id );
		}

		return URLs::question( $question ) . ( $post->id === $question->id ? '' : '#easyq-post-' . $post->id );
	}

	/**
	 * Returns the address of the page the form was submitted from.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function back_url(): string {
		// Not wp_get_referer(): it ignores a referer that equals the current address, and forms
		// are always sent to the page they are on. The address is checked like a redirect instead.
		$referer = wp_get_raw_referer();
		$url     = wp_validate_redirect( false === $referer ? '' : $referer, Routes::url( 'home' ) );

		return remove_query_arg( Flash::QUERY_VAR, $url );
	}

	/**
	 * Adds the code of the message to an address.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url   Address, possibly with a fragment.
	 * @param string $token Code of the message, see Flash::code().
	 * @return string
	 */
	private function with_flash( string $url, string $token ): string {
		$fragment = '';
		$hash     = strpos( $url, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $url, $hash );
			$url      = substr( $url, 0, $hash );
		}

		return add_query_arg( Flash::QUERY_VAR, $token, $url ) . $fragment;
	}
}
