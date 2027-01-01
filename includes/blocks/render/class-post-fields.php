<?php
/**
 * Rendering of post field blocks.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Blocks\Render;

use EasyQ\Admin\Posts_Screen;
use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Render;
use EasyQ\Capabilities;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\URLs;
use EasyQ\Posts\Activity_Item;
use EasyQ\Posts\Content_Renderer;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Service;
use EasyQ\REST\Post_Input;
use EasyQ\REST\Post_Formatter;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Util\IP;
use EasyQ\Util\Text;
use EasyQ\Util\Number;
use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the parts of a question, answer or comment.
 *
 * Every block reads the post from the context `easyq/postId`, or uses the
 * question of the current page.
 *
 * @since 1.0.0
 */
final class Post_Fields {

	/**
	 * Renders the title of a question.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_title( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post || Post::QUESTION !== $post->base_type() ) {
			return '';
		}

		$level = Number::clamp( $attributes['level'] ?? null, 2, 1, 6 );
		$title = esc_html( Services::content_renderer()->text( (string) $post->title ) );

		if ( ! empty( $attributes['isLink'] ) ) {
			$title = sprintf( '<a href="%s"%s>%s</a>', esc_url( URLs::question( $post ) ), Render::link_attributes( $attributes ), $title );
		}

		return sprintf( '<h%1$d %2$s>%3$s</h%1$d>', $level, get_block_wrapper_attributes( array( 'class' => 'wp-block-post-title' ) ), $title );
	}

	/**
	 * Renders the content of a post, or its edit form when the viewer edits it.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_content( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post ) {
			return '';
		}

		// The element of core's Post Content block: `div`, `main`, `section` or `article`.
		$tag = Render::tag_name( 'post-content', $attributes );
		if ( Forms::editing( $post ) && ( Render::rules( $post )['editable'] || Render::rules( $post )['retaggable'] ) ) {
			return sprintf( '<%1$s %2$s>%3$s%4$s</%1$s>', $tag, get_block_wrapper_attributes( array( 'data-wp-interactive' => 'easyq' ) ), Forms::edit_form( $post ), Forms::convert_form( $post ) );
		}

		return sprintf(
			'<%1$s %2$s>%3$s%4$s</%1$s>',
			$tag,
			get_block_wrapper_attributes(),
			Services::content_renderer()->html( (string) $post->content, $post->format, $post->base_type() ),
			( Forms::closing( $post ) && Render::rules( $post )['closeable'] ? Forms::close_form( $post ) : '' ) . self::hide_form( $post )
		);
	}

	/**
	 * Returns the form to hide or reject the post with a reason, while the request asks for it
	 * and the viewer may do so to the post of someone else.
	 *
	 * @since 1.1.0
	 *
	 * @param Post $post Post.
	 * @return string
	 */
	private static function hide_form( Post $post ): string {
		if ( ! Forms::hiding( $post ) || ! Forms::asks_for_reason( $post ) ) {
			return '';
		}
		$rules = Render::rules( $post );

		return $rules[ $post->is_queued() ? 'moderatable' : 'hideable' ] ? Forms::hide_form( $post ) : '';
	}

