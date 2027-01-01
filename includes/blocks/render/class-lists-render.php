<?php
/**
 * Rendering of list blocks.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Blocks\Render;

use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Enhanced_Pagination;
use EasyQ\Blocks\Editor_Preview;
use EasyQ\Blocks\Lists;
use EasyQ\Blocks\Render;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Util\Number;
use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Renders question lists, the question block and the answer and comment lists.
 *
 * @since 1.0.0
 */
final class Lists_Render {

	/**
	 * Query parameter with the post whose comments are all shown.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const SHOW_COMMENTS_VAR = 'easyq_comments';

	/**
	 * Query parameter with the answer or comment an address leads to: the page of the answers
	 * and the comment list open where it is, as `show` of Question2Answer
	 * (`qa-include/pages/question.php`).
	 *
	 * @since 1.1.0
	 *
	 * @var string
	 */
	public const SHOW_VAR = 'easyq_show';

	/**
	 * Returns the answer or comment the address leads to.
	 *
	 * @since 1.1.0
	 *
	 * @return int|null
	 */
	public static function shown_post_id(): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which post to show.
		$id = Number::id( isset( $_GET[ self::SHOW_VAR ] ) && is_string( $_GET[ self::SHOW_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::SHOW_VAR ] ) ) : null );

		return $id > 0 ? $id : null;
	}

	/**
	 * Renders the question list container.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @return string
	 */
	public static function question_query( array $attributes, string $content ): string {
		return Enhanced_Pagination::region( sprintf( '<%1$s %2$s>%3$s</%1$s>', Render::tag_name( 'question-query', $attributes ), get_block_wrapper_attributes(), $content ), $attributes );
	}

	/**
	 * Renders each question of the list with the inner blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks (unused; rendered per question).
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function question_template( array $attributes, string $content, WP_Block $block ): string {
		$list_id = Block_Context::list_id( $block );
		$query   = is_array( $block->context['easyq/query'] ?? null ) ? $block->context['easyq/query'] : array();
		$result  = Query_Resolver::questions( $query, $list_id );
		$items   = array();

		// The blocks of every item ask for the votes and flags of the viewer and for the authors; load them at once.
		$viewer = Block_Context::viewer();
		Services::votes()->prime_page( $result['ids'], $viewer );
		$shown = $result['ids'];
		$users = array();
		foreach ( $result['activity'] as $activity ) {
			if ( null !== $activity ) {
				$shown[] = $activity->post_id;
				$users[] = $activity->user_id;
			}
		}
		Render::prime_authors( Services::posts()->find_many( $shown ), $users );

		foreach ( $result['ids'] as $index => $id ) {
			$activity = $result['activity'][ $index ] ?? null;
			$items[]  = array(
				'id'      => null === $activity ? $id : $activity->post_id,
				'context' => array(
					'easyq/postId'   => $id,
					'easyq/activity' => $activity?->to_context(),
				),
			);
		}

		return self::render_items( $block, $items );
	}

	/**
	 * Renders pagination links for the nearest list.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function query_pagination( array $attributes, string $content, WP_Block $block ): string {
		$result = Lists::get( Block_Context::list_id( $block ) );
		// The editor renders the block without its list: three pages show what it looks like,
		// as the Query Pagination block of core previews its links.
		if ( null === $result && Editor_Preview::active() ) {
			$result = array(
				'ids'      => array(),
				'total'    => 3,
				'per_page' => 1,
				'page'     => 2,
				'page_var' => Lists::MAIN_PAGE_VAR,
			);
		}
		if ( null === $result || $result['total'] <= $result['per_page'] ) {
			return '';
		}

		$pages  = (int) ceil( $result['total'] / $result['per_page'] );
		$arrows = array(
			'arrow'   => array( '←', '→' ),
			'chevron' => array( '«', '»' ),
		);
		$style  = is_string( $attributes['arrow'] ?? null ) && isset( $arrows[ $attributes['arrow'] ] ) ? $attributes['arrow'] : null;
		$arrow  = null === $style ? null : $arrows[ $style ];
		// Like the core Query Pagination block: without labels the arrows are shown and the text is for screen readers.
		$labels = ( $attributes['showLabel'] ?? true ) || null === $arrow;

		$link = static function ( string $direction, int $page, string $label, string $symbol ) use ( $result, $style, $labels ): string {
			$arrow_html = null === $style ? '' : sprintf( '<span class="wp-block-query-pagination-%1$s-arrow is-arrow-%2$s" aria-hidden="true">%3$s</span>', esc_attr( $direction ), esc_attr( $style ), esc_html( $symbol ) );
			$text       = $labels ? esc_html( $label ) : sprintf( '<span class="screen-reader-text">%s</span>', esc_html( $label ) );

			return sprintf(
				'<a class="wp-block-query-pagination-%s" href="%s">%s</a>',
				esc_attr( $direction ),
				esc_url( add_query_arg( $result['page_var'], $page ) ),
				'previous' === $direction ? $arrow_html . $text : $text . $arrow_html
			);
		};

		$previous = $result['page'] > 1 ? $link( 'previous', $result['page'] - 1, __( 'Previous Page', 'easyq' ), $arrow[0] ?? '' ) : '';
		$next     = $result['page'] < $pages ? $link( 'next', $result['page'] + 1, __( 'Next Page', 'easyq' ), $arrow[1] ?? '' ) : '';

		$numbers = '';
		if ( $attributes['showNumbers'] ?? true ) {
			$links   = paginate_links(
				array(
					'base'      => add_query_arg( $result['page_var'], '%#%' ),
					'format'    => '',
					'current'   => $result['page'],
					'total'     => $pages,
					'prev_next' => false,
					'mid_size'  => Number::clamp( $attributes['midSize'] ?? null, 2, 0 ),
					'type'      => 'plain',
				)
			);
			$numbers = sprintf( '<div class="wp-block-query-pagination-numbers">%s</div>', is_string( $links ) ? $links : '' );
		}

		$html = sprintf(
			'<nav %s aria-label="%s">%s%s%s</nav>',
			get_block_wrapper_attributes( array( 'class' => 'wp-block-query-pagination' ) ),
			esc_attr__( 'Pagination', 'easyq' ),
			$previous,
			$numbers,
			$next
		);

		// In a list that pages without a reload the links load the page into it, as core's links do.
		return true === ( $block->context['easyq/enhancedPagination'] ?? null ) ? Enhanced_Pagination::links( $html ) : $html;
	}

	/**
	 * Renders the content shown for an empty list.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function query_no_results( array $attributes, string $content, WP_Block $block ): string {
		$result = Lists::get( Block_Context::list_id( $block ) );
		// The editor shows the message next to the list, as core shows its No Results block there.
		if ( ! Editor_Preview::active() && ( null === $result || array() !== $result['ids'] ) ) {
			return '';
		}

		$message = is_string( $attributes['message'] ?? null ) && '' !== $attributes['message'] ? $attributes['message'] : __( 'No questions found.', 'easyq' );

		return sprintf( '<div %s><p>%s</p></div>', get_block_wrapper_attributes(), esc_html( $message ) );
	}

	/**
	 * Renders the question of the page with the inner blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks (unused; rendered with the question).
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function question( array $attributes, string $content, WP_Block $block ): string {
		$id       = Number::id( $attributes['questionId'] ?? null );
		$question = 0 < $id ? Services::posts()->find( $id ) : Block_Context::router()->current()?->question();

		// The block shows a question; another post ID, e.g. of an answer, shows nothing.
		if ( null === $question || Post::QUESTION !== $question->base_type() || ! Services::permissions()->post_rules( $question, Block_Context::viewer() )['viewable'] ) {
			return '';
		}

		// Without the permission to view questions the block gives the reason, as the REST API does.
		$reason = Services::permissions()->view_error( $question, Block_Context::viewer() );
		if ( null !== $reason ) {
			return sprintf( '<%1$s %2$s>%3$s</%1$s>', Render::tag_name( 'question', $attributes ), get_block_wrapper_attributes(), Forms::permission_message( $reason ) );
		}

		// The blocks of the question, its answers and comments ask for their children, the authors
		// and the votes and flags of the viewer; load them at once.
		$posts = Services::posts();
		$posts->prime_children( $question->id );
		$shown = array( $question->id => $question );
		foreach ( $posts->children( $question->id ) as $child ) {
			$shown += array( $child->id => $child ) + $posts->children( $child->id );
		}
		Render::prime_authors( $shown );
		Post_Service::prime_hide_reasons( $shown );

		Services::votes()->prime_page( array_keys( $shown ), Block_Context::viewer() );

		// A router region: answering and loading comments update it in place, see src/view.
		return sprintf(
			'<%1$s %2$s data-wp-interactive="easyq" data-wp-router-region="%3$s">%4$s</%1$s>',
			Render::tag_name( 'question', $attributes ),
			get_block_wrapper_attributes( array( 'id' => Render::unique_id( 'easyq-post-' . $question->id ) ) ),
			esc_attr( 'easyq/question-' . $question->id ),
			Render::inner_blocks( $block, array( 'easyq/postId' => $question->id ) )
		);
	}

	/**
	 * Renders the answer list container.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function answer_list( array $attributes, string $content, WP_Block $block ): string {
		$question = Block_Context::post( $block );
		if ( null === $question || Post::QUESTION !== $question->base_type() ) {
			return '';
		}

		$count = $question->answer_count;
		$title = sprintf(
			/* translators: %s: number of answers. */
			_n( '%s answer', '%s answers', $count, 'easyq' ),
			number_format_i18n( $count )
		);

		return sprintf( '<%1$s %2$s>%3$s%4$s</%1$s>', Render::tag_name( 'answer-list', $attributes ), get_block_wrapper_attributes(), Render::heading( $attributes, $title ), $content );
	}

	/**
	 * Renders each answer with the inner blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks (unused).
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function answer_template( array $attributes, string $content, WP_Block $block ): string {
		$question = Block_Context::post( $block );
		if ( null === $question ) {
			return '';
		}

		$viewer      = Block_Context::viewer();
		$permissions = Services::permissions();
		$answers     = array_values(
			array_filter(
				Services::posts()->answers_of( $question->id ),
				static fn ( Post $answer ): bool => $permissions->post_rules( $answer, $viewer )['viewable']
			)
		);

		// The answer list block can override the site settings; empty values keep them.
		$order          = $block->context['easyq/answerOrder'] ?? '';
		$selected_first = $block->context['easyq/answerSelectedFirst'] ?? '';
		$by_votes       = 'votes' === ( in_array( $order, array( 'votes', 'created' ), true ) ? $order : Options::get_string( 'viewing', 'sort_answers_by' ) );
		$selected       = ( in_array( $selected_first, array( 'yes', 'no' ), true ) ? 'yes' === $selected_first : Options::get_bool( 'viewing', 'show_selected_first' ) ) ? $question->selected_child_id : null;
		usort(
			$answers,
			static function ( Post $a, Post $b ) use ( $by_votes, $selected ): int {
				if ( null !== $selected && ( $a->id === $selected || $b->id === $selected ) ) {
					return $a->id === $selected ? -1 : 1;
				}

				return $by_votes ? array( $b->net_votes, $a->created, $a->id ) <=> array( $a->net_votes, $b->created, $b->id ) : array( $a->created, $a->id ) <=> array( $b->created, $b->id );
			}
		);

		$per_page = self::positive_int( $block->context['easyq/answersPerPage'] ?? null ) ?? max( 1, Options::get_int( 'viewing', 'page_size_q_as' ) );
		$page_var = Lists::ANSWERS_PAGE_VAR;
		$page     = Lists::requested_page( $page_var );
		// An address that leads to an answer, or to a comment on one, opens the page it is on,
		// unless it names a page itself (F-544).
		$shown = self::shown_post_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which page to show.
		if ( null !== $shown && ! isset( $_GET[ Lists::ANSWERS_PAGE_VAR ] ) ) {
			$target = Services::posts()->find( $shown );
			$target = null !== $target && Post::COMMENT === $target->base_type() ? $target->parent_id : $shown;
			$index  = array_search( $target, array_map( static fn ( Post $answer ): int => $answer->id, $answers ), true );
			$page   = false === $index ? $page : intdiv( (int) $index, $per_page ) + 1;
		}
		$ids = array_map( static fn ( Post $answer ): int => $answer->id, array_slice( $answers, ( $page - 1 ) * $per_page, $per_page ) );

		Lists::store( Block_Context::list_id( $block ), $ids, count( $answers ), $page, $per_page, $page_var );

		return self::loop( $block, $ids, 'li' );
	}

	/**
	 * Renders the comment list container.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function comment_list( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );

		return null === $post ? '' : sprintf( '<%1$s %2$s>%3$s</%1$s>', Render::tag_name( 'comment-list', $attributes ), get_block_wrapper_attributes( array( 'id' => Render::unique_id( 'easyq-comments-' . $post->id ) ) ), $content );
	}

	/**
	 * Renders each comment with the inner blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks (unused).
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function comment_template( array $attributes, string $content, WP_Block $block ): string {
		$parent = Block_Context::post( $block );
		if ( null === $parent ) {
			return '';
		}

		$viewer      = Block_Context::viewer();
		$permissions = Services::permissions();
		$ids         = array();

		foreach ( Services::posts()->children( $parent->id ) as $child ) {
			if ( Post::COMMENT === $child->base_type() && $permissions->post_rules( $child, $viewer )['viewable'] ) {
				$ids[] = $child->id;
			}
		}

		// Long discussions show only the latest comments, with a link to the earlier ones, as in Question2Answer.
		// The comment list block can override the site settings; 0 keeps them.
		$from    = self::positive_int( $block->context['easyq/commentsFewerFrom'] ?? null ) ?? max( 1, Options::get_int( 'viewing', 'show_fewer_cs_from' ) );
		$keep    = self::positive_int( $block->context['easyq/commentsFewerCount'] ?? null ) ?? max( 1, Options::get_int( 'viewing', 'show_fewer_cs_count' ) );
		$earlier = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which comments to show.
		$show_all = Number::id( isset( $_GET[ self::SHOW_COMMENTS_VAR ] ) && is_string( $_GET[ self::SHOW_COMMENTS_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::SHOW_COMMENTS_VAR ] ) ) : null ) === $parent->id
			// An address that leads to one of the comments shows them all (F-544).
			|| in_array( self::shown_post_id(), $ids, true );

		// Nothing is left out when the shortened list would keep all comments.
		if ( count( $ids ) > $from && count( $ids ) > $keep && ! $show_all ) {
			$hidden = count( $ids ) - $keep;
			$ids    = array_slice( $ids, -$keep );
			// The link is the first item of the list, so the block wrapper and its layout classes stay on the list.
			$earlier = sprintf(
				'<li><a href="%s" data-wp-on--click="actions.navigate">%s</a></li>',
				esc_url( add_query_arg( self::SHOW_COMMENTS_VAR, $parent->id ) . '#easyq-comments-' . $parent->id ),
				/* translators: %s: number of comments. */
				esc_html( sprintf( _n( 'Show %s previous comment', 'Show %s previous comments', $hidden, 'easyq' ), number_format_i18n( $hidden ) ) )
			);
		}

		return self::loop( $block, $ids, 'li', $earlier, interactive: true );
	}

	/**
	 * Renders the inner blocks once per post inside a list.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Block $block       Template block.
	 * @param int[]    $ids         Post IDs.
	 * @param string   $tag         Element of each item.
	 * @param string   $before      Markup of an extra first item, already escaped.
	 * @param bool     $interactive Whether the list is a region of the store of its own.
	 * @return string
	 */
	private static function loop( WP_Block $block, array $ids, string $tag, string $before = '', bool $interactive = false ): string {
		return self::render_items(
			$block,
			array_map(
				static fn ( int $id ): array => array(
					'id'      => $id,
					'context' => array( 'easyq/postId' => $id ),
				),
				$ids
			),
			$tag,
			$before,
			$interactive
		);
	}

	/**
	 * Renders the inner blocks once per item inside a list.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Block                                             $block Template block.
	 * @param array<array{id: int, context: array<string, mixed>}> $items Items with the post ID of the element and the block context.
	 * @param string                                               $tag    Element of each item.
	 * @param string                                               $before Markup of an extra first item, already escaped.
	 * @param bool                                                 $interactive Whether the list is a region of the store of its own.
	 * @return string
	 */
	private static function render_items( WP_Block $block, array $items, string $tag = 'li', string $before = '', bool $interactive = false ): string {
		if ( array() === $items ) {
			return '';
		}

		$html = $before;
		foreach ( $items as $item ) {
			$html .= sprintf(
				'<%1$s id="%2$s">%3$s</%1$s>',
				tag_escape( $tag ),
				esc_attr( Render::unique_id( 'easyq-post-' . $item['id'] ) ),
				Render::inner_blocks( $block, $item['context'] )
			);
		}

		$attributes = array( 'class' => 'wp-block-post-template' );
		if ( $interactive ) {
			// The list has directives of its own, e.g. the link to earlier comments.
			$attributes['data-wp-interactive'] = 'easyq';
		}

		return sprintf( '<ul %s>%s</ul>', get_block_wrapper_attributes( $attributes ), $html );
	}

	/**
	 * Returns a positive whole number from a block setting.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Setting.
	 * @return int|null The number, or null if the setting is empty, 0 or invalid.
	 */
	private static function positive_int( mixed $value ): ?int {
		return Number::int_in_range( $value, 1 );
	}
}
