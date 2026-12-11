<?php
/**
 * Search service.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Search;

use EasyQ\Actor;
use EasyQ\Events\Events;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps all search providers informed about posts and runs searches.
 *
 * @since 1.0.0
 */
final class Search {

	/**
	 * Nesting depth of suspend() calls.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private int $suspended = 0;

	/**
	 * Registered providers, built on first use.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, Search_Provider>|null
	 */
	private ?array $providers = null;

	/**
	 * Searches of this request that were reported, by offset and query.
	 *
	 * @since 1.0.2
	 *
	 * @var array<string, true>
	 */
	private array $reported = array();

	/**
	 * Most questions the index is asked for to fill a list of related questions.
	 *
	 * @since 1.0.2
	 *
	 * @var int
	 */
	private const MAX_RELATED = 400;

	/**
	 * Converts a "match" setting (1–5, wider to narrower is 5 to 1) into the minimum
	 * search score, as `qa_match_to_min_score()` in Question2Answer does.
	 *
	 * @since 1.0.0
	 *
	 * @param int $setting Setting value.
	 * @return float
	 */
	public static function min_score( int $setting ): float {
		return 10 - 2 * $setting;
	}

	/**
	 * Returns all registered search providers.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, Search_Provider> Providers keyed by ID.
	 */
	public function providers(): array {
		if ( null === $this->providers ) {
			/**
			 * Filters the search providers.
			 *
			 * Add an instance of a class implementing EasyQ\Search\Search_Provider to offer another search engine.
			 *
			 * @since 1.0.0
			 *
			 * @param Search_Provider[] $providers Providers; the built-in search is always kept.
			 */
			$filtered = apply_filters( 'easyq_search_providers', array( new Basic_Search() ) );

			$this->providers = array();
			foreach ( is_array( $filtered ) ? $filtered : array() as $provider ) {
				// The built-in search keeps its ID; another provider takes an ID of its own.
				if ( $provider instanceof Search_Provider && ( 'basic' !== $provider->id() || $provider instanceof Basic_Search ) ) {
					$this->providers[ $provider->id() ] = $provider;
				}
			}

			if ( ! isset( $this->providers['basic'] ) ) {
				$this->providers = array( 'basic' => new Basic_Search() ) + $this->providers;
			}
		}

		return $this->providers;
	}

	/**
	 * Returns the provider that answers searches.
	 *
	 * @since 1.0.0
	 *
	 * @return Search_Provider
	 */
	public function provider(): Search_Provider {
		$providers = $this->providers();

		return $providers[ Options::get_string( 'lists', 'search_provider' ) ] ?? $providers['basic'];
	}

	/**
	 * Stops indexing until resume() is called, e.g. during batch operations that reindex afterwards.
	 *
	 * @since 1.0.0
	 */
	public function suspend(): void {
		++$this->suspended;
	}

	/**
	 * Resumes indexing after suspend().
	 *
	 * @since 1.0.0
	 */
	public function resume(): void {
		$this->suspended = max( 0, $this->suspended - 1 );
	}

	/**
	 * Adds a post to the index of every provider.
	 *
	 * @since 1.0.0
	 *
	 * @param Post     $post        The post.
	 * @param int      $question_id ID of the question the post belongs to.
	 * @param int|null $category_id Category of the question.
	 */
	public function index( Post $post, int $question_id, ?int $category_id ): void {
		if ( $this->suspended > 0 ) {
			return;
		}

		$data = new Indexed_Post(
			$post->id,
			$post->base_type(),
			$question_id,
			$post->parent_id,
			Post::QUESTION === $post->base_type() ? $post->title : null,
			$post->text(),
			Post::QUESTION === $post->base_type() ? $post->tags : null,
			$category_id
		);

		foreach ( $this->providers() as $provider ) {
			$provider->index_post( $data );
		}
	}

