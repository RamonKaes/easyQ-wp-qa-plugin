<?php
/**
 * Requests of the REST API behind the buttons of a post.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

use EasyQ\Mail\Notifications;
use EasyQ\Posts\Post;
use EasyQ\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a button of a post, as the Q&A pages and the posts screen show them (`hide`,
 * `approve`, `close` …), into the request of the REST API that does the same, so that every
 * button goes through the same checks as any other client.
 *
 * @since 1.0.0
 */
final class Post_Actions {

	/**
	 * Names of the buttons.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public const NAMES = array( 'select', 'unselect', 'flag', 'unflag', 'clear-flags', 'hide', 'reshow', 'approve', 'reject', 'delete', 'close', 'reopen', 'claim', 'convert', 'move' );

	/**
	 * Returns the request of a button: method, route below the namespace, and parameters.
	 *
	 * Approving and rejecting are for posts awaiting approval, showing again for hidden posts, as
	 * the buttons are shown; for another post the button has nothing to do.
	 *
	 * @since 1.0.0
	 *
	 * @param int                  $post_id Post.
	 * @param string               $action  Name of the button.
	 * @param array<string, mixed> $values  Values of the form of the button: `answer` (select),
	 *                                      `duplicate_of` and `note` (close), `parent` (convert),
	 *                                      `category` (move), `reason` (hide, reject).
	 * @return array{0: string, 1: string, 2: array<string, mixed>}|null Null for no post or no such button.
	 */
	public static function request( int $post_id, string $action, array $values = array() ): ?array {
		$post = Services::posts()->find( $post_id );
		if ( null === $post || ! in_array( $action, self::NAMES, true ) ) {
			return null;
		}

		$status = $post->status();
		if ( ( in_array( $action, array( 'approve', 'reject' ), true ) && Post::STATUS_QUEUED !== $status ) || ( 'reshow' === $action && Post::STATUS_HIDDEN !== $status ) ) {
			return null;
		}

		$item = '/' . match ( $post->base_type() ) {
			Post::QUESTION => 'questions',
			Post::ANSWER   => 'answers',
			Post::COMMENT  => 'comments',
			default        => 'posts',
		} . '/' . $post->id;

		$close = array( 'closed' => true );
		foreach ( array( 'duplicate_of', 'note' ) as $field ) {
			if ( isset( $values[ $field ] ) && '' !== $values[ $field ] ) {
				$close[ $field ] = $values[ $field ];
			}
		}

		return match ( $action ) {
			'select'            => array( 'PATCH', $item, array( 'selected_answer' => $values['answer'] ?? '' ) ),
			'unselect'          => array( 'PATCH', $item, array( 'selected_answer' => null ) ),
			'flag', 'unflag'    => array( 'PATCH', '/posts/' . $post->id . '/flag', array( 'flag' => 'flag' === $action ) ),
			'clear-flags'       => array( 'DELETE', '/posts/' . $post->id . '/flags', array() ),
			'hide', 'reject'    => array( 'PATCH', $item, array( 'status' => Post::STATUS_HIDDEN ) + ( is_string( $values['reason'] ?? null ) && '' !== $values['reason'] ? array( 'reason' => $values['reason'] ) : array() ) ),
			'reshow', 'approve' => array( 'PATCH', $item, array( 'status' => Post::STATUS_NORMAL ) ),
			'delete'            => array( 'DELETE', $item, array( 'force' => true ) ),
			'close'             => array( 'PATCH', $item, $close ),
			'reopen'            => array( 'PATCH', $item, array( 'closed' => false ) ),
			'claim'             => array( 'PATCH', $item, array( 'author' => get_current_user_id() ) ),
			'convert'           => array( 'POST', $item . '/convert', array_intersect_key( $values, array( 'parent' => true ) ) ),
			default             => array( 'PATCH', $item, array( 'category' => '' === ( $values['category'] ?? '' ) ? null : $values['category'] ) ),
		};
	}

	/**
	 * Runs a button through the REST API, as the current user.
	 *
	 * @since 1.0.0
	 *
	 * @param int                  $post_id Post.
	 * @param string               $action  Name of the button.
	 * @param array<string, mixed> $values  Values of its form.
	 * @return \WP_REST_Response|null Null for no post or no such button.
	 */
	public static function run( int $post_id, string $action, array $values = array() ): ?\WP_REST_Response {
		$request = self::request( $post_id, $action, $values );
		if ( null === $request ) {
			return null;
		}

		[ $method, $route, $params ] = $request;

		$rest = new \WP_REST_Request( $method, '/' . Controller::NAMESPACE . $route );
		foreach ( $params as $key => $value ) {
			$rest->set_param( $key, $value );
		}

		return rest_do_request( $rest );
	}

	/**
	 * Hides posts one by one through the REST API, as the current user, each through `status`
	 * of its route and its checks, as the "Hide all posts" buttons of Question2Answer hide each
	 * post (`qa_post_set_status()` in `qa-include/pages/ip.php` and `pages/user-profile.php`).
	 *
	 * @since 1.1.0
	 *
	 * @param int[] $post_ids Posts, comments and answers before their questions.
	 * @return int Number of posts hidden.
	 */
	public static function hide_all( array $post_ids ): int {
		$hidden = 0;
		// A measure against a spammer or a troll, not a decision about one post: no email per post.
		Notifications::tell_authors_of_hidden_posts( false );
		foreach ( $post_ids as $post_id ) {
			$post = Services::posts()->find( $post_id );
			// Hiding a question earlier in the loop does not hide its answers, so each post is checked when it comes.
			if ( null === $post || $post->is_hidden() ) {
				// Not covered: the lists hold no hidden posts; this guards a post hidden or deleted while the loop runs.
				continue;
			}

			$response = self::run( $post_id, 'hide' );
			if ( null !== $response && ! $response->is_error() ) {
				++$hidden;
			}
		}
		Notifications::tell_authors_of_hidden_posts( true );

		return $hidden;
	}
}
