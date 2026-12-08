<?php
/**
 * Block layouts shared by templates and patterns.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Blocks;

use EasyQ\Frontend\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the block markup of the Q&A layouts, so the block templates and the block
 * patterns stay alike.
 *
 * @since 1.0.0
 */
final class Layouts {

	/**
	 * Returns the markup of the start page: title, ask box and the recent questions and answers.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function home(): string {
		return '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/ask-box /-->' . "\n" . self::question_list();
	}

	/**
	 * Returns the markup of the questions page: title, sort links and the question list.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function questions(): string {
		return '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/sort-navigation {"fontSize":"small"} /-->' . "\n" . self::question_list();
	}

	/**
	 * Returns the markup of a question list.
	 *
	 * Each question is one compact row, as Question2Answer, Stack Exchange and easyq.info list
	 * them: the counts of votes and answers in small text beside the title, and below it a short
	 * excerpt, as Stack Exchange and easyq.info show it, with the small gap of the theme between
	 * the parts of a row and between the lines of its category and activity (spacing preset 20, which
	 * every core theme defines; the gap between category and activity stays the theme's). The tags
	 * stand on a line of their own, as Question2Answer lists them under a question: a flex item is
	 * as wide as its longest word, and from WordPress 7.2 on a core column no longer breaks it
	 * (`word-break: normal`), so a long tag in the flex row would overflow a narrow screen. The buttons to vote
	 * belong to the question page (Q2A `voting_on_q_page_only`); the buttons of a theme are made
	 * for calls to action and would make each row several times as high.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $query    Query of the list, see the easyq/question-query block.
	 * @param int                  $query_id ID of the list, unique on the page.
	 * @return string
	 */
	public static function question_list( array $query = array( 'inherit' => true ), int $query_id = 1 ): string {
		return '<!-- wp:easyq/question-query ' . self::json(
			array(
				'queryId' => $query_id,
				'query'   => $query,
			)
		) . ' -->
<!-- wp:easyq/question-template -->
<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"8rem"} -->
<div class="wp-block-column" style="flex-basis:8rem"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","orientation":"vertical"},"fontSize":"small"} -->
<div class="wp-block-group has-small-font-size"><!-- wp:easyq/post-votes {"showButtons":false} /-->
<!-- wp:easyq/post-answer-count /--></div>
<!-- /wp:group --></div>
<!-- /wp:column -->
<!-- wp:column {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}}} -->
<div class="wp-block-column"><!-- wp:easyq/post-title {"isLink":true,"fontSize":"medium"} /-->
<!-- wp:easyq/post-excerpt {"fontSize":"small"} /-->
<!-- wp:easyq/post-tags {"fontSize":"small"} /-->
<!-- wp:group {"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20"}}},"layout":{"type":"flex","flexWrap":"wrap"},"fontSize":"small"} -->
<div class="wp-block-group has-small-font-size"><!-- wp:easyq/post-category /-->
<!-- wp:easyq/post-activity /--></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
<!-- /wp:easyq/question-template -->
<!-- wp:easyq/query-pagination /-->
<!-- wp:easyq/query-no-results /-->
<!-- /wp:easyq/question-query -->';
	}

	/**
	 * Returns the markup of a compact question list: title, answers and last activity in one line.
	 *
	 * The list has no ID: the editor gives each inserted list one of its own, and a list that
	 * renders without one gets one from Lists::next_id().
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $query Query of the list, see the easyq/question-query block.
	 * @return string
	 */
	public static function compact_question_list( array $query ): string {
		return '<!-- wp:easyq/question-query ' . self::json( array( 'query' => $query ) ) . ' -->
<!-- wp:easyq/question-template -->
<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
<div class="wp-block-group"><!-- wp:easyq/post-title {"level":3,"isLink":true,"fontSize":"medium"} /-->
<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap"},"fontSize":"small"} -->
<div class="wp-block-group has-small-font-size"><!-- wp:easyq/post-answer-count /-->
<!-- wp:easyq/post-activity {"showPoints":false} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- /wp:easyq/question-template -->
<!-- wp:easyq/query-no-results /-->
<!-- /wp:easyq/question-query -->';
	}

	/**
	 * Returns the markup of the question page: the question with answers, comments and forms.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function question_page(): string {
		return '<!-- wp:easyq/question -->
<!-- wp:easyq/breadcrumbs {"fontSize":"small"} /-->
<!-- wp:easyq/post-title {"level":1} /-->
' . self::breaking_words(
			'<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap"},"fontSize":"small"} -->
<div class="wp-block-group has-small-font-size"><!-- wp:easyq/post-status /-->
<!-- wp:easyq/post-category /-->
<!-- wp:easyq/post-view-count /-->
<!-- wp:easyq/favorite-button {"fontSize":"small"} /--></div>
<!-- /wp:group -->
<!-- wp:easyq/post-tags {"fontSize":"small"} /-->'
		) . '
' . self::post_body( is_question: true ) . '
<!-- wp:easyq/answer-list {"queryId":2} -->
<!-- wp:easyq/answer-template -->
' . self::post_body( is_question: false ) . '
<!-- /wp:easyq/answer-template -->
<!-- wp:easyq/query-pagination /-->
<!-- /wp:easyq/answer-list -->
<!-- wp:easyq/answer-form /-->
' . self::breaking_words( '<!-- wp:easyq/related-questions {"fontSize":"small"} /-->' ) . '
<!-- /wp:easyq/question -->';
	}

	/**
	 * Returns the markup of a question or answer on the question page: votes, content, actions,
	 * author with the date, and comments.
	 *
	 * The extra field belongs to the question. Answers show their author as core's comment
	 * template does, with a 40 pixel avatar; the question as core's Post Author block, with 48.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $is_question Whether the markup is for the question.
	 * @return string
	 */
	private static function post_body( bool $is_question ): string {
		$extra = $is_question ? '<!-- wp:easyq/post-extra {"fontSize":"small"} /-->' . "\n" : '';
		// The question shows its status in the line under its title; an answer above its text:
		// best answer, hidden or waiting for approval, as Question2Answer marks the selected answer.
		$status = $is_question ? '' : '<!-- wp:easyq/post-status {"fontSize":"small"} /-->' . "\n";
		$author = array( 'fontSize' => 'small' );
		if ( ! $is_question ) {
			$author = array( 'avatarSize' => 40 ) + $author;
		}
		$author = self::json( $author );

		return '<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"6rem"} -->
<div class="wp-block-column" style="flex-basis:6rem"><!-- wp:easyq/post-votes {"layout":{"type":"flex","orientation":"vertical","justifyContent":"center"},"fontSize":"small"} /--></div>
<!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">' . $status . '<!-- wp:easyq/post-content /-->
' . $extra . '<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
<div class="wp-block-group"><!-- wp:easyq/post-actions {"fontSize":"small"} /-->
<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap"},"fontSize":"small"} -->
<div class="wp-block-group has-small-font-size"><!-- wp:easyq/post-author ' . $author . ' /-->
<!-- wp:easyq/post-date /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- wp:easyq/comment-list -->
<!-- wp:easyq/comment-template -->
<!-- wp:easyq/post-content {"fontSize":"small"} /-->
<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap"},"fontSize":"small"} -->
<div class="wp-block-group has-small-font-size"><!-- wp:easyq/post-author {"showAvatar":false} /-->
<!-- wp:easyq/post-date /-->
<!-- wp:easyq/post-actions {"fontSize":"small"} /--></div>
<!-- /wp:group -->
<!-- /wp:easyq/comment-template -->
<!-- wp:easyq/comment-form {"fontSize":"small"} /-->
<!-- /wp:easyq/comment-list --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->';
	}

	/**
	 * Returns the markup of a user list.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $query    Query of the list, see the easyq/user-query block.
	 * @param int                  $query_id ID of the list, unique on the page.
	 * @return string
	 */
	public static function user_list( array $query = array( 'inherit' => true ), int $query_id = 1 ): string {
		return '<!-- wp:easyq/user-query ' . self::json(
			array(
				'queryId' => $query_id,
				'query'   => $query,
			)
		) . ' -->
<!-- wp:easyq/user-template {"layout":{"type":"grid","minimumColumnWidth":"14rem"}} -->
<!-- wp:columns {"isStackedOnMobile":false} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"48px"} -->
<div class="wp-block-column" style="flex-basis:48px"><!-- wp:easyq/user-avatar {"avatarSize":48} /--></div>
<!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:easyq/user-name /-->
<!-- wp:easyq/user-points {"fontSize":"small"} /-->
<!-- wp:easyq/user-title {"fontSize":"small"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
<!-- /wp:easyq/user-template -->
<!-- wp:easyq/query-pagination /-->
<!-- wp:easyq/query-no-results ' . self::json( array( 'message' => __( 'No users found.', 'easyq' ) ) ) . ' /-->
<!-- /wp:easyq/user-query -->';
	}

	/**
	 * Returns the markup of a compact user list: avatar, then name above points, one user per row.
	 *
	 * Name and points stand in a column whose items take its width (`justifyContent: stretch`): a
	 * flex item that does not is as wide as its longest word, and from WordPress 7.2 on the core
	 * column around it no longer breaks it, so a long name would stick out of a narrow sidebar.
	 *
	 * The list has no ID: the editor gives each inserted list one of its own, and a list that
	 * renders without one gets one from Lists::next_id().
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $query Query of the list, see the easyq/user-query block.
	 * @return string
	 */
	public static function compact_user_list( array $query ): string {
		return '<!-- wp:easyq/user-query ' . self::json( array( 'query' => $query ) ) . ' -->
<!-- wp:easyq/user-template -->
<!-- wp:columns {"isStackedOnMobile":false} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"32px"} -->
<div class="wp-block-column" style="flex-basis:32px"><!-- wp:easyq/user-avatar {"avatarSize":32} /--></div>
<!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:easyq/user-name /-->
<!-- wp:easyq/user-points {"fontSize":"small"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
<!-- /wp:easyq/user-template -->
<!-- wp:easyq/query-no-results ' . self::json( array( 'message' => __( 'No users found.', 'easyq' ) ) ) . ' /-->
<!-- /wp:easyq/user-query -->';
	}

	/**
	 * Returns the markup of a profile page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Blocks below the profile header and navigation.
	 * @return string
	 */
	public static function user_page( string $content ): string {
		return '<!-- wp:easyq/user -->
<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center"}} -->
<div class="wp-block-group"><!-- wp:easyq/user-avatar {"avatarSize":96} /-->
<!-- wp:group {"layout":{"type":"flex","orientation":"vertical"}} -->
<div class="wp-block-group"><!-- wp:easyq/page-title /-->
<!-- wp:easyq/user-title {"fontSize":"small"} /-->
<!-- wp:easyq/user-points {"showRank":true,"fontSize":"small"} /-->
<!-- wp:easyq/favorite-button {"fontSize":"small"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- wp:easyq/user-navigation {"fontSize":"small"} /-->
' . $content . '
<!-- /wp:easyq/user -->';
	}

	/**
	 * Returns the markup of the favorites page: questions, users, tags and categories the viewer follows.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function favorites(): string {
		$heading = static fn ( string $title ): string => '<!-- wp:heading -->
<h2 class="wp-block-heading">' . esc_html( $title ) . '</h2>
<!-- /wp:heading -->';

		return '<!-- wp:easyq/page-title /-->
' . $heading( __( 'Questions', 'easyq' ) ) . '
' . self::question_list( array( 'source' => 'favorites' ), 2 ) . '
' . $heading( __( 'Users', 'easyq' ) ) . '
' . self::user_list( array( 'sort' => 'favorites' ), 3 ) . '
' . $heading( __( 'Tags', 'easyq' ) ) . '
' . self::breaking_words( '<!-- wp:easyq/tags {"favorites":true} /-->' ) . '
' . $heading( __( 'Categories', 'easyq' ) ) . '
<!-- wp:easyq/categories {"favorites":true} /-->';
	}

	/**
	 * Returns the markup of the updates page: what happened to the favorites and posts of the viewer.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function updates(): string {
		return '<!-- wp:easyq/page-title /-->
<!-- wp:easyq/sort-navigation {"fontSize":"small"} /-->
<!-- wp:easyq/question-query ' . self::json(
			array(
				'queryId' => 1,
				'query'   => array( 'inherit' => true ),
			)
		) . ' -->
<!-- wp:easyq/question-template -->
<!-- wp:group {"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
<div class="wp-block-group"><!-- wp:easyq/post-title {"isLink":true,"fontSize":"medium"} /-->
<!-- wp:easyq/post-activity {"fontSize":"small"} /--></div>
<!-- /wp:group -->
<!-- /wp:easyq/question-template -->
<!-- wp:easyq/query-no-results ' . self::json( array( 'message' => __( 'No recent updates', 'easyq' ) ) ) . ' /-->
<!-- /wp:easyq/question-query -->
<!-- wp:paragraph {"fontSize":"small"} -->
<p class="has-small-font-size"><a href="' . esc_url( Routes::url( 'favorites' ) ) . '">' . esc_html__( 'For more updates, add items to your favorites.', 'easyq' ) . '</a></p>
<!-- /wp:paragraph -->';
	}

	/**
	 * Wraps blocks in a single core column, the core block that breaks long words and may shrink.
	 *
	 * Inline blocks are as wide as their longest word, so long tags and links need this. From
	 * WordPress 7.2 on a column breaks them only in the normal flow (`overflow-wrap: break-word`,
	 * no longer `word-break: break-word`): a flex item inside stays as wide as its longest word,
	 * so tags stand outside flex rows.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Blocks.
	 * @return string
	 */
	public static function breaking_words( string $content ): string {
		return '<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column">' . $content . '</div>
<!-- /wp:column --></div>
<!-- /wp:columns -->';
	}

	/**
	 * Encodes block attributes for block comments.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @return string
	 */
	public static function json( array $attributes ): string {
		return serialize_block_attributes( $attributes );
	}
}
