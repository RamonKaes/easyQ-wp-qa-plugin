<?php
/**
 * Event dispatching.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Events;

use EasyQ\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Reports events as WordPress actions.
 *
 * Every event fires the action of its own, named as core names its actions
 * (`easyq_post_question`, `easyq_before_delete_question` as `before_delete_post`), and the
 * generic action `easyq_event`, which passes the name Question2Answer gives the event (`q_post`),
 * so that event logs carry over. See docs/hooks.md for the list of events.
 *
 * Events core reports itself have no action of easyQ: registering, logging in and out, setting
 * and resetting a password, and saving a profile in WordPress (`user_register`, `wp_login`,
 * `wp_logout`, `wp_set_password`, `after_password_reset`, `profile_update`).
 *
 * @since 1.0.0
 */
final class Events {

	/**
	 * Every event easyQ dispatches, as `docs/hooks.md` lists them: the name Question2Answer gives
	 * it, and the name of its action without the prefix `easyq_`.
	 *
	 * The method dispatch() refuses others with `_doing_it_wrong()`, so a new event cannot go
	 * undocumented: the test suite fails on it, and `Docs_Test` compares this list with the document.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	public const HOOKS = array(
		'q_post'          => 'post_question',
		'q_queue'         => 'queue_question',
		'q_edit'          => 'edit_question',
		'q_requeue'       => 'requeue_question',
		'q_approve'       => 'approve_question',
		'q_reject'        => 'reject_question',
		'q_hide'          => 'hide_question',
		'q_reshow'        => 'reshow_question',
		'q_close'         => 'close_question',
		'q_reopen'        => 'reopen_question',
		'q_move'          => 'move_question',
		'q_claim'         => 'claim_question',
		'q_delete_before' => 'before_delete_question',
		'q_delete'        => 'deleted_question',
		'q_vote_up'       => 'upvote_question',
		'q_vote_down'     => 'downvote_question',
		'q_vote_nil'      => 'unvote_question',
		'q_flag'          => 'flag_question',
		'q_unflag'        => 'unflag_question',
		'q_clearflags'    => 'clear_question_flags',
		'a_post'          => 'post_answer',
		'a_queue'         => 'queue_answer',
		'a_edit'          => 'edit_answer',
		'a_requeue'       => 'requeue_answer',
		'a_approve'       => 'approve_answer',
		'a_reject'        => 'reject_answer',
		'a_hide'          => 'hide_answer',
		'a_reshow'        => 'reshow_answer',
		'a_select'        => 'select_answer',
		'a_unselect'      => 'unselect_answer',
		'a_to_c'          => 'convert_answer_to_comment',
		'a_claim'         => 'claim_answer',
		'a_delete_before' => 'before_delete_answer',
		'a_delete'        => 'deleted_answer',
		'a_vote_up'       => 'upvote_answer',
		'a_vote_down'     => 'downvote_answer',
		'a_vote_nil'      => 'unvote_answer',
		'a_flag'          => 'flag_answer',
		'a_unflag'        => 'unflag_answer',
		'a_clearflags'    => 'clear_answer_flags',
		'c_post'          => 'post_comment',
		'c_queue'         => 'queue_comment',
		'c_edit'          => 'edit_comment',
		'c_requeue'       => 'requeue_comment',
		'c_approve'       => 'approve_comment',
		'c_reject'        => 'reject_comment',
		'c_hide'          => 'hide_comment',
		'c_reshow'        => 'reshow_comment',
		'c_claim'         => 'claim_comment',
		'c_delete_before' => 'before_delete_comment',
		'c_delete'        => 'deleted_comment',
		'c_vote_up'       => 'upvote_comment',
		'c_vote_down'     => 'downvote_comment',
		'c_vote_nil'      => 'unvote_comment',
		'c_flag'          => 'flag_comment',
		'c_unflag'        => 'unflag_comment',
		'c_clearflags'    => 'clear_comment_flags',
		'u_confirmed'     => 'confirm_user_email',
		'u_save'          => 'profile_update',
		'u_level'         => 'set_user_level',
		'u_block'         => 'block_user',
		'u_unblock'       => 'unblock_user',
		'u_delete_before' => 'before_delete_user_data',
		'u_delete'        => 'deleted_user_data',
		'q_favorite'      => 'favorite_question',
		'q_unfavorite'    => 'unfavorite_question',
		'u_favorite'      => 'favorite_user',
		'u_unfavorite'    => 'unfavorite_user',
		'tag_favorite'    => 'favorite_tag',
		'tag_unfavorite'  => 'unfavorite_tag',
		'cat_favorite'    => 'favorite_category',
		'cat_unfavorite'  => 'unfavorite_category',
		'u_wall_post'     => 'post_on_wall',
		'u_wall_delete'   => 'deleted_wall_post',
		'u_message'       => 'send_message',
		'search'          => 'search_questions',
		'feedback'        => 'send_feedback',
		'ip_block'        => 'block_ip',
		'ip_unblock'      => 'unblock_ip',
	);

	/**
	 * Fires an event.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $event  Event name as Question2Answer names it, e.g. `q_post`.
	 * @param array<string, mixed> $params Event parameters.
	 * @param Actor                $actor  Who caused the event.
	 */
	public static function dispatch( string $event, array $params, Actor $actor ): void {
		if ( ! isset( self::HOOKS[ $event ] ) ) {
			_doing_it_wrong( __METHOD__, esc_html( sprintf( 'The event "%s" is not listed in Events::HOOKS.', $event ) ), '1.0.0' );
			return;
		}
		$hook = self::HOOKS[ $event ];

		/**
		 * Fires when an easyQ event happens, such as a question that was posted.
		 *
		 * The dynamic portion of the hook name, `$hook`, refers to the event, as listed in
		 * `docs/hooks.md`.
		 *
		 * Possible hook names include:
		 *
		 *  - `easyq_post_question`
		 *  - `easyq_queue_question`
		 *  - `easyq_edit_question`
		 *  - `easyq_requeue_question`
		 *  - `easyq_approve_question`
		 *  - `easyq_reject_question`
		 *  - `easyq_hide_question`
		 *  - `easyq_reshow_question`
		 *  - `easyq_close_question`
		 *  - `easyq_reopen_question`
		 *  - `easyq_move_question`
		 *  - `easyq_claim_question`
		 *  - `easyq_before_delete_question`
		 *  - `easyq_deleted_question`
		 *  - `easyq_upvote_question`
		 *  - `easyq_downvote_question`
		 *  - `easyq_unvote_question`
		 *  - `easyq_flag_question`
		 *  - `easyq_unflag_question`
		 *  - `easyq_clear_question_flags`
		 *  - `easyq_post_answer`
		 *  - `easyq_queue_answer`
		 *  - `easyq_edit_answer`
		 *  - `easyq_requeue_answer`
		 *  - `easyq_approve_answer`
		 *  - `easyq_reject_answer`
		 *  - `easyq_hide_answer`
		 *  - `easyq_reshow_answer`
		 *  - `easyq_select_answer`
		 *  - `easyq_unselect_answer`
		 *  - `easyq_convert_answer_to_comment`
		 *  - `easyq_claim_answer`
		 *  - `easyq_before_delete_answer`
		 *  - `easyq_deleted_answer`
		 *  - `easyq_upvote_answer`
		 *  - `easyq_downvote_answer`
		 *  - `easyq_unvote_answer`
		 *  - `easyq_flag_answer`
		 *  - `easyq_unflag_answer`
		 *  - `easyq_clear_answer_flags`
		 *  - `easyq_post_comment`
		 *  - `easyq_queue_comment`
		 *  - `easyq_edit_comment`
		 *  - `easyq_requeue_comment`
		 *  - `easyq_approve_comment`
		 *  - `easyq_reject_comment`
		 *  - `easyq_hide_comment`
		 *  - `easyq_reshow_comment`
		 *  - `easyq_claim_comment`
		 *  - `easyq_before_delete_comment`
		 *  - `easyq_deleted_comment`
		 *  - `easyq_upvote_comment`
		 *  - `easyq_downvote_comment`
		 *  - `easyq_unvote_comment`
		 *  - `easyq_flag_comment`
		 *  - `easyq_unflag_comment`
		 *  - `easyq_clear_comment_flags`
		 *  - `easyq_confirm_user_email`
		 *  - `easyq_profile_update`
		 *  - `easyq_set_user_level`
		 *  - `easyq_block_user`
		 *  - `easyq_unblock_user`
		 *  - `easyq_before_delete_user_data`
		 *  - `easyq_deleted_user_data`
		 *  - `easyq_favorite_question`
		 *  - `easyq_unfavorite_question`
		 *  - `easyq_favorite_user`
		 *  - `easyq_unfavorite_user`
		 *  - `easyq_favorite_tag`
		 *  - `easyq_unfavorite_tag`
		 *  - `easyq_favorite_category`
		 *  - `easyq_unfavorite_category`
		 *  - `easyq_post_on_wall`
		 *  - `easyq_deleted_wall_post`
		 *  - `easyq_send_message`
		 *  - `easyq_search_questions`
		 *  - `easyq_send_feedback`
		 *  - `easyq_block_ip`
		 *  - `easyq_unblock_ip`
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $params Event parameters.
		 * @param Actor                $actor  Who caused the event.
		 */
		do_action( "easyq_{$hook}", $params, $actor );

		/**
		 * Fires for every easyQ event.
		 *
		 * @since 1.0.0
		 *
		 * @param string               $event  Event name as Question2Answer names it, e.g. `q_post`.
		 * @param array<string, mixed> $params Event parameters.
		 * @param Actor                $actor  Who caused the event.
		 */
		do_action( 'easyq_event', $event, $params, $actor );
	}
}
