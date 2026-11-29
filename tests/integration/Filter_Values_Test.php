<?php
/**
 * Tests that values other plugins hand on through filters break nothing.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Blocks\Block_Context;
use EasyQ\Frontend\Route;
use EasyQ\Search\Indexed_Post;
use EasyQ\Search\Search_Provider;
use EasyQ\Services;
use EasyQ\Settings\Options;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * @coversNothing
 */
final class Filter_Values_Test extends REST_Test_Case {

	/**
	 * Returns a value of a parameter type, for the arguments after the filtered value.
	 *
	 * @param \ReflectionParameter $parameter Parameter.
	 * @return array{0: bool, 1: mixed} Whether a value could be made, and the value.
	 */
	private static function sample( \ReflectionParameter $parameter ): array {
		$type = $parameter->getType();
		if ( ! $type instanceof ReflectionNamedType || ( $type->allowsNull() && 'mixed' !== $type->getName() ) ) {
			return array( true, null );
		}

		return match ( $type->getName() ) {
			'mixed'   => array( true, null ),
			'int'     => array( true, 0 ),
			'string'  => array( true, '' ),
			'array'   => array( true, array() ),
			'bool'    => array( true, false ),
			'WP_User' => array( true, new \WP_User( 0 ) ),
			default   => array( false, null ),
		};
	}

	public function test_every_filter_of_the_plugin_hands_on_what_it_does_not_know(): void {
		global $wp_filter;
		// The filters of the admin screens, which the plugin adds in the admin.
		foreach ( array( 'Profile_Screen', 'Users_Screen', 'Dashboard_Screen', 'Settings_Screen', 'Categories_Screen', 'Posts_Screen', 'Points_Screen', 'User_Fields_Screen', 'Email_Templates_Screen', 'Tools_Screen' ) as $screen ) {
			$class = '\\EasyQ\\Admin\\' . $screen;
			( new $class() )->register();
		}

		$foreign  = new \stdClass();
		$checked  = 0;
		$handed   = 0;
		$failures = array();
		foreach ( $wp_filter as $hook => $callbacks ) {
			foreach ( $callbacks->callbacks as $by_priority ) {
				foreach ( $by_priority as $callback ) {
					$function = $callback['function'];
					if ( ! is_array( $function ) || ! str_starts_with( is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0], 'EasyQ\\' ) ) {
						continue;
					}
					$method = new ReflectionMethod( $function[0], $function[1] );
					// The callbacks of the plugin, not of the test framework.
					if ( ! str_starts_with( $method->getDeclaringClass()->getName(), 'EasyQ\\' ) || str_starts_with( $method->getDeclaringClass()->getName(), 'EasyQ\\Tests\\' ) ) {
						continue;
					}
					$return = $method->getReturnType();
					if ( null === $return || 'void' === (string) $return || 0 === $method->getNumberOfParameters() ) {
						continue;
					}
					$args = array( $foreign );
					foreach ( array_slice( $method->getParameters(), 1, max( 0, (int) $callback['accepted_args'] - 1 ) ) as $parameter ) {
						[ $made, $value ] = self::sample( $parameter );
						if ( ! $made ) {
							continue 2;
						}
						$args[] = $value;
					}
					++$checked;
					// The plugin owns the value of these: its own options, which keep their stored value
					// for a value they cannot use (as `sanitize_option()`), and the screen option it saves,
					// whose first argument is core's `false` (wp-admin/includes/misc.php, `set_screen_options()`).
					$owned   = str_starts_with( (string) $hook, 'sanitize_option_easyq_' ) || str_starts_with( (string) $hook, 'set_screen_option_easyq_' );
					$handed += $owned ? 0 : 1;
					try {
						$result = call_user_func_array( $function, $args );
						// Handed on as it came, as core's callbacks do; not replaced by a value of the plugin.
						if ( ! $owned && $foreign !== $result ) {
							$failures[] = "$hook: " . $method->class . '::' . $method->name . ' – returns another value';
						}
					} catch ( \TypeError $e ) {
						$failures[] = "$hook: " . $method->class . '::' . $method->name . ' – ' . $e->getMessage();
					}
				}
			}
		}

