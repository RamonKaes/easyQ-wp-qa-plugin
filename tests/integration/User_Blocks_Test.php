<?php
/**
 * Tests for the user, activity and account blocks.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Blocks\Block_Context;
use EasyQ\Blocks\Lists;
use EasyQ\Frontend\Flash;
use EasyQ\Frontend\Route;
use EasyQ\Frontend\Templates;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Levels;
use WP_User;

/**
 * @covers \EasyQ\Blocks\Render\Users_Render
 * @covers \EasyQ\Blocks\Render\Post_Fields
 * @covers \EasyQ\Blocks\Render\Forms
 * @covers \EasyQ\Blocks\Render\Widgets
 * @covers \EasyQ\Blocks\Render\Query_Resolver
 * @covers \EasyQ\Blocks\Blocks
 * @covers \EasyQ\Frontend\Templates
 */
final class User_Blocks_Test extends Test_Case {

	public function set_up(): void {
		parent::set_up();
		Lists::reset();
	}

	public function tear_down(): void {
		Block_Context::router()->set_current( null );
		unset( $_GET['sort'], $_GET[ Flash::QUERY_VAR ] );
		parent::tear_down();
	}

	/**
	 * Renders a block template on a route.
	 *
	 * @param string $slug  Template slug.
	 * @param Route  $route Route of the page.
	 * @return string
	 */
	private function render_template( string $slug, Route $route ): string {
		Block_Context::router()->set_current( $route );
		$definitions = ( new Templates( Block_Context::router() ) )->definitions();

		return do_blocks( $definitions[ $slug ]['content'] );
	}

	/**
	 * Creates a user with a display name.
	 *
	 * @param string $name Display name.
	 * @return WP_User
	 */
	private function named_user( string $name ): WP_User {
		return self::factory()->user->create_and_get(
			array(
				'display_name'  => $name,
				'user_nicename' => sanitize_title( $name ),
			)
		);
	}

	public function test_activity_page_shows_what_happened(): void {
		$author   = $this->named_user( 'Grace' );
		$question = $this->ask( new Actor( $author->ID ), 'A question that gets answered' );
		$this->answer( new Actor( $this->named_user( 'Linus' )->ID ), $question );

		$html = $this->render_template( 'easyq-activity', new Route( 'activity' ) );

		$this->assertStringContainsString( 'Recent activity', $html );
		$this->assertStringContainsString( 'A question that gets answered', $html );
		// One sentence, the time linked to the answer as core links the date of a comment.
		$this->assertMatchesRegularExpression( '#answered <a href="[^"]+\#easyq-post-\d+"><time datetime="[^"]+">[^<]+</time></a> by #', $html );
		$this->assertStringContainsString( 'Linus</a> (', $html );
	}

	public function test_a_translation_orders_the_whole_sentence_of_an_activity(): void {
		$question = $this->ask( new Actor( $this->named_user( 'Grace' )->ID ), 'A question that gets answered' );
		$this->answer( new Actor( $this->named_user( 'Linus' )->ID ), $question );
		$german = static fn ( string $translation, string $text ): string => 'answered %1$s by %2$s' === $text ? '%2$s hat %1$s geantwortet' : $translation;
		add_filter( 'gettext_easyq', $german, 10, 2 );

		$html = $this->render_template( 'easyq-activity', new Route( 'activity' ) );

		remove_filter( 'gettext_easyq', $german, 10 );
		$this->assertMatchesRegularExpression( '#Linus</a> \(.*?\) hat <a href="[^"]+"><time[^>]*>[^<]+</time></a> geantwortet#', $html );
	}

	public function test_answers_and_comments_pages_list_recent_answers_and_comments(): void {
		$question = $this->ask( $this->user(), 'A question with a comment only' );
		$this->comment( $this->user(), $question, $question );

		$answers = $this->render_template( 'easyq-answers', new Route( 'answers' ) );
		Lists::reset();
		$comments = $this->render_template( 'easyq-comments', new Route( 'comments' ) );

		$this->assertStringNotContainsString( 'A question with a comment only', $answers );
		$this->assertStringContainsString( 'No questions found.', $answers );
		$this->assertStringContainsString( 'A question with a comment only', $comments );
		$this->assertStringContainsString( 'commented', $comments );
	}

