<?php
/**
 * Base class for integration tests.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Posts\Post;
use EasyQ\Services;
use WP_UnitTestCase;

/**
 * Shared helpers for integration tests.
 */
abstract class Test_Case extends WP_UnitTestCase {

	/**
	 * Events reported during the test, in order.
	 *
	 * @var array<int, array{event: string, params: array<string, mixed>, actor: Actor}>
	 */
	protected array $events = array();

	/**
	 * Static properties new_request() leaves: the router carries the hooks of the plugin and
	 * forgets its page through set_current(), the services are reset through Services::reset().
	 *
	 * @var string[]
	 */
	private const KEPT_STATICS = array(
		'EasyQ\\Blocks\\Block_Context::router',
		'EasyQ\\Services::instances',
	);

	/**
	 * Resets caches and services and starts recording events.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
		Services::reset();
		self::new_request();

		$this->events = array();
		add_action(
			'easyq_event',
			function ( string $event, array $params, Actor $actor ): void {
				$this->events[] = array(
					'event'  => $event,
					'params' => $params,
					'actor'  => $actor,
				);
			},
			10,
			3
		);
	}

	/**
	 * Leaves nothing of the request before: each test is one request.
	 *
	 * What core and the plugin keep for the length of a request, they keep in globals and in
	 * static properties, and a test that finds them as another test left them passes in one
	 * order of the suite only (F-409, F-413: thirteen tests with `--order-by=random`). The static
	 * properties are read from the plugin, so a new one is reset too.
	 */
	protected static function new_request(): void {
		// The messages of the settings, the menu of the admin, the title and page of a screen.
		unset( $GLOBALS['wp_settings_errors'], $GLOBALS['menu'], $GLOBALS['submenu'], $GLOBALS['title'], $GLOBALS['plugin_page'], $GLOBALS['current_screen'] );
		// Core keeps every screen it made, with the help tabs a test added to it.
		( new \ReflectionProperty( \WP_Screen::class, '_registry' ) )->setValue( null, array() );
		$_SERVER['REQUEST_URI'] = '';
		$_GET                   = array();
		$_POST                  = array();
		$_REQUEST               = array();
		$_COOKIE                = array();
		$_FILES                 = array();
		// Core's `wpmu_create_blog()` turns installing on and leaves it on for the rest of the request (wp-includes/ms-functions.php); `get_option()` then reads every missing option from the database.
		wp_installing( defined( 'WP_INSTALLING' ) && WP_INSTALLING );

		foreach ( get_declared_classes() as $class ) {
			if ( ! str_starts_with( $class, 'EasyQ\\' ) || str_starts_with( $class, 'EasyQ\\Tests\\' ) ) {
				continue;
			}
			$reflection = new \ReflectionClass( $class );
			$defaults   = $reflection->getDefaultProperties();
			foreach ( $reflection->getProperties( \ReflectionProperty::IS_STATIC ) as $property ) {
				if ( $property->getDeclaringClass()->getName() === $class && ! in_array( $class . '::' . $property->getName(), self::KEPT_STATICS, true ) ) {
					$property->setValue( null, $defaults[ $property->getName() ] ?? null );
				}
			}
		}
		\EasyQ\Blocks\Block_Context::router()->set_current( null );
		// The meta tables are those of the site and prefix the test starts with (Lifecycle_Test installs under another prefix).
		\EasyQ\Database\Schema::register_meta_tables();
	}

	/**
	 * Checks whether a table exists.
	 *
	 * Works for temporary tables too, which the test suite creates instead of
	 * regular tables during a test and which SHOW TABLES does not list.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	protected function table_exists( string $table ): bool {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$result   = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$wpdb->suppress_errors( $suppress );

		return null !== $result;
	}

	/**
	 * Marks the plugin as network-activated for the current test.
	 */
	protected function activate_network_wide(): void {
		update_site_option(
			'active_sitewide_plugins',
			array( plugin_basename( \EasyQ\PLUGIN_FILE ) => time() )
		);
	}

	/**
	 * Creates a user and returns an actor for them.
	 *
	 * @param string $role Role of the user.
	 * @return Actor
	 */
	protected function user( string $role = 'subscriber' ): Actor {
		return new Actor( self::factory()->user->create( array( 'role' => $role ) ), null, '192.0.2.1' );
	}

	/**
	 * Creates an administrator who may edit other users, also on multisite.
	 *
	 * @return int User ID.
	 */
	protected function administrator(): int {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}