		$this->assertGreaterThan( 30, $checked, 'The filters of the plugin, also of the admin screens.' );
		$this->assertGreaterThan( 30, $handed, 'Most of them filter values of others.' );
		$this->assertSame( array(), $failures );
	}

	public function test_the_filters_added_only_on_some_pages_hand_on_what_they_do_not_know(): void {
		// These are added only for classic themes, while an avatar is cropped, or take arguments the
		// test above cannot make; each is called here with a value of a type it does not expect.
		$foreign = new \stdClass();
		$router  = Block_Context::router();
		$query   = new \WP_Query();
		$calls   = array(
			'variations'            => static fn () => ( new \EasyQ\Frontend\Navigation( $router ) )->variations( $foreign, new \WP_Block_Type( 'core/navigation-link' ) ),
			'skip_posts_query'      => static fn () => $router->skip_posts_query( $foreign, $query ),
			'without_main_heading'  => static fn () => \EasyQ\Frontend\Templates::without_main_heading( $foreign, array() ),
			'classic_content'       => static fn () => \EasyQ\Frontend\Templates::classic_content( $foreign ),
			'classic_comments'      => static fn () => \EasyQ\Frontend\Templates::classic_comments( $foreign ),
			'classic_comment_query' => static fn () => \EasyQ\Frontend\Templates::classic_comment_query( $foreign ),
			'classic_edit_link'     => static fn () => \EasyQ\Frontend\Templates::classic_edit_link( $foreign, 1 ),
			'image_editors'         => static fn () => \EasyQ\Users\Avatars::image_editors( $foreign ),
			'rest_value'            => static fn () => ( new \EasyQ\Settings\Registry() )->rest_value( $foreign, 'easyq_settings_unknown' ),
		);
		foreach ( $calls as $name => $call ) {
			$this->assertSame( $foreign, $call(), $name );
		}
		// A setting of the prefix that is no section is left to core.
		$this->assertNull( ( new \EasyQ\Settings\Registry() )->rest_value( null, 'easyq_settings_unknown' ) );
	}

	public function test_the_avatar_of_an_address_without_an_account_is_left_to_core(): void {
		Options::update( 'users', array( 'avatar_allow_upload' => true ) );
		$args = array( 'size' => 96 );

		$this->assertSame( $args, ( new \EasyQ\Users\Avatars() )->avatar_data( $args, 'nobody-' . wp_generate_password( 6, false ) . '@example.org' ) );
	}

	public function test_emails_keep_their_headers_when_a_filter_returns_lines(): void {
		$sent = array();
		add_filter(
			'pre_wp_mail',
			static function ( $result, array $mail ) use ( &$sent ) {
				$sent[] = $mail;
				return true;
			},
			10,
			2
		);
		add_filter(
			'easyq_email_q_answered',
			static fn ( array $email ): array => array( 'headers' => array_values( array_filter( explode( "\n", (string) $email['headers'] ) ) ) ) + $email
		);
		$asker = $this->user();
		$this->take_part( (int) $asker->user_id );
		$question = $this->post( (int) Services::post_service()->create_question( $asker, 'A question with emails', 'Text.', '', array(), null, '@' ) );

		$this->answer( $this->user(), $question );

		$this->assertNotEmpty( $sent );
		$this->assertIsArray( $sent[0]['headers'] );
		$this->assertStringContainsString( 'List-Unsubscribe:', implode( "\n", $sent[0]['headers'] ) );
	}

	public function test_a_default_a_filter_leaves_out_keeps_the_stored_value(): void {
		Options::update( 'general', array( 'base_slug' => 'fragen' ) );
		add_filter(
			'easyq_default_settings',
			static function ( array $defaults ): array {
				unset( $defaults['general']['base_slug'], $defaults['newsletter'] );
				return $defaults;
			}
		);

		$this->assertSame( 'fragen', Options::get( 'general', 'base_slug' ) );
		$this->assertContains( 'newsletter', Options::sections(), 'The uninstall removes the section too.' );
	}

	public function test_the_defaults_are_filtered_once_per_page(): void {
		$question = $this->ask( $this->user() );
		$this->answer( $this->user(), $question );
		$calls = 0;
		add_filter(
			'easyq_default_settings',
			static function ( array $defaults ) use ( &$calls ): array {
				++$calls;
				return $defaults;
			}
		);
		Block_Context::router()->set_current( new Route( 'question', $question ) );

		do_blocks( '<!-- wp:easyq/question --><!-- wp:easyq/post-title /--><!-- wp:easyq/post-content /--><!-- wp:easyq/post-votes /--><!-- wp:easyq/answer-list --><!-- wp:easyq/answer-template --><!-- wp:easyq/post-content /--><!-- /wp:easyq/answer-template --><!-- /wp:easyq/answer-list --><!-- wp:easyq/answer-form /--><!-- /wp:easyq/question -->' );

		$this->assertSame( 1, $calls );
	}

	public function test_providers_cannot_break_the_search_or_take_its_id(): void {
		$question = $this->ask( $this->user(), 'How do I configure the widget?' );
		$numbers  = new class() implements Search_Provider {
			public function id(): string {
				return 'numbers';
			}
			public function label(): string {
				return 'Numbers';
			}
			public function index_post( Indexed_Post $post ): void {
			}
			public function unindex_post( int $post_id ): void {
			}
			public function move_post( int $post_id, ?int $category_id ): void {
			}
			public function search( string $query, int $start, int $count, ?int $user_id ): array {
				return array( 1, 2, 'x' );
			}
		};
		$basic    = new class() implements Search_Provider {
			public function id(): string {
				return 'basic';
			}
			public function label(): string {
				return 'Not the built-in search';
			}
			public function index_post( Indexed_Post $post ): void {
			}
			public function unindex_post( int $post_id ): void {
			}
			public function move_post( int $post_id, ?int $category_id ): void {
			}
			public function search( string $query, int $start, int $count, ?int $user_id ): array {
				return array();
			}
		};
		add_filter( 'easyq_search_providers', static fn ( array $providers ): array => array_merge( $providers, array( $numbers, $basic ) ) );
		Services::reset();

		$this->assertInstanceOf( \EasyQ\Search\Basic_Search::class, Services::search()->providers()['basic'] );

		Options::update( 'lists', array( 'search_provider' => 'numbers' ) );
		$this->assertSame( array(), Services::search()->search( 'widget', 0, 10 ) );
		$response = $this->request( 'GET', '/questions/similar', array( 'title' => 'configure the widget' ) );
		$this->assertSame( 200, $response->get_status() );
		unset( $question );
	}

	public function test_the_filters_of_easyq_take_any_value_back(): void {
		// A net over the source: the value a filter of easyQ returns is checked, never cast, with a
		// cast or a function that casts.
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/includes', \FilesystemIterator::SKIP_DOTS ) );
		$read  = 0;
		$cast  = array();
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			++$read;
			$source = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$this->assertSame( 0, preg_match( '/(\(\s*(string|int|integer|bool|boolean|array|float|double)\s*\)|\b(strval|intval|boolval|floatval|absint|settype)\s*\()\s*apply_filters(_ref_array)?\s*\(/i', $source ), $file->getFilename() );
			// Nor later in the function, unless the same line checks the type first.
			preg_match_all( '/\$(\w+)\s*=\s*apply_filters(?:_ref_array)?\s*\(/', $source, $filtered, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			foreach ( $filtered as $match ) {
				$name = $match[1][0];
				$rest = substr( $source, $match[0][1] + strlen( $match[0][0] ) );
				$end  = preg_match( '/\n\t(?:public |private |protected |static )*function |\n\t}\n/', $rest, $next, PREG_OFFSET_CAPTURE ) ? $next[0][1] : strlen( $rest );
				foreach ( explode( "\n", substr( $rest, 0, $end ) ) as $line ) {
					if ( preg_match( '/(\(\s*(string|int|integer|bool|boolean|array|float|double)\s*\)\s*|\b(strval|intval|boolval|floatval|absint|settype)\s*\(\s*)\$' . $name . '\b/i', $line ) && ! preg_match( '/\bis_\w+\(\s*\$' . $name . '\b/', $line ) ) {
						$cast[] = $file->getFilename() . ': ' . trim( $line );
					}
				}
			}
		}
		$this->assertGreaterThan( 100, $read );
		$this->assertSame( array(), $cast );

		// The markup of a classic page with a filter that returns no string: the page as without the filter.
		switch_theme( 'twentytwentyone' );
		$this->go_to( \EasyQ\Frontend\Routes::url( 'questions' ) );
		$router = \EasyQ\Blocks\Block_Context::router();
		foreach ( array( array( 'markup' ), new \stdClass() ) as $value ) {
			$filter = static fn () => $value;
			add_filter( 'easyq_classic_template_content', $filter );
			( new \EasyQ\Frontend\Templates( $router ) )->template_include( 'index.php' );
			remove_filter( 'easyq_classic_template_content', $filter );
			$this->assertStringContainsString( 'wp-block-easyq-', \EasyQ\Frontend\Templates::classic_html() );
		}
		// What the page left behind, as `Visibility_Test` cleans up after a page.
		remove_all_filters( 'render_block_easyq/page-title' );
		remove_all_filters( 'render_block_easyq/post-title' );
		\EasyQ\Blocks\Lists::reset();
		$router->set_current( null );
	}

	public function test_a_value_of_another_type_from_a_filter_easyq_applies_changes_nothing(): void {
		$question = $this->ask( $this->user() );
		$nothing  = static fn (): string => 'not what was asked for';

		// The responses of the REST API.
		add_filter( 'easyq_rest_prepare_question', $nothing );
		$response = $this->request( 'GET', '/questions/' . $question->id );
		remove_filter( 'easyq_rest_prepare_question', $nothing );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $question->id, $this->data( $response )['id'] ?? null );

		// The emails.
		$email = array(
			'to'      => 'someone@example.org',
			'subject' => 'Subject',
			'message' => 'Text',
			'headers' => '',
		);
		add_filter( 'easyq_email_u_approved', $nothing );
		$this->assertSame( $email, \EasyQ\Mail\Mailer::filter_email( 'u_approved', $email ) );
		remove_filter( 'easyq_email_u_approved', $nothing );

		// The entries of the sitemap.
		add_filter( 'easyq_sitemaps_entry', $nothing );
		$entries = ( new \EasyQ\Frontend\Sitemap_Provider() )->get_url_list( 1, 'questions' );
		remove_filter( 'easyq_sitemaps_entry', $nothing );
		$this->assertSame( array( \EasyQ\Frontend\URLs::question( $question ) ), array_column( $entries, 'loc' ) );

		// The life of the key of the newsletter confirmation: a day, as core keeps its keys.
		$user = (int) $this->user()->user_id;
		\EasyQ\Users\Site_Meta::update(
			$user,
			\EasyQ\Newsletter\Newsletter::KEY_META,
			array(
				'hash' => wp_hash_password( 'the-key' ),
				'time' => time() - 60,
			)
		);
		add_filter( 'user_request_key_expiration', $nothing );
		$checked = \EasyQ\Newsletter\Newsletter::check_key( $user, 'the-key' );
		remove_filter( 'user_request_key_expiration', $nothing );
		$this->assertTrue( $checked );

		// The translation of an edited email template.
		\EasyQ\Mail\Templates::save( 'u_approved', 'Edited subject', 'Edited body' );
		$list     = static fn (): array => array( 'not a translation' );
		add_filter( 'wpml_translate_single_string', $list );
		$template = \EasyQ\Mail\Templates::get( 'u_approved' );
		remove_filter( 'wpml_translate_single_string', $list );
		$this->assertSame( 'Edited subject', $template['subject'] ?? null );

		// The defaults of the settings: a section that is no list of settings is left out.
		$defaults = static fn (): array => array( 'general' => 'not a section' );
		add_filter( 'easyq_default_settings', $defaults );
		$section  = Options::defaults()['general'] ?? null;
		remove_filter( 'easyq_default_settings', $defaults );
		$this->assertIsArray( $section );
	}
}
