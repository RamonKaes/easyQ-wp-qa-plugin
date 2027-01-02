<?php
/**
 * Rendering of user blocks.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Blocks\Render;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Enhanced_Pagination;
use EasyQ\Blocks\Lists;
use EasyQ\Blocks\Render;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\URLs;
use EasyQ\Points\Points;
use EasyQ\Posts\Content_Renderer;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;
use EasyQ\Users\User_Query;
use EasyQ\Users\User_Status;
use EasyQ\Util\Number;
use WP_Block;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Renders user lists, profiles and their parts.
 *
 * Every part reads the user from the context `easyq/userId`, or uses the user
 * of the current profile page.
 *
 * @since 1.0.0
 */
final class Users_Render {

	/**
	 * Renders a user with the inner blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks (unused; rendered with the user).
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user( array $attributes, string $content, WP_Block $block ): string {
		$id   = Number::id( $attributes['userId'] ?? null );
		$user = 0 < $id ? get_userdata( $id ) : Block_Context::router()->current()?->user();

		// The router shows only profiles that are shown; a user chosen in the block is checked the same way.
		if ( ! $user instanceof WP_User || ! Services::user_query()->is_shown( $user, Block_Context::viewer()->user_id ) ) {
			return '';
		}

		return sprintf(
			'<%1$s %2$s>%3$s</%1$s>',
			Render::tag_name( 'user', $attributes ),
			get_block_wrapper_attributes(),
			Render::inner_blocks( $block, array( 'easyq/userId' => $user->ID ) )
		);
	}

	/**
	 * Renders the user list container.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @return string
	 */
	public static function user_query( array $attributes, string $content ): string {
		$query  = is_array( $attributes['query'] ?? null ) ? $attributes['query'] : array();
		$reason = self::permission_error( self::sort( $query ) );

		return Enhanced_Pagination::region( sprintf( '<%1$s %2$s>%3$s</%1$s>', Render::tag_name( 'user-query', $attributes ), get_block_wrapper_attributes(), null === $reason ? $content : Forms::permission_message( $reason ) ), $attributes );
	}

