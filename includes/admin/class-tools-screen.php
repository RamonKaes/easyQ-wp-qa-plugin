<?php
/**
 * Tools screen.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Actor;
use EasyQ\Capabilities;
use EasyQ\Tools\Tools;
use EasyQ\Util\Assets;
use EasyQ\Util\Number;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the maintenance tools, like the database clean-up of the Question2Answer
 * page `admin/stats`.
 *
 * With JavaScript, a tool runs to the end through the REST API with a progress bar.
 * Without it, each click runs one batch and the screen offers to continue.
 *
 * @since 1.0.0
 */
final class Tools_Screen {

	/**
	 * Page slug of the screen.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PAGE = 'easyq-tools';

	/**
	 * Nonce action of the forms.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const NONCE = 'easyq-tools';

	/**
	 * Tools that need the user to confirm, because they cannot be undone.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	private const CONFIRM = array( 'delete_hidden' );

	/**
	 * Where the tool run without JavaScript stopped.
	 *
	 * @since 1.0.0
	 *
	 * @var array{tool: string, step: string, step_number: int, steps: int, after: int, done: int, total: int, complete: bool, run: string}|null
	 */
	private ?array $state = null;

	/**
	 * Whether the last submitted tool needed a confirmation that was missing.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private string $unconfirmed = '';

	/**
	 * Error of the last batch, e.g. while another run goes on.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private string $error = '';

	/**
	 * Hooks the screen into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 15 );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
	}

	/**
	 * Removes the result of a tool from the address once it is shown, as core does.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $args Query arguments to remove.
	 * @return mixed
	 */
	public function removable_query_args( mixed $args ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! is_array( $args ) ) {
			return $args;
		}

