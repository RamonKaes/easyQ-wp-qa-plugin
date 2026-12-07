<?php
/**
 * Tests for the search index.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Database\Schema;
use EasyQ\Posts\Post;
use EasyQ\Search\Basic_Search;
use EasyQ\Search\Indexed_Post;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Permits;

/**
 * @covers \EasyQ\Search\Basic_Search
 * @covers \EasyQ\Search\Search
 */
final class Search_Test extends Test_Case {

	public function test_title_matches_rank_above_content_matches(): void {
		$in_content = $this->ask( $this->user(), 'Something unrelated here', 'This mentions pelican somewhere.' );
		$in_title   = $this->ask( $this->user(), 'All about the pelican', 'Text.' );

		$this->assertSame( array( $in_title->id, $in_content->id ), $this->search_ids( 'pelican' ) );
	}

	public function test_finds_tags_and_links_to_matching_comments(): void {
		$question = $this->ask( $this->user(), 'Generic question title', 'Text.', array( 'raspberry-pi' ) );
		$comment  = $this->comment( $this->user(), $question, $question, 'Try the flamingo approach.' );

		$this->assertSame( array( $question->id ), $this->search_ids( 'raspberry' ) );

		$results = Services::search()->search( 'flamingo', 0, 10 );
		$this->assertSame( 'C', $results[0]->match_type );
		$this->assertSame( $comment->id, $results[0]->match_post_id );
	}