	/**
	 * Renders each user of the list with the inner blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks (unused; rendered per user).
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_template( array $attributes, string $content, WP_Block $block ): string {
		$list_id  = Block_Context::list_id( $block );
		$query    = is_array( $block->context['easyq/userQuery'] ?? null ) ? $block->context['easyq/userQuery'] : array();
		$sort     = self::sort( $query );
		$page_var = ! empty( $query['inherit'] ) ? Lists::MAIN_PAGE_VAR : 'easyq_page_' . $list_id;
		$page     = Lists::requested_page( $page_var );
		$per_page = Number::int_in_range( $query['perPage'] ?? null, 1 ) ?? Options::get_int( 'lists', 'page_size_users' );
		$per_page = max( 1, min( User_Query::MAX_PER_PAGE, $per_page ) );

		if ( 'favorites' === ( $query['sort'] ?? '' ) ) {
			$ids   = Services::favorites()->shown_users( (int) Block_Context::viewer()->user_id );
			$found = array(
				'ids'   => array_slice( $ids, ( $page - 1 ) * $per_page, $per_page ),
				'total' => count( $ids ),
			);
		} else {
			$found = null === self::permission_error( $sort )
				? Services::user_query()->find( $sort, $page, $per_page, Block_Context::viewer()->user_id )
				: array(
					'ids'   => array(),
					'total' => 0,
				);
		}

		Lists::store( $list_id, $found['ids'], $found['total'], $page, $per_page, $page_var );

		if ( array() === $found['ids'] ) {
			return '';
		}

		Services::user_query()->prime( $found['ids'] );

		$items = '';
		foreach ( $found['ids'] as $id ) {
			$items .= sprintf( '<li>%s</li>', Render::inner_blocks( $block, array( 'easyq/userId' => $id ) ) );
		}

		return sprintf( '<ul %s>%s</ul>', get_block_wrapper_attributes( array( 'class' => 'wp-block-post-template' ) ), $items );
	}

	/**
	 * Renders the name of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_name( array $attributes, string $content, WP_Block $block ): string {
		$user = Block_Context::user( $block );
		if ( null === $user ) {
			return '';
		}

		$name = esc_html( $user->display_name );

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes(),
			( $attributes['isLink'] ?? true ) ? sprintf( '<a href="%s"%s>%s</a>', esc_url( URLs::user( $user ) ), Render::link_attributes( array( 'linkTarget' => $attributes['linkTarget'] ?? '_self' ) ), $name ) : $name
		);
	}

	/**
	 * Renders the avatar of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_avatar( array $attributes, string $content, WP_Block $block ): string {
		$user = Block_Context::user( $block );
		if ( null === $user ) {
			return '';
		}

		$size    = Number::clamp( $attributes['avatarSize'] ?? null, 96, 16 );
		$is_link = (bool) ( $attributes['isLink'] ?? false );

		// A linked avatar names where it leads; a new tab is announced, as the core Avatar block
		// does with its label. Without a link the image names the user as core's does (F-463).
		$alt = $user->display_name;
		if ( '_blank' === ( $attributes['linkTarget'] ?? '_self' ) ) {
			/* translators: %s: user name. */
			$alt = sprintf( __( '%s (opens in a new tab)', 'easyq' ), $user->display_name );
		}
		/* translators: %s: user name. */
		$avatar = Render::avatar( $user->ID, $size, $is_link ? $alt : sprintf( __( '%s Avatar', 'easyq' ), $user->display_name ), Render::shadow_style( $attributes ) );

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => 'wp-block-avatar' ) ),
			$is_link ? sprintf( '<a class="wp-block-avatar__link" href="%s"%s>%s</a>', esc_url( URLs::user( $user ) ), Render::link_attributes( array( 'linkTarget' => $attributes['linkTarget'] ?? '_self' ) ), $avatar ) : $avatar
		);
	}

	/**
	 * Renders the points of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_points( array $attributes, string $content, WP_Block $block ): string {
		$user = Block_Context::user( $block );
		if ( null === $user ) {
			return '';
		}

		$points = Services::points()->get( $user->ID );
		$rank   = ! empty( $attributes['showRank'] ) ? Services::points()->rank( $user->ID ) : null;
		// One sentence with the rank, so a language can order the parts (F-464).
		if ( null === $rank ) {
			/* translators: %s: number of points. */
			$text = sprintf( _n( '%s point', '%s points', $points, 'easyq' ), Render::number( $points ) );
		} else {
			/* translators: 1: number of points, 2: rank of the user by points. */
			$text = sprintf( _n( '%1$s point (ranked #%2$s)', '%1$s points (ranked #%2$s)', $points, 'easyq' ), Render::number( $points ), number_format_i18n( $rank ) );
		}

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), esc_html( $text ) );
	}

	/**
	 * Renders the title of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_title( array $attributes, string $content, WP_Block $block ): string {
		$user  = Block_Context::user( $block );
		$title = null === $user ? '' : Services::user_titles()->title( $user->ID );

		return '' === $title ? '' : sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), esc_html( $title ) );
	}

	/**
	 * Renders the public profile of a user: biography, website and the profile fields the viewer may see.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_fields( array $attributes, string $content, WP_Block $block ): string {
		$user = Block_Context::user( $block );
		if ( null === $user ) {
			return '';
		}

		// The rows are `website`, `about` and the names of the profile fields.
		$fields = Services::user_fields()->all();
		$rows   = Render::rows( $attributes, array_merge( array( 'website', 'about' ), array_map( static fn ( $field ): string => $field->name, $fields ) ) );

		$items = '';
		if ( '' !== $user->user_url && in_array( 'website', $rows, true ) ) {
			$items .= self::item( __( 'Website', 'easyq' ), sprintf( '<a href="%1$s" rel="%3$s">%2$s</a>', esc_url( $user->user_url ), esc_html( $user->user_url ), esc_attr( implode( ' ', Content_Renderer::rel( $user->user_url, array(), false ) ) ) ) );
		}
		if ( '' !== $user->description && in_array( 'about', $rows, true ) ) {
			$items .= self::item( __( 'About', 'easyq' ), wpautop( esc_html( $user->description ) ) );
		}

		$viewer = Block_Context::viewer();
		foreach ( $fields as $field ) {
			if ( ! in_array( $field->name, $rows, true ) ) {
				continue;
			}
			$value = Services::user_fields()->value( $user->ID, $field );
			if ( '' === $value || ( null !== $field->permit && ! Services::permissions()->meets( $field->permit, $viewer ) ) ) {
				continue;
			}

			$html = match ( true ) {
				$field->is_link()       => sprintf( '<a href="%1$s" rel="%3$s">%2$s</a>', esc_url( $value ), esc_html( $value ), esc_attr( implode( ' ', Content_Renderer::rel( $value, array(), false ) ) ) ),
				$field->is_multi_line() => wpautop( esc_html( $value ) ),
				default                 => esc_html( $value ),
			};

			$items .= self::item( $field->display_label(), $html );
		}

		return '' === $items ? '' : sprintf( '<dl %s>%s</dl>', get_block_wrapper_attributes(), $items );
	}

	/**
	 * Renders membership, points, posts and votes of a user.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_stats( array $attributes, string $content, WP_Block $block ): string {
		$user = Block_Context::user( $block );
		if ( null === $user ) {
			return '';
		}

		$stats  = Services::points()->stats( $user->ID );
		$rank   = Services::points()->rank( $user->ID );
		$number = static fn ( string $key ): string => Render::number( $stats[ $key ] ?? 0 );
		$items  = '';

		$rows = Render::rows( $attributes, array( 'member', 'level', 'points', 'questions', 'answers', 'comments', 'votes_given', 'votes_received' ) );
		foreach ( $rows as $row ) {
			switch ( $row ) {
				case 'member':
					$registered = (int) strtotime( $user->user_registered . ' UTC' );
					if ( $registered > 0 && Services::user_query()->shows_registration( $user, Block_Context::viewer()->user_id ) ) {
						$items .= self::item( __( 'Member for', 'easyq' ), esc_html( human_time_diff( $registered ) ) );
					}
					break;
				case 'level':
					// Apart from the title of the points, as Question2Answer's "Type" (users/member_type).
					$level  = Services::user_levels()->level( $user->ID ) ?? Levels::BASIC;
					$items .= self::item( __( 'Level', 'easyq' ), esc_html( Levels::labels()[ $level ] ?? '' ) );
					break;
				case 'points':
					$points = $number( 'points' );
					if ( null !== $rank ) {
						/* translators: 1: number of points, 2: rank of the user by points. */
						$points = sprintf( __( '%1$s (ranked #%2$s)', 'easyq' ), $points, number_format_i18n( $rank ) );
					}
					$points = esc_html( $points );
					$items .= self::item( __( 'Points', 'easyq' ), $points );
					break;
				case 'questions':
					$items .= self::item( __( 'Questions', 'easyq' ), esc_html( $number( Points::QUESTIONS ) ) );
					break;
				case 'answers':
					$items .= self::item(
						__( 'Answers', 'easyq' ),
						esc_html(
							sprintf(
								/* translators: 1: number of answers, 2: number of answers selected as best answer. */
								__( '%1$s (%2$s selected as best)', 'easyq' ),
								$number( Points::ANSWERS ),
								$number( Points::ANSWERS_SELECTED )
							)
						)
					);
					break;
				case 'comments':
					$items .= self::item( __( 'Comments', 'easyq' ), esc_html( $number( Points::COMMENTS ) ) );
					break;
				case 'votes_given':
					$given_up   = ( $stats[ Points::QUESTION_UPVOTES ] ?? 0 ) + ( $stats[ Points::ANSWER_UPVOTES ] ?? 0 ) + ( $stats[ Points::COMMENT_UPVOTES ] ?? 0 );
					$given_down = ( $stats[ Points::QUESTION_DOWNVOTES ] ?? 0 ) + ( $stats[ Points::ANSWER_DOWNVOTES ] ?? 0 ) + ( $stats[ Points::COMMENT_DOWNVOTES ] ?? 0 );
					$items     .= self::item( __( 'Votes given', 'easyq' ), esc_html( self::votes( $given_up, $given_down ) ) );
					break;
				default:
					$items .= self::item( __( 'Votes received', 'easyq' ), esc_html( self::votes( $stats[ Points::UPVOTES_RECEIVED ] ?? 0, $stats[ Points::DOWNVOTES_RECEIVED ] ?? 0 ) ) );
			}
		}

		return '' === $items ? '' : sprintf( '<dl %s>%s</dl>', get_block_wrapper_attributes(), $items );
	}

	/**
	 * Renders links to the sections of a profile.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function user_navigation( array $attributes, string $content, WP_Block $block ): string {
		$user = Block_Context::user( $block );
		if ( null === $user ) {
			return '';
		}

		$route   = Block_Context::router()->current();
		$current = null !== $route && 'user' === $route->name && $route->user()?->ID === $user->ID ? (string) $route->section : null;
		$stats   = Services::points()->stats( $user->ID );
		$links   = array(
			''          => __( 'Profile', 'easyq' ),
			/* translators: %s: number of questions. */
			'questions' => sprintf( __( 'Questions (%s)', 'easyq' ), Render::number( $stats[ Points::QUESTIONS ] ?? 0 ) ),
			/* translators: %s: number of answers. */
			'answers'   => sprintf( __( 'Answers (%s)', 'easyq' ), Render::number( $stats[ Points::ANSWERS ] ?? 0 ) ),
			'activity'  => __( 'Recent activity', 'easyq' ),
		);
		if ( Options::get_bool( 'users', 'allow_user_walls' ) ) {
			$links['wall'] = __( 'Wall', 'easyq' );
		}

		$items = '';
		foreach ( $links as $section => $label ) {
			$items .= sprintf(
				'<a href="%s"%s>%s</a>',
				esc_url( URLs::user( $user, '' === $section ? null : $section ) ),
				$current === $section ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}

		$viewer = Block_Context::viewer();

		// The pages of the user's own, on their own profile, as in Question2Answer
		// (`qa_user_sub_navigation()` with `$ismyuser`).
		if ( $viewer->user_id === $user->ID ) {
			$own = array(
				'account'   => __( 'My account', 'easyq' ),
				'favorites' => __( 'My favorites', 'easyq' ),
			);
			if ( Options::get_bool( 'users', 'allow_private_messages' ) && Options::get_bool( 'users', 'show_message_history' ) ) {
				$own['messages'] = __( 'Private messages', 'easyq' );
			}
			foreach ( $own as $name => $label ) {
				$items .= sprintf( '<a href="%s">%s</a>', esc_url( Routes::url( $name ) ), esc_html( $label ) );
			}
		} elseif ( null !== $viewer->user_id && null === Services::messages()->message_error( $viewer, $user ) ) {
			$items .= sprintf( '<a href="%s">%s</a>', esc_url( Routes::url( 'message', $user->user_nicename ) ), esc_html__( 'Send a private message', 'easyq' ) );
		}

		return sprintf(
			'<nav %s aria-label="%s">%s</nav>',
			get_block_wrapper_attributes(),
			/* translators: %s: user name. */
			esc_attr( sprintf( __( 'Profile of %s', 'easyq' ), $user->display_name ) ),
			$items
		) . self::moderation_buttons( $user, $viewer );
	}

	/**
	 * Renders the buttons to approve, block or unblock a user and to hide all posts of a blocked
	 * user, for moderators, as on the profile page of Question2Answer; they work without
	 * JavaScript, through the REST API.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user   User of the profile.
	 * @param Actor   $viewer Viewer.
	 * @return string
	 */
	private static function moderation_buttons( WP_User $user, Actor $viewer ): string {
		if ( ! User_Status::may_moderate( $viewer, $user->ID ) ) {
			return '';
		}

		$buttons = array();
		if ( Options::get_bool( 'spam', 'moderate_users' ) && User_Status::awaits_approval( $user->ID ) && User_Status::may_be_approved( $user->ID ) ) {
			$buttons[] = Render::action_button( 'user_action', $user->ID, __( 'Approve user', 'easyq' ), array( 'easyq_action' => 'approve' ) );
		}
		// Moderators and higher levels are not blocked, as in Question2Answer; a blocked user of
		// any level is unblocked (F-552).
		if ( User_Status::is_blocked( $user->ID ) ) {
			$buttons[] = Render::action_button( 'user_action', $user->ID, __( 'Unblock user', 'easyq' ), array( 'easyq_action' => 'unblock' ) );
		} elseif ( User_Status::may_be_blocked( $user->ID ) ) {
			$buttons[] = Render::action_button( 'user_action', $user->ID, __( 'Block user', 'easyq' ), array( 'easyq_action' => 'block' ) );
		}
		// Beside "Unblock user" only, as in Question2Answer (`hideall` in `qa-include/pages/user-profile.php`).
		if ( User_Status::is_blocked( $user->ID ) && User_Status::may_hide_posts( $viewer, $user->ID ) ) {
			$buttons[] = Render::action_button( 'user_action', $user->ID, __( 'Hide all posts', 'easyq' ), array( 'easyq_action' => 'hide-all' ) );
		}

		return array() === $buttons ? '' : Render::buttons( implode( '', $buttons ) );
	}

	/**
	 * Returns the sort order of a user list.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $query Block query.
	 * @return string One of the User_Query::SORTS keys.
	 */
	public static function sort( array $query ): string {
		if ( ! empty( $query['inherit'] ) && 'users' === Block_Context::router()->current()?->name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the list sort order.
			$sort = isset( $_GET['sort'] ) && is_string( $_GET['sort'] ) ? sanitize_key( $_GET['sort'] ) : '';
		} else {
			$sort = is_string( $query['sort'] ?? null ) ? $query['sort'] : '';
		}

		return array_key_exists( $sort, User_Query::SORTS ) ? $sort : 'points';
	}

	/**
	 * Returns why the viewer may not see a user list.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sort Sort order.
	 * @return string|null Permission error reason, or null if allowed.
	 */
	public static function permission_error( string $sort ): ?string {
		$option = User_Query::SORTS[ $sort ] ?? null;

		return Services::permissions()->error( $option ?? 'permit_view_q_page', Block_Context::viewer(), check_blocks: false, maximum_level: true );
	}

	/**
	 * Returns a term and its description.
	 *
	 * @since 1.0.0
	 *
	 * @param string $term Term, not escaped.
	 * @param string $html Description, escaped HTML.
	 * @return string
	 */
	private static function item( string $term, string $html ): string {
		return sprintf( '<dt>%s</dt><dd>%s</dd>', esc_html( $term ), $html );
	}

	/**
	 * Formats up and down votes.
	 *
	 * @since 1.0.0
	 *
	 * @param int $up   Upvotes.
	 * @param int $down Downvotes.
	 * @return string
	 */
	private static function votes( int $up, int $down ): string {
		/* translators: 1: number of upvotes, 2: number of downvotes. */
		return sprintf( __( '%1$s up, %2$s down', 'easyq' ), Render::number( $up ), Render::number( $down ) );
	}
}