	/**
	 * Renders a short plain-text excerpt.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_excerpt( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post || '' === trim( $post->text() ) ) {
			return '';
		}

		$length  = Number::clamp( $attributes['length'] ?? null, 200, 20 );
		$excerpt = esc_html( Services::content_renderer()->text( Text::shorten_line( $post->text(), $length ) ) );

		// A link to the post with the text of `moreText`, on its own line or after the excerpt,
		// as core's Post Excerpt; the text is filtered as other HTML in the region of easyQ.
		$more = is_string( $attributes['moreText'] ?? null ) && '' !== trim( $attributes['moreText'] )
			? sprintf( '<a class="wp-block-post-excerpt__more-link" href="%s">%s</a>', esc_url( URLs::post( $post ) ), Content_Renderer::kses_post( $attributes['moreText'] ) )
			: '';
		if ( '' === $more ) {
			return sprintf( '<p %s>%s</p>', get_block_wrapper_attributes(), $excerpt );
		}
		if ( $attributes['showMoreOnNewLine'] ?? true ) {
			return sprintf( '<div %s><p class="wp-block-post-excerpt__excerpt">%s</p><p class="wp-block-post-excerpt__more-text">%s</p></div>', get_block_wrapper_attributes(), $excerpt, $more );
		}

		return sprintf( '<div %s><p class="wp-block-post-excerpt__excerpt">%s %s</p></div>', get_block_wrapper_attributes(), $excerpt, $more );
	}

	/**
	 * Renders the vote count with buttons to vote up and down.
	 *
	 * The buttons are forms that work without JavaScript; with JavaScript the
	 * interactivity module sends the vote in the background.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_votes( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post ) {
			return '';
		}

		$enabled = match ( $post->base_type() ) {
			Post::QUESTION => Options::get_bool( 'viewing', 'voting_on_qs' ),
			Post::ANSWER   => Options::get_bool( 'viewing', 'voting_on_as' ),
			Post::COMMENT  => Options::get_bool( 'viewing', 'voting_on_cs' ),
			default        => false,
		};
		if ( ! $enabled ) {
			return '';
		}

		// Up and down votes separately (Q2A `votes_separated`) or their difference; the block can override the site setting.
		$display   = is_string( $attributes['display'] ?? null ) ? $attributes['display'] : '';
		$separated = in_array( $display, array( 'net', 'separated' ), true ) ? 'separated' === $display : Options::get_bool( 'viewing', 'votes_separated' );

		// The count alone, as Question2Answer shows it in lists with `voting_on_q_page_only` and as
		// Stack Exchange lists show it: in words, as the Answer Count block shows its number.
		if ( false === ( $attributes['showButtons'] ?? true ) ) {
			if ( $separated ) {
				/* translators: 1: number of upvotes, 2: number of downvotes. */
				$text = sprintf( __( '%1$s up, %2$s down', 'easyq' ), number_format_i18n( $post->upvotes ), number_format_i18n( $post->downvotes ) );
			} else {
				/* translators: %s: number of votes. */
				$text = sprintf( _n( '%s vote', '%s votes', abs( $post->net_votes ), 'easyq' ), number_format_i18n( $post->net_votes ) );
			}

			return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), esc_html( $text ) );
		}

		$viewer   = Block_Context::viewer();
		$user     = null === $viewer->user_id ? 0 : Services::votes()->vote_of( $post->id, $viewer->user_id );
		$can_vote = null === $viewer->user_id || user_can( $viewer->user_id, 'easyq_vote_post', $post );
		$can_down = null === $viewer->user_id || user_can( $viewer->user_id, 'easyq_vote_down_post', $post );

		Render::rest_state();

		// The counts as numbers for the store, and as text in the format of the site, which the
		// directives print: the server processes them as well, and would print the bare number.
		$context = array(
			'postId'   => $post->id,
			'net'      => $post->net_votes,
			'up'       => $post->upvotes,
			'down'     => $post->downvotes,
			'netText'  => number_format_i18n( $post->net_votes ),
			'upText'   => number_format_i18n( $post->upvotes ),
			'downText' => number_format_i18n( $post->downvotes ),
			'vote'     => $user,
		);

		$up   = $can_vote ? self::vote_button( $post->id, 1, 1 === $user, __( 'Vote up', 'easyq' ) ) : '';
		$down = $can_vote && $can_down ? self::vote_button( $post->id, -1, -1 === $user, __( 'Vote down', 'easyq' ) ) : '';

		// What the store announces after a vote, with the counts in the format of the site
		// (WCAG 4.1.3): the count changes in place, which screen readers do not notice.
		if ( $separated ) {
			/* translators: 1: number of upvotes, 2: number of downvotes. */
			$context['announce'] = __( 'Upvotes: %1$s, downvotes: %2$s.', 'easyq' );
		} else {
			/* translators: %s: number of votes. */
			$context['announce'] = __( 'Votes: %s.', 'easyq' );
		}

		// Who voted, for those who may view voters and flaggers: on the count as Question2Answer
		// shows it (`qa-layer-voters-flaggers.php`), and as text, which a mouse is not needed for.
		$who = array();
		if ( null !== $viewer->user_id && Services::permissions()->post_rules( $post, $viewer )['voters_viewable'] ) {
			$names = array(
				'up'   => array(),
				'down' => array(),
			);
			foreach ( Post_Formatter::voters_flaggers( $post )[0] as $voter ) {
				$names[ $voter['vote'] > 0 ? 'up' : 'down' ][] = wp_specialchars_decode( $voter['name'], ENT_QUOTES );
			}
			/* translators: %l: list of names. */
			$who['up'] = array() === $names['up'] ? '' : wp_sprintf( __( 'Voted up by %l.', 'easyq' ), $names['up'] );
			/* translators: %l: list of names. */
			$who['down'] = array() === $names['down'] ? '' : wp_sprintf( __( 'Voted down by %l.', 'easyq' ), $names['down'] );
			$who['net']  = trim( $who['up'] . ' ' . $who['down'] );
		}

		// The label is for screen readers; ARIA does not allow aria-label on a plain span.
		$count = static fn ( string $key, int $value, string $label ): string => sprintf(
			'<span%4$s><span class="screen-reader-text">%1$s </span><span data-wp-text="context.%2$sText">%3$s</span>%5$s</span>',
			esc_html( $label ),
			esc_attr( $key ),
			esc_html( number_format_i18n( $value ) ),
			'' === ( $who[ $key ] ?? '' ) ? '' : ' title="' . esc_attr( $who[ $key ] ) . '"',
			'' === ( $who[ $key ] ?? '' ) ? '' : '<span class="screen-reader-text"> ' . esc_html( $who[ $key ] ) . '</span>'
		);

		$html = $separated
			? $up . $count( 'up', $post->upvotes, __( 'Upvotes:', 'easyq' ) ) . $down . $count( 'down', $post->downvotes, __( 'Downvotes:', 'easyq' ) )
			: $up . $count( 'net', $post->net_votes, __( 'Votes:', 'easyq' ) ) . $down;

		// Core buttons always sit in a buttons block, and themes style them only there.
		return sprintf(
			'<div %s data-wp-interactive="easyq" %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => 'wp-block-buttons' ) ),
			wp_interactivity_data_wp_context( $context ),
			$html
		);
	}

	/**
	 * Renders the number of answers.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_answer_count( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post || Post::QUESTION !== $post->base_type() ) {
			return '';
		}

		// One sentence each, so a language can order the parts (F-464).
		$text = null === $post->selected_child_id
			? sprintf(
				/* translators: %s: number of answers. */
				_n( '%s answer', '%s answers', $post->answer_count, 'easyq' ),
				Render::number( $post->answer_count )
			)
			: sprintf(
				/* translators: %s: number of answers of a question with a selected answer. */
				_n( '%s answer (solved)', '%s answers (solved)', $post->answer_count, 'easyq' ),
				Render::number( $post->answer_count )
			);

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), esc_html( $text ) );
	}

	/**
	 * Renders the number of views.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_view_count( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post || Post::QUESTION !== $post->base_type() || ! Options::get_bool( 'viewing', 'do_count_q_views' ) ) {
			return '';
		}

		$text = sprintf(
			/* translators: %s: number of views. */
			_n( '%s view', '%s views', $post->views, 'easyq' ),
			Render::number( $post->views )
		);

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), esc_html( $text ) );
	}

	/**
	 * Renders the extra information of a question, with the label of the setting before it.
	 *
	 * As in Question2Answer, only while the extra field is on and question pages show it.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_extra( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post || Post::QUESTION !== $post->base_type() || ! Post_Input::uses_extra_field() || ! Options::get_bool( 'posting', 'extra_field_display' ) ) {
			return '';
		}

		$value = trim( Post_Service::extra( $post ) );
		if ( '' === $value ) {
			return '';
		}

		$label = trim( Options::get_string( 'posting', 'extra_field_label' ) );

		return sprintf(
			'<div %s>%s%s</div>',
			get_block_wrapper_attributes(),
			'' === $label ? '' : sprintf( '<span>%s</span> ', esc_html( $label ) ),
			esc_html( Services::content_renderer()->text( $value ) )
		);
	}

	/**
	 * Renders when a post was written, and when and by whom it was last changed.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_date( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post ) {
			return '';
		}

		$display = is_string( $attributes['display'] ?? null ) ? $attributes['display'] : '';
		$format  = is_string( $attributes['format'] ?? null ) ? $attributes['format'] : '';
		$html    = sprintf(
			'<time datetime="%s">%s</time>',
			esc_attr( mysql_to_rfc3339( $post->created ) ),
			esc_html( Render::date( $post->created, $display, $format ) )
		);
		// As core's Post Date, `isLink` links the date to the post.
		if ( $attributes['isLink'] ?? false ) {
			$html = sprintf( '<a href="%s">%s</a>', esc_url( URLs::post( $post ) ), $html );
		}

		$show_modified = ( $attributes['showModified'] ?? true ) && Options::get_bool( 'viewing', 'show_post_update_meta' );
		if ( $show_modified && self::shows_change( $post ) ) {
			$editor = null === $post->last_user_id ? false : get_userdata( $post->last_user_id );
			$time   = sprintf( '<time datetime="%s">%s</time>', esc_attr( mysql_to_rfc3339( (string) $post->updated ) ), esc_html( Render::date( (string) $post->updated, $display, $format ) ) );
			$others = false !== $editor && $editor->ID !== $post->user_id;
			// Whole sentences, so that translations can order them.
			$html .= ' · ' . ( $others
				? sprintf( esc_html( self::change_sentence( $post, true ) ), $time, esc_html( $editor->display_name ) )
				: sprintf( esc_html( self::change_sentence( $post, false ) ), $time ) );
		}

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * Checks whether the last change of a post is told beside its date, as Question2Answer decides
	 * it (`qa_post_html_fields()` in `qa-include/app/format.php`): not the selection of an answer,
	 * which the answer shows itself, and a change by the author within five minutes of the post
	 * only when it hid or closed the post.
	 *
	 * @since 1.1.0
	 *
	 * @param Post $post Post.
	 * @return bool
	 */
	private static function shows_change( Post $post ): bool {
		if ( null === $post->updated || Post::UPDATE_SELECTED === $post->update_type ) {
			return false;
		}

		return ( $post->is_hidden() && Post::UPDATE_VISIBLE === $post->update_type )
			|| ( $post->is_closed() && Post::UPDATE_CLOSED === $post->update_type )
			|| abs( (int) strtotime( $post->updated . ' UTC' ) - (int) strtotime( $post->created . ' UTC' ) ) > 5 * MINUTE_IN_SECONDS
			|| ( null !== $post->last_user_id && $post->last_user_id !== $post->user_id );
	}

	/**
	 * Returns the sentence that names the last change of a post by its kind, as Question2Answer
	 * names it (`main/retagged`, `main/recategorized`, `main/closed` … in `qa_post_html_fields()`).
	 *
	 * @since 1.1.0
	 *
	 * @param Post $post        Post.
	 * @param bool $with_author Whether the sentence names who did it.
	 * @return string Sentence with the placeholders of `sprintf()`.
	 */
	private static function change_sentence( Post $post, bool $with_author ): string {
		$pair = match ( $post->update_type ) {
			Post::UPDATE_TYPE, Post::UPDATE_PARENT => array(
				/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
				__( 'moved %1$s by %2$s', 'easyq' ),
				/* translators: %s: when it happened, e.g. "5 minutes ago". */
				__( 'moved %s', 'easyq' ),
			),
			Post::UPDATE_CATEGORY => array(
				/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
				__( 'recategorized %1$s by %2$s', 'easyq' ),
				/* translators: %s: when it happened, e.g. "5 minutes ago". */
				__( 'recategorized %s', 'easyq' ),
			),
			Post::UPDATE_VISIBLE => $post->is_hidden()
				? array(
					/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
					__( 'hidden %1$s by %2$s', 'easyq' ),
					/* translators: %s: when it happened, e.g. "5 minutes ago". */
					__( 'hidden %s', 'easyq' ),
				)
				: array(
					/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
					__( 'reshown %1$s by %2$s', 'easyq' ),
					/* translators: %s: when it happened, e.g. "5 minutes ago". */
					__( 'reshown %s', 'easyq' ),
				),
			Post::UPDATE_CLOSED => $post->is_closed()
				? array(
					/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
					__( 'closed %1$s by %2$s', 'easyq' ),
					/* translators: %s: when it happened, e.g. "5 minutes ago". */
					__( 'closed %s', 'easyq' ),
				)
				: array(
					/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
					__( 'reopened %1$s by %2$s', 'easyq' ),
					/* translators: %s: when it happened, e.g. "5 minutes ago". */
					__( 'reopened %s', 'easyq' ),
				),
			Post::UPDATE_TAGS => array(
				/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
				__( 'retagged %1$s by %2$s', 'easyq' ),
				/* translators: %s: when it happened, e.g. "5 minutes ago". */
				__( 'retagged %s', 'easyq' ),
			),
			default => array(
				/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
				__( 'edited %1$s by %2$s', 'easyq' ),
				/* translators: %s: when it happened, e.g. "5 minutes ago". */
				__( 'edited %s', 'easyq' ),
			),
		};

		return $with_author ? $pair[0] : $pair[1];
	}

	/**
	 * Renders the author with avatar, title and points.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_author( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post ) {
			return '';
		}

		$user = null === $post->user_id ? false : get_userdata( $post->user_id );
		$name = esc_html( Render::author_name( $post ) );
		$html = '';

		if ( $attributes['showAvatar'] ?? true ) {
			// 48 pixels by default, as core's Post Author block.
			$size  = Number::clamp( $attributes['avatarSize'] ?? null, 48, 16 );
			$html .= sprintf( '<div class="wp-block-avatar">%s</div>', Render::avatar( false === $user ? 0 : $user->ID, $size, '' ) );
		}

		// The byline before the name, as core's Post Author; filtered as other HTML in the region of easyQ.
		$byline = is_string( $attributes['byline'] ?? null ) ? trim( $attributes['byline'] ) : '';
		if ( '' !== $byline ) {
			$html .= sprintf( '<p class="wp-block-post-author__byline">%s</p>', Content_Renderer::kses_post( $byline ) );
		}

		$html .= false === $user || ! ( $attributes['isLink'] ?? true ) ? sprintf( '<span>%s</span>', $name ) : sprintf( '<a href="%s"%s>%s</a>', esc_url( URLs::user( $user ) ), Render::link_attributes( array( 'linkTarget' => $attributes['linkTarget'] ?? '_self' ) ), $name );

		// The address an author without an account wrote from, for those who may see addresses, as
		// Question2Answer links it at the name (`qa_who_to_html()`); a link for those who may open
		// the posts of the address.
		$ip     = null === $post->user_id ? IP::from_binary( $post->created_ip ) : null;
		$viewer = Block_Context::viewer();
		if ( null !== $ip && null !== $viewer->user_id && user_can( $viewer->user_id, 'easyq_view_ips' ) ) {
			/* translators: %s: IP address. */
			$label = esc_html( sprintf( __( 'IP address %s', 'easyq' ), $ip ) );
			$html .= user_can( $viewer->user_id, Capabilities::MODERATE )
				? sprintf( '<a href="%s">%s</a>', esc_url( Posts_Screen::url( array( 'ip' => $ip ) ) ), $label )
				: sprintf( '<span>%s</span>', $label );
		}

		// The title the user earned with points, as Question2Answer shows it after the name; the level is not shown there (qa-theme-base.php).
		if ( false !== $user && ( $attributes['showTitle'] ?? true ) && Options::get_bool( 'viewing', 'show_user_titles' ) ) {
			$title = Services::user_titles()->title( $user->ID );
			$html .= '' === $title ? '' : sprintf( '<span>%s</span>', esc_html( $title ) );
		}

		if ( false !== $user && ( $attributes['showPoints'] ?? true ) && Options::get_bool( 'viewing', 'show_user_points' ) ) {
			$points = Services::points()->get( $user->ID );
			$html  .= sprintf(
				'<span>%s</span>',
				/* translators: %s: number of points. */
				esc_html( sprintf( _n( '%s point', '%s points', $points, 'easyq' ), Render::number( $points ) ) )
			);
		}

		// The biography of the profile, as core's Post Author shows `user_description`.
		if ( false !== $user && ( $attributes['showBio'] ?? false ) && '' !== $user->description ) {
			$html .= sprintf( '<p class="wp-block-post-author__bio">%s</p>', nl2br( esc_html( $user->description ) ) );
		}

		// `textAlign` is an attribute of core's Post Author, not yet a support (WordPress 7.2).
		$align = in_array( $attributes['textAlign'] ?? null, array( 'left', 'center', 'right' ), true ) ? 'has-text-align-' . $attributes['textAlign'] : '';

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes( '' === $align ? array() : array( 'class' => $align ) ), $html );
	}

	/**
	 * Renders what happened to a question, when and by whom, e.g. "answered 5 minutes ago by Alex".
	 *
	 * In activity lists the item comes from the context `easyq/activity`;
	 * otherwise the creation of the post is shown.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_activity( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post ) {
			return '';
		}

		$item  = Activity_Item::from_context( $post->id, $block->context['easyq/activity'] ?? null ) ?? Activity_Item::created( $post, $post->id );
		$other = $item->post_id === $post->id ? $post : Services::posts()->find( $item->post_id );
		if ( null === $other ) {
			// Not covered: the activity query only returns existing posts; this guards a post deleted between the query and the rendering.
			return '';
		}

		// The time links to the other post, as core links the date of a comment to the comment.
		$when = sprintf( '<time datetime="%s">%s</time>', esc_attr( mysql_to_rfc3339( $item->time ) ), esc_html( Render::date( $item->time ) ) );
		if ( $other->id !== $post->id ) {
			$when = sprintf( '<a href="%s">%s</a>', esc_url( URLs::post( $other ) ), $when );
		}

		$who = '';
		if ( $attributes['showAuthor'] ?? true ) {
			$who = self::activity_user( $item, $other, (bool) ( $attributes['showPoints'] ?? true ) );
		}

		// A whole sentence for each activity, see Activity_Item::sentence().
		$html = '' === $who
			? sprintf( esc_html( $item->sentence( $other, false ) ), $when )
			: sprintf( esc_html( $item->sentence( $other, true ) ), $when, $who );

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * Returns who created or changed a post, linked to their profile.
	 *
	 * @since 1.0.0
	 *
	 * @param Activity_Item $item        Activity.
	 * @param Post          $post        The created or changed post.
	 * @param bool          $show_points Whether to show the points of users.
	 * @return string HTML; empty if the user of a change is unknown.
	 */
	private static function activity_user( Activity_Item $item, Post $post, bool $show_points ): string {
		$user = null === $item->user_id ? false : get_userdata( $item->user_id );
		if ( false === $user ) {
			return null === $item->update_type ? esc_html( Render::author_name( $post ) ) : '';
		}

		$html = sprintf( '<a href="%s">%s</a>', esc_url( URLs::user( $user ) ), esc_html( $user->display_name ) );
		if ( $show_points && Options::get_bool( 'viewing', 'show_user_points' ) ) {
			$points = Services::points()->get( $user->ID );
			/* translators: %s: number of points. */
			$html .= ' ' . esc_html( sprintf( _n( '(%s point)', '(%s points)', $points, 'easyq' ), Render::number( $points ) ) );
		}

		return $html;
	}

	/**
	 * Renders the tags of a question.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_tags( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post || array() === $post->tag_list() ) {
			return '';
		}

		$renderer = Services::content_renderer();
		// A tag with a blocked word is left out, as Question2Answer skips censored tags
		// (app/format.php): its link would lead to a page that names the word (F-430).
		$tags = array_filter( $post->tag_list(), static fn ( string $tag ): bool => $renderer->text( $tag ) === $tag );
		if ( array() === $tags ) {
			return '';
		}
		$links = array_map(
			static fn ( string $tag ): string => sprintf( '<a href="%s" rel="tag">%s</a>', esc_url( URLs::tag( $tag ) ), esc_html( $tag ) ),
			$tags
		);

		$separator = is_string( $attributes['separator'] ?? null ) ? $attributes['separator'] : ', ';

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => 'wp-block-post-terms taxonomy-easyq-tag' ) ),
			self::affixed( $attributes, implode( sprintf( '<span class="wp-block-post-terms__separator">%s</span>', esc_html( $separator ) ), $links ) )
		);
	}

	/**
	 * Renders the category of a question.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_category( array $attributes, string $content, WP_Block $block ): string {
		$post     = Block_Context::post( $block );
		$category = null === $post || null === $post->category_id ? null : Services::categories()->find( $post->category_id );
		if ( null === $category ) {
			return '';
		}

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => 'wp-block-post-terms taxonomy-easyq-category' ) ),
			self::affixed( $attributes, sprintf( '<a href="%s">%s</a>', esc_url( URLs::category( $category ) ), esc_html( $category->title ) ) )
		);
	}

	/**
	 * Renders status notes: closed, best answer, hidden or waiting for approval.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_status( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post ) {
			return '';
		}

		$notes = array();

		if ( $post->is_hidden() ) {
			// Only the author and those who may hide the post see it, and with it the reason.
			$reason = Post_Service::hide_reason( $post );
			if ( '' === $reason ) {
				$notes[] = esc_html__( 'Hidden', 'easyq' );
			} else {
				/* translators: %s: reason a moderator gave for hiding the post. */
				$notes[] = esc_html( sprintf( __( 'Hidden: %s', 'easyq' ), $reason ) );
			}
		} elseif ( $post->is_queued() ) {
			$notes[] = esc_html__( 'Waiting for approval', 'easyq' );
		}

		if ( Post::QUESTION === $post->base_type() && Post_Service::is_closed( $post ) ) {
			$closer = null === $post->closed_by_id ? null : Services::posts()->find( $post->closed_by_id );
			if ( null !== $closer && Post::QUESTION === $closer->base_type() && Services::permissions()->shows( $closer, Block_Context::viewer() ) ) {
				$notes[] = sprintf(
					/* translators: %s: link to the original question. */
					esc_html__( 'Closed as a duplicate of %s', 'easyq' ),
					sprintf( '<a href="%s">%s</a>', esc_url( URLs::question( $closer ) ), esc_html( Services::content_renderer()->text( (string) $closer->title ) ) )
				);
			} elseif ( null !== $closer && Post::NOTE === $closer->type ) {
				/* translators: %s: reason the question was closed. */
				$notes[] = esc_html( sprintf( __( 'Closed: %s', 'easyq' ), Services::content_renderer()->text( (string) $closer->content ) ) );
			} else {
				$notes[] = esc_html__( 'Closed', 'easyq' );
			}
		}

		if ( Post::ANSWER === $post->base_type() ) {
			$question = Services::post_service()->question_of( $post );
			if ( null !== $question && $question->selected_child_id === $post->id ) {
				$notes[] = esc_html__( 'Best answer', 'easyq' );
			}
		}

		$notes = array_merge( $notes, self::related_notes( $post ) );

		// The number of flags, for those the REST API tells it to (`flags.count`).
		$viewer = Block_Context::viewer();
		if ( $post->flag_count > 0 && null !== $viewer->user_id && user_can( $viewer->user_id, Capabilities::MODERATE ) ) {
			/* translators: %s: number of flags. */
			$notes[] = esc_html( sprintf( _n( '%s flag', '%s flags', $post->flag_count, 'easyq' ), number_format_i18n( $post->flag_count ) ) );
		}

		if ( array() === $notes ) {
			return '';
		}

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes(),
			implode( '', array_map( static fn ( string $note ): string => '<span>' . $note . '</span>', $notes ) )
		);
	}

	/**
	 * Returns the notes that link a related question and the answer it was asked about, as
	 * Question2Answer shows them (`follows_a` in `qa-include/pages/question-view.php`, and the
	 * related questions it lists below an answer): the question names the question of the
	 * answer, the answer names the questions asked about it.
	 *
	 * @since 1.1.0
	 *
	 * @param Post $post Post.
	 * @return string[] Notes, escaped.
	 */
	private static function related_notes( Post $post ): array {
		$viewer      = Block_Context::viewer();
		$permissions = Services::permissions();
		$renderer    = Services::content_renderer();
		$notes       = array();

		if ( Post::QUESTION === $post->base_type() && null !== $post->parent_id ) {
			$answer = Services::posts()->find( $post->parent_id );
			$about  = null === $answer ? null : Services::post_service()->question_of( $answer );
			if ( null !== $answer && null !== $about && $permissions->shows( $answer, $viewer ) && $permissions->shows( $about, $viewer ) ) {
				$notes[] = sprintf(
					/* translators: %s: link to the question whose answer this question was asked about. */
					esc_html__( 'Related to an answer for: %s', 'easyq' ),
					sprintf( '<a href="%s">%s</a>', esc_url( URLs::post( $answer ) ), esc_html( $renderer->text( (string) $about->title ) ) )
				);
			}
		}

		if ( Post::ANSWER === $post->base_type() ) {
			foreach ( Services::posts()->children( $post->id ) as $child ) {
				// A hidden or waiting question is not named, also to those who may see it.
				if ( Post::QUESTION === $child->type && $permissions->shows( $child, $viewer ) ) {
					$notes[] = sprintf(
						/* translators: %s: link to a question that was asked about this answer. */
						esc_html__( 'Related question: %s', 'easyq' ),
						sprintf( '<a href="%s">%s</a>', esc_url( URLs::question( $child ) ), esc_html( $renderer->text( (string) $child->title ) ) )
					);
				}
			}
		}

		return $notes;
	}

	/**
	 * Renders buttons for the actions the viewer can perform on a post.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner blocks.
	 * @param WP_Block             $block      Block.
	 * @return string
	 */
	public static function post_actions( array $attributes, string $content, WP_Block $block ): string {
		$post = Block_Context::post( $block );
		if ( null === $post ) {
			return '';
		}

		$rules    = Render::rules( $post );
		$question = Services::post_service()->question_of( $post );
		$buttons  = array();

		// One button, as both lead to the same form (`qa_page_q_post_rules()`): who may only retag
		// or recategorize gets the button named after that.
		if ( $rules['editable'] || $rules['retaggable'] ) {
			$buttons[] = Render::link_button(
				add_query_arg( Forms::EDIT_VAR, $post->id, strtok( URLs::post( $post ), '#' ) ) . '#easyq-post-' . $post->id,
				match ( true ) {
					$rules['editable']            => __( 'Edit', 'easyq' ),
					Post_Input::uses_categories() => _x( 'Recategorize', 'verb', 'easyq' ),
					default                       => _x( 'Retag', 'verb', 'easyq' ),
				},
				nofollow: true
			);
		}

		if ( Post::ANSWER === $post->type && null !== $question && Post::QUESTION === $question->type && Render::rules( $question )['answer_selectable'] ) {
			$selected  = $question->selected_child_id === $post->id;
			$buttons[] = $selected
				? Render::action_button( 'action', $question->id, __( 'Unselect', 'easyq' ), array( 'easyq_action' => 'unselect' ) )
				: Render::action_button(
					'action',
					$question->id,
					__( 'Select as best answer', 'easyq' ),
					array(
						'easyq_action' => 'select',
						'answer'       => $post->id,
					)
				);
		}

		if ( $rules['followable'] ) {
			$buttons[] = Render::link_button( Routes::url( 'ask', null, null, array( 'follow' => $post->id ) ), __( 'Ask a related question', 'easyq' ) );
		}

		$simple = array(
			'approve'     => array( 'moderatable', __( 'Approve', 'easyq' ) ),
			'reject'      => array( 'moderatable', __( 'Reject', 'easyq' ) ),
			'flag'        => array( 'flag_button', __( 'Flag', 'easyq' ) ),
			'unflag'      => array( 'unflaggable', __( 'Unflag', 'easyq' ) ),
			'clear-flags' => array( 'flags_clearable', __( 'Clear flags', 'easyq' ) ),
			'reopen'      => array( 'reopenable', __( 'Reopen', 'easyq' ) ),
			'hide'        => array( 'hideable', __( 'Hide', 'easyq' ) ),
			'reshow'      => array( 'reshowable', __( 'Show again', 'easyq' ) ),
			'delete'      => array( 'deletable', __( 'Delete', 'easyq' ) ),
			'claim'       => array( 'claimable', __( 'Claim as mine', 'easyq' ) ),
		);

		foreach ( $simple as $action => [ $rule, $label ] ) {
			if ( ! ( $rules[ $rule ] ?? false ) ) {
				continue;
			}
			// Hiding or rejecting the post of someone else first asks for the reason (F-496).
			if ( in_array( $action, array( 'hide', 'reject' ), true ) && Forms::asks_for_reason( $post ) ) {
				$buttons[] = Render::link_button( add_query_arg( Forms::HIDE_VAR, $post->id, strtok( URLs::post( $post ), '#' ) ) . '#easyq-hide-' . $post->id, $label, nofollow: true );
				continue;
			}
			$buttons[] = Render::action_button( 'action', $post->id, $label, array( 'easyq_action' => $action ) );
		}

		if ( $rules['reply_button'] && null !== $post->parent_id ) {
			$parent = Services::posts()->find( $post->parent_id );
			if ( null !== $parent ) {
				$buttons[] = Forms::reply_button( $parent, $post );
			}
		}

		if ( $rules['closeable'] ) {
			$buttons[] = Render::link_button( add_query_arg( Forms::CLOSE_VAR, $post->id, URLs::post( $post ) ) . '#easyq-close-' . $post->id, __( 'Close', 'easyq' ), nofollow: true );
		}

		if ( array() === $buttons ) {
			return '';
		}

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes(
				array(
					'class'               => 'wp-block-buttons',
					'data-wp-interactive' => 'easyq',
				)
			),
			implode( '', $buttons )
		);
	}

	/**
	 * Symbols of the vote buttons, by direction: filled while the viewer's vote is in that
	 * direction, outlined otherwise, so that the vote shows without a stylesheet of its own.
	 * The same in src/view (`state.voteSymbol`).
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, array{0: string, 1: string}> Direction => array( not pressed, pressed ).
	 */
	private const VOTE_SYMBOLS = array(
		1  => array( '△', '▲' ),
		-1 => array( '▽', '▼' ),
	);

	/**
	 * Returns a vote button form.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id   Post ID.
	 * @param int    $direction Direction of the button: 1 for up, -1 for down.
	 * @param bool   $pressed   Whether the viewer's current vote is in this direction.
	 * @param string $label     Accessible label.
	 * @return string
	 */
	private static function vote_button( int $post_id, int $direction, bool $pressed, string $label ): string {
		// The server evaluates `state.isPressed` and `state.voteSymbol` too, as derived state (since
		// WordPress 6.6), so the button keeps `aria-pressed` and its symbol before the page is
		// hydrated and without JavaScript.
		$pressed_in = static function (): ?bool {
			$context = wp_interactivity_get_context();

			return isset( $context['vote'], $context['direction'] ) ? $context['vote'] === $context['direction'] : null;
		};
		wp_interactivity_state(
			'easyq',
			array(
				'isPressed'  => static fn (): bool => true === $pressed_in(),
				'voteSymbol' => static function () use ( $pressed_in ): string {
					$context = wp_interactivity_get_context();

					return self::VOTE_SYMBOLS[ -1 === ( $context['direction'] ?? 1 ) ? -1 : 1 ][ true === $pressed_in() ? 1 : 0 ];
				},
			)
		);

		return Render::action_button(
			'vote',
			$post_id,
			self::VOTE_SYMBOLS[ $direction ][ $pressed ? 1 : 0 ],
			array( 'vote' => $pressed ? 0 : $direction ),
			array(
				'aria-label'                 => $label,
				'aria-pressed'               => $pressed ? 'true' : 'false',
				'data-wp-bind--aria-pressed' => 'state.isPressed',
				'data-wp-text'               => 'state.voteSymbol',
			),
			'data-wp-on--submit="actions.vote" ' . wp_interactivity_data_wp_context( array( 'direction' => $direction ) )
		);
	}

	/**
	 * Adds the prefix and suffix of a block to its content, with the markup of the core Post Terms block.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes with `prefix` and `suffix`.
	 * @param string               $html       Content, escaped HTML.
	 * @return string
	 */
	private static function affixed( array $attributes, string $html ): string {
		$prefix = is_string( $attributes['prefix'] ?? null ) ? $attributes['prefix'] : '';
		$suffix = is_string( $attributes['suffix'] ?? null ) ? $attributes['suffix'] : '';

		return ( '' === $prefix ? '' : sprintf( '<span class="wp-block-post-terms__prefix">%s</span>', Content_Renderer::kses_post( $prefix ) ) )
			. $html
			. ( '' === $suffix ? '' : sprintf( '<span class="wp-block-post-terms__suffix">%s</span>', Content_Renderer::kses_post( $suffix ) ) );
	}
}
