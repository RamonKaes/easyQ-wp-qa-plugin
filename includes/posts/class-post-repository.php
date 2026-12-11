<?php
/**
 * Post storage.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Posts;

use EasyQ\Actor;
use EasyQ\Database\DB;
use EasyQ\Database\Schema;
use EasyQ\Settings\Options;
use EasyQ\Votes\Votes;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes rows of the posts table and keeps its cached columns up to date.
 *
 * Ported from Question2Answer `qa-include/db/post-create.php`, `db/post-update.php`,
 * `db/votes.php` and `db/hotness.php`.
 *
 * @since 1.0.0
 */
final class Post_Repository {

	/**
	 * Children of posts loaded during the current request, keyed by parent ID.
	 *
	 * Pages ask for the answers and comments of a post many times. Every write clears
	 * them, since all writes go through forget() or forget_range().
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, array<int, Post>>
	 */
	private array $children = array();

	/**
	 * Whether other questions are closed as duplicates of a question, by question ID, as far as asked.
	 *
	 * @since 1.0.1
	 *
	 * @var array<int, bool>
	 */
	private array $duplicates = array();

	/**
	 * Object cache group for posts.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const CACHE_GROUP = 'easyq_posts';

	/**
	 * Columns the sort keys of a post are computed from, see calc_sort_keys().
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	private const SORT_KEY_SOURCES = array( 'type', 'parent_id', 'user_id', 'author_name' );

	/**
	 * Returns a post.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Post ID.
	 * @return Post|null
	 */
	public function find( int $id ): ?Post {
		$wpdb   = DB::wpdb();
		$cached = wp_cache_get( $id, self::CACHE_GROUP );
		if ( $cached instanceof Post ) {
			return $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$row = DB::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'posts' ), $id ) ) );
		if ( null === $row ) {
			return null;
		}

		$post = Post::from_row( $row );
		wp_cache_set( $id, $post, self::CACHE_GROUP );

		return $post;
	}

	/**
	 * Returns several posts.
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int, Post> Posts keyed by ID, in ID order.
	 */
	public function find_many( array $ids ): array {
		$wpdb   = DB::wpdb();
		$ids    = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$posts  = array();
		$cached = array() === $ids ? array() : wp_cache_get_multiple( $ids, self::CACHE_GROUP );
		foreach ( $cached as $id => $post ) {
			if ( $post instanceof Post ) {
				$posts[ (int) $id ] = $post;
			}
		}

		$missing = array_values( array_diff( $ids, array_keys( $posts ) ) );
		if ( array() !== $missing ) {
			$rows = DB::rows(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
				$wpdb->get_results(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ')',
						array_merge( array( Schema::table( 'posts' ) ), $missing )
					)
				)
			);

			foreach ( $this->to_posts( $rows ) as $id => $post ) {
				wp_cache_set( $id, $post, self::CACHE_GROUP );
				$posts[ $id ] = $post;
			}
		}

		ksort( $posts );

		return $posts;
	}

	/**
	 * Returns the direct children of a post.
	 *
	 * @since 1.0.0
	 *
	 * @param int $parent_id Parent post ID.
	 * @return array<int, Post> Posts keyed by ID, in ID order.
	 */
	public function children( int $parent_id ): array {
		$wpdb = DB::wpdb();
		if ( ! isset( $this->children[ $parent_id ] ) ) {
			$rows = DB::rows(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
				$wpdb->get_results(
					$wpdb->prepare( 'SELECT * FROM %i WHERE parent_id = %d ORDER BY id', Schema::table( 'posts' ), $parent_id )
				)
			);

			$this->children[ $parent_id ] = $this->to_posts( $rows );
		}

		return $this->children[ $parent_id ];
	}

	/**
	 * Loads the children of a question, its answers and comments, and their comments with three queries.
	 *
	 * The question page asks for the children of every post it shows.
	 *
	 * @since 1.0.0
	 *
	 * @param int $question_id Question ID.
	 */
	public function prime_children( int $question_id ): void {
		$wpdb       = DB::wpdb();
		$parent_ids = array_keys( $this->children( $question_id ) );

		// Answers and comments of the question, then the comments below those.
		for ( $level = 0; $level < 2 && array() !== $parent_ids; $level++ ) {
			$missing = array_values( array_filter( $parent_ids, fn ( int $id ): bool => ! isset( $this->children[ $id ] ) ) );
			if ( array() === $missing ) {
				return;
			}

			$rows = DB::rows(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
				$wpdb->get_results(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE parent_id IN (' . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ') ORDER BY id',
						array_merge( array( Schema::table( 'posts' ) ), $missing )
					)
				)
			);

			foreach ( $missing as $id ) {
				$this->children[ $id ] = array();
			}
			$parent_ids = array();
			foreach ( $this->to_posts( $rows ) as $post ) {
				if ( null !== $post->parent_id ) {
					$this->children[ $post->parent_id ][ $post->id ] = $post;
					$parent_ids[]                                    = $post->id;
				}
			}
		}
	}

	/**
	 * Loads the children of several posts with one query, for a list that asks for the replies
	 * of each of its posts.
	 *
	 * @since 1.0.1
	 *
	 * @param int[] $parent_ids Post IDs.
	 */
	public function prime_children_of( array $parent_ids ): void {
		$missing = array_values( array_filter( array_unique( array_map( 'intval', $parent_ids ) ), fn ( int $id ): bool => ! isset( $this->children[ $id ] ) ) );
		if ( array() === $missing ) {
			return;
		}

		$wpdb = DB::wpdb();
		$rows = DB::rows(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE parent_id IN (' . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ') ORDER BY id',
					array_merge( array( Schema::table( 'posts' ) ), $missing )
				)
			)
		);

		foreach ( $missing as $id ) {
			$this->children[ $id ] = array();
		}
		foreach ( $this->to_posts( $rows ) as $post ) {
			if ( null !== $post->parent_id ) {
				$this->children[ $post->parent_id ][ $post->id ] = $post;
			}
		}
	}

	/**
	 * Returns all answers of a question, whatever their status.
	 *
	 * @since 1.0.0
	 *
	 * @param int $question_id Question ID.
	 * @return array<int, Post> Answers keyed by ID.
	 */
	public function answers_of( int $question_id ): array {
		return array_filter(
			$this->children( $question_id ),
			static fn ( Post $post ): bool => Post::ANSWER === $post->base_type()
		);
	}

	/**
	 * Returns comments and follow-on questions of a question and of its answers, whatever their status.
	 *
	 * @since 1.0.0
	 *
	 * @param int $question_id Question ID.
	 * @return array<int, Post> Posts keyed by ID.
	 */
	public function comments_and_follows_of( int $question_id ): array {
		$parent_ids = array_merge( array( $question_id ), array_keys( $this->answers_of( $question_id ) ) );
		$wpdb       = DB::wpdb();

		$rows = DB::rows(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE parent_id IN (' . implode( ',', array_fill( 0, count( $parent_ids ), '%d' ) ) . ") AND LEFT(type, 1) IN ('C', 'Q') ORDER BY id",
					array_merge( array( Schema::table( 'posts' ) ), $parent_ids )
				)
			)
		);

		return $this->to_posts( $rows );
	}

	/**
	 * Returns the note a question was closed with, if it was closed for another reason than a duplicate.
	 *
	 * @since 1.0.0
	 *
	 * @param Post $question Question.
	 * @return Post|null
	 */
	public function close_note_of( Post $question ): ?Post {
		if ( null === $question->closed_by_id ) {
			return null;
		}

		$note = $this->find( $question->closed_by_id );

		return null !== $note && Post::NOTE === $note->type && $note->parent_id === $question->id ? $note : null;
	}

	/**
	 * Checks whether other questions are closed as duplicates of a question.
	 *
	 * @since 1.0.0
	 *
	 * @param int $question_id Question ID.
	 * @return bool
	 */
	public function has_duplicates( int $question_id ): bool {
		$this->prime_duplicates( array( $question_id ) );

		return $this->duplicates[ $question_id ];
	}

	/**
	 * Asks with one query which of several questions other questions are closed as duplicates of,
	 * for a list that asks for each of its questions.
	 *
	 * @since 1.0.1
	 *
	 * @param int[] $question_ids Question IDs.
	 */
	public function prime_duplicates( array $question_ids ): void {
		$missing = array_values( array_filter( array_unique( array_map( 'intval', $question_ids ) ), fn ( int $id ): bool => ! isset( $this->duplicates[ $id ] ) ) );
		if ( array() === $missing ) {
			return;
		}

		$wpdb  = DB::wpdb();
		$found = DB::int_col(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT closed_by_id FROM %i WHERE closed_by_id IN (' . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ") AND type IN ('Q', 'Q_HIDDEN', 'Q_QUEUED')",
					array_merge( array( Schema::table( 'posts' ) ), $missing )
				)
			)
		);

		foreach ( $missing as $id ) {
			$this->duplicates[ $id ] = in_array( $id, $found, true );
		}
	}

	/**
	 * Inserts a post.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $type        Stored type, e.g. `Q` or `A_QUEUED`.
	 * @param int|null    $parent_id   Parent post ID.
	 * @param int|null    $category_id Category ID.
	 * @param Actor       $actor       Author.
	 * @param string|null $title       Title.
	 * @param string      $content     Content.
	 * @param string      $format      Content format.
	 * @param string|null $tags        Comma-separated tags.
	 * @param string|null $notify      Notification address.
	 * @param string|null $author_name Name of an anonymous author.
	 * @return int The new post ID, 0 on failure.
	 */
	public function insert( string $type, ?int $parent_id, ?int $category_id, Actor $actor, ?string $title, string $content, string $format, ?string $tags, ?string $notify, ?string $author_name ): int {
		$is_user = null !== $actor->user_id;

		$id = DB::insert(
			Schema::table( 'posts' ),
			array(
				'type'        => $type,
				'parent_id'   => $parent_id,
				'category_id' => $category_id,
				'user_id'     => $actor->user_id,
				'cookie_id'   => $is_user ? null : $actor->cookie_id,
				'created_ip'  => $actor->stored_ip(),
				'title'       => $title,
				'content'     => $content,
				'format'      => $format,
				'tags'        => $tags,
				'notify'      => $notify,
				'author_name' => $is_user ? null : $author_name,
				'created'     => DB::now(),
			),
			array( '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( $id > 0 ) {
			$this->calc_category_path( $id );
			$this->calc_sort_keys( $id );
		}

		return $id;
	}

	/**
	 * Changes columns of a post and records who changed it, if an actor is given.
	 *
	 * @since 1.0.0
	 *
	 * @param int                  $id          Post ID.
	 * @param array<string, mixed> $columns     New column values.
	 * @param Actor|null           $actor       Who made the change, or null to leave the change metadata untouched.
	 * @param string|null          $update_type Kind of change, see the Post::UPDATE_* constants; required with an actor.
	 */
	public function update( int $id, array $columns, ?Actor $actor = null, ?string $update_type = null ): void {
		if ( null !== $actor ) {
			$columns['updated']      = DB::now();
			$columns['update_type']  = $update_type;
			$columns['last_user_id'] = $actor->user_id;
			$columns['last_ip']      = $actor->stored_ip();
		}

		if ( array() === $columns ) {
			// Not covered: an update without columns or actor; wpdb::update() would refuse the empty data anyway.
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table; the cache is cleared below.
		DB::wpdb()->update( Schema::table( 'posts' ), $columns, array( 'id' => $id ) );
		if ( array() !== array_intersect_key( $columns, array_flip( self::SORT_KEY_SOURCES ) ) ) {
			$this->calc_sort_keys( $id );
		}
		$this->forget( $id );
	}

	/**
	 * Changes the type of a post only if it still has the type it was read with.
	 *
	 * Two moderators, or a double submission, may act on the same post at once; only the
	 * first change goes through, so that its events (and their emails) happen once.
	 *
	 * @since 1.0.0
	 *
	 * @param int         $id          Post ID.
	 * @param string      $from        Type the post was read with.
	 * @param string      $to          New type.
	 * @param Actor|null  $actor       Who made the change, or null to leave the change metadata untouched.
	 * @param string|null $update_type Kind of change, see the Post::UPDATE_* constants; required with an actor.
	 * @return bool Whether the post had the type and was changed.
	 */
	public function change_type( int $id, string $from, string $to, ?Actor $actor = null, ?string $update_type = null ): bool {
		$columns = array( 'type' => $to );
		if ( null !== $actor ) {
			$columns['updated']      = DB::now();
			$columns['update_type']  = $update_type;
			$columns['last_user_id'] = $actor->user_id;
			$columns['last_ip']      = $actor->stored_ip();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table; the cache is cleared below.
		$changed = DB::wpdb()->update(
			Schema::table( 'posts' ),
			$columns,
			array(
				'id'   => $id,
				'type' => $from,
			)
		);
		$this->forget( $id );

		return is_int( $changed ) && $changed > 0;
	}

	/**
	 * Changes what closed a question only if it is still what the question was read with.
	 *
	 * Two moderators may close or reopen the same question at once; only the first change
	 * goes through, so that no closing note is left without its question pointing to it.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $id    Question ID.
	 * @param int|null $from  What closed the question when it was read: a note, the original of
	 *                        a duplicate, or null for an open question.
	 * @param int|null $to    What closes it now, or null to reopen it.
	 * @param Actor    $actor Who made the change.
	 * @return bool Whether the question still had the value and was changed.
	 */
	public function change_closed( int $id, ?int $from, ?int $to, Actor $actor ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table; the cache is cleared below.
		$changed = DB::wpdb()->update(
			Schema::table( 'posts' ),
			array(
				'closed_by_id' => $to,
				'updated'      => DB::now(),
				'update_type'  => Post::UPDATE_CLOSED,
				'last_user_id' => $actor->user_id,
				'last_ip'      => $actor->stored_ip(),
			),
			// A null in the condition is `IS NULL` (`wpdb::update()`).
			array(
				'id'           => $id,
				'closed_by_id' => $from,
			)
		);
		$this->forget( $id );

		return is_int( $changed ) && $changed > 0;
	}

	/**
	 * Changes the selected answer of a question only if it is still the answer the question
	 * was read with.
	 *
	 * Two selections at once must not both go through: the one written last would win, but
	 * the points of the answer the first one selected would stay with its author. As core's
	 * WP_Upgrader::create_lock() lets one statement of the database decide who goes on and
	 * the others bail, the selection changes in one conditional UPDATE, and the number of
	 * rows it changed tells whether it went through. The previous answer then loses its
	 * "selected" change metadata; the new answer records who selected it.
	 *
	 * @since 1.0.0
	 *
	 * @param Post       $question    Question as it was read.
	 * @param int|null   $selected_id Answer ID, or null to clear the selection.
	 * @param Actor|null $actor       Who selected the answer.
	 * @return bool Whether the selection changed; false if another request changed it, or
	 *              deleted the question, since the question was read.
	 */
	public function change_selected_answer( Post $question, ?int $selected_id, ?Actor $actor ): bool {
		$wpdb  = DB::wpdb();
		$table = Schema::table( 'posts' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; the cache is cleared below.
		$changed = $wpdb->update(
			$table,
			array( 'selected_child_id' => $selected_id ),
			// A null in the condition is `IS NULL` (`wpdb::update()`).
			array(
				'id'                => $question->id,
				'selected_child_id' => $question->selected_child_id,
			)
		);
		$this->forget( $question->id );

		if ( ! ( is_int( $changed ) && $changed > 0 ) ) {
			// Selecting the answer that is selected changes no row: it went through if the row still has it.
			$current = $selected_id === $question->selected_child_id ? $this->find( $question->id ) : null;
			if ( null === $current || $current->selected_child_id !== $selected_id ) {
				return false;
			}
		}

		if ( null !== $question->selected_child_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET updated = NULL, update_type = NULL, last_user_id = NULL, last_ip = NULL WHERE id = %d AND update_type = %s',
					$table,
					$question->selected_child_id,
					Post::UPDATE_SELECTED
				)
			);
			$this->forget( $question->selected_child_id );
		}

		if ( null !== $selected_id && null !== $actor ) {
			$this->update( $selected_id, array(), $actor, Post::UPDATE_SELECTED );
		}

		return true;
	}

	/**
	 * Deletes a post together with its votes, flags and meta data.
	 *
	 * With a type, the post goes only if it still has the type it was read with, as
	 * change_type() changes it: two moderators, or a moderator and a privacy erasure, may act
	 * on the same post at once, and a post shown again in between must stay.
	 *
	 * The search index must be cleared before, see Search\Index::unindex_post().
	 *
	 * @since 1.0.0
	 *
	 * @param int         $id   Post ID.
	 * @param string|null $type Type the post was read with, or null to delete it whatever it is.
	 * @return bool Whether the post was deleted; false if it no longer had the type.
	 */
	public function delete( int $id, ?string $type = null ): bool {
		$wpdb = DB::wpdb();

		if ( null === $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', Schema::table( 'posts' ), $id ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d AND type = %s', Schema::table( 'posts' ), $id, $type ) );
		}
		$this->forget( $id );
		if ( null !== $type && ( ! is_int( $deleted ) || 0 === $deleted ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d', Schema::table( 'uservotes' ), $id ) );
		Votes::forget();
		Schema::delete_all_meta( 'easyq_post', $id );

		return true;
	}

	/**
	 * Recalculates the category path columns of a range of posts from their category.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $first_id First post ID.
	 * @param int|null $last_id  Last post ID, or null for a single post.
	 */
	public function calc_category_path( int $first_id, ?int $last_id = null ): void {
		$wpdb       = DB::wpdb();
		$last_id    = $last_id ?? $first_id;
		$posts      = Schema::table( 'posts' );
		$categories = Schema::table( 'categories' );

		DB::query_derived(
			static function () use ( $wpdb, $posts, $categories, $first_id, $last_id ): int|bool {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
				return $wpdb->query(
					$wpdb->prepare(
						'UPDATE %i AS x, (SELECT p.id, '
						. 'COALESCE(c2.parent_id, c1.parent_id, c0.parent_id, c0.id) AS path_1, '
						. 'IF(c2.parent_id IS NOT NULL, c1.parent_id, IF(c1.parent_id IS NOT NULL, c0.parent_id, IF(c0.parent_id IS NOT NULL, c0.id, NULL))) AS path_2, '
						. 'IF(c2.parent_id IS NOT NULL, c0.parent_id, IF(c1.parent_id IS NOT NULL, c0.id, NULL)) AS path_3 '
						. 'FROM %i AS p LEFT JOIN %i AS c0 ON p.category_id = c0.id LEFT JOIN %i AS c1 ON c0.parent_id = c1.id LEFT JOIN %i AS c2 ON c1.parent_id = c2.id '
						. 'WHERE p.id BETWEEN %d AND %d) AS a '
						. 'SET x.category_path_1 = a.path_1, x.category_path_2 = a.path_2, x.category_path_3 = a.path_3 WHERE x.id = a.id',
						$posts,
						$posts,
						$categories,
						$categories,
						$categories,
						$first_id,
						$last_id
					)
				);
			}
		);

		$this->forget_range( $first_id, $last_id );
	}

	/**
	 * Recalculates what the posts screen sorts a range of posts by: the question each post belongs
	 * to and the name of its author.
	 *
	 * As core keeps `comment_post_ID` and `comment_author` on each comment, which its comments list
	 * sorts by (`WP_Comment_Query`), so that an index serves the order. A question belongs to
	 * itself, an answer to its parent, a comment to the question of its parent (a comment on an
	 * answer to the answer's question), a note to the question it closes. The name is the display
	 * name of the account, else the name of an author without one, else empty, as the list shows
	 * it (`Render::author_name()`); unlike `comment_author`, it follows a changed display name
	 * (`User_Events::renamed()`). The posts as loaded hold neither, so no cache is cleared.
	 *
	 * @since 1.1.0
	 *
	 * @param int      $first_id First post ID.
	 * @param int|null $last_id  Last post ID, or null for a single post.
	 */
	public function calc_sort_keys( int $first_id, ?int $last_id = null ): void {
		$wpdb    = DB::wpdb();
		$last_id = $last_id ?? $first_id;
		$posts   = Schema::table( 'posts' );

		DB::query_derived(
			static function () use ( $wpdb, $posts, $first_id, $last_id ): int|bool {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
				return $wpdb->query(
					$wpdb->prepare(
						'UPDATE %i AS x, (SELECT p.id, '
						. "CASE LEFT(p.type, 1) WHEN 'Q' THEN p.id WHEN 'C' THEN IF(LEFT(r.type, 1) = 'A', r.parent_id, r.id) ELSE p.parent_id END AS question_id, "
						. "LEFT(COALESCE(u.display_name, p.author_name, ''), 191) AS author_key "
						. 'FROM %i AS p LEFT JOIN %i AS r ON r.id = p.parent_id LEFT JOIN %i AS u ON u.ID = p.user_id '
						. 'WHERE p.id BETWEEN %d AND %d) AS a '
						. 'SET x.question_id = a.question_id, x.author_key = a.author_key WHERE x.id = a.id',
						$posts,
						$posts,
						$posts,
						$wpdb->users,
						$first_id,
						$last_id
					)
				);
			}
		);
	}

	/**
	 * Recalculates the name the posts screen sorts the posts of a user by, after the user or their
	 * display name changed; see calc_sort_keys().
	 *
	 * @since 1.1.0
	 *
	 * @param int $user_id User ID.
	 */
	public function calc_author_keys_of( int $user_id ): void {
		$wpdb = DB::wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i AS x LEFT JOIN %i AS u ON u.ID = x.user_id SET x.author_key = LEFT(COALESCE(u.display_name, x.author_name, ''), 191) WHERE x.user_id = %d",
				Schema::table( 'posts' ),
				$wpdb->users,
				$user_id
			)
		);
	}

	/**
	 * Recalculates the category path columns of all posts in the given categories.
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $category_ids Category IDs.
	 */
	public function calc_category_paths_in( array $category_ids ): void {
		if ( array() === $category_ids ) {
			// Not covered: the plugin always passes a subtree with at least one category; the guard protects API callers from an invalid IN ().
			return;
		}

		$wpdb     = DB::wpdb();
		$post_ids = DB::int_col(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE category_id IN (' . implode( ',', array_fill( 0, count( $category_ids ), '%d' ) ) . ')',
					array_merge( array( Schema::table( 'posts' ) ), $category_ids )
				)
			)
		);

		foreach ( $post_ids as $post_id ) {
			$this->calc_category_path( $post_id );
		}
	}

	/**
	 * Returns the category and its ancestors of a post, from the category itself upwards.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Post ID.
	 * @return int[] Category IDs; empty if the post has no category.
	 */
	public function category_ids_of( int $id ): array {
		$post = $this->find( $id );
		if ( null === $post || null === $post->category_id ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_merge( array( $post->category_id ), $post->category_path ) ) ) );
	}

	/**
	 * Copies category and category path of a question to other posts, e.g. its answers and comments.
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $ids      Post IDs.
	 * @param Post  $question Question with the new category.
	 */
	public function copy_category( array $ids, Post $question ): void {
		foreach ( $ids as $id ) {
			$this->update(
				$id,
				array(
					'category_id'     => $question->category_id,
					'category_path_1' => $question->category_path[0],
					'category_path_2' => $question->category_path[1],
					'category_path_3' => $question->category_path[2],
				)
			);
		}
	}

	/**
	 * Recalculates the answer count and the highest answer vote of a question.
	 *
	 * @since 1.0.0
	 *
	 * @param int $question_id Question ID.
	 */
	public function recount_answers( int $question_id ): void {
		$wpdb  = DB::wpdb();
		$table = Schema::table( 'posts' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i AS x, (SELECT COUNT(*) AS answer_count, COALESCE(GREATEST(MAX(net_votes), 0), 0) AS answer_max_votes FROM %i WHERE parent_id = %d AND type = 'A') AS a "
					. 'SET x.answer_count = a.answer_count, x.answer_max_votes = a.answer_max_votes WHERE x.id = %d',
				$table,
				$table,
				$question_id,
				$question_id
			)
		);

		$this->forget( $question_id );
	}

	/**
	 * Recalculates the vote counts of a post from the stored votes.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Post ID.
	 */
	public function recount_votes( int $id ): void {
		$wpdb = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS x, (SELECT COALESCE(SUM(GREATEST(0, vote)), 0) AS upvotes, -COALESCE(SUM(LEAST(0, vote)), 0) AS downvotes FROM %i WHERE post_id = %d) AS a '
					. 'SET x.upvotes = a.upvotes, x.downvotes = a.downvotes, x.net_votes = a.upvotes - a.downvotes WHERE x.id = %d',
				Schema::table( 'posts' ),
				Schema::table( 'uservotes' ),
				$id,
				$id
			)
		);

		$this->forget( $id );
	}

	/**
	 * Recalculates the flag count of a post from the stored flags.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Post ID.
	 */
	public function recount_flags( int $id ): void {
		$wpdb = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS x, (SELECT COUNT(*) AS flag_count FROM %i WHERE post_id = %d AND flag = 1) AS a SET x.flag_count = a.flag_count WHERE x.id = %d',
				Schema::table( 'posts' ),
				Schema::table( 'uservotes' ),
				$id,
				$id
			)
		);

		$this->forget( $id );
	}

	/**
	 * Recalculates the hotness of a range of questions.
	 *
	 * Hotness combines question age, latest answer age, answer count, net votes and
	 * views, weighted by the site settings. The zero point is 1 January 2010.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $first_id First post ID.
	 * @param int|null $last_id  Last post ID, or null for a single post.
	 */
	public function update_hotness( int $first_id, ?int $last_id = null ): void {
		$wpdb    = DB::wpdb();
		$last_id = $last_id ?? $first_id;
		$table   = Schema::table( 'posts' );

		// The multipliers come from Question2Answer and give the factors roughly equal influence.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS x, (SELECT parents.id, MAX(parents.created) AS q_created, COALESCE(MAX(children.created), MAX(parents.created)) AS a_created, '
					. 'COUNT(children.id) AS answers, MAX(parents.net_votes) AS net_votes, MAX(parents.views) AS views '
					. "FROM %i AS parents LEFT JOIN %i AS children ON parents.id = children.parent_id AND children.type = 'A' "
					. 'WHERE parents.id BETWEEN %d AND %d GROUP BY parents.id) AS a SET x.hotness = ('
					. '((TO_DAYS(a.q_created) - 734138) * 86400.0 + TIME_TO_SEC(a.q_created)) * %f + '
					. '((TO_DAYS(a.a_created) - 734138) * 86400.0 + TIME_TO_SEC(a.a_created)) * %f + '
					. '(a.answers + 0.0) * %f + (a.net_votes + 0.0) * %f + (a.views + 0.0) * %f'
					. ') WHERE x.id = a.id',
				$table,
				$table,
				$table,
				$first_id,
				$last_id,
				Options::get_int( 'lists', 'hot_weight_q_age' ),
				Options::get_int( 'lists', 'hot_weight_a_age' ),
				Options::get_int( 'lists', 'hot_weight_answers' ) * 160000,
				Options::get_int( 'lists', 'hot_weight_votes' ) * 160000,
				Options::get_int( 'lists', 'hot_weight_views' ) * 4000
			)
		);

		$this->forget_range( $first_id, $last_id );
	}

	/**
	 * Removes the IP addresses stored before a point in time.
	 *
	 * The address of the creation goes when the post is older than the cutoff,
	 * the address of the last change when that change is.
	 *
	 * @since 1.0.0
	 *
	 * @param string $cutoff Date and time in UTC, as `Y-m-d H:i:s`.
	 * @return int Number of posts that kept an address until now.
	 */
	public function clear_ips_before( string $cutoff ): int {
		$wpdb  = DB::wpdb();
		$table = Schema::table( 'posts' );
		$ids   = DB::int_col(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE (created_ip IS NOT NULL AND created < %s) OR (last_ip IS NOT NULL AND COALESCE(updated, created) < %s)', $table, $cutoff, $cutoff ) )
		);
		if ( array() === $ids ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_ip = NULL WHERE created_ip IS NOT NULL AND created < %s', $table, $cutoff ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_ip = NULL WHERE last_ip IS NOT NULL AND COALESCE(updated, created) < %s', $table, $cutoff ) );

		if ( count( $ids ) > 100 && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( self::CACHE_GROUP );
			$this->children   = array();
			$this->duplicates = array();
		} else {
			array_map( array( $this, 'forget' ), $ids );
		}

		return count( $ids );
	}

	/**
	 * Increments the view counter of a question.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Question ID.
	 */
	public function increment_views( int $id ): void {
		$wpdb = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET views = views + 1 WHERE id = %d', Schema::table( 'posts' ), $id ) );
		$this->forget( $id );
	}

	/**
	 * Removes a post from the object cache.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Post ID.
	 */
	public function forget( int $id ): void {
		wp_cache_delete( $id, self::CACHE_GROUP );
		$this->children   = array();
		$this->duplicates = array();
	}

	/**
	 * Removes a range of posts from the object cache.
	 *
	 * @since 1.0.0
	 *
	 * @param int $first_id First post ID.
	 * @param int $last_id  Last post ID.
	 */
	private function forget_range( int $first_id, int $last_id ): void {
		$this->children   = array();
		$this->duplicates = array();

		if ( $last_id - $first_id > 100 && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( self::CACHE_GROUP );
			return;
		}

		for ( $id = $first_id; $id <= $last_id; $id++ ) {
			$this->forget( $id );
		}
	}

	/**
	 * Converts rows into posts keyed by ID.
	 *
	 * @since 1.0.0
	 *
	 * @param object[] $rows Rows of the posts table.
	 * @return array<int, Post>
	 */
	private function to_posts( array $rows ): array {
		$posts = array();
		foreach ( $rows as $row ) {
			$post               = Post::from_row( $row );
			$posts[ $post->id ] = $post;
			// Later find() calls for the same post need no query.
			wp_cache_set( $post->id, $post, self::CACHE_GROUP );
		}

		return $posts;
	}
}
