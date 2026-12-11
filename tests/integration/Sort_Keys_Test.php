<?php
/**
 * Tests the sort keys of the posts screen (F-471).
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Installer;
use EasyQ\Database\Schema;
use EasyQ\Privacy\Post_Data;
use EasyQ\Services;
use EasyQ\Tools\Tools;
use EasyQ\Users\User_Events;

/**
 * The posts screen sorted by author or by question computed the key of every post with a
 * subquery, so no index served the order: on a site with 200,000 questions it read two million
 * rows and took up to 94 seconds. Each post keeps the question it belongs to and the name of its
 * author, as core keeps `comment_post_ID` and `comment_author`, with an index each.
 *
 * @covers \EasyQ\Posts\Post_Repository
 * @covers \EasyQ\Posts\Moderation_Query
 * @covers \EasyQ\Users\User_Events
 * @covers \EasyQ\Database\Installer
 * @covers \EasyQ\Tools\Tools
 */
final class Sort_Keys_Test extends Test_Case {

	public function test_the_sort_keys_of_every_post_are_right_after_every_event(): void {
		global $wpdb;

		$posts   = Schema::table( 'posts' );
		$service = Services::post_service();
		$admin   = Actor::user( $this->administrator() );
		$zed     = $this->named( 'Zed' );
		$amy     = $this->named( 'Amy' );
		$heir    = $this->named( 'Heir' );
		$guest   = new Actor( null, 4711, '192.0.2.10' );

		$first    = $this->ask( $zed, 'The first question with sort keys' );
		$second   = $this->ask( $amy, 'The second question with sort keys' );
		$answer   = $this->answer( $amy, $first );
		$other    = $this->answer( $zed, $first );
		$on_q     = $this->comment( $amy, $first, $first );
		$on_a     = $this->comment( $zed, $first, $answer );
		$guests_q = $this->post( $service->create_question( $guest, 'A question of a visitor with a name', 'The text of the visitor.', '', array( 'widgets' ), null, 'visitor@example.org', 'Visitor' ) );
		$guests_a = $this->post( $service->create_answer( $guest, $second, 'An answer of a visitor to rename.', '', 'visitor@example.org', 'Guest' ) );
		$nameless = $this->post( $service->create_answer( new Actor( null, 4712, '192.0.2.11' ), $second, 'An answer of a visitor without a name.', '', null, null ) );
		$this->holds( 'posts written' );
		$this->assertSame( 'Zed', $this->keys( $first->id )['author_key'] );
		$this->assertSame( $first->id, $this->keys( $on_a->id )['question_id'], 'A comment on an answer belongs to the question.' );
		$this->assertSame( '', $this->keys( $nameless->id )['author_key'] );

		$this->assertTrue( true === $service->close_with_note( $admin, $this->post( $second->id ), 'Closed with a note.' ) );
		$this->holds( 'a question closed with a note' );

		$this->assertTrue( $service->edit_answer( $admin, $this->post( $guests_a->id ), $this->post( $second->id ), 'An answer of a visitor, renamed.', '', 'visitor@example.org', 'Renamed guest' ) );
		$this->holds( 'a visitor renamed while editing' );
		$this->assertSame( 'Renamed guest', $this->keys( $guests_a->id )['author_key'] );

		// The answer with a comment of its own becomes a comment on the other answer.
		$this->assertTrue( $service->answer_to_comment( $admin, $this->post( $answer->id ), $this->post( $first->id ), $other->id, 'Now a comment.', '', null ) );
		$this->holds( 'an answer made a comment' );

		$service->claim( $amy, $this->post( $guests_q->id ) );
		$this->holds( 'a post of a visitor claimed' );
		$this->assertSame( 'Amy', $this->keys( $guests_q->id )['author_key'] );

		wp_update_user(
			array(
				'ID'           => (int) $amy->user_id,
				'display_name' => 'Amelia',
			)
		);
		$this->holds( 'a display name changed' );
		$this->assertSame( 'Amelia', $this->keys( $second->id )['author_key'] );

		// The personal data of the visitor erased: the post stays without the name.
		Post_Data::erase_posts( 'visitor@example.org' );
		$this->holds( 'the posts of a visitor erased' );
		$this->assertSame( '', $this->keys( $guests_a->id )['author_key'] );

		$events = new User_Events( Services::posts(), Services::points() );
		$events->remove_data( (int) $zed->user_id, (int) $heir->user_id );
		$this->holds( 'a user deleted, the posts given to an heir' );
		$this->assertSame( 'Heir', $this->keys( $first->id )['author_key'] );
		$events->remove_data( (int) $heir->user_id, null );
		$this->holds( 'a user deleted, the posts kept without author' );
		$this->assertSame( '', $this->keys( $first->id )['author_key'] );

		// The tool repairs what a broken database holds.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET question_id = 99999, author_key = 'broken'", $posts ) );
		$this->run_tool( 'recount_posts' );
		$this->holds( 'the tool Recount posts' );

		// The upgrade to schema 6 fills both columns of every post, as they are after dbDelta() added them.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET question_id = NULL, author_key = ''", $posts ) );
		update_option( Installer::DB_VERSION_OPTION, 5 );
		Installer::install_site();
		$this->assertSame( Installer::DB_VERSION, Installer::installed_version() );
		$this->holds( 'the upgrade to schema 6' );

		// Not again by an install that is no upgrade from before the columns.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET author_key = 'kept' WHERE id = %d", $posts, $second->id ) );
		update_option( Installer::DB_VERSION_OPTION, 6 );
		Installer::install_site();
		$this->assertSame( 'kept', $this->keys( $second->id )['author_key'] );
	}