	/**
	 * Removes a post from the index of every provider.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 */
	public function unindex( int $post_id ): void {
		if ( $this->suspended > 0 ) {
			return;
		}

		foreach ( $this->providers() as $provider ) {
			$provider->unindex_post( $post_id );
		}
	}

	/**
	 * Tells every provider that posts moved to another category.
	 *
	 * @since 1.0.0
	 *
	 * @param int[]    $post_ids    Post IDs.
	 * @param int|null $category_id New category ID.
	 */
	public function move( array $post_ids, ?int $category_id ): void {
		foreach ( $this->providers() as $provider ) {
			foreach ( $post_ids as $post_id ) {
				$provider->move_post( $post_id, $category_id );
			}
		}
	}

	/**
	 * Searches questions with the selected provider, and keeps those the user may see.
	 *
	 * A provider of another plugin may return hidden or queued questions; each list that
	 * searches gets only what the REST API would show the user.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $query   Search query.
	 * @param int      $start   Offset of the first result.
	 * @param int      $count   Maximum number of results.
	 * @param int|null $user_id User searching, or null for visitors.
	 * @return Search_Result[]
	 */
	public function search( string $query, int $start, int $count, ?int $user_id = null ): array {
		// A provider of another plugin may return anything; only results count.
		return $this->shown( array_values( array_filter( (array) $this->provider()->search( $query, $start, $count, $user_id ), static fn ( mixed $result ): bool => $result instanceof Search_Result ) ), $user_id );
	}

	/**
	 * Finds what the ask form shows for a title: questions that may be the same, and example
	 * tags, as `qa-include/ajax/asktitle.php` of Question2Answer does, by the settings
	 * `do_ask_check_qs`, `match_ask_check_qs`, `page_size_ask_check_qs`, `do_example_tags`,
	 * `match_example_tags` and `page_size_ask_tags`.
	 *
	 * @since 1.0.2
	 *
	 * @param string   $title   Title being typed.
	 * @param int|null $user_id User asking, or null for visitors.
	 * @return array{questions: Post[], tags: string[]}
	 */
	public function similar( string $title, ?int $user_id ): array {
		$check        = Options::get_bool( 'posting', 'do_ask_check_qs' );
		$example_tags = str_contains( Options::get_string( 'general', 'tags_or_categories' ), 't' ) && Options::get_bool( 'posting', 'do_example_tags' );
		$questions    = array();
		$tags         = array();
		if ( ( ! $check && ! $example_tags ) || '' === trim( $title ) ) {
			return array(
				'questions' => $questions,
				'tags'      => $tags,
			);
		}

		$count = max( $example_tags ? 500 : 0, $check ? Options::get_int( 'posting', 'page_size_ask_check_qs' ) : 0 );
		// Through search(): only results, and only questions the user may see.
		$results = $this->search( $title, 0, $count, $user_id );
		$posts   = Services::posts()->find_many( array_map( static fn ( Search_Result $result ): int => $result->question_id, $results ) );

		if ( $example_tags ) {
			// Weigh the tags of related questions by how well the questions match.
			$weights = array();
			foreach ( $results as $result ) {
				foreach ( isset( $posts[ $result->question_id ] ) ? $posts[ $result->question_id ]->tag_list() : array() as $tag ) {
					$weights[ $tag ] = ( $weights[ $tag ] ?? 0 ) + exp( $result->score );
				}
			}
			arsort( $weights, SORT_NUMERIC );

			$min_weight = exp( self::min_score( Options::get_int( 'posting', 'match_example_tags' ) ) );
			foreach ( $weights as $tag => $weight ) {
				if ( $weight < $min_weight || count( $tags ) >= Options::get_int( 'posting', 'page_size_ask_tags' ) ) {
					break;
				}
				$tags[] = (string) $tag;
			}
		}

		if ( $check ) {
			$min_score = self::min_score( Options::get_int( 'posting', 'match_ask_check_qs' ) );
			foreach ( array_slice( $results, 0, Options::get_int( 'posting', 'page_size_ask_check_qs' ) ) as $result ) {
				if ( $result->score < $min_score ) {
					break;
				}
				if ( isset( $posts[ $result->question_id ] ) ) {
					$questions[] = $posts[ $result->question_id ];
				}
			}
		}

		return array(
			'questions' => $questions,
			'tags'      => $tags,
		);
	}