		return $user_id;
	}

	/**
	 * Lets a user take part in the Q&A area: their row of points makes their profile public.
	 *
	 * @param int $user_id User ID.
	 * @return int The user ID.
	 */
	protected function take_part( int $user_id ): int {
		Services::points()->update( $user_id, array() );

		return $user_id;
	}

	/**
	 * Creates a question.
	 *
	 * @param Actor    $author      Author.
	 * @param string   $title       Title.
	 * @param string   $content     Content.
	 * @param string[] $tags        Tags.
	 * @param int|null $category_id Category ID.
	 * @param bool     $queued      Whether the question waits for moderation.
	 * @return Post
	 */
	protected function ask( Actor $author, string $title = 'How do I configure the widget?', string $content = 'I tried everything.', array $tags = array( 'widgets' ), ?int $category_id = null, bool $queued = false ): Post {
		$id = Services::post_service()->create_question( $author, $title, $content, '', $tags, $category_id, null, null, null, $queued );

		return $this->post( $id );
	}

	/**
	 * Creates an answer.
	 *
	 * @param Actor  $author   Author.
	 * @param Post   $question Question.
	 * @param string $content  Content.
	 * @param bool   $queued   Whether the answer waits for moderation.
	 * @return Post
	 */
	protected function answer( Actor $author, Post $question, string $content = 'Open the settings screen.', bool $queued = false ): Post {
		$id = Services::post_service()->create_answer( $author, $question, $content, '', null, null, $queued );

		return $this->post( $id );
	}

	/**
	 * Creates a comment.
	 *
	 * @param Actor  $author      Author.
	 * @param Post   $question    Question.
	 * @param Post   $parent_post Question or answer.
	 * @param string $content     Content.
	 * @return Post
	 */
	protected function comment( Actor $author, Post $question, Post $parent_post, string $content = 'Thanks, that helped.' ): Post {
		$id = Services::post_service()->create_comment( $author, $question, $parent_post, $content );

		return $this->post( $id );
	}

	/**
	 * Loads a post fresh from the database.
	 *
	 * @param int $id Post ID.
	 * @return Post
	 */
	protected function post( int $id ): Post {
		Services::posts()->forget( $id );
		$post = Services::posts()->find( $id );
		$this->assertNotNull( $post, "Post $id does not exist." );

		return $post;
	}

	/**
	 * Returns the names of the events reported so far.
	 *
	 * @return string[]
	 */
	protected function event_names(): array {
		return array_column( $this->events, 'event' );
	}

	/**
	 * Returns the parameters of the last event with a name.
	 *
	 * @param string $name Event name.
	 * @return array<string, mixed>
	 */
	protected function event_params( string $name ): array {
		foreach ( array_reverse( $this->events ) as $event ) {
			if ( $event['event'] === $name ) {
				return $event['params'];
			}
		}

		$this->fail( "Event $name was not reported." );
	}

	/**
	 * Returns the classes of the admin that hook themselves in: every class under
	 * `includes/admin/` with a public `register()` and a constructor without arguments.
	 *
	 * Read from the plugin, so that a new screen is in every test of the screens (F-343).
	 *
	 * @return array<int, class-string>
	 */
	protected static function admin_classes(): array {
		$classes = array();
		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/includes/admin/class-*.php' ) as $file ) {
			$class = 'EasyQ\\Admin\\' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', substr( basename( (string) $file, '.php' ), strlen( 'class-' ) ) ) ) );
			if ( class_exists( $class ) && method_exists( $class, 'register' ) && 0 === ( ( new \ReflectionClass( $class ) )->getConstructor()?->getNumberOfRequiredParameters() ?? 0 ) && ! ( new \ReflectionMethod( $class, 'register' ) )->isStatic() ) {
				$classes[] = $class;
			}
		}
		self::assertGreaterThanOrEqual( 11, count( $classes ) );

		return $classes;
	}

	/**
	 * Returns what core's HTML filter keeps of the text inside a `<script>` element it removes.
	 *
	 * The filter of WordPress up to 7.1 removed the tags and kept the text between them; from 7.2
	 * on, `wp_kses()` parses with the HTML API and removes the element with its text, unless a site
	 * asks for the legacy parser (`wp_kses_force_legacy_parser`). easyQ filters with core, so a test
	 * expects what the running core keeps (F-375).
	 *
	 * @param string $text The text inside the removed element.
	 * @return string The text, or an empty string.
	 */
	protected static function kept_script_text( string $text ): string {
		return apply_filters( 'wp_kses_force_legacy_parser', true ) ? $text : '';
	}

	/**
	 * Returns the IDs of the questions a search finds.
	 *
	 * @param string $query Search query.
	 * @return int[]
	 */
	protected function search_ids( string $query ): array {
		return array_map(
			static fn ( $result ): int => $result->question_id,
			Services::search()->search( $query, 0, 20 )
		);
	}
}