	public function test_finds_questions_by_the_public_name_of_their_author(): void {
		global $wpdb;

		// F-358: the public name is the one in the address of the profile, as in the WordPress integration of
		// Question2Answer (qa_get_userids_from_public()); the display name has no index and read every user.
		$author = $this->user();
		wp_update_user(
			array(
				'ID'            => $author->user_id,
				'display_name'  => 'Countess Analytical',
				'user_nicename' => 'ada-lovelace',
			)
		);
		$single = $this->user();
		wp_update_user(
			array(
				'ID'            => $single->user_id,
				'user_nicename' => 'babbage',
			)
		);
		$question = $this->ask( $author, 'A question about an engine', 'Text.', array() );
		$other    = $this->ask( $single, 'Something else entirely', 'Text.', array() );

		$log    = array();
		$record = static function ( string $query ) use ( &$log, $wpdb ): string {
			if ( str_contains( $query, $wpdb->users ) ) {
				$log[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $record );
		// The whole query is a name, also one the words do not spell.
		$this->assertSame( array( $question->id ), $this->search_ids( 'ada-lovelace' ) );
		// A word of the query is a name.
		$this->assertSame( array( $other->id ), $this->search_ids( 'who is babbage' ) );
		// The display name is not searched.
		$this->assertSame( array(), $this->search_ids( 'Countess Analytical' ) );
		$this->assertSame( array(), $this->search_ids( 'Countess' ) );
		remove_filter( 'query', $record );

		$this->assertNotEmpty( $log );
		foreach ( $log as $statement ) {
			$this->assertStringContainsString( 'user_nicename IN (', $statement );
			$this->assertStringNotContainsString( 'display_name', $statement );
		}
	}

	public function test_related_questions_share_words_of_the_title_tags_or_the_category(): void {
		global $wpdb;

		// F-358: as qa_db_related_qs_selectspec(); before, every question page ran the full search.
		$zoo      = Services::categories()->create( null, 'Zoo' );
		$farm     = Services::categories()->create( null, 'Farm' );
		$author   = $this->user();
		$question = $this->ask( $author, 'Feeding the walrus', 'Herring and capelin.', array( 'pinniped' ), $zoo );
		$by_title = $this->ask( $this->user(), 'My walrus sleeps', 'Text.', array(), $farm );
		$by_tag   = $this->ask( $this->user(), 'Something with whiskers', 'Text.', array( 'pinniped' ), $farm );
		$by_place = $this->ask( $this->user(), 'Opening hours', 'Text.', array(), $zoo );
		$by_both  = $this->ask( $this->user(), 'A walrus again', 'Text.', array( 'pinniped' ), $farm );
		// Not related: the same word in the content only, the same author only, and a hidden question with the tag.
		$this->ask( $this->user(), 'Fish for dinner', 'Herring and capelin.', array(), $farm );
		$this->ask( $author, 'Unrelated matter', 'Text.', array(), $farm );
		$hidden = $this->ask( $this->user(), 'A walrus nobody sees', 'Text.', array( 'pinniped' ), $zoo );
		Services::post_service()->set_question_status( Actor::system(), $hidden, Post::STATUS_HIDDEN );

		$log    = array();
		$record = static function ( string $query ) use ( &$log ): string {
			$log[] = $query;
			return $query;
		};
		add_filter( 'query', $record );
		$results = Services::search()->related( $question->id, 10 );
		remove_filter( 'query', $record );
		$scores = array();
		foreach ( $results as $result ) {
			$scores[ $result->question_id ] = $result->score;
		}

		// Both first, then the tag, which counts twice, then the category of two, then the word of three titles.
		$this->assertSame( array( $by_both->id, $by_tag->id, $by_place->id, $by_title->id ), array_keys( $scores ) );
		// A word shared by three titles, a tag by three questions, a category of two: by their rarity.
		$this->assertEqualsWithDelta( log( 10000 / 3 ), $scores[ $by_title->id ], 0.001 );
		$this->assertEqualsWithDelta( 2 * log( 10000 / 3 ), $scores[ $by_tag->id ], 0.001 );
		$this->assertEqualsWithDelta( 3 * log( 10000 / 3 ), $scores[ $by_both->id ], 0.001 );
		$this->assertEqualsWithDelta( log( 10000 / 2 ), $scores[ $by_place->id ], 0.001 );

		// One statement finds them, and it reads neither the words of the content nor the users.
		$finding = array_values( array_filter( $log, static fn ( string $query ): bool => str_contains( $query, Schema::table( 'titlewords' ) ) ) );
		$this->assertCount( 1, $finding );
		foreach ( $log as $statement ) {
			$this->assertStringNotContainsString( Schema::table( 'contentwords' ), $statement );
			$this->assertStringNotContainsString( $wpdb->users, $statement );
		}

		$this->assertCount( 2, Services::search()->related( $question->id, 2 ) );

		// What ten thousand questions share says nothing, and is not read: word, tag and category.
		$words = Schema::table( 'words' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET title_count = %d WHERE word = %s', $words, Basic_Search::IGNORED_WORDS_FREQUENCY, 'walrus' ) );
		$this->assertSame( array( $by_both->id, $by_tag->id, $by_place->id ), array_map( static fn ( $result ): int => $result->question_id, Services::search()->related( $question->id, 10 ) ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET tag_count = %d WHERE word = %s', $words, Basic_Search::IGNORED_WORDS_FREQUENCY, 'pinniped' ) );
		$this->assertSame( array( $by_place->id ), array_map( static fn ( $result ): int => $result->question_id, Services::search()->related( $question->id, 10 ) ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET question_count = %d WHERE id = %d', Schema::table( 'categories' ), Basic_Search::IGNORED_WORDS_FREQUENCY, $zoo ) );
		$this->assertSame( array(), Services::search()->related( $question->id, 10 ) );
	}

	public function test_the_related_questions_come_from_the_index_whichever_provider_searches(): void {
		// In Question2Answer no search module is asked for the related questions.
		$question = $this->ask( $this->user(), 'Feeding the walrus', 'Text.', array() );
		$related  = $this->ask( $this->user(), 'My walrus sleeps', 'Text.', array() );
		$provider = new class() implements \EasyQ\Search\Search_Provider {
			/**
			 * @var int Searches asked.
			 */
			public int $searches = 0;

			public function id(): string {
				return 'silent';
			}

			public function label(): string {
				return 'Silent';
			}

			public function index_post( Indexed_Post $post ): void {
			}

			public function unindex_post( int $post_id ): void {
			}

			public function move_post( int $post_id, ?int $category_id ): void {
			}

			public function search( string $query, int $start, int $count, ?int $user_id ): array {
				++$this->searches;
				return array();
			}
		};
		add_filter( 'easyq_search_providers', static fn ( array $providers ): array => array_merge( $providers, array( $provider ) ) );
		Services::reset();
		Options::update( 'lists', array( 'search_provider' => 'silent' ) );

		$this->assertSame( array( $related->id ), array_map( static fn ( $result ): int => $result->question_id, Services::search()->related( $question->id, 10 ) ) );
		$this->assertSame( 0, $provider->searches );

		// Like the search, they hold only what the viewer may see.
		Options::update( 'permissions', array( 'permit_view_q_page' => Permits::USERS ) );
		$this->assertSame( array(), Services::search()->related( $question->id, 10 ) );
		$this->assertCount( 1, Services::search()->related( $question->id, 10, (int) $this->user()->user_id ) );
		Options::update( 'permissions', array( 'permit_view_q_page' => Permits::ALL ) );
		$this->assertSame( array(), $this->search_ids( 'walrus' ) );
		$this->assertSame( 1, $provider->searches );
	}

	public function test_keeps_word_counts_up_to_date(): void {
		global $wpdb;

		$question = $this->ask( $this->user(), 'Counting the capybara', 'Capybara capybara.', array( 'capybara' ) );
		$row      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE word = %s', $wpdb->prefix . 'easyq_words', 'capybara' ) );

		$this->assertSame( '1', $row->title_count );
		$this->assertSame( '1', $row->content_count );
		$this->assertSame( '1', $row->tagword_count );
		$this->assertSame( '1', $row->tag_count );

		Services::search()->unindex( $question->id );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE word = %s', $wpdb->prefix . 'easyq_words', 'capybara' ) );

		$this->assertSame( '0', $row->title_count );
		$this->assertSame( '0', $row->content_count );
		$this->assertSame( '0', $row->tag_count );
	}

	public function test_stores_each_word_once_even_with_accents(): void {
		$basic = new Basic_Search();

		$first  = $basic->word_ids( array( 'müller', 'muller' ), create: true );
		$second = $basic->word_ids( array( 'müller' ), create: true );

		$this->assertCount( 2, $first );
		$this->assertNotSame( $first['müller'], $first['muller'] );
		$this->assertSame( $first['müller'], $second['müller'] );
	}

	public function test_handles_special_characters_in_queries(): void {
		$question = $this->ask( $this->user(), 'Discount of 100% guaranteed', 'Text.' );

		$this->assertSame( array( $question->id ), $this->search_ids( '100%' ) );
		$this->assertSame( array(), $this->search_ids( "' OR 1=1 --" ) );
	}

	public function test_empty_queries_find_nothing(): void {
		$this->ask( $this->user() );

		$this->assertSame( array(), $this->search_ids( '' ) );
		$this->assertSame( array(), $this->search_ids( '   ' ) );
	}

	public function test_suspension_skips_indexing(): void {
		$search = Services::search();
		$search->suspend();
		$question = $this->ask( $this->user(), 'Suspended ocelot question', 'Text.' );
		$search->resume();

		$this->assertSame( array(), $this->search_ids( 'ocelot' ) );

		$search->index( $question, $question->id, null );
		$this->assertSame( array( $question->id ), $this->search_ids( 'ocelot' ) );
	}

	public function test_providers_can_be_added(): void {
		$provider = new class() implements \EasyQ\Search\Search_Provider {
			/**
			 * Indexed post IDs.
			 *
			 * @var int[]
			 */
			public array $indexed = array();

			public function id(): string {
				return 'test';
			}

			public function label(): string {
				return 'Test';
			}

			public function index_post( Indexed_Post $post ): void {
				$this->indexed[] = $post->post_id;
			}

			public function unindex_post( int $post_id ): void {
			}

			public function move_post( int $post_id, ?int $category_id ): void {
			}

			public function search( string $query, int $start, int $count, ?int $user_id ): array {
				return array();
			}
		};

		add_filter(
			'easyq_search_providers',
			static function ( array $providers ) use ( $provider ): array {
				$providers[] = $provider;
				return $providers;
			}
		);
		\EasyQ\Settings\Options::update( 'lists', array( 'search_provider' => 'test' ) );

		$question = $this->ask( $this->user(), 'Question for both providers', 'Text.' );

		$this->assertSame( array( $question->id ), $provider->indexed );
		$this->assertSame( $provider, Services::search()->provider() );
		$this->assertArrayHasKey( 'basic', Services::search()->providers() );
	}

	public function test_a_post_stays_in_the_index_while_indexing_is_suspended(): void {
		$question = $this->ask( $this->user(), 'Zeppelins of the suspended index' );
		$search   = Services::search();

		$search->suspend();
		$search->unindex( $question->id );
		$search->resume();

		$this->assertContains( $question->id, $this->search_ids( 'zeppelins' ) );
	}

	public function test_no_words_need_no_query(): void {
		global $wpdb;
		$wpdb->last_error = '';

		$this->assertSame( array(), ( new \EasyQ\Search\Basic_Search() )->word_ids( array( '', '' ), true ) );
		$this->assertSame( '', $wpdb->last_error );
	}
}
