<?php
/**
 * Block templates of the Q&A pages.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Frontend;

use EasyQ\Blocks\Layouts;
use EasyQ\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Registers a block template for every Q&A page and uses it for Q&A requests.
 *
 * The templates consist of core blocks and easyQ blocks and use the theme's
 * header and footer template parts. Site owners can change them in the Site
 * Editor; themes can provide their own `templates/easyq-*.html` files.
 *
 * @since 1.0.0
 */
final class Templates {

	/**
	 * Routes about the logged in user, which visitors cannot see.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const LOGIN_REQUIRED = array( 'favorites', 'updates', 'messages' );

	/**
	 * Rendered Q&A page for classic themes.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private static string $classic_html = '';

	/**
	 * Page that stands for the Q&A page in the main query of classic themes.
	 *
	 * @since 1.0.0
	 *
	 * @var \WP_Post|null
	 */
	private static ?\WP_Post $classic_page = null;

	/**
	 * Sets up the templates.
	 *
	 * @since 1.0.0
	 *
	 * @param Router $router Router of the current request.
	 */
	public function __construct( private readonly Router $router ) {
	}

	/**
	 * Hooks the templates into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_templates' ) );
		add_filter( 'template_include', array( $this, 'template_include' ), 20 );
		add_action( 'template_redirect', array( $this, 'require_login' ) );
	}

	/**
	 * Registers the block templates.
	 *
	 * @since 1.0.0
	 */
	public function register_templates(): void {
		foreach ( $this->definitions() as $slug => $definition ) {
			register_block_template(
				'easyq//' . $slug,
				array(
					'title'       => $definition['title'],
					'description' => $definition['description'],
					'content'     => $this->wrap( $definition['content'] ),
				)
			);
		}
	}

	/**
	 * Uses the block template of the route for Q&A requests.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $template Template file chosen by WordPress.
	 * @return mixed
	 */
	public function template_include( mixed $template ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_string( $template ) ) {
			return $template;
		}

		$route = $this->router->current();
		if ( null === $route ) {
			return $template;
		}

		$off = 'feedback' === $route->name && ! Options::get_bool( 'emails', 'feedback_enabled' );
		if ( $off || 'not_found' === $route->name || ! isset( $this->definitions()[ $route->template_slug() ] ) ) {
			global $wp_query;
			if ( $wp_query instanceof \WP_Query ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();

			return get_404_template();
		}

		$slug = $route->template_slug();

		if ( ! wp_is_block_theme() ) {
			return $this->classic_template( $slug );
		}

		return locate_block_template( $template, $slug, array( $slug ) );
	}

	/**
	 * Sends visitors of pages about the logged in user to the login form, as `auth_redirect()` does.
	 *
	 * @since 1.0.0
	 */
	public function require_login(): void {
		$route = $this->router->current();
		if ( null !== $route && ( in_array( $route->name, self::LOGIN_REQUIRED, true ) || 'message' === $route->name ) && ! is_user_logged_in() ) {
			// As auth_redirect(): back to the requested page after logging in.
			$host = isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
			$path = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			// As auth_redirect(), no cache keeps the redirect of a visitor (F-462).
			nocache_headers();
			wp_safe_redirect( wp_login_url( set_url_scheme( 'http://' . $host . $path ) ) );
			// Not covered: exit ends the process of the test; the redirect before it is tested.
			exit;
		}
	}