		return array_merge( $args, array( 'easyq_done' ) );
	}

	/**
	 * Adds the screen to the easyQ menu.
	 *
	 * @since 1.0.0
	 */
	public function add_menu(): void {
		$hook = add_submenu_page( Dashboard_Screen::PAGE, __( 'Q&A Tools', 'easyq' ), __( 'Tools', 'easyq' ), Capabilities::MANAGE, self::PAGE, array( $this, 'render' ) );
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Loads the script and runs a submitted batch before the screen is shown.
	 *
	 * @since 1.0.0
	 */
	public function load(): void {
		// Help as core's screens give it.
		Help::add( 'tools' );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );

		if ( ! isset( $_POST['easyq_tool'] ) ) {
			return;
		}

		$form = is_string( $_POST['easyq_tool'] ) ? sanitize_key( $_POST['easyq_tool'] ) : '';
		check_admin_referer( self::NONCE, self::nonce_name( $form ) );
		// The address comes from handle().
		$redirect = $this->handle( wp_unslash( $_POST ) );
		if ( null !== $redirect ) {
			wp_safe_redirect( $redirect );
			// Not covered: exit ends the process of the test; the redirect before it is tested.
			exit;
		}
	}

	/**
	 * Loads the script that runs the tools with a progress bar.
	 *
	 * @since 1.0.0
	 */
	public function enqueue(): void {
		$asset = Assets::get( 'tools' );
		wp_enqueue_script(
			'easyq-tools',
			plugins_url( 'build/tools.js', \EasyQ\PLUGIN_FILE ),
			array_values( array_filter( $asset['dependencies'], static fn ( $dependency ): bool => is_string( $dependency ) && '' !== $dependency ) ),
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_set_script_translations( 'easyq-tools', 'easyq' );
	}

	/**
	 * Runs one batch of a submitted tool.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $post Unslashed form data; the nonce has been checked.
	 * @return string|null Address to go to once the tool is complete, or null to show how far it is.
	 */
	public function handle( array $post ): ?string {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			Refusal::stop( __( 'Sorry, you are not allowed to run the tools.', 'easyq' ) );
		}

		$value = static fn ( string $key ): string => isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ? (string) $post[ $key ] : '';
		$tool  = sanitize_key( $value( 'easyq_tool' ) );
		if ( in_array( $tool, self::CONFIRM, true ) && '' === $value( 'confirm' ) ) {
			$this->unconfirmed = $tool;

			return null;
		}

		$state = ( new Tools() )->run(
			Actor::current(),
			$tool,
			sanitize_key( $value( 'step' ) ),
			Number::int_in_range( $value( 'after' ), 0 ) ?? 0,
			Number::int_in_range( $value( 'total' ), 0 ),
			Number::int_in_range( $value( 'done' ), 0 ) ?? 0,
			sanitize_key( $value( 'run' ) )
		);
		if ( $state instanceof \WP_Error ) {
			$this->error = $state->get_error_message();

			return null;
		}
		if ( null !== $state && $state['complete'] ) {
			return add_query_arg(
				array(
					'page'       => self::PAGE,
					'easyq_done' => $tool,
				),
				admin_url( 'admin.php' )
			);
		}

		$this->state = $state;

		return null;
	}

	/**
	 * Renders the screen.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows which tool finished.
		$done   = isset( $_GET['easyq_done'] ) && is_string( $_GET['easyq_done'] ) ? sanitize_key( $_GET['easyq_done'] ) : '';
		$labels = Tools::labels();

		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		if ( isset( $labels[ $done ] ) ) {
			wp_admin_notice(
				/* translators: %s: name of a tool. */
				esc_html( sprintf( __( 'Finished: %s.', 'easyq' ), $labels[ $done ][0] ) ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}
		if ( '' !== $this->error ) {
			wp_admin_notice( esc_html( $this->error ), array( 'type' => 'error' ) );
		}
		printf( '<p>%s</p>', esc_html__( 'These tools recalculate stored values and clean up the database. They can take a while on large sites; keep this page open until they are done.', 'easyq' ) );

		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $labels as $tool => [ $name, $description ] ) {
			$this->render_tool( $tool, $name, $description );
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Renders the form of a tool.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tool        Tool.
	 * @param string $name        Name.
	 * @param string $description Description.
	 */
	private function render_tool( string $tool, string $name, string $description ): void {
		$state   = null !== $this->state && $tool === $this->state['tool'] ? $this->state : null;
		$id      = 'easyq-tool-' . str_replace( '_', '-', $tool );
		$confirm = in_array( $tool, self::CONFIRM, true );

		printf( '<tr><th scope="row" id="%1$s-name">%2$s</th><td>', esc_attr( $id ), esc_html( $name ) );
		printf(
			'<form method="post" action="%1$s" data-easyq-tool="%2$s" aria-labelledby="%3$s-name">',
			esc_url( add_query_arg( 'page', self::PAGE, admin_url( 'admin.php' ) ) ),
			esc_attr( $tool ),
			esc_attr( $id )
		);
		wp_nonce_field( self::NONCE, self::nonce_name( $tool ) );
		printf( '<input type="hidden" name="easyq_tool" value="%s" />', esc_attr( $tool ) );
		printf( '<input type="hidden" name="step" value="%s" />', esc_attr( $state['step'] ?? '' ) );
		printf( '<input type="hidden" name="after" value="%d" />', (int) ( $state['after'] ?? 0 ) );
		// Counted once per step and passed on, with the token of the run.
		printf( '<input type="hidden" name="total" value="%d" />', (int) ( $state['total'] ?? 0 ) );
		printf( '<input type="hidden" name="done" value="%d" />', (int) ( $state['done'] ?? 0 ) );
		printf( '<input type="hidden" name="run" value="%s" />', esc_attr( $state['run'] ?? '' ) );
		printf( '<p class="description" id="%1$s-description">%2$s</p>', esc_attr( $id ), esc_html( $description ) );

		if ( $confirm ) {
			printf(
				'<p class="form-required%4$s"><label for="%1$s-confirm"><input type="checkbox" id="%1$s-confirm" name="confirm" value="1" required%2$s /> %3$s</label></p>',
				esc_attr( $id ),
				$this->unconfirmed === $tool ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id ) . '-error"' : '',
				esc_html__( 'I understand that the posts are deleted for good.', 'easyq' ),
				$this->unconfirmed === $tool ? ' form-invalid' : ''
			);
			if ( $this->unconfirmed === $tool ) {
				printf( '<p class="description" id="%1$s-error"><strong>%2$s</strong></p>', esc_attr( $id ), esc_html__( 'Please confirm first.', 'easyq' ) );
			}
		}

		printf(
			'<p><button type="submit" class="button" aria-describedby="%1$s-description">%2$s</button></p>',
			esc_attr( $id ),
			null === $state ? esc_html__( 'Run', 'easyq' ) : esc_html__( 'Continue', 'easyq' )
		);

		printf(
			'<progress%1$s max="%2$d" value="%3$d" aria-labelledby="%4$s-name"></progress>',
			null === $state ? ' hidden' : '',
			(int) max( 1, (int) ( $state['total'] ?? 0 ) ),
			(int) ( $state['done'] ?? 0 ),
			esc_attr( $id )
		);
		printf(
			'<p data-easyq-status role="status">%s</p>',
			null === $state
				? ''
				: esc_html(
					sprintf(
						/* translators: 1: number of the step, 2: number of steps, 3: items done, 4: items in the step. */
						__( 'Step %1$d of %2$d: %3$s of %4$s done.', 'easyq' ),
						$state['step_number'],
						$state['steps'],
						number_format_i18n( $state['done'] ),
						number_format_i18n( $state['total'] )
					)
				)
		);
		echo '</form></td></tr>';
	}

	/**
	 * Returns the name of the nonce field of a form of the screen: core names a second nonce
	 * field of a screen after its form (`_wpnonce_add-tag`, wp-admin/edit-tags.php), so the
	 * page has no ID twice next to the nonce of the list.
	 *
	 * @since 1.0.2
	 *
	 * @param string $form Action of the form.
	 * @return string
	 */
	public static function nonce_name( string $form ): string {
		return '_wpnonce_easyq-' . str_replace( '_', '-', $form );
	}
}
