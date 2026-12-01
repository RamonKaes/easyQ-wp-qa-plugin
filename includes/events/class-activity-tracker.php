<?php
/**
 * Write activity tracking.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Events;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Users\Site_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Records when users and anonymous visitors last changed something.
 *
 * Ported from Question2Answer `qa-event-limits.php`, which stores the time and
 * IP address of the last write action. easyQ stores the time for users (no IP
 * address) and both for anonymous visitor cookies.
 *
 * @since 1.0.0
 */
final class Activity_Tracker {

	/**
	 * User meta key with the time of the last write action (Unix timestamp).
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const LAST_WRITE_META = 'easyq_last_write';

	/**
	 * Event name suffixes and names that count as write actions.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const WRITE_ACTIONS = array(
		'_approve',
		'_claim',
		'_clearflags',
		'_delete',
		'_edit',
		'_favorite',
		'_flag',
		'_hide',
		'_post',
		'_queue',
		'_reject',
		'_reshow',
		'_unfavorite',
		'_unflag',
		'_vote_down',
		'_vote_nil',
		'_vote_up',
		'a_select',
		'a_to_c',
		'a_unselect',
		'q_close',
		'q_move',
		'q_reopen',
		'u_block',
		'u_level',
		'u_message',
		'u_save',
		'u_unblock',
	);

	/**
	 * Hooks the tracker into the easyQ events.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'easyq_event', array( $this, 'track' ), 10, 3 );
		// Changes of a profile or a password, which core reports itself, as Question2Answer counts
		// `u_edit`, `u_save` and `u_password` among the writes.
		add_action( 'profile_update', array( $this, 'track_user_change' ) );
		add_action( 'wp_set_password', array( $this, 'track_user_change' ) );
	}

	/**
	 * Records a change of a profile or a password as a write of the current user.
	 *
	 * @since 1.0.0
	 */
	public function track_user_change(): void {
		$this->track( 'u_save', array(), Actor::current() );
	}

	/**
	 * Records a write action.
	 *
	 * @since 1.0.0
	 *
	 * @param string               $event  Event name.
	 * @param array<string, mixed> $params Event parameters.
	 * @param Actor                $actor  Who caused the event.
	 */
	public function track( string $event, array $params, Actor $actor ): void {
		$suffix = strstr( $event, '_' );
		if ( ! in_array( $event, self::WRITE_ACTIONS, true ) && ! in_array( $suffix, self::WRITE_ACTIONS, true ) ) {
			return;
		}

		if ( null !== $actor->user_id ) {
			Site_Meta::update( $actor->user_id, self::LAST_WRITE_META, time() );
			return;
		}

		if ( null !== $actor->cookie_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			DB::wpdb()->update(
				Schema::table( 'cookies' ),
				array(
					'written'    => DB::now(),
					'written_ip' => $actor->stored_ip(),
				),
				array( 'id' => $actor->cookie_id )
			);
		}
	}
}