	/**
	 * Reports a search of the search page or of the list of questions of the REST API, as
	 * Question2Answer reports the event `search` from its search page (`pages/search.php`); the
	 * checks of the ask form and the feeds are no such search, as there.
	 *
	 * A page that resolves its list more than once reports the search once.
	 *
	 * @since 1.0.2
	 *
	 * @param string $query Search query.
	 * @param int    $start Offset of the first result.
	 * @param Actor  $actor Who searches.
	 */
	public function report( string $query, int $start, Actor $actor ): void {
		$key = $start . ':' . $query;
		if ( isset( $this->reported[ $key ] ) ) {
			return;
		}
		$this->reported[ $key ] = true;

		Events::dispatch(
			'search',
			array(
				'query' => $query,
				'start' => $start,
			),
			$actor
		);
	}

	/**
	 * Finds the questions most related to a question, and keeps those the user may see.
	 *
	 * The index of the built-in search answers, whichever provider answers the searches: in
	 * Question2Answer the related questions are a query of its own on the word index
	 * (`qa_db_related_qs_selectspec()`), not a search, and no search module is asked for them.
	 *
	 * The number asked for is reached where enough questions match: the index is asked for more
	 * while those the user may not see or that match too little leave room (F-400).
	 *
	 * @since 1.0.1
	 * @since 1.0.2 Added the `$min_score` parameter; questions left out no longer shorten the list.
	 *
	 * @param int      $question_id Question ID.
	 * @param int      $count       Maximum number of results.
	 * @param int|null $user_id     User viewing, or null for visitors.
	 * @param float    $min_score   Lowest score of a result, see `min_score()`.
	 * @return Search_Result[]
	 */
	public function related( int $question_id, int $count, ?int $user_id = null, float $min_score = 0.0 ): array {
		$basic = $this->providers()['basic'];
		if ( ! $basic instanceof Basic_Search || $count < 1 ) {
			// Not reachable: providers() keeps the built-in index as basic and the callers ask for one question at least; a second net.
			return array();
		}

		for ( $limit = $count; ; $limit *= 4 ) {
			$found = $basic->related( $question_id, $limit );
			// The results come best first: below the lowest score no later one counts either.
			$close = array_values( array_filter( $found, static fn ( Search_Result $result ): bool => $result->score >= $min_score ) );
			$shown = $this->shown( $close, $user_id );
			if ( count( $shown ) >= $count || count( $found ) < $limit || count( $close ) < count( $found ) || $limit >= self::MAX_RELATED ) {
				return array_slice( $shown, 0, $count );
			}
			// Not reachable: the loop ends through its return only.
		}
	}

	/**
	 * Keeps the results that are questions the user may see.
	 *
	 * @since 1.0.1
	 *
	 * @param Search_Result[] $results Results.
	 * @param int|null        $user_id User viewing, or null for visitors.
	 * @return Search_Result[]
	 */
	private function shown( array $results, ?int $user_id ): array {
		$posts  = Services::posts()->find_many( array_map( static fn ( Search_Result $result ): int => $result->question_id, $results ) );
		$viewer = new Actor( $user_id );
		// The rules of each post read the votes of the user; they are loaded at once, as the lists do.
		if ( null !== $user_id ) {
			Services::votes()->prime( array_keys( $posts ), $user_id );
		}

		return array_values(
			array_filter(
				$results,
				static fn ( Search_Result $result ): bool => isset( $posts[ $result->question_id ] )
					&& Post::QUESTION === $posts[ $result->question_id ]->base_type()
					&& Services::permissions()->shows( $posts[ $result->question_id ], $viewer )
			)
		);
	}
}
