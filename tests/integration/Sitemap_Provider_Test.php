<?php
/**
 * Tests for the sitemap provider.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Schema;
use EasyQ\Frontend\Sitemap_Provider;
use EasyQ\Frontend\URLs;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Permits;

/**
 * @covers \EasyQ\Frontend\Sitemap_Provider
 */
final class Sitemap_Provider_Test extends Test_Case {

	public function test_is_registered_with_the_core_sitemaps(): void {
		$this->assertInstanceOf( Sitemap_Provider::class, wp_sitemaps_get_server()->registry->get_provider( 'easyq' ) );
	}

	public function test_lists_profiles_only_when_the_site_owner_allows_it(): void {
		$provider = new Sitemap_Provider();

		$this->assertSame( array( 'questions', 'tags', 'categories' ), array_keys( $provider->get_object_subtypes() ) );

		Options::update( 'viewing', array( 'sitemap_users' => true ) );
		$this->assertArrayHasKey( 'users', $provider->get_object_subtypes() );
	}

	public function test_lists_visible_questions_with_their_last_change(): void {
		$visible = $this->ask( $this->user(), 'Sitemap question' );
		$this->ask( $this->user(), 'Queued sitemap question', 'x', array(), null, true );

		$entries = ( new Sitemap_Provider() )->get_url_list( 1, 'questions' );

		$this->assertSame( array( URLs::question( $visible ) ), array_column( $entries, 'loc' ) );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $entries[0]['lastmod'] );
		$this->assertSame( 1, ( new Sitemap_Provider() )->get_max_num_pages( 'questions' ) );
	}

	public function test_lists_tags_categories_and_profiles(): void {
		Options::update( 'viewing', array( 'sitemap_users' => true ) );
		$author   = $this->user();
		$category = Services::categories()->find( (int) Services::categories()->create( null, 'Cooking' ) );
		$this->assertNotNull( $category );
		$this->ask( $author, 'Tagged sitemap question', 'x', array( 'pasta' ), $category->id );
		$user = get_userdata( (int) $author->user_id );
		$this->assertInstanceOf( \WP_User::class, $user );

		$provider = new Sitemap_Provider();

		$this->assertSame( array( URLs::tag( 'pasta' ) ), array_column( $provider->get_url_list( 1, 'tags' ), 'loc' ) );
		$this->assertSame( array( URLs::category( $category ) ), array_column( $provider->get_url_list( 1, 'categories' ), 'loc' ) );
		$this->assertContains( URLs::user( $user ), array_column( $provider->get_url_list( 1, 'users' ), 'loc' ) );
	}

	public function test_lists_nothing_when_visitors_may_not_view_the_qa_area(): void {
		$this->ask( $this->user() );
		Options::update( 'permissions', array( 'permit_view_q_page' => Permits::USERS ) );

		$provider = new Sitemap_Provider();

		$this->assertSame( array(), $provider->get_object_subtypes() );
		$this->assertSame( array(), $provider->get_url_list( 1, 'questions' ) );
		$this->assertSame( 0, $provider->get_max_num_pages( 'questions' ) );
	}

	public function test_leaves_out_empty_categories_and_users_who_wrote_nothing(): void {
		$used  = Services::categories()->create( null, 'Used category' );
		$empty = Services::categories()->create( null, 'Empty category' );
		$this->assertIsInt( $used );
		$this->assertIsInt( $empty );
		$author = $this->user();
		$this->take_part( (int) $author->user_id );
		$question = $this->ask( $author, 'A question in a category', 'Text.', array(), $used );
		$voter    = $this->user();
		$this->take_part( (int) $voter->user_id );
		Services::votes()->vote( $voter, $question, 1 );
		Options::update( 'viewing', array( 'sitemap_users' => true ) );
		wp_cache_flush();
		\EasyQ\Services::reset();
		$provider = new Sitemap_Provider();

		$categories = array_column( $provider->get_url_list( 1, 'categories' ), 'loc' );
		$this->assertContains( URLs::category( Services::categories()->find( $used ) ), $categories );
		$this->assertNotContains( URLs::category( Services::categories()->find( $empty ) ), $categories, 'Core leaves out empty terms.' );
		$this->assertSame( 1, $provider->get_max_num_pages( 'categories' ) );

		$users = array_column( $provider->get_url_list( 1, 'users' ), 'loc' );
		$this->assertSame( array( URLs::user( get_userdata( (int) $author->user_id ) ) ), $users, 'Core lists authors, not users who only voted.' );
		$this->assertSame( 1, $provider->get_max_num_pages( 'users' ) );
		$this->assertSame( 0, $provider->get_max_num_pages( 'tags' ), 'No tags, no page.' );
		$this->ask( $author, 'A tagged question', 'Text.', array( 'sitemaps' ) );
		$this->assertSame( 1, ( new Sitemap_Provider() )->get_max_num_pages( 'tags' ) );
	}

	public function test_the_authors_and_the_number_of_questions_are_read_without_reading_the_posts(): void {
		// F-359: the index of the sitemaps and the sitemap of the users read every post of a site with 1,200,000 of them to find who wrote one.
		$admin    = Actor::user( $this->administrator() );
		$asker    = $this->user();
		$answerer = $this->user();
		$replier  = $this->user();
		$hidden   = $this->user();
		$voter    = $this->user();
		foreach ( array( $asker, $answerer, $replier, $hidden, $voter ) as $member ) {
			$this->take_part( (int) $member->user_id );
		}
		$question = $this->ask( $asker, 'A question for the sitemap of the users' );
		$answer   = $this->answer( $answerer, $question );
		$this->comment( $replier, $question, $answer );
		Services::votes()->vote( $voter, $question, 1 );
		Services::post_service()->set_question_status( $admin, $this->ask( $hidden, 'A question that is hidden at once' ), Post::STATUS_HIDDEN );
		Options::update( 'viewing', array( 'sitemap_users' => true ) );
		wp_cache_flush();
		Services::reset();
		$provider = new Sitemap_Provider();
		// Once before: the first list after a new post stores the counts the next ones read.
		$provider->get_max_num_pages( 'questions' );
		$provider->get_max_num_pages( 'users' );

		$log    = array();
		$counts = array();
		$record = static function ( string $query ) use ( &$log, &$counts ): string {
			if ( str_contains( $query, Schema::table( 'posts' ) ) ) {
				$log[] = $query;
			}
			if ( str_contains( $query, 'COUNT(' ) ) {
				$counts[] = $query;
			}
			return $query;
		};
		$one    = static fn (): int => 1;
		add_filter( 'wp_sitemaps_max_urls', $one );
		add_filter( 'query', $record );
		$pages     = $provider->get_max_num_pages( 'users' );
		$questions = $provider->get_max_num_pages( 'questions' );
		remove_filter( 'wp_sitemaps_max_urls', $one );
		$users = array_column( $provider->get_url_list( 1, 'users' ), 'loc' );
		remove_filter( 'query', $record );

		$this->assertSame( array(), $log, 'No statement reads the posts.' );
		// F-473: the members who wrote something are the count the site keeps, not a scan of the points on every page.
		$this->assertSame( array(), $counts, 'No statement counts.' );
		$this->assertSame( 1, $questions, 'The hidden question is not counted.' );
		$this->assertSame( 3, $pages, 'One page per author with one address per page.' );
		$expected = array();
		foreach ( array( $asker, $answerer, $replier ) as $author ) {
			$user = get_userdata( (int) $author->user_id );
			$this->assertNotFalse( $user );
			$expected[] = URLs::user( $user );
		}
		$this->assertSame( $expected, $users, 'Who asked, answered or commented, by ID; not who only voted, not the author of a hidden question alone.' );
	}

	public function test_applies_filters_as_the_core_providers(): void {
		$this->ask( $this->user(), 'Sitemap question' );
		$provider = new Sitemap_Provider();
		add_filter(
			'easyq_sitemaps_entry',
			static fn ( array $entry, string $subtype ): array => $entry + array( 'priority' => 'questions' === $subtype ? '0.8' : '0.1' ),
			10,
			2
		);
		$this->assertSame( '0.8', $provider->get_url_list( 1, 'questions' )[0]['priority'] );

		add_filter( 'easyq_sitemaps_pre_url_list', static fn (): array => array( array( 'loc' => 'https://example.org/custom' ) ) );
		$this->assertSame( array( array( 'loc' => 'https://example.org/custom' ) ), $provider->get_url_list( 1, 'questions' ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_profiles_of_users_who_left_the_site_are_not_listed(): void {
		Options::update( 'viewing', array( 'sitemap_users' => true ) );
		$author = $this->user();
		$this->ask( $author, 'A question of a user who leaves' );
		$user = get_userdata( (int) $author->user_id );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertContains( URLs::user( $user ), array_column( ( new Sitemap_Provider() )->get_url_list( 1, 'users' ), 'loc' ) );

		// Removed from the site, without points of it: no longer a member, as the user lists count.
		remove_user_from_blog( $user->ID, get_current_blog_id() );
		$GLOBALS['wpdb']->delete( \EasyQ\Database\Schema::table( 'userpoints' ), array( 'user_id' => $user->ID ) );
		clean_user_cache( $user->ID );

		$this->assertNotContains( URLs::user( $user ), array_column( ( new Sitemap_Provider() )->get_url_list( 1, 'users' ), 'loc' ) );
	}
}
