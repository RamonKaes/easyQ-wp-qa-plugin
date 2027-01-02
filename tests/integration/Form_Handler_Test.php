<?php
/**
 * Tests for form submissions without JavaScript.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Frontend\Flash;
use EasyQ\Frontend\Form_Handler;
use EasyQ\Frontend\Routes;
use EasyQ\Frontend\URLs;
use EasyQ\Mail\Notifications;
use EasyQ\Mail\Unsubscribe;
use EasyQ\Posts\Post;
use EasyQ\Services;
use EasyQ\Settings\Options;

/**
 * @covers \EasyQ\Frontend\Form_Handler
 * @covers \EasyQ\Frontend\Flash
 */
final class Form_Handler_Test extends REST_Test_Case {

	/**
	 * Text a user may type: markup to talk about, comparisons, a percent-encoded address and
	 * backslashes, which `wp_magic_quotes()` slashes in the request.
	 *
	 * @var string
	 */
	private const TYPED = "Is x<y or y>x? Use <div class=\"a\"> and <?php echo 1; ?> at https://example.org/K%C3%B6ln\nC:\\Users\\me 'quoted' 100%";

	public function tear_down(): void {
		$_POST = array();
		unset( $_COOKIE[ \EasyQ\Util\Cookies::name( \EasyQ\Users\Visitor_Key::COOKIE ) ] );
		unset( $_SERVER['HTTP_REFERER'], $_GET[ Flash::QUERY_VAR ], $_REQUEST['_wp_http_referer'] );
		parent::tear_down();
	}

	/**
	 * Submits a form.
	 *
	 * @param string               $form   Form name.
	 * @param array<string, mixed> $fields Fields.
	 * @param bool                 $nonce  Whether to send a valid nonce.
	 * @param string               $from   Address of the page the form is on; default the ask page.
	 * @return string Redirect address after a success, or an empty string after a failure, when
	 *                the page of the form is shown in the same request.
	 */
	private function submit( string $form, array $fields, bool $nonce = true, string $from = '' ): string {
		$_POST               = $fields;
		$_POST['easyq_form'] = $form;
		// The page of the form gives a visitor's browser its key (Visitor_Key) before the nonce.
		if ( $nonce ) {
			\EasyQ\Users\Visitor_Key::ensure();
		}
		$_POST['_easyq_nonce']   = $nonce ? wp_create_nonce( Form_Handler::nonce_action( $form, (int) ( $fields['easyq_post'] ?? 0 ), (string) ( $fields['easyq_action'] ?? '' ) ) ) : 'invalid';
		$_SERVER['HTTP_REFERER'] = '' === $from ? home_url( '/questions/ask/' ) : $from;
		// Each submission is a request of its own, which starts without a kept message.
		( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );

		$url = ( new Form_Handler() )->process();
		if ( null === $url ) {
			$this->assertSame( 'error', Flash::current()['type'] ?? '', 'A failure keeps its message for the page.' );
			return '';
		}

		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$_GET[ Flash::QUERY_VAR ] = $query[ Flash::QUERY_VAR ] ?? '';

		return $url;
	}

	public function test_ignores_requests_without_form(): void {
		$this->assertNull( ( new Form_Handler() )->process() );
	}