	public function test_a_display_name_changed_on_a_network_changes_the_posts_of_every_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Only a network has several sites.' );
		}

		$this->activate_network_wide();
		$site_id = self::factory()->blog->create();
		$user    = $this->named( 'Before' );
		$here    = $this->ask( $user, 'A question on the main site' );
		switch_to_blog( $site_id );
		$there = $this->ask( $user, 'A question on the other site' );
		restore_current_blog();

		wp_update_user(
			array(
				'ID'           => (int) $user->user_id,
				'display_name' => 'After',
			)
		);
		$this->assertSame( 'After', $this->keys( $here->id )['author_key'] );
		switch_to_blog( $site_id );
		$this->assertSame( 'After', $this->keys( $there->id )['author_key'] );
		restore_current_blog();

		// A site deleted while easyQ was not loaded stays in the list until the daily clean-up;
		// it is passed over, the others are updated.
		$gone = $site_id + 1000;
		$this->assertNull( get_site( $gone ) );
		Installer::remember_site( $gone );
		$visited = array();
		$spy     = static function ( int $new_site ) use ( &$visited ): void {
			$visited[] = $new_site;
		};
		add_action( 'switch_blog', $spy );
		wp_update_user(
			array(
				'ID'           => (int) $user->user_id,
				'display_name' => 'Again',
			)
		);
		remove_action( 'switch_blog', $spy );
		$this->assertNotContains( $gone, $visited );
		$this->assertContains( $site_id, $visited );
		$this->assertSame( 'Again', $this->keys( $here->id )['author_key'] );
		switch_to_blog( $site_id );
		$this->assertSame( 'Again', $this->keys( $there->id )['author_key'] );
		restore_current_blog();

		// A large network updates the current site only; the tool repairs the others.
		add_filter( 'wp_is_large_network', '__return_true' );
		wp_update_user(
			array(
				'ID'           => (int) $user->user_id,
				'display_name' => 'Large',
			)
		);
		remove_filter( 'wp_is_large_network', '__return_true' );
		$this->assertSame( 'Large', $this->keys( $here->id )['author_key'] );
		switch_to_blog( $site_id );
		$this->assertSame( 'Again', $this->keys( $there->id )['author_key'] );
		$this->run_tool( 'recount_posts' );
		$this->assertSame( 'Large', $this->keys( $there->id )['author_key'] );
		restore_current_blog();
	}

	public function test_the_list_sorted_by_author_or_question_reads_the_index_of_its_key(): void {
		global $wpdb;

		$posts = Schema::table( 'posts' );
		$now   = current_time( 'mysql', true );
		for ( $i = 0; $i < 300; $i++ ) {
			$wpdb->insert(
				$posts,
				array(
					'type'        => array( 'Q', 'A', 'C' )[ $i % 3 ],
					'question_id' => 1 + $i % 50,
					'author_key'  => 'Author ' . ( $i % 40 ),
					'created'     => $now,
				)
			);
		}

		$keys = array(
			'author'   => 'type_author_key',
			'response' => 'type_question_id',
		);
		foreach ( $keys as $orderby => $key ) {
			foreach ( array( 'asc', 'desc' ) as $order ) {
				$query = $this->list_query( $orderby, $order );
				$parts = 0;
				foreach ( (array) $wpdb->get_results( 'EXPLAIN ' . $query, ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement the plugin prepared and sent.
					if ( $posts !== $row['table'] ) {
						continue;
					}
					++$parts;
					$this->assertSame( $key, $row['key'], "Sorted by $orderby $order, each type reads the index of the key." );
					$this->assertStringNotContainsString( 'filesort', (string) $row['Extra'], "Sorted by $orderby $order, the index gives the order." );
				}
				$this->assertSame( 9, $parts, 'One part per type and state of the view all: visible, queued, hidden.' );
			}
		}
	}

	/**
	 * Compares the sort keys of every post with a computation of its own.
	 *
	 * @param string $after What happened before.
	 */
	private function holds( string $after ): void {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, parent_id, user_id, author_name, question_id, author_key FROM %i', Schema::table( 'posts' ) ), OBJECT_K );
		$this->assertNotEmpty( $rows );
		foreach ( $rows as $id => $row ) {
			$parent   = null === $row->parent_id ? null : ( $rows[ $row->parent_id ] ?? null );
			$question = match ( $row->type[0] ) {
				'Q'     => (int) $id,
				'C'     => null === $parent ? null : (int) ( 'A' === $parent->type[0] ? $parent->parent_id : $parent->id ),
				default => null === $row->parent_id ? null : (int) $row->parent_id,
			};
			$user   = null === $row->user_id ? false : get_userdata( (int) $row->user_id );
			$author = false !== $user ? $user->display_name : (string) $row->author_name;
			$this->assertSame( $question, null === $row->question_id ? null : (int) $row->question_id, "The question of post $id ({$row->type}) after: $after" );
			$this->assertSame( $author, $row->author_key, "The author of post $id ({$row->type}) after: $after" );
		}
	}

	/**
	 * Returns the sort keys of a post as stored.
	 *
	 * @param int $id Post ID.
	 * @return array{question_id: int|null, author_key: string}
	 */
	private function keys( int $id ): array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT question_id, author_key FROM %i WHERE id = %d', Schema::table( 'posts' ), $id ) );
		$this->assertIsObject( $row );

		return array(
			'question_id' => null === $row->question_id ? null : (int) $row->question_id,
			'author_key'  => (string) $row->author_key,
		);
	}

	/**
	 * Creates a user with a display name.
	 *
	 * @param string $name Display name.
	 * @return Actor
	 */
	private function named( string $name ): Actor {
		return new Actor(
			self::factory()->user->create(
				array(
					'role'         => 'subscriber',
					'display_name' => $name,
				)
			),
			null,
			'192.0.2.1'
		);
	}

	/**
	 * The statement of the list sorted by a column, read from the filter `query`.
	 *
	 * @param string $orderby Column.
	 * @param string $order   `asc` or `desc`.
	 * @return string The SQL.
	 */
	private function list_query( string $orderby, string $order ): string {
		$seen   = '';
		$listen = static function ( $query ) use ( &$seen ) {
			if ( is_string( $query ) && str_starts_with( $query, 'SELECT id FROM (' ) ) {
				$seen = $query;
			}
			return $query;
		};
		add_filter( 'query', $listen );
		Services::moderation_query()->find(
			Actor::user( $this->administrator() ),
			array(
				'orderby' => $orderby,
				'order'   => $order,
			)
		);
		remove_filter( 'query', $listen );
		$this->assertNotSame( '', $seen, 'The list sent no query.' );

		return $seen;
	}

	/**
	 * Runs a tool to its end.
	 *
	 * @param string $tool Tool.
	 */
	private function run_tool( string $tool ): void {
		$tools = new Tools();
		$actor = Actor::user( $this->administrator() );
		$state = array(
			'step'  => '',
			'after' => 0,
			'total' => 0,
			'done'  => 0,
			'run'   => '',
		);
		for ( $calls = 1; $calls <= 100; $calls++ ) {
			$state = $tools->run( $actor, $tool, $state['step'], $state['after'], 0 === $state['after'] ? null : $state['total'], $state['done'], $state['run'] );
			$this->assertIsArray( $state );
			if ( $state['complete'] ) {
				return;
			}
		}
		$this->fail( "The tool $tool did not finish." );
	}
}