	/**
	 * Renders the block template of a Q&A page for a classic theme and returns the file that prints it.
	 *
	 * Classic themes cannot load block templates, so the blocks of the template are
	 * rendered here, before the document head. They are printed as the content of a
	 * page that the theme shows with its own page template, so that the page has the
	 * theme's containers, widths and sidebars. Themes can instead provide their own
	 * `easyq/classic.php`, which prints classic_html() itself.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Template slug, e.g. `easyq-question`.
	 * @return string Template file.
	 */
	private function classic_template( string $slug ): string {
		$content = '<!-- wp:easyq/notices /-->' . "\n" . $this->definitions()[ $slug ]['content'];

		// In core, classic themes render blocks after the head, so these styles follow the global styles in the footer.
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_block_style_variation_styles', 1 );
		add_action( 'wp_footer', array( self::class, 'enqueue_style_variations' ) );

		/**
		 * Filters the block markup of a Q&A page in classic themes.
		 *
		 * Block themes edit the templates in the Site Editor instead.
		 *
		 * @since 1.0.0
		 *
		 * @param string $content Block markup.
		 * @param string $slug    Template slug, e.g. `easyq-question`.
		 */
		$filtered = apply_filters( 'easyq_classic_template_content', $content, $slug );
		// Another filter may hand on any type; the markup stays as it was, as core keeps a value it cannot use.
		$content = is_string( $filtered ) ? $filtered : $content;

		$theme_file = locate_template( array( 'easyq/classic.php' ) );
		if ( '' !== $theme_file ) {
			// The theme ships easyq/classic.php: its file shows the blocks.
			self::$classic_html = do_blocks( $content );

			return $theme_file;
		}

		// The theme's page template prints the title, so the blocks leave out theirs.
		add_filter( 'render_block_easyq/page-title', array( self::class, 'without_main_heading' ), 10, 2 );
		add_filter( 'render_block_easyq/post-title', array( self::class, 'without_main_heading' ), 10, 2 );
		self::$classic_html = do_blocks( $content );
		remove_filter( 'render_block_easyq/page-title', array( self::class, 'without_main_heading' ) );
		remove_filter( 'render_block_easyq/post-title', array( self::class, 'without_main_heading' ) );

		$this->set_up_classic_page();
		foreach ( array( get_page_template(), get_singular_template(), get_index_template() ) as $file ) {
			if ( '' !== $file ) {
				return $file;
			}
		}

		// Filters of `page_template`, `singular_template` and `index_template` may leave no file (`get_query_template()`); the view keeps the page working then.
		return \EasyQ\PLUGIN_DIR . '/includes/frontend/views/classic.php';
	}

	/**
	 * Enqueues the styles of block style variations rendered before the head.
	 *
	 * @since 1.0.0
	 */
	public static function enqueue_style_variations(): void {
		wp_enqueue_style( 'block-style-variation-styles' );
	}

	/**
	 * Makes the main query hold one page whose content is the rendered Q&A page.
	 *
	 * The page has the title of the Q&A page, which the theme prints as it prints
	 * page titles. It has no ID and no comments; its content is put in last, after
	 * the content filters, so that they do not change the rendered blocks.
	 *
	 * @since 1.0.0
	 */
	private function set_up_classic_page(): void {
		global $wp_query, $post;

		self::$classic_page = new \WP_Post(
			(object) array(
				'ID'             => 0,
				'post_type'      => 'page',
				'post_status'    => 'publish',
				// Post titles are printed without escaping.
				'post_title'     => esc_html( \EasyQ\Blocks\Render\Widgets::title_of_page() ),
				'post_content'   => '',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'comment_count'  => 0,
				'filter'         => 'raw',
			)
		);

		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->posts             = array( self::$classic_page );
			$wp_query->post              = self::$classic_page;
			$wp_query->post_count        = 1;
			$wp_query->found_posts       = 1;
			$wp_query->max_num_pages     = 1;
			$wp_query->current_post      = -1;
			$wp_query->queried_object    = self::$classic_page;
			$wp_query->queried_object_id = 0;
			$wp_query->is_page           = true;
			$wp_query->is_singular       = true;
			$wp_query->is_home           = false;
			$wp_query->is_archive        = false;
			$wp_query->is_404            = false;
		}
		$post = self::$classic_page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The theme's page template reads the page from the global.

