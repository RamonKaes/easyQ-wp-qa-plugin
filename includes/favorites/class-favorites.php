<?php
/**
 * Favorites of users.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Favorites;

use EasyQ\Actor;
use EasyQ\Categories\Categories;
use EasyQ\Database\DB;
use EasyQ\Database\Row;
use EasyQ\Database\Schema;
use EasyQ\Events\Events;
use EasyQ\Posts\Post;
use EasyQ\Posts\Post_Repository;
use EasyQ\Search\Basic_Search;
use EasyQ\Services;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Stores what users follow: questions, other users, tags and categories.
 *
 * Ported from Question2Answer `qa-include/app/favorites.php` and `db/favorites.php`.
 *
 * @since 1.0.0
 */
final class Favorites {

	/**
	 * Entity codes of the table by type name.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	public const TYPES = array(
		'question' => 'Q',
		'user'     => 'U',
		'tag'      => 'T',
		'category' => 'C',
	);

	/**
	 * Prefixes of the events by type name.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	private const EVENTS = array(
		'question' => 'q',
		'user'     => 'u',
		'tag'      => 'tag',
		'category' => 'cat',
	);

	/**
	 * Favorites loaded during the current request, keyed by `user:code`, as lists of entity IDs.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, int[]>
	 */
	private array $loaded = array();

	/**
	 * Word IDs of the tags listed by tags() during the current request, keyed by the tag, so that
	 * the check of each favorite of the list does not look its tag up again (core asks it for the
	 * hints of the links of each item, `rest_send_allow_header()`).
	 *
	 * @since 1.0.2
	 *
	 * @var array<string, int>
	 */
	private array $tag_ids = array();

	/**
	 * Sets up the service.
	 *
	 * @since 1.0.0
	 *
	 * @param Post_Repository $posts      Post storage.
	 * @param Categories      $categories Categories.
	 */
	public function __construct(
		private readonly Post_Repository $posts,
		private readonly Categories $categories
	) {
	}

	/**
	 * Hooks the service into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'easyq_deleted_question', array( self::class, 'question_deleted' ) );
	}

	/**
	 * Removes a deleted question from all favorites.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $params Event parameters with `post_id`.
	 */
	public static function question_deleted( array $params ): void {
		self::forget( 'question', is_numeric( $params['post_id'] ?? null ) ? (int) $params['post_id'] : 0 );
	}

	/**
	 * Returns the stored ID of an entity, if it exists and can be a favorite.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $type    Type name.
	 * @param int|string $id      ID, for tags the name.
	 * @param bool       $to_add  Whether it is about to be added: hidden questions can only be removed.
	 * @return int|null
	 */
	public function entity_id( string $type, int|string $id, bool $to_add = true ): ?int {
		if ( 'tag' === $type ) {
			$tag     = (string) $id;
			$word_id = $this->tag_ids[ $tag ] ?? ( ( new Basic_Search() )->word_ids( array( $tag ), create: false )[ $tag ] ?? null );
			if ( null === $word_id || ! $to_add ) {
				return $word_id;
			}

			// Only a tag of visible questions, as the tag pages list it: the index also holds the
			// words of hidden and deleted posts, which no answer may give away.
			$wpdb = DB::wpdb();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT tag_count FROM %i WHERE id = %d', Schema::table( 'words' ), $word_id ) );

			return $count > 0 ? $word_id : null;
		}

		$number   = (int) $id;
		$question = 'question' === $type ? $this->posts->find( $number ) : null;

		return match ( $type ) {
			'question' => Post::QUESTION === ( $to_add ? $question?->type : $question?->base_type() ) ? $number : null,
			'user'     => false === get_userdata( $number ) ? null : $number,
			'category' => null === $this->categories->find( $number ) ? null : $number,
			default    => null,
		};
	}

	/**
	 * Tells why a user may not add or remove a favorite.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor      $actor    User.
	 * @param string     $type     Type name.
	 * @param int|string $id       ID, for tags the name.
	 * @param bool       $favorite Whether to add or to remove it.
	 * @return WP_Error|null `easyq_favorite_not_found` or `easyq_favorite_self`; null if allowed.
	 */
	public function target_error( Actor $actor, string $type, int|string $id, bool $favorite ): ?WP_Error {
		$user_id = $actor->user_id;
		$code    = self::TYPES[ $type ] ?? null;
		$entity  = null === $code ? null : $this->entity_id( $type, $id, to_add: $favorite );
		if ( null === $user_id || null === $code || null === $entity ) {
			return new WP_Error( 'easyq_favorite_not_found', __( 'This cannot be added to favorites.', 'easyq' ) );
		}

		if ( 'user' === $type && $entity === $user_id ) {
			return new WP_Error( 'easyq_favorite_self', __( 'You cannot add yourself to your favorites.', 'easyq' ) );
		}

		// Only a profile the user may see can be followed, as Question2Answer offers the button on the profile page only.
		$followed = 'user' === $type && $favorite ? get_userdata( $entity ) : null;
		if ( false === $followed || ( null !== $followed && ! Services::user_query()->is_shown( $followed, $user_id ) ) ) {
			return new WP_Error( 'easyq_favorite_not_found', __( 'This cannot be added to favorites.', 'easyq' ) );
		}

		return null;
	}