	public function test_a_request_over_the_limit_of_php_says_so_on_a_q_and_a_page(): void {
		// PHP empties $_POST when a request is larger than post_max_size, as Question2Answer checks (`qa_post_limit_exceeded()`).
		$limit                     = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
		$_POST                     = array();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['CONTENT_LENGTH'] = (string) ( $limit + 1 );

		\EasyQ\Blocks\Block_Context::router()->set_current( null );
		$this->assertNull( ( new Form_Handler() )->process() );
		$this->assertNull( Flash::current(), 'Pages of others are left alone.' );

		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'account' ) );
		$this->assertNull( ( new Form_Handler() )->process() );
		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
		$this->assertStringContainsString( (string) size_format( $limit ), Flash::current()['message'] ?? '' );

		// Within the limit, an empty request is no form.
		( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );
		$_SERVER['CONTENT_LENGTH'] = '10';
		$this->assertNull( ( new Form_Handler() )->process() );
		$this->assertNull( Flash::current() );

		// F-492: only a POST loses its fields; a GET with a body names no form.
		$_SERVER['CONTENT_LENGTH'] = (string) ( $limit + 1 );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( ( new Form_Handler() )->process() );
		$this->assertNull( Flash::current() );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		unset( $_SERVER['CONTENT_LENGTH'] );
		\EasyQ\Blocks\Block_Context::router()->set_current( null );
	}

	public function test_refuses_expired_forms(): void {
		$this->login();

		$this->submit( 'ask', array( 'title' => 'A question from an old form' ), false );

		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
	}

	public function test_every_field_of_every_form_reaches_the_rest_api_as_typed(): void {
		$values  = new \ReflectionMethod( Form_Handler::class, 'values' );
		$checked = 0;

		foreach ( (array) ( new \ReflectionClassConstant( Form_Handler::class, 'FIELDS' ) )->getValue() as $form => $fields ) {
			foreach ( (array) $fields as $field ) {
				$_POST = wp_slash( array( $field => self::TYPED ) );
				$this->assertSame( array( $field => self::TYPED ), $values->invoke( new Form_Handler(), $form ), "$form: $field" );
				++$checked;
			}
		}

		$this->assertGreaterThan( 30, $checked );
	}

	public function test_profile_fields_reach_the_rest_api_as_typed(): void {
		$id = Services::user_fields()->create( 'about', 'About', \EasyQ\Users\User_Field::FLAG_MULTI_LINE, null );
		$this->assertIsInt( $id );
		$_POST   = wp_slash( array( Form_Handler::PROFILE_FIELD_PREFIX . 'about' => self::TYPED ) );
		$request = new \WP_REST_Request( 'POST', '/easyq/v1/users/me' );

		( new \ReflectionMethod( Form_Handler::class, 'add_account_input' ) )->invoke( new Form_Handler(), $request );

		$this->assertSame( array( 'about' => self::TYPED ), $request->get_param( 'fields' ) );
	}

	public function test_a_question_from_the_form_is_stored_as_one_from_the_rest_api(): void {
		$this->login();
		$fields = array(
			'title'   => 'A question about x<y and 100% here',
			'content' => self::TYPED,
			'tags'    => 'forms php',
		);
		$this->submit( 'ask', wp_slash( $fields ) );
		$from_form = $this->post( (int) Services::question_query()->find( array() )['posts'][0]->id );
		// Hidden, so that the same question from the REST API is no duplicate (F-144).
		Services::post_service()->set_question_status( \EasyQ\Actor::system(), $from_form, \EasyQ\Posts\Post::STATUS_HIDDEN );
		$from_rest = $this->post( (int) $this->data( $this->request( 'POST', '/questions', $fields ) )['id'] );

		$this->assertSame( self::TYPED, $from_form->content );
		$this->assertSame( $from_rest->content, $from_form->content );
		$this->assertSame( $from_rest->format, $from_form->format );
		$this->assertSame( $from_rest->tag_list(), $from_form->tag_list() );
	}

	public function test_asks_a_question_and_redirects_to_it(): void {
		$this->login();

		$url = $this->submit(
			'ask',
			array(
				'title'   => 'A question from the form',
				'content' => "Line one\nLine two",
				'tags'    => 'forms php',
			)
		);

		$ids = Services::question_query()->find( array() )['posts'];
		$this->assertStringContainsString( (string) $ids[0]->id, $url );
		$this->assertStringContainsString( Flash::QUERY_VAR . '=', $url );
		$this->assertSame( 'success', Flash::current()['type'] ?? '' );
		$this->assertSame( "Line one\nLine two", $ids[0]->content );
		$this->assertSame( array( 'forms', 'php' ), $ids[0]->tag_list() );
	}

	public function test_the_name_of_a_guest_reaches_the_rest_api_and_its_error_its_field(): void {
		Options::update( 'posting', array( 'allow_anonymous_naming' => true ) );
		Options::update( 'permissions', array( 'permit_post_a' => \EasyQ\Users\Permits::ALL ) );
		$question = $this->ask( $this->user() );
		wp_set_current_user( 0 );
		$from = URLs::question( $question );

		// The field is not named `name`: core would take it as its query variable (F-301).
		$this->assertNotSame(
			'',
			$this->submit(
				'answer',
				array(
					'easyq_post'   => (string) $question->id,
					'content'      => 'An answer of a guest who names themselves.',
					'easyq_author' => 'Grace <3',
				),
				true,
				$from
			)
		);
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE parent_id = %d', \EasyQ\Database\Schema::table( 'posts' ), $question->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer just posted, in a test.
		$this->assertSame( 'Grace <3', $this->post( $id )->author_name );

		$this->submit(
			'answer',
			array(
				'easyq_post'   => (string) $question->id,
				'content'      => 'Another answer of a guest who names themselves.',
				'easyq_author' => "Grace \xff",
			),
			true,
			$from
		);
		$this->assertNotSame( '', Flash::error( 'answer', 'easyq_author', $question->id ), 'The error of the REST parameter `name` shows at its field.' );
		$this->assertSame( "Grace \xff", Flash::kept( 'answer', 'easyq_author', $question->id ) );
	}

	public function test_keeps_values_and_field_errors_after_failures(): void {
		$this->login();

		$this->submit(
			'ask',
			array(
				'title'   => 'Short',
				'content' => 'Some text',
			)
		);

		$this->assertSame( 'Short', Flash::value( 'ask', 'title' ) );
		$this->assertNotSame( '', Flash::error( 'ask', 'title' ) );
		$this->assertSame( '', Flash::error( 'answer', 'title' ) );
	}

	public function test_a_failure_stores_nothing_and_keeps_what_was_typed_in_every_form(): void {
		global $wpdb;
		$count   = static fn (): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts the rows, in a test.
		$before  = $count();
		$checked = 0;

		foreach ( array( 0, (int) $this->user()->user_id ) as $user_id ) {
			wp_set_current_user( $user_id );
			foreach ( (array) ( new \ReflectionClassConstant( Form_Handler::class, 'FIELDS' ) )->getValue() as $form => $fields ) {
				$typed = array_fill_keys( (array) $fields, "Typed into $form" );
				// An expired form: refused before anything else.
				$this->assertSame( '', $this->submit( (string) $form, wp_slash( $typed ), false ), "$form" );
				foreach ( $typed as $field => $value ) {
					$this->assertSame( $value, Flash::kept( (string) $form, (string) $field ), "$form: $field" );
				}
				++$checked;
			}
		}

		// Refused by the REST API.
		$this->assertSame( '', $this->submit( 'ask', array( 'title' => 'Short' ) ) );
		$this->assertSame( 'Short', Flash::kept( 'ask', 'title' ) );

		$this->assertGreaterThan( 28, $checked );
		$this->assertSame( $before, $count(), 'A refused request wrote to the options table.' );
	}

	public function test_a_success_stores_nothing_either(): void {
		global $wpdb;
		$count    = static fn (): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts the rows, in a test.
		$question = $this->ask( $this->user() );
		$this->login();
		$before = $count();

		// Toggled favorites: each success used to store its message as a transient (two rows).
		for ( $round = 0; $round < 20; $round++ ) {
			$url = $this->submit(
				'favorite',
				array(
					'type'     => 'question',
					'id'       => (string) $question->id,
					'favorite' => 0 === $round % 2 ? '1' : '0',
				)
			);
			$this->assertNotSame( '', $url, "Round $round" );
			$this->assertSame( array( 'success', 'Your favorites have been saved.' ), array( Flash::current()['type'] ?? null, Flash::current()['message'] ?? null ), "Round $round" );
		}

		$this->assertSame( $before, $count(), 'A successful request wrote to the options table.' );
	}

	/**
	 * The edit form of a question offers its category, and who may only retag or recategorize
	 * gets the form with those two fields, as `qa_page_q_edit_q_form()` of Question2Answer
	 * (F-389: the category could be changed through the REST API only).
	 */
	public function test_a_question_is_recategorized_and_retagged_through_its_edit_form(): void {
		Options::update( 'general', array( 'tags_or_categories' => 'tc' ) );
		Options::update( 'posting', array( 'allow_no_sub_category' => false ) );
		Services::reset();
		$parent = Services::categories()->create( null, 'Hardware' );
		$child  = Services::categories()->create( $parent, 'Printers' );
		$other  = Services::categories()->create( null, 'Software' );
		$this->assertIsInt( $parent );
		$this->assertIsInt( $child );
		$this->assertIsInt( $other );
		$author                                       = $this->user();
		$question                                     = $this->ask( $author, 'A question to be moved around', 'Its content stays as it is.', array( 'first' ), $parent );
		$block                                        = '<!-- wp:easyq/question {"questionId":' . $question->id . '} --><!-- wp:easyq/post-content /--><!-- wp:easyq/post-actions /--><!-- /wp:easyq/question -->';
		$render                                       = function () use ( $block ): string {
			\EasyQ\Blocks\Render::reset_ids();

			return do_blocks( $block );
		};
		$_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] = (string) $question->id;

		// The author: every field, the category selected, and the category the question has stays selectable.
		wp_set_current_user( (int) $author->user_id );
		$form = $render();
		$this->assertStringContainsString( 'name="title"', $form );
		$this->assertStringContainsString( 'name="content"', $form );
		$this->assertMatchesRegularExpression( '/<label for="(easyq-edit-category[^"]*)">Category[^<]*(<span[^>]*>.*?<\/span>)?<\/label><br \/><select id="\1" name="category"/s', $form );
		$this->assertMatchesRegularExpression( '/<option value="' . $parent . '" selected=\'selected\'>/', $form );
		$this->assertMatchesRegularExpression( '/<option value="' . $other . '">/', $form );
		$this->assertLessThan( strpos( $form, 'name="content"' ), strpos( $form, 'name="category"' ) );

		$this->assertNotSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $question->id,
					'title'      => 'A question to be moved around',
					'content'    => 'Its content stays as it is.',
					'tags'       => 'first',
					'category'   => (string) $child,
				)
			)
		);
		$this->assertSame( $child, $this->post( $question->id )->category_id );

		// A choice the settings refuse comes back at its field, with what was chosen.
		$_POST = array();
		$this->assertSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $question->id,
					'tags'       => 'first',
					'category'   => (string) $parent,
				)
			)
		);
		$this->assertSame( $child, $this->post( $question->id )->category_id );
		$form = $render();
		$this->assertMatchesRegularExpression( '/<select id="(easyq-edit-category[^"]*)" name="category"[^>]* aria-invalid="true" aria-describedby="\1-error"/', $form );
		$this->assertStringContainsString( 'Please choose a subcategory.', $form );

		// Who may only retag: a button named after it, and a form with tags and category alone.
		$retagger = $this->user();
		Options::update( 'permissions', array( 'permit_retag_cat' => \EasyQ\Users\Permits::USERS ) );
		Services::reset();
		( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );
		$_POST = array();
		wp_set_current_user( (int) $retagger->user_id );
		$form = $render();
		$this->assertStringContainsString( 'name="category"', $form );
		$this->assertStringContainsString( 'name="tags"', $form );
		$this->assertStringNotContainsString( 'name="title"', $form );
		$this->assertStringNotContainsString( 'name="content"', $form );
		$this->assertStringNotContainsString( 'name="easyq_author"', $form );
		unset( $_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] );
		$page = $render();
		$this->assertMatchesRegularExpression( '~<a [^>]*href="[^"]*easyq_edit=' . $question->id . '#easyq-post-' . $question->id . '"[^>]*>Recategorize</a>~', $page );
		$this->assertStringNotContainsString( '>Edit</a>', $page );

		$this->assertNotSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $question->id,
					'tags'       => 'second',
					'category'   => (string) $other,
				)
			)
		);
		$moved = $this->post( $question->id );
		$this->assertSame( $other, $moved->category_id );
		$this->assertSame( array( 'second' ), $moved->tag_list() );
		$this->assertSame( 'A question to be moved around', $moved->title );
		$this->assertSame( 'Its content stays as it is.', $moved->content );

		// Without categories the button says what is left, and who may do neither gets no form.
		Options::update( 'general', array( 'tags_or_categories' => 't' ) );
		Services::reset();
		$this->assertStringContainsString( '>Retag</a>', $render() );
		Options::update( 'permissions', array( 'permit_retag_cat' => \EasyQ\Users\Permits::EDITORS ) );
		Services::reset();
		$_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] = (string) $question->id;
		$none = $render();
		$this->assertStringNotContainsString( 'name="tags"', $none );
		$this->assertStringNotContainsString( 'easyq_edit=', $none );
		$this->assertStringContainsString( 'Its content stays as it is.', $none );
		unset( $_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] );
	}

	/**
	 * The edit forms offer the author the emails about the post again, as the edit forms of
	 * Question2Answer (`qa_set_up_notify_fields()`, F-394: only the REST API took `notify`).
	 */
	public function test_the_author_switches_the_emails_of_a_post_on_its_edit_form(): void {
		$author   = $this->user();
		$question = $this->post( Services::post_service()->create_question( $author, 'A question with emails switched on', 'Its content.', '', array( 'mail' ), null, '@' ) );
		$answer   = $this->answer( $this->user(), $question );
		$comment  = $this->post( Services::post_service()->create_comment( $author, $question, $answer, 'A comment of the author here.' ) );
		$render   = function ( Post $post ): string {
			\EasyQ\Blocks\Render::reset_ids();
			$_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] = (string) $post->id;
			$html = ( new \WP_Block( parse_blocks( '<!-- wp:easyq/post-content /-->' )[0], array( 'easyq/postId' => $post->id ) ) )->render();
			unset( $_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] );

			return $html;
		};
		$box      = '<input type="hidden" name="notify" value="0" /><label><input type="checkbox" name="notify" value="1"';

		wp_set_current_user( (int) $author->user_id );
		$this->assertStringContainsString( $box . " checked='checked' /> Email me if my question is answered or commented on", $render( $question ) );
		$this->assertStringContainsString( $box . ' /> Email me if a comment is added after mine', $render( $comment ) );
		$this->assertStringNotContainsString( 'name="email"', $render( $question ) );

		// Cleared: the hidden field arrives alone.
		$this->assertNotSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $question->id,
					'title'      => 'A question with emails switched on',
					'content'    => 'Its content.',
					'tags'       => 'mail',
					'notify'     => '0',
				)
			)
		);
		$this->assertNull( $this->post( $question->id )->notify );
		$this->assertStringContainsString( $box . ' /> Email me if my question', $render( $this->post( $question->id ) ) );

		// Ticked: the box follows the hidden field, and the browser sends the later value.
		$_POST = array();
		$this->assertNotSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $comment->id,
					'content'    => 'A comment of the author here.',
					'notify'     => '1',
				)
			)
		);
		$this->assertSame( '@', $this->post( $comment->id )->notify );

		// A moderator edits the post of another: no box, and the emails of the author stay.
		$_POST = array();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$form = $render( $this->post( $comment->id ) );
		$this->assertStringContainsString( 'name="content"', $form );
		$this->assertStringNotContainsString( 'name="notify"', $form );
		$this->assertNotSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $comment->id,
					'content'    => 'A comment the moderator changed.',
				)
			)
		);
		$this->assertSame( '@', $this->post( $comment->id )->notify );
	}

	/**
	 * The edit form of an answer offers to turn it into a comment on the question or on an
	 * earlier answer, as `qa_page_q_edit_a_form()` of Question2Answer (F-390: the route and the
	 * action of the form handler existed, and no form sent them).
	 */
	public function test_an_answer_is_turned_into_a_comment_below_its_edit_form(): void {
		Options::update( 'posting', array( 'comment_on_qs' => true ) );
		Services::reset();
		$question = $this->ask( $this->user(), 'A question that gets a darn comment' );
		$earlier  = $this->answer( $this->user(), $question, 'The earlier answer, typed with x<y & more, may get the comment.' );
		$author   = $this->user();
		$answer   = $this->answer( $author, $question, 'An answer that should have been a comment.' );
		$later    = $this->answer( $this->user(), $question, 'A later answer, which is no target.' );
		$hidden   = $this->answer( $this->user(), $question, 'A hidden earlier answer.' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Orders the answers in time.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created = DATE_SUB( created, INTERVAL 1 HOUR ) WHERE id IN ( %d, %d )', \EasyQ\Database\Schema::table( 'posts' ), $earlier->id, $hidden->id ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Orders the answers in time.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created = DATE_ADD( created, INTERVAL 1 HOUR ) WHERE id = %d', \EasyQ\Database\Schema::table( 'posts' ), $later->id ) );
		Services::reset();
		wp_cache_flush();
		Services::post_service()->set_answer_status( Actor::system(), $this->post( $hidden->id ), $this->post( $question->id ), Post::STATUS_HIDDEN );
		Options::update(
			'posting',
			array(
				'block_bad_words' => 'darn',
				'comment_on_qs'   => true,
			)
		);
		Services::reset();

		$render = function ( Post $post ): string {
			\EasyQ\Blocks\Render::reset_ids();
			$_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] = (string) $post->id;
			$html = ( new \WP_Block( parse_blocks( '<!-- wp:easyq/post-content /-->' )[0], array( 'easyq/postId' => $post->id ) ) )->render();
			unset( $_GET[ \EasyQ\Blocks\Render\Forms::EDIT_VAR ] );

			return $html;
		};

		wp_set_current_user( (int) $author->user_id );
		$form = $render( $this->post( $answer->id ) );
		$this->assertSame( 2, substr_count( $form, '<form ' ), 'The form to convert is a form of its own, after the edit form.' );
		$this->assertMatchesRegularExpression( '/<label for="(easyq-convert-' . $answer->id . '-parent[^"]*)">Convert this answer into a comment on:<\/label><br \/><select id="\1" name="parent" aria-describedby="\1-note">/', $form );
		$this->assertStringContainsString( '<option value="' . $question->id . '">On question: A question that gets a **** comment</option>', $form );
		// The answer given last before this one is selected, as Question2Answer selects it.
		$this->assertStringContainsString( '<option value="' . $earlier->id . '" selected=\'selected\'>On answer: The earlier answer, typed with x&lt;y &amp; more, may get the comment.</option>', $form );
		$this->assertStringNotContainsString( 'value="' . $later->id . '"', $form );
		$this->assertStringNotContainsString( 'value="' . $hidden->id . '"', $form );
		$this->assertStringNotContainsString( '<option value="' . $answer->id . '"', $form );
		$this->assertStringContainsString( 'name="easyq_action" value="convert"', $form );
		$this->assertStringContainsString( 'This conversion cannot be reversed.</span>', $form );

		// Neither the edit form of a question nor that of a comment offers it, nor does a visitor get it.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringNotContainsString( 'easyq-convert-', $render( $this->post( $question->id ) ) );
		$this->assertStringContainsString( 'easyq-convert-', $render( $this->post( $answer->id ) ) );
		wp_set_current_user( 0 );
		$this->assertStringNotContainsString( 'easyq-convert-', $render( $this->post( $answer->id ) ) );

		// Sent, the answer is a comment on the chosen post, and the page goes to it.
		wp_set_current_user( (int) $author->user_id );
		$url = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $answer->id,
				'easyq_action' => 'convert',
				'parent'       => (string) $earlier->id,
			)
		);
		$this->assertStringContainsString( '#easyq-post-' . $answer->id, $url );
		$this->assertStringNotContainsString( 'easyq_edit', $url );
		$converted = $this->post( $answer->id );
		$this->assertSame( Post::COMMENT, $converted->type );
		$this->assertSame( $earlier->id, $converted->parent_id );
		$this->assertStringNotContainsString( 'easyq-convert-', $render( $converted ) );

		// Where nothing may get a comment, there is no form.
		Options::update(
			'posting',
			array(
				'comment_on_qs' => false,
				'comment_on_as' => false,
			)
		);
		Services::reset();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringNotContainsString( 'easyq-convert-', $render( $this->post( $later->id ) ) );
	}

	public function test_answers_and_comments_are_edited_without_javascript(): void {
		$question = $this->ask( $this->user() );
		$author   = $this->user();
		$answer   = $this->answer( $author, $question );
		$comment  = $this->post( Services::post_service()->create_comment( $author, $question, $answer, 'A comment before the edit.' ) );
		wp_set_current_user( (int) $author->user_id );

		// Each kind goes to its own route (`edit_route()`).
		$this->assertNotSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $answer->id,
					'content'    => 'The answer after the edit, without JavaScript.',
				)
			)
		);
		$this->assertSame( 'Your changes have been saved.', Flash::current()['message'] ?? null );
		$this->assertNotSame(
			'',
			$this->submit(
				'edit',
				array(
					'easyq_post' => (string) $comment->id,
					'content'    => 'The comment after the edit.',
				)
			)
		);

		Services::posts()->forget( $answer->id );
		Services::posts()->forget( $comment->id );
		$this->assertSame( 'The answer after the edit, without JavaScript.', $this->post( $answer->id )->content );
		$this->assertSame( 'The comment after the edit.', $this->post( $comment->id )->content );
	}

	public function test_private_messages_are_deleted_without_javascript(): void {
		Options::update(
			'users',
			array(
				'allow_private_messages' => true,
				'show_message_history'   => true,
			)
		);
		$to = get_userdata( (int) $this->user()->user_id );
		$this->assertInstanceOf( \WP_User::class, $to );
		$id = Services::messages()->send( $this->user(), $to, 'A message to delete.' );
		$this->assertIsInt( $id );
		wp_set_current_user( $to->ID );

		$this->assertNotSame( '', $this->submit( 'message_delete', array( 'easyq_message' => (string) $id ) ) );
		$this->assertSame( 'Deleted.', Flash::current()['message'] ?? null );
		// Gone from the box of the recipient; the sender keeps it, as in Question2Answer.
		$this->assertSame( 1, (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT to_hidden FROM %i WHERE id = %d', \EasyQ\Database\Schema::table( 'messages' ), $id ) ) );
	}

	public function test_moderators_block_users_without_javascript(): void {
		$user = (int) $this->user()->user_id;
		wp_set_current_user( (int) $this->user( 'editor' )->user_id );

		$this->assertNotSame(
			'',
			$this->submit(
				'user_action',
				array(
					'easyq_post'   => (string) $user,
					'easyq_action' => 'block',
				)
			)
		);
		$this->assertSame( 'The user was updated.', Flash::current()['message'] ?? null );
		$this->assertTrue( \EasyQ\Users\User_Status::is_blocked( $user ) );
	}

	public function test_an_answer_to_a_question_closed_meanwhile_keeps_its_text_and_says_why(): void {
		$question = $this->ask( $this->user() );
		$this->login();
		// The tab stayed open while a moderator closed the question.
		Services::post_service()->close_with_note( Actor::system(), $question, 'Closed meanwhile.' );

		$this->assertSame(
			'',
			$this->submit(
				'answer',
				array(
					'easyq_post' => (string) $question->id,
					'content'    => 'The answer I typed for a long time.',
				)
			)
		);

		// The answer form is not on the page any more, so the notices say it, with the text (F-224).
		$html = do_blocks( '<!-- wp:easyq/notices /-->' );
		$this->assertStringContainsString( 'role="alert"', $html );
		$this->assertStringContainsString( 'The answer I typed for a long time.', $html );
		$this->assertStringContainsString( 'readonly', $html );
	}

	/**
	 * A question hidden or deleted while the tab was open has no page for the user any more:
	 * the answer says why and keeps what was typed, as core's `wp-comments-post.php` answers
	 * with `wp_die()` and a back link (F-263), not the 404 page without the text.
	 *
	 * @dataProvider provide_gone_questions
	 *
	 * @param string $state How the question went.
	 */
	public function test_an_answer_to_a_question_gone_meanwhile_keeps_its_text_and_says_why( string $state ): void {
		$question = $this->ask( $this->user() );
		$this->login();
		if ( 'hidden' === $state ) {
			Services::post_service()->set_question_status( Actor::system(), $question, \EasyQ\Posts\Post::STATUS_HIDDEN );
		} else {
			Services::posts()->delete( $question->id );
		}
		Services::posts()->forget( $question->id );
		$router = \EasyQ\Blocks\Block_Context::router();
		$router->set_current( $router->resolve( 'question', (string) $question->id, null ) );
		$this->assertSame( 'not_found', $router->current()?->name );

		$_POST                 = array(
			'easyq_form' => 'answer',
			'easyq_post' => (string) $question->id,
			'content'    => 'The answer I typed for a long time <3.',
		);
		$_POST['_easyq_nonce'] = wp_create_nonce( Form_Handler::nonce_action( 'answer', $question->id ) );
		( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );

		$args    = array();
		$handler = static function () use ( &$args ): callable {
			return static function ( $message, $title, $die_args ) use ( &$args ): void {
				$args = $die_args;
				throw new \WPDieException( (string) $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stands in for the handler of the test suite, which throws the message as given.
			};
		};
		add_filter( 'wp_die_handler', $handler, 20 );
		try {
			( new Form_Handler() )->handle();
			$this->fail( 'The 404 page would lose the text.' );
		} catch ( \WPDieException $exception ) {
			$message = $exception->getMessage();
		} finally {
			$router->set_current( null );
			remove_filter( 'wp_die_handler', $handler, 20 );
		}

		// As core answers with wp_die() and a back link; the status of the page that is gone.
		$this->assertSame( 404, $args['response'] ?? null );
		$this->assertTrue( $args['back_link'] ?? false );

		$this->assertStringContainsString( '<p>' . esc_html( (string) Flash::current()['message'] ) . '</p>', $message );
		$this->assertStringContainsString( '>The answer I typed for a long time &lt;3.</textarea>', $message );
		$this->assertSame( '0', (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT COUNT(*) FROM %i WHERE parent_id = %d', \EasyQ\Database\Schema::table( 'posts' ), $question->id ) ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_gone_questions(): array {
		return array(
			'hidden'  => array( 'hidden' ),
			'deleted' => array( 'deleted' ),
		);
	}

	public function test_a_question_without_a_category_is_asked_from_the_form_where_allowed(): void {
		$this->assertIsInt( Services::categories()->create( null, 'Some category' ) );
		Options::update( 'posting', array( 'allow_no_category' => true ) );
		$this->login();

		// "No category" is sent empty; the REST API takes null (F-229).
		$this->assertNotSame(
			'',
			$this->submit(
				'ask',
				array(
					'title'    => 'A question without a category at all',
					'content'  => 'Text.',
					'category' => '',
				)
			)
		);
		$this->assertNull( $this->post( (int) Services::question_query()->find( array() )['posts'][0]->id )->category_id );

		// A short title is reported at its field, not hidden behind the category.
		$this->assertSame(
			'',
			$this->submit(
				'ask',
				array(
					'title'    => 'Short',
					'category' => '',
				)
			)
		);
		$this->assertNotSame( '', Flash::error( 'ask', 'title' ) );
		$this->assertSame( '', Flash::error( 'ask', 'category' ) );
	}

	public function test_the_nonce_of_a_form_holds_for_its_own_post_and_action_only(): void {
		$this->login( 'editor' );
		$first  = $this->ask( $this->user(), 'A first question to close' );
		$second = $this->ask( $this->user(), 'A second question to close' );
		$fields = array(
			'easyq_post'   => (string) $second->id,
			'easyq_action' => 'close',
			'note'         => 'Closed with the nonce of another question.',
		);

		foreach ( array( Form_Handler::nonce_action( 'action', $first->id, 'close' ), Form_Handler::nonce_action( 'action', $second->id, 'hide' ) ) as $other ) {
			$_POST                 = $fields;
			$_POST['easyq_form']   = 'action';
			$_POST['_easyq_nonce'] = wp_create_nonce( $other );
			( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );
			$this->assertNull( ( new Form_Handler() )->process(), $other );
			$this->assertFalse( $this->post( $second->id )->is_closed(), $other );
		}

		$this->submit( 'action', $fields );
		$this->assertTrue( $this->post( $second->id )->is_closed() );
	}

	public function test_a_successful_submission_does_not_return_to_other_sites(): void {
		$this->login();
		$question                     = $this->ask( $this->user() );
		$_REQUEST['_wp_http_referer'] = 'https://attacker.example/phish';

		$url = $this->submit(
			'favorite',
			array(
				'type'     => 'question',
				'id'       => (string) $question->id,
				'favorite' => '1',
			),
			true,
			'https://attacker.example/phish'
		);

		$this->assertStringStartsWith( Routes::url( 'home' ), $url );
	}

	public function test_answers_and_votes(): void {
		$question = $this->ask( $this->user() );
		$this->login();

		$url = $this->submit(
			'answer',
			array(
				'easyq_post' => (string) $question->id,
				'content'    => 'An answer from the form.',
			)
		);
		$this->assertStringContainsString( '#easyq-post-', $url );
		$this->assertSame( 1, $this->post( $question->id )->answer_count );

		$this->submit(
			'vote',
			array(
				'easyq_post' => (string) $question->id,
				'vote'       => '1',
			)
		);
		$this->assertSame( 1, $this->post( $question->id )->net_votes );
	}

	public function test_performs_post_actions(): void {
		$question = $this->ask( $this->user() );
		$this->login( 'editor' );
		$form_page = add_query_arg( 'easyq_close', $question->id, URLs::question( $question ) );

		// A question that does not exist: back to the close form with the error.
		$url = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $question->id,
				'easyq_action' => 'close',
				'duplicate_of' => '999999',
			),
			true,
			$form_page
		);
		$this->assertFalse( $this->post( $question->id )->is_closed() );
		$this->assertSame( '', $url, 'The close form is shown again with the error.' );
		$this->assertSame( '999999', Flash::kept( 'action', 'duplicate_of', $question->id ) );

		$url = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $question->id,
				'easyq_action' => 'close',
				'note'         => 'Answered elsewhere.',
			),
			true,
			$form_page
		);

		$this->assertTrue( $this->post( $question->id )->is_closed() );
		// Then the question page without the close form.
		$this->assertStringStartsWith( URLs::question( $question ), $url );
		$this->assertStringNotContainsString( 'easyq_close', $url );
	}

	public function test_hiding_with_the_form_keeps_the_reason_for_the_author(): void {
		$question = $this->ask( $this->user() );
		$this->login( 'editor' );

		$url = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $question->id,
				'easyq_action' => 'hide',
				// As WordPress hands over what a browser sent: slashed.
				'reason'       => wp_slash( 'Advertising, see the rules in C:\\rules.' ),
			),
			true,
			add_query_arg( 'easyq_hide', $question->id, URLs::question( $question ) )
		);

		$this->assertTrue( $this->post( $question->id )->is_hidden() );
		$this->assertSame( 'Advertising, see the rules in C:\\rules.', get_metadata( 'easyq_post', $question->id, \EasyQ\Posts\Post_Service::REASON_META, true ) );
		// Then the page without the form.
		$this->assertStringNotContainsString( 'easyq_hide', $url );

		// A reason longer than its field: back to the form with what was typed.
		$second = $this->ask( $this->user() );
		$long   = str_repeat( 'a', \EasyQ\Posts\Post_Service::MAX_REASON_LENGTH + 1 );
		$url    = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $second->id,
				'easyq_action' => 'hide',
				'reason'       => $long,
			),
			true,
			add_query_arg( 'easyq_hide', $second->id, URLs::question( $second ) )
		);
		$this->assertSame( '', $url );
		$this->assertFalse( $this->post( $second->id )->is_hidden() );
		$this->assertSame( $long, Flash::kept( 'action', 'reason', $second->id ) );
	}

	public function test_deleting_a_question_goes_to_the_start_page(): void {
		$question = $this->ask( $this->user() );
		$this->login( 'editor' );
		Services::post_service()->set_question_status( Actor::current(), $question, Post::STATUS_HIDDEN );

		$url = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $question->id,
				'easyq_action' => 'delete',
			)
		);

		$this->assertNull( Services::posts()->find( $question->id ) );
		$this->assertStringStartsWith( Routes::url( 'home' ), $url );
		$this->assertSame( 'success', Flash::current()['type'] ?? null );
	}

	public function test_deleting_an_answer_goes_to_its_question(): void {
		$question = $this->ask( $this->user() );
		$answer   = $this->answer( $this->user(), $question );
		$this->login( 'editor' );
		Services::post_service()->set_answer_status( Actor::current(), $answer, $question, Post::STATUS_HIDDEN );

		$url = $this->submit(
			'action',
			array(
				'easyq_post'   => (string) $answer->id,
				'easyq_action' => 'delete',
			)
		);

		$this->assertNull( Services::posts()->find( $answer->id ) );
		$this->assertStringStartsWith( URLs::question( $question ), $url );
		$this->assertSame( 'success', Flash::current()['type'] ?? null );
	}

	public function test_stops_the_emails_about_a_post(): void {
		$question = $this->post( Services::post_service()->create_question( $this->user(), 'A question with emails', 'Text.', '', array(), null, '@' ) );

		$this->submit(
			'unsubscribe',
			array(
				'post'  => (string) $question->id,
				'token' => 'wrong',
			)
		);
		$this->assertSame( 'error', Flash::current()['type'] ?? null );
		$this->assertSame( '@', $this->post( $question->id )->notify );

		$url = $this->submit(
			'unsubscribe',
			array(
				'post'  => (string) $question->id,
				'token' => Unsubscribe::token( $question->id ),
			)
		);
		$this->assertNull( $this->post( $question->id )->notify );
		$this->assertStringStartsWith( Routes::url( 'home' ), $url );
		$this->assertSame( 'You will no longer get emails about this post.', Flash::current()['message'] ?? null );
	}

	public function test_the_account_form_turns_emails_off_and_on(): void {
		$user = $this->login();

		$this->submit( 'account', array( 'notifications' => '0' ) );
		$this->assertFalse( Notifications::enabled( $user ) );

		$this->submit( 'account', array( 'notifications' => '1' ) );
		$this->assertTrue( Notifications::enabled( $user ) );

		$html = do_blocks( '<!-- wp:easyq/account /-->' );
		$this->assertMatchesRegularExpression( '/name="notifications" value="1"\s+checked/', $html );
		Notifications::set_enabled( $user, false );
		$this->assertDoesNotMatchRegularExpression( '/name="notifications" value="1"\s+checked/', do_blocks( '<!-- wp:easyq/account /-->' ) );
	}

	public function test_saves_the_account(): void {
		$user = $this->login();

		$url = $this->submit(
			'account',
			array(
				'field_location' => 'Lisbon',
				'field_unknown'  => 'ignored',
			)
		);

		$this->assertStringStartsWith( Routes::url( 'account' ), $url );
		$this->assertSame( 'success', Flash::current()['type'] ?? '' );
		$this->assertSame( 'Lisbon', Services::user_fields()->value( $user, Services::user_fields()->all()[0] ) );
	}

	public function test_account_errors_keep_the_values(): void {
		// A plugin refuses the value, as it may refuse a profile field (`easyq_profile_errors`).
		$refuse = static function ( \WP_Error $errors ): \WP_Error {
			$errors->add( 'location', 'No such place.' );
			return $errors;
		};
		add_filter( 'easyq_profile_errors', $refuse );
		$this->login();

		$this->submit( 'account', array( 'field_location' => 'Oslo' ) );
		remove_filter( 'easyq_profile_errors', $refuse );

		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
		$this->assertSame( 'Oslo', Flash::value( 'account', 'field_location' ) );
		$this->assertStringContainsString( 'No such place.', (string) wp_json_encode( Flash::current() ) );
		$this->assertSame( '', Services::user_fields()->value( get_current_user_id(), Services::user_fields()->all()[0] ) );
	}

	public function test_reports_permission_errors(): void {
		$question = $this->ask( $this->user() );

		$this->submit(
			'vote',
			array(
				'easyq_post' => (string) $question->id,
				'vote'       => '1',
			)
		);

		$this->assertSame( 'error', Flash::current()['type'] ?? '' );
		$this->assertStringContainsString( 'logged in', strtolower( Flash::current()['message'] ?? '' ) );
	}

	public function test_a_form_name_or_a_field_that_is_no_text_is_not_taken(): void {
		$this->login();
		$sent = array();
		$spy  = static function ( $result, $server, \WP_REST_Request $request ) use ( &$sent ) {
			$sent[] = $request->get_params();
			return $result;
		};
		add_filter( 'rest_pre_dispatch', $spy, 10, 3 );

		// A name in brackets makes PHP send an array, which names no form.
		$_POST = array( Form_Handler::FIELD => array( 'ask' ) );
		$this->assertNull( ( new Form_Handler() )->process() );
		$this->assertSame( array(), $sent );

		// A field sent as an array is left out, as if the form had not sent it.
		$this->submit(
			'ask',
			array(
				'title'   => array( 'A title in brackets' ),
				'content' => 'The content of a question sent with a title in brackets.',
			)
		);
		remove_filter( 'rest_pre_dispatch', $spy, 10 );
		$this->assertCount( 1, $sent );
		$this->assertArrayNotHasKey( 'title', $sent[0] );
		// The page asks to check the form, at the field, not with core's names of parameters (F-161).
		$this->assertSame( 'Please check the form.', Flash::current()['message'] ?? '' );
		$this->assertSame( 'Please fill in this field.', Flash::current()['fields']['title'] ?? '' );
	}

	public function test_an_unknown_form_is_left_to_others(): void {
		$this->login();
		$_POST = array(
			Form_Handler::FIELD => 'nonsense',
			'_easyq_nonce'      => wp_create_nonce( Form_Handler::nonce_action( 'nonsense' ) ),
			'title'             => 'A question from a form that does not exist',
		);
		( new \ReflectionProperty( Flash::class, 'now' ) )->setValue( null, null );

		$this->assertNull( ( new Form_Handler() )->process() );
		$this->assertNull( Flash::current(), 'No message: the request was for another plugin.' );
	}

	public function test_invalid_values_ask_to_check_the_form(): void {
		$question = $this->ask( $this->user() );
		$this->login();

		$this->submit(
			'vote',
			array(
				'easyq_post' => (string) $question->id,
				'vote'       => '5',
			)
		);

		// Not core's "Invalid parameter(s): vote", which names the parameter, not the field.
		$this->assertSame( 'Please check the form.', Flash::current()['message'] ?? '' );
	}

	public function test_text_that_is_no_utf8_is_refused_and_nothing_is_stored(): void {
		global $wpdb;
		$this->login();
		$posts  = static fn (): int => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . \EasyQ\Database\Schema::table( 'posts' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A count of the test.
		$before = $posts();

		// A form sends the bytes as they come; core would drop them and store an empty post.
		foreach ( array( 'content', 'title' ) as $field ) {
			$fields           = array(
				'title'   => 'A question with a broken byte',
				'content' => 'The text of a question with a broken byte.',
			);
			$fields[ $field ] = "Broken \xC3\x28 byte in the $field";
			$this->assertSame( '', $this->submit( 'ask', $fields ), $field );
			$this->assertSame( 'Please check the form.', Flash::current()['message'] ?? '', $field );
			$this->assertStringContainsString( 'not valid', Flash::current()['fields'][ $field ] ?? '', $field );
		}
		$this->assertSame( $before, $posts() );

		$message = $this->request(
			'POST',
			'/messages',
			array(
				'to'      => (int) $this->user()->user_id,
				'content' => "Broken \xC3\x28",
			)
		)->as_error();
		$this->assertInstanceOf( \WP_Error::class, $message );
		$this->assertArrayHasKey( 'content', (array) ( $message->get_error_data()['params'] ?? array() ) );

		// The schema still holds: a text is a string.
		$typed = $this->request(
			'POST',
			'/questions',
			array(
				'title'   => 'A question with a list as its text',
				'content' => array( 'a list' ),
			)
		)->as_error();
		$this->assertInstanceOf( \WP_Error::class, $typed );
		$this->assertArrayHasKey( 'content', (array) ( $typed->get_error_data()['params'] ?? array() ) );
	}

	/**
	 * Adds what a captcha plugin adds, as it hooks into core's comment form: a field before the
	 * button of each form, and a check before each post is saved.
	 *
	 * @return \ArrayObject<int, array{0: string, 1: mixed}> The calls of the actions and filters, filled as they come.
	 */
	private function add_captcha(): \ArrayObject {
		$calls = new \ArrayObject();
		// Comments on the question, which Question2Answer and easyQ allow on answers only by default.
		Options::update( 'posting', array( 'comment_on_qs' => true ) );
		// A sender that PHPMailer accepts on localhost, should a post send an email.
		add_filter( 'wp_mail_from', static fn (): string => 'wordpress@example.org' );
		reset_phpmailer_instance();
		foreach ( array( 'question', 'answer', 'comment' ) as $type ) {
			add_action(
				"easyq_{$type}_form",
				static function ( int $post_id ) use ( $calls, $type ): void {
					$calls[] = array( "{$type}_form", $post_id );
					printf( '<p><label for="easyq-test-captcha-%1$s">Two plus two</label><input type="text" id="easyq-test-captcha-%1$s" name="easyq_test_captcha" /></p>', esc_attr( $type . $post_id ) );
				}
			);
			add_filter(
				"easyq_{$type}_errors",
				static function ( \WP_Error $errors, array $data, \WP_REST_Request $request ) use ( $calls, $type ): \WP_Error {
					$calls[] = array( "{$type}_errors", $data );
					if ( '4' !== $request->get_param( 'easyq_test_captcha' ) ) {
						$errors->add( 'easyq_test_captcha', 'The sum is wrong.' );
					}

					return $errors;
				},
				10,
				3
			);
		}

		return $calls;
	}

	/**
	 * Counts the posts of every type.
	 *
	 * @return int
	 */
	private function count_posts(): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', \EasyQ\Database\Schema::table( 'posts' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts the posts, in a test.
	}

	public function test_a_plugin_adds_a_field_before_the_button_of_the_forms_to_ask_answer_and_comment(): void {
		$this->login();
		$question = $this->ask( $this->user() );
		$calls    = $this->add_captcha();

		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'ask' ) );
		$html = do_blocks( '<!-- wp:easyq/ask-form /-->' );
		$this->assertMatchesRegularExpression( '/name="easyq_test_captcha" \/><\/p>.*<p class="form-submit/s', $html );

		\EasyQ\Blocks\Block_Context::router()->set_current( new \EasyQ\Frontend\Route( 'question', $question ) );
		\EasyQ\Blocks\Render::reset_ids();
		$html = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/answer-form /--><!-- wp:easyq/comment-form /--><!-- /wp:easyq/question -->' );
		$this->assertMatchesRegularExpression( '/id="easyq-test-captcha-answer' . $question->id . '" name="easyq_test_captcha" \/><\/p>.*<p class="form-submit/s', $html );
		$this->assertMatchesRegularExpression( '/id="easyq-test-captcha-comment' . $question->id . '" name="easyq_test_captcha" \/><\/p>.*<p class="form-submit/s', $html );

		\EasyQ\Blocks\Block_Context::router()->set_current( null );

		// With the post the form is for, as core's `comment_form` action gets the post.
		$this->assertSame( array( array( 'question_form', 0 ), array( 'answer_form', $question->id ), array( 'comment_form', $question->id ) ), $calls->getArrayCopy() );
	}

	public function test_a_plugin_refuses_a_question_answer_or_comment_of_the_rest_api(): void {
		$this->login();
		$question = $this->ask( $this->user() );
		$calls    = $this->add_captcha();
		$requests = array(
			'question' => array(
				'/questions',
				array(
					'title'   => 'A question a captcha checks first',
					'content' => 'Its text.',
				),
			),
			'answer'   => array( '/questions/' . $question->id . '/answers', array( 'content' => 'An answer a captcha checks first.' ) ),
			'comment'  => array( '/posts/' . $question->id . '/comments', array( 'content' => 'A comment a captcha checks first.' ) ),
		);

		foreach ( $requests as $type => [ $route, $params ] ) {
			$before   = $this->count_posts();
			$mails    = count( tests_retrieve_phpmailer_instance()->mock_sent );
			$response = $this->request( 'POST', $route, $params );
			// The error of the plugin as it is, with 400 where it gives no status, as core refuses a comment.
			$this->assertSame( 400, $response->get_status(), $type );
			$this->assertSame( 'easyq_test_captcha', $response->as_error()?->get_error_code(), $type );
			$this->assertSame( 'The sum is wrong.', $response->as_error()?->get_error_message(), $type );
			$this->assertSame( $before, $this->count_posts(), $type );
			$this->assertCount( $mails, tests_retrieve_phpmailer_instance()->mock_sent, $type );

			$this->assertSame( 201, $this->request( 'POST', $route, $params + array( 'easyq_test_captcha' => '4' ) )->get_status(), $type );
		}

		$checked = array_values( array_filter( $calls->getArrayCopy(), static fn ( array $call ): bool => str_ends_with( $call[0], '_errors' ) ) );
		$this->assertSame( 'A question a captcha checks first', $checked[0][1]['title'] );
		$this->assertSame( $question->id, $checked[2][1]['question_id'] );
		$this->assertSame( $question->id, $checked[4][1]['parent_id'] );

		// The checks of easyQ come first, as core checks a comment before `pre_comment_approved`.
		$count    = count( $calls );
		$response = $this->request( 'POST', $requests['answer'][0], array( 'content' => '' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertNotSame( 'easyq_test_captcha', $response->as_error()?->get_error_code() );
		$this->assertCount( $count, $calls );

		// A status of the plugin's own is kept.
		add_filter(
			'easyq_answer_errors',
			static function ( \WP_Error $errors ): \WP_Error {
				$errors->add( 'easyq_test_busy', 'Try again later.', array( 'status' => 429 ) );

				return $errors;
			},
			20
		);
		$this->assertSame(
			429,
			$this->request(
				'POST',
				$requests['answer'][0],
				array(
					'content'            => 'Another answer.',
					'easyq_test_captcha' => '4',
				)
			)->get_status()
		);
	}

	public function test_a_plugin_checks_an_edited_question_answer_or_comment_and_its_edit_form_has_its_field(): void {
		// As Question2Answer filters edits and core's `wp_update_comment_data` may refuse an edited
		// comment (F-440): the edit form has the field, and the check refuses the edit.
		$author   = $this->login();
		$actor    = new \EasyQ\Actor( $author, null );
		$question = $this->ask( $actor, 'A question its author edits' );
		$answer   = $this->answer( $actor, $this->ask( $this->user(), 'A question with an answer to edit' ) );
		$comment  = $this->comment( $actor, $question, $question );
		$calls    = $this->add_captcha();

		foreach ( array(
			'/questions/' . $question->id => $question,
			'/answers/' . $answer->id     => $answer,
			'/comments/' . $comment->id   => $comment,
		) as $route => $post ) {
			$this->assertStringContainsString( 'name="easyq_test_captcha"', \EasyQ\Blocks\Render\Forms::edit_form( $post ), $route );
			$refused = $this->request( 'PUT', $route, array( 'content' => 'Edited without the sum.' ) );
			$this->assertSame( 400, $refused->get_status(), $route );
			$this->assertStringNotContainsString( 'without the sum', (string) Services::posts()->find( $post->id )?->content, $route );
			$checked = $calls->getArrayCopy();
			$this->assertSame( $post->id, end( $checked )[1]['id'] ?? null, $route );
			$this->assertSame(
				200,
				$this->request(
					'PUT',
					$route,
					array(
						'content'            => 'Edited with the sum.',
						'easyq_test_captcha' => '4',
					)
				)->get_status(),
				$route
			);
		}
	}

	/**
	 * The field a plugin adds to the edit form reaches its check when the form is sent (F-543):
	 * without it the edit is refused, with it the edit is saved, for each kind of post.
	 */
	public function test_the_field_a_plugin_adds_to_the_edit_form_reaches_its_check(): void {
		$author   = $this->login();
		$actor    = new \EasyQ\Actor( $author, null );
		$question = $this->ask( $actor, 'A question its author edits in the form' );
		$answer   = $this->answer( $actor, $this->ask( $this->user(), 'A question with an answer edited in the form' ) );
		$comment  = $this->comment( $actor, $question, $question );
		$this->add_captcha();

		foreach ( array( $question, $answer, $comment ) as $post ) {
			$fields  = array(
				'easyq_post' => (string) $post->id,
				'content'    => 'Edited in the form of post ' . $post->id . '.',
			);
			$fields += Post::QUESTION === $post->type ? array( 'title' => $post->title ) : array();

			$this->assertSame( '', $this->submit( 'edit', $fields ), $post->type );
			$this->assertSame( 'The sum is wrong.', Flash::current()['message'] ?? '', $post->type );
			$this->assertStringNotContainsString( 'Edited in the form', $this->post( $post->id )->content, $post->type );

			$this->assertNotSame( '', $this->submit( 'edit', $fields + array( 'easyq_test_captcha' => '4' ) ), $post->type );
			$this->assertSame( $fields['content'], $this->post( $post->id )->content, $post->type );
		}
	}

	public function test_a_plugin_refuses_a_question_answer_or_comment_of_the_forms_and_gets_its_field(): void {
		$this->login();
		$question = $this->ask( $this->user() );
		$other    = $this->ask( $this->user(), 'Another question the answer must not move to' );
		$this->add_captcha();
		$from  = URLs::question( $question );
		$forms = array(
			'ask'     => array(
				'title'   => 'A question from the form a captcha checks',
				'content' => 'Its text.',
			),
			'answer'  => array(
				'easyq_post' => (string) $question->id,
				'content'    => 'An answer from the form a captcha checks.',
			),
			'comment' => array(
				'easyq_post' => (string) $question->id,
				'content'    => 'A comment from the form a captcha checks.',
			),
		);

		foreach ( $forms as $form => $fields ) {
			$before = $this->count_posts();
			$this->assertSame( '', $this->submit( $form, $fields, true, 'ask' === $form ? '' : $from ), $form );
			$this->assertSame( 'The sum is wrong.', Flash::current()['message'] ?? '', $form );
			$this->assertSame( $before, $this->count_posts(), $form );

			// The field the plugin added reaches its check; a parameter of the endpoint, of its path or
			// its arguments, stays as the form sends it: the route's question, the format of plain text.
			$this->assertNotSame(
				'',
				$this->submit(
					$form,
					$fields + array(
						'easyq_test_captcha' => '4',
						'question'           => (string) $other->id,
						'format'             => 'html',
					),
					true,
					'ask' === $form ? '' : $from
				),
				$form
			);
		}

		$this->assertSame( 1, $this->post( $question->id )->answer_count );
		$this->assertSame( 0, $this->post( $other->id )->answer_count );
		global $wpdb;
		$this->assertSame( array( null, null ), $wpdb->get_col( $wpdb->prepare( 'SELECT format FROM %i WHERE type IN (%s, %s)', \EasyQ\Database\Schema::table( 'posts' ), Post::ANSWER, Post::COMMENT ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The posts just sent, in a test.
		$this->assertSame( 3, Services::question_query()->find( array() )['total'] );
	}

	public function test_a_form_sends_html_with_the_field_an_editor_adds(): void {
		$author = $this->user();
		wp_set_current_user( (int) $author->user_id );
		$question = $this->ask( $author );
		$from     = URLs::question( $question );
		$html     = 'Some <strong>strong</strong> text <span style="position:fixed">over</span> of the post.';
		global $wpdb;
		$newest = fn (): Post => $this->post( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', \EasyQ\Database\Schema::table( 'posts' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The post just sent, in a test.

		// Without the field the text is plain text, as typed; with it, HTML filtered as for its writer.
		$this->assertNotSame(
			'',
			$this->submit(
				'answer',
				array(
					'easyq_post' => (string) $question->id,
					'content'    => $html,
				),
				true,
				$from
			)
		);
		$this->assertSame( '', $newest()->format );
		$this->assertSame( $html, $newest()->content );

		$forms = array(
			'ask'     => array( 'title' => 'A question an editor formats' ),
			'comment' => array( 'easyq_post' => (string) $newest()->id ),
		);
		foreach ( $forms as $form => $fields ) {
			$sent = $fields + array(
				'content'      => $html . ' ' . $form,
				'easyq_format' => 'html',
			);
			$this->assertNotSame( '', $this->submit( $form, $sent, true, 'ask' === $form ? '' : $from ), $form );
			$this->assertSame( 'html', $newest()->format, $form );
			$this->assertStringContainsString( '<strong>strong</strong>', (string) $newest()->content, $form );
			$this->assertStringNotContainsString( 'style', (string) $newest()->content, $form );
		}

		// The edit form changes the format of a stored post as well, and back.
		$answer = $this->answer( $author, $question, 'An answer written as plain text first.' );
		$edit   = array(
			'easyq_post' => (string) $answer->id,
			'content'    => $html,
		);
		$this->assertNotSame( '', $this->submit( 'edit', $edit + array( 'easyq_format' => 'html' ), true, $from ) );
		$this->assertSame( 'html', $this->post( $answer->id )->format );
		$this->assertStringNotContainsString( 'style', (string) $this->post( $answer->id )->content );
		$this->assertNotSame( '', $this->submit( 'edit', $edit + array( 'easyq_format' => '' ), true, $from ) );
		$this->assertSame( '', $this->post( $answer->id )->format );
		$this->assertSame( $html, $this->post( $answer->id )->content );

		// A format the REST API does not know is refused, and nothing is stored.
		$before = $this->count_posts();
		$this->assertSame(
			'',
			$this->submit(
				'answer',
				array(
					'easyq_post'   => (string) $question->id,
					'content'      => 'Another answer in a format.',
					'easyq_format' => 'markdown',
				),
				true,
				$from
			)
		);
		$this->assertSame( $before, $this->count_posts() );
	}
}