		add_filter( 'the_content', array( self::class, 'classic_content' ), PHP_INT_MAX );
		add_filter( 'comments_template', array( self::class, 'classic_comments' ) );
		add_filter( 'comments_template_query_args', array( self::class, 'classic_comment_query' ) );
		add_filter( 'comments_pre_query', array( self::class, 'no_classic_comments' ), 10, 2 );
		add_filter( 'get_edit_post_link', array( self::class, 'classic_edit_link' ), 10, 2 );
	}

	/**
	 * Leaves out the main heading of a Q&A page, a title block of level 1.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed                $html  Rendered block.
	 * @param array<string, mixed> $block Parsed block.
	 * @return mixed
	 */
	public static function without_main_heading( mixed $html, array $block ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_string( $html ) ) {
			return $html;
		}

		$attributes = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		$type       = \WP_Block_Type_Registry::get_instance()->get_registered( is_string( $block['blockName'] ?? null ) ? $block['blockName'] : '' );
		$schema     = $type?->attributes['level'] ?? null;
		$default    = is_array( $schema ) ? ( $schema['default'] ?? null ) : null;
		$level      = $attributes['level'] ?? $default;

		return is_numeric( $level ) && 1 === (int) $level ? '' : $html;
	}

	/**
	 * Returns the rendered Q&A page as content of the page that stands for it.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $content Content after the content filters.
	 * @return mixed
	 */
	public static function classic_content( mixed $content ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_string( $content ) ) {
			return $content;
		}

		return self::is_classic_page( get_post() ) ? self::$classic_html : $content;
	}

	/**
	 * Keeps the theme's comments template away from the page that stands for a Q&A page.
	 *
	 * Comment queries for post ID 0 are not limited to a post, so the theme would list
	 * the comments of the whole site.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $template Comments template file.
	 * @return mixed
	 */
	public static function classic_comments( mixed $template ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_string( $template ) ) {
			return $template;
		}

		return self::is_classic_page( get_post() ) ? \EasyQ\PLUGIN_DIR . '/includes/frontend/views/no-comments.php' : $template;
	}

	/**
	 * Marks the comment query of `comments_template()` for the page that stands for a Q&A page.
	 *
	 * The query runs before the template is chosen, see classic_comments(), and for post ID 0 it
	 * would load the approved comments of the whole site.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $args Comment query arguments.
	 * @return mixed The arguments, marked for the page of a Q&A page; any other value as it came.
	 */
	public static function classic_comment_query( mixed $args ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $args ) ) {
			return $args;
		}

		if ( self::is_classic_page( get_post() ) ) {
			$args['easyq_classic_page'] = true;
		}

		return $args;
	}

	/**
	 * Answers the marked comment query without asking the database, see classic_comment_query().
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, mixed>|int|null $comments Comments so far; null to run the query.
	 * @param \WP_Comment_Query          $query    Query.
	 * @return array<int, mixed>|int|null
	 */
	public static function no_classic_comments( array|int|null $comments, \WP_Comment_Query $query ): array|int|null {
		if ( empty( $query->query_vars['easyq_classic_page'] ) ) {
			return $comments;
		}

		return empty( $query->query_vars['count'] ) ? array() : 0;
	}

	/**
	 * Removes the edit link of the page that stands for a Q&A page.
	 *
	 * `get_post( 0 )` returns the global post, so without this the theme and the
	 * toolbar would link to editing a post with ID 0.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $link    Edit link.
	 * @param int   $post_id Post ID.
	 * @return mixed
	 */
	public static function classic_edit_link( mixed $link, int $post_id ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! ( null === $link || is_string( $link ) ) ) {
			return $link;
		}

		return 0 === $post_id && self::is_classic_page( get_post() ) ? '' : $link;
	}

	/**
	 * Whether a post is the page that stands for the Q&A page.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	private static function is_classic_page( ?\WP_Post $post ): bool {
		return null !== self::$classic_page && null !== $post && 0 === $post->ID && 'page' === $post->post_type;
	}

	/**
	 * Returns the rendered Q&A page for classic themes, see classic_template().
	 *
	 * @since 1.0.0
	 *
	 * @return string HTML.
	 */
	public static function classic_html(): string {
		return self::$classic_html;
	}

	/**
	 * Returns the templates with title, description and content.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{title: string, description: string, content: string}>
	 */
	public function definitions(): array {
		$list = Layouts::question_list();
		// The pages other plugins added (filter `easyq_routes`), each with its own template.
		$custom = array();
		foreach ( Routes::custom() as $name => $page ) {
			$custom[ ( new Route( $name ) )->template_slug() ] = array(
				/* translators: %s: title of a page. */
				'title'       => sprintf( __( 'Q&A: %s', 'easyq' ), $page['title'] ),
				'description' => $page['description'],
				'content'     => $page['content'],
			);
		}

		return $custom + array(
			'easyq-home'           => array(
				'title'       => __( 'Q&A: Home', 'easyq' ),
				'description' => __( 'Start page with the recent questions and answers.', 'easyq' ),
				'content'     => Layouts::home(),
			),
			'easyq-questions'      => array(
				'title'       => __( 'Q&A: Questions', 'easyq' ),
				'description' => __( 'All questions, sorted by date, hotness, votes, answers or views.', 'easyq' ),
				'content'     => Layouts::questions(),
			),
			'easyq-hot'            => array(
				'title'       => __( 'Q&A: Hot questions', 'easyq' ),
				'description' => __( 'Questions sorted by recent activity, answers and votes.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/sort-navigation {"fontSize":"small"} /-->' . "\n" . $list,
			),
			'easyq-unanswered'     => array(
				'title'       => __( 'Q&A: Unanswered questions', 'easyq' ),
				'description' => __( 'Questions without answers.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . $list,
			),
			'easyq-tag'            => array(
				'title'       => __( 'Q&A: Tag', 'easyq' ),
				'description' => __( 'Questions with a tag.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/favorite-button {"fontSize":"small"} /-->' . "\n" . $list,
			),
			'easyq-category'       => array(
				'title'       => __( 'Q&A: Category', 'easyq' ),
				'description' => __( 'Questions in a category.', 'easyq' ),
				'content'     => '<!-- wp:easyq/breadcrumbs {"fontSize":"small"} /-->' . "\n" . '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/favorite-button {"fontSize":"small"} /-->' . "\n" . '<!-- wp:easyq/categories {"showChildrenOfCurrent":true} /-->' . "\n" . $list,
			),
			'easyq-search'         => array(
				'title'       => __( 'Q&A: Search results', 'easyq' ),
				'description' => __( 'Questions found by a search.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/search /-->' . "\n" . $list,
			),
			'easyq-question'       => array(
				'title'       => __( 'Q&A: Question', 'easyq' ),
				'description' => __( 'A question with its answers and comments.', 'easyq' ),
				'content'     => Layouts::question_page(),
			),
			'easyq-ask'            => array(
				'title'       => __( 'Q&A: Ask a question', 'easyq' ),
				'description' => __( 'Form for new questions.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/ask-form /-->',
			),
			'easyq-tags'           => array(
				'title'       => __( 'Q&A: Tags', 'easyq' ),
				'description' => __( 'All tags by popularity.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . Layouts::breaking_words( '<!-- wp:easyq/tags /-->' ),
			),
			'easyq-categories'     => array(
				'title'       => __( 'Q&A: Categories', 'easyq' ),
				'description' => __( 'All categories.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/categories /-->',
			),
			'easyq-activity'       => array(
				'title'       => __( 'Q&A: Recent activity', 'easyq' ),
				'description' => __( 'Recently asked, answered, commented on and changed questions.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . $list,
			),
			'easyq-answers'        => array(
				'title'       => __( 'Q&A: Recent answers', 'easyq' ),
				'description' => __( 'Recently answered questions.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . $list,
			),
			'easyq-comments'       => array(
				'title'       => __( 'Q&A: Recent comments', 'easyq' ),
				'description' => __( 'Recently commented questions and answers.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . $list,
			),
			'easyq-users'          => array(
				'title'       => __( 'Q&A: Users', 'easyq' ),
				'description' => __( 'Users by points, newest users and users with special levels.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/sort-navigation {"fontSize":"small"} /-->' . "\n" . Layouts::user_list(),
			),
			'easyq-user'           => array(
				'title'       => __( 'Q&A: User profile', 'easyq' ),
				'description' => __( 'The profile of a user.', 'easyq' ),
				'content'     => Layouts::user_page( '<!-- wp:easyq/user-fields /-->' . "\n" . '<!-- wp:easyq/user-stats {"fontSize":"small"} /-->' ),
			),
			'easyq-user-questions' => array(
				'title'       => __( 'Q&A: Questions of a user', 'easyq' ),
				'description' => __( 'The questions a user asked.', 'easyq' ),
				'content'     => Layouts::user_page( $list ),
			),
			'easyq-user-answers'   => array(
				'title'       => __( 'Q&A: Answers of a user', 'easyq' ),
				'description' => __( 'The answers a user wrote.', 'easyq' ),
				'content'     => Layouts::user_page( $list ),
			),
			'easyq-user-activity'  => array(
				'title'       => __( 'Q&A: Activity of a user', 'easyq' ),
				'description' => __( 'What a user did recently.', 'easyq' ),
				'content'     => Layouts::user_page( $list ),
			),
			'easyq-user-wall'      => array(
				'title'       => __( 'Q&A: Wall of a user', 'easyq' ),
				'description' => __( 'Posts on the wall of a user.', 'easyq' ),
				'content'     => Layouts::user_page( '<!-- wp:easyq/user-wall /-->' ),
			),
			'easyq-messages'       => array(
				'title'       => __( 'Q&A: Private messages', 'easyq' ),
				'description' => __( 'The received or sent private messages of a user.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/messages /-->',
			),
			'easyq-message'        => array(
				'title'       => __( 'Q&A: Private message', 'easyq' ),
				'description' => __( 'The form to write to a user, with the latest messages between both.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/messages /-->',
			),
			'easyq-feedback'       => array(
				'title'       => __( 'Q&A: Feedback', 'easyq' ),
				'description' => __( 'Form to send feedback to the site owner.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/feedback-form /-->',
			),
			'easyq-favorites'      => array(
				'title'       => __( 'Q&A: Favorites', 'easyq' ),
				'description' => __( 'The questions, users, tags and categories a user follows.', 'easyq' ),
				'content'     => Layouts::favorites(),
			),
			'easyq-updates'        => array(
				'title'       => __( 'Q&A: Updates', 'easyq' ),
				'description' => __( 'What happened to the favorites and posts of a user.', 'easyq' ),
				'content'     => Layouts::updates(),
			),
			'easyq-unsubscribe'    => array(
				'title'       => __( 'Q&A: Stop emails', 'easyq' ),
				'description' => __( 'Form to stop the emails about a post, opened from a link in such an email.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/unsubscribe /-->',
			),
			'easyq-account'        => array(
				'title'       => __( 'Q&A: Account', 'easyq' ),
				'description' => __( 'Form for users to edit their Q&A profile.', 'easyq' ),
				'content'     => '<!-- wp:easyq/page-title /-->' . "\n" . '<!-- wp:easyq/account /-->',
			),
		);
	}

	/**
	 * Wraps page content with the theme's header and footer.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Block markup of the page.
	 * @return string
	 */
	private function wrap( string $content ): string {
		$part = static fn ( string $area ): string => '<!-- wp:template-part ' . wp_json_encode(
			array(
				'slug'    => self::template_part( $area ),
				'tagName' => $area,
			)
		) . ' /-->';

		return $part( 'header' ) . '
<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group"><!-- wp:easyq/notices /-->
' . $content . '</main>
<!-- /wp:group -->
' . $part( 'footer' );
	}

	/**
	 * Returns the slug of the theme's template part for an area.
	 *
	 * Themes name their parts as they like, e.g. `site-header`; `theme.json` says which part
	 * belongs to the header or footer area. Without one the slug is the area, as in the default themes.
	 *
	 * @since 1.0.0
	 *
	 * @param string $area `header` or `footer`.
	 * @return string
	 */
	public static function template_part( string $area ): string {
		foreach ( wp_get_theme_data_template_parts() as $slug => $part ) {
			if ( is_array( $part ) && ( $part['area'] ?? null ) === $area ) {
				return (string) $slug;
			}
		}

		return $area;
	}
}