	/**
	 * Adds or removes a favorite and reports the event, as `qa_user_favorite_set()` does.
	 *
	 * @since 1.0.0
	 *
	 * @param Actor      $actor    Logged in user.
	 * @param string     $type     Type name.
	 * @param int|string $id       ID, for tags the name.
	 * @param bool       $favorite Whether to add or to remove it.
	 * @return true|WP_Error
	 */
	public function set( Actor $actor, string $type, int|string $id, bool $favorite ): bool|WP_Error {
		$error = $this->target_error( $actor, $type, $id, $favorite );
		if ( null !== $error ) {
			return $error;
		}

		$user_id = (int) $actor->user_id;
		$code    = self::TYPES[ $type ];
		$entity  = (int) $this->entity_id( $type, $id, to_add: $favorite );

		$wpdb  = DB::wpdb();
		$table = Schema::table( 'userfavorites' );
		if ( $favorite ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (user_id, entity_type, entity_id, no_user_events) VALUES (%d, %s, %d, 0)', $table, $user_id, $code, $entity ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d AND entity_type = %s AND entity_id = %d', $table, $user_id, $code, $entity ) );
		}
		unset( $this->loaded[ $user_id . ':' . $code ] );

		$params = match ( $type ) {
			'question' => array( 'post_id' => $entity ),
			'user'     => array( 'user_id' => $entity ),
			'tag'      => array(
				'word_id' => $entity,
				'tag'     => (string) $id,
			),
			default    => array( 'category_id' => $entity ),
		};
		Events::dispatch( self::EVENTS[ $type ] . ( $favorite ? '_favorite' : '_unfavorite' ), $params, $actor );

		return true;
	}

	/**
	 * Checks whether a user has a favorite.
	 *
	 * @since 1.0.0
	 *
	 * @param int        $user_id User ID.
	 * @param string     $type    Type name.
	 * @param int|string $id      ID, for tags the name.
	 * @return bool
	 */
	public function has( int $user_id, string $type, int|string $id ): bool {
		$entity = $this->entity_id( $type, $id, to_add: false );

		return null !== $entity && in_array( $entity, $this->ids( $user_id, $type ), true );
	}

	/**
	 * Returns all favorites of a type of a user, newest entity first.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $type    Type name.
	 * @return int[] Entity IDs.
	 */
	public function ids( int $user_id, string $type ): array {
		$code = self::TYPES[ $type ] ?? '';
		$key  = $user_id . ':' . $code;
		if ( ! isset( $this->loaded[ $key ] ) ) {
			$wpdb = DB::wpdb();

			$this->loaded[ $key ] = DB::int_col(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
				$wpdb->get_col(
					$wpdb->prepare( 'SELECT entity_id FROM %i WHERE user_id = %d AND entity_type = %s ORDER BY entity_id DESC', Schema::table( 'userfavorites' ), $user_id, $code )
				)
			);
		}

		return $this->loaded[ $key ];
	}

	/**
	 * Returns the users a user follows whose profiles that user may see, newest first.
	 *
	 * A followed user may leave the site or the Q&A area later; lists show only those
	 * whose profile is still shown, as `User_Query::is_shown()` decides.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return int[] User IDs.
	 */
	public function shown_users( int $user_id ): array {
		return Services::user_query()->shown_ids( $this->ids( $user_id, 'user' ), $user_id );
	}

	/**
	 * Returns the tags a user follows.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array{name: string, count: int}>
	 */
	public function tags( int $user_id ): array {
		$wpdb = DB::wpdb();
		$rows = DB::rows(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
			$wpdb->get_results(
				$wpdb->prepare(
					"SELECT w.id, w.word, w.tag_count FROM %i AS f JOIN %i AS w ON w.id = f.entity_id WHERE f.user_id = %d AND f.entity_type = 'T' ORDER BY w.tag_count DESC, w.word ASC",
					Schema::table( 'userfavorites' ),
					Schema::table( 'words' ),
					$user_id
				)
			)
		);

		foreach ( $rows as $row ) {
			$this->tag_ids[ Row::string( $row, 'word' ) ] = Row::int( $row, 'id' );
		}

		return array_values(
			array_map(
				static fn ( object $row ): array => array(
					'name'  => Row::string( $row, 'word' ),
					'count' => Row::int( $row, 'tag_count' ),
				),
				$rows
			)
		);
	}

	/**
	 * Removes an entity that no longer exists from all favorites.
	 *
	 * @since 1.0.0
	 *
	 * @param string $type Type name.
	 * @param int    $id   Entity ID.
	 */
	public static function forget( string $type, int $id ): void {
		$wpdb = DB::wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables without a WordPress API.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE entity_type = %s AND entity_id = %d', Schema::table( 'userfavorites' ), self::TYPES[ $type ] ?? '', $id ) );
	}
}