	public function test_question_lists_show_who_asked(): void {
		$this->ask( new Actor( $this->named_user( 'Margaret' )->ID ), 'A question in the home list' );

		$html = $this->render_template( 'easyq-home', new Route( 'home' ) );

		$this->assertMatchesRegularExpression( '#asked <time datetime="[^"]+">[^<]+</time> by <a href="[^"]+">Margaret</a>#', $html );
	}

	public function test_profile_page_shows_the_user(): void {
		$user = $this->named_user( 'Ada Lovelace' );
		wp_update_user(
			array(
				'ID'          => $user->ID,
				'description' => 'Wrote the first program.',
			)
		);
		Services::user_fields()->set_value( $user->ID, Services::user_fields()->all()[0], 'London' );
		$this->ask( new Actor( $user->ID ) );

		$html = $this->render_template( 'easyq-user', new Route( 'user', get_userdata( $user->ID ) ) );

		$this->assertStringContainsString( '<h1', $html );
		$this->assertStringContainsString( 'Ada Lovelace', $html );
		$this->assertStringContainsString( 'London', $html );
		$this->assertStringContainsString( 'Wrote the first program.', $html );
		$this->assertStringContainsString( '120 points', $html );
		$this->assertStringContainsString( '(ranked #1)', $html );
		// Points and rank are one sentence a language can order (F-464).
		$order = static fn ( string $text, string $original ): string => '%1$s (ranked #%2$s)' === $original ? '#%2$s with %1$s' : $text;
		add_filter( 'gettext_easyq', $order, 10, 2 );
		$this->assertStringContainsString( '#1 with 120', $this->render_template( 'easyq-user', new Route( 'user', get_userdata( $user->ID ) ) ) );
		remove_filter( 'gettext_easyq', $order );
		$plural = static fn ( string $text, string $single ): string => '%1$s point (ranked #%2$s)' === $single ? '#%2$s: %1$s' : $text;
		add_filter( 'ngettext_easyq', $plural, 10, 2 );
		$this->assertStringContainsString( '#1: 120', do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-points {"showRank":true} /--><!-- /wp:easyq/user -->' ) );
		remove_filter( 'ngettext_easyq', $plural );
		$this->assertStringContainsString( 'Questions (1)', $html );
		$this->assertStringContainsString( 'aria-current="page"', $html );
		// As in core, only the user and those who may list users see when an account was registered.
		$this->assertStringNotContainsString( '<dt>Member for</dt>', $html );
		wp_set_current_user( $user->ID );
		$this->assertStringContainsString( '<dt>Member for</dt>', $this->render_template( 'easyq-user', new Route( 'user', get_userdata( $user->ID ) ) ) );
		wp_set_current_user( $this->administrator() );
		$this->assertStringContainsString( '<dt>Member for</dt>', $this->render_template( 'easyq-user', new Route( 'user', get_userdata( $user->ID ) ) ) );
	}

	public function test_profile_sections_list_the_posts_of_the_user(): void {
		$user     = $this->named_user( 'Alan' );
		$actor    = new Actor( $user->ID );
		$question = $this->ask( $actor, 'A question asked by Alan' );
		$other    = $this->ask( $this->user(), 'A question answered by Alan' );
		$this->answer( $actor, $other );

		$questions = $this->render_template( 'easyq-user-questions', new Route( 'user', $user, 'questions' ) );
		Lists::reset();
		$answers = $this->render_template( 'easyq-user-answers', new Route( 'user', $user, 'answers' ) );
		Lists::reset();
		$activity = $this->render_template( 'easyq-user-activity', new Route( 'user', $user, 'activity' ) );

		$this->assertStringContainsString( 'Questions by Alan', $questions );
		$this->assertStringContainsString( 'A question asked by Alan', $questions );
		$this->assertStringNotContainsString( 'A question answered by Alan', $questions );
		$this->assertStringContainsString( 'A question answered by Alan', $answers );
		$this->assertStringNotContainsString( 'A question asked by Alan', $answers );
		$this->assertStringContainsString( 'A question asked by Alan', $activity );
		$this->assertStringContainsString( 'A question answered by Alan', $activity );
		$this->assertNotNull( $question );
	}

	public function test_users_page_lists_users_by_points(): void {
		$this->ask( new Actor( $this->named_user( 'Barbara' )->ID ) );

		$html = $this->render_template( 'easyq-users', new Route( 'users' ) );

		$this->assertStringContainsString( 'Top users', $html );
		$this->assertStringContainsString( 'Barbara', $html );
		$this->assertStringContainsString( 'wp-block-post-template', $html );
		$this->assertStringNotContainsString( 'sort=newest', $html );
	}

	public function test_newest_users_need_permission(): void {
		$this->named_user( 'Katherine' );
		$_GET['sort'] = 'newest';

		$visitor = $this->render_template( 'easyq-users', new Route( 'users' ) );

		wp_set_current_user( $this->administrator() );
		Lists::reset();
		$admin = $this->render_template( 'easyq-users', new Route( 'users' ) );

		$this->assertStringNotContainsString( 'Katherine', $visitor );
		$this->assertStringContainsString( 'Log in', $visitor );
		$this->assertStringContainsString( 'Katherine', $admin );
		$this->assertStringContainsString( 'Newest users', $admin );
	}

	public function test_user_titles_and_avatars(): void {
		\EasyQ\Settings\Options::update( 'points', array( 'user_titles' => array( 0 => 'Walrus keeper' ) ) );
		$user = $this->named_user( 'Hedy' );
		$this->take_part( $user->ID );
		Services::user_levels()->set_level( Actor::system(), $user->ID, Levels::EXPERT );

		Block_Context::router()->set_current( new Route( 'user', $user ) );
		$html = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-title /--><!-- wp:easyq/user-avatar {"isLink":true} /--><!-- /wp:easyq/user -->' );

		// The title of the points, also for an expert (F-286).
		$this->assertStringContainsString( '>Walrus keeper</div>', $html );
		$this->assertStringNotContainsString( 'Expert', $html );
		$this->assertStringContainsString( 'alt=\'Hedy\'', $html );
		// The markup of the core Avatar block, so the theme's avatar styles apply.
		$this->assertStringContainsString( 'wp-block-avatar wp-block-easyq-user-avatar"><a class="wp-block-avatar__link"', $html );
		$this->assertStringContainsString( 'wp-block-avatar__image', $html );

		// Without a link the image names the user too, as `core/avatar` always does ("%s Avatar", F-463).
		$plain = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-avatar /--><!-- /wp:easyq/user -->' );
		$this->assertStringContainsString( 'alt=\'Hedy Avatar\'', $plain );
		$this->assertStringNotContainsString( "alt=''", $plain );
	}

	public function test_the_title_of_the_points_and_the_level_are_shown_apart_as_in_question2answer(): void {
		// Question2Answer: "Title" (points) and "Type" (level) in two rows of the profile
		// (pages/user-profile.php), the title of the points beside a post (qa_post_html_fields()).
		\EasyQ\Settings\Options::update( 'points', array( 'user_titles' => array( 0 => 'Walrus keeper' ) ) );
		$user = $this->named_user( 'Ada' );
		$this->take_part( $user->ID );
		foreach ( array( Levels::EXPERT, Levels::MODERATOR ) as $level ) {
			Services::user_levels()->set_level( Actor::system(), $user->ID, $level );
			$label = Levels::labels()[ $level ];

			$this->assertSame( 'Walrus keeper', Services::user_titles()->title( $user->ID ), $label );

			Block_Context::router()->set_current( new Route( 'user', $user ) );
			$stats = do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-stats /--><!-- /wp:easyq/user -->' );
			$this->assertStringContainsString( '<dt>Level</dt><dd>' . $label . '</dd>', $stats );
			$this->assertStringContainsString( 'Walrus keeper', do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-title /--><!-- /wp:easyq/user -->' ) );

			$question = $this->ask( new Actor( $user->ID, null, '192.0.2.1' ) );
			Block_Context::router()->set_current( new Route( 'question', $question ) );
			$author = do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-author /--><!-- /wp:easyq/question -->' );
			$this->assertStringContainsString( '<span>Walrus keeper</span>', $author );
			$this->assertStringNotContainsString( $label, $author );
		}

		// A registered user has a level too, as Question2Answer's "Registered user".
		$member = $this->named_user( 'Lin' );
		$this->take_part( $member->ID );
		Block_Context::router()->set_current( new Route( 'user', $member ) );
		$this->assertStringContainsString( '<dt>Level</dt><dd>Registered user</dd>', do_blocks( '<!-- wp:easyq/user --><!-- wp:easyq/user-stats /--><!-- /wp:easyq/user -->' ) );
	}

	public function test_user_bindings(): void {
		$user = $this->named_user( 'Radia' );
		$this->take_part( $user->ID );

		$html = do_blocks( '<!-- wp:easyq/user {"userId":' . $user->ID . '} --><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"easyq/user","args":{"key":"name"}}}}} --><p></p><!-- /wp:paragraph --><!-- /wp:easyq/user -->' );

		$this->assertStringContainsString( '>Radia</p>', $html );
	}

	public function test_account_page_needs_a_login(): void {
		$html = $this->render_template( 'easyq-account', new Route( 'account' ) );

		$this->assertStringContainsString( 'My account', $html );
		$this->assertStringContainsString( 'Log in', $html );
		$this->assertStringNotContainsString( '<form', $html );
	}

	public function test_account_page_shows_the_profile_form(): void {
		// Uploads are off by default; the site owner allows them.
		\EasyQ\Settings\Options::update( 'users', array( 'avatar_allow_upload' => true ) );
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		Services::user_fields()->set_value( $user, Services::user_fields()->all()[0], 'Paris' );

		$html = $this->render_template( 'easyq-account', new Route( 'account' ) );

		$this->assertStringContainsString( 'enctype="multipart/form-data"', $html );
		$this->assertStringContainsString( 'name="field_location"', $html );
		$this->assertStringContainsString( 'value="Paris"', $html );
		$this->assertStringContainsString( 'type="file"', $html );
		$this->assertStringNotContainsString( 'name="remove_avatar"', $html );

		Options::update( 'users', array( 'avatar_allow_upload' => false ) );
		$this->assertStringNotContainsString( 'type="file"', do_blocks( '<!-- wp:easyq/account /-->' ) );
	}

	public function test_success_messages_appear_on_every_page(): void {
		$_GET[ Flash::QUERY_VAR ] = Flash::code( 'account', false );

		$template = \WP_Block_Templates_Registry::get_instance()->get_by_slug( 'easyq-tags' );
		$this->assertNotNull( $template );
		$this->assertStringContainsString( '<!-- wp:easyq/notices /-->', (string) $template->content );

		$html = do_blocks( '<!-- wp:easyq/notices /-->' );

		$this->assertStringContainsString( 'role="status"', $html );
		$this->assertStringContainsString( 'Your profile has been saved.', $html );
	}

	public function test_every_form_has_its_own_success_message(): void {
		$fields   = new \ReflectionClassConstant( \EasyQ\Frontend\Form_Handler::class, 'FIELDS' );
		$messages = array();
		foreach ( array_keys( (array) $fields->getValue() ) as $form ) {
			$message = Flash::success_message( (string) $form, false );
			$this->assertIsString( $message, (string) $form );
			$this->assertNotSame( '', $message, (string) $form );
			$messages[ $form ] = $message;
		}

		$this->assertSame( 'Your comment has been published.', $messages['comment'] );
		$this->assertSame( 'Thank you! You will get the newsletter.', $messages['newsletter_confirm'] );
	}

	public function test_form_errors_are_shown_once(): void {
		Flash::keep( 'Please check the form.', 'ask', 0 );

		$html = do_blocks( '<!-- wp:easyq/notices /-->' );

		// The form shows the error; the notices block stays an empty, hidden router region.
		$this->assertStringNotContainsString( 'Please check the form.', $html );
		$this->assertStringContainsString( ' hidden></div>', $html );
	}
}
