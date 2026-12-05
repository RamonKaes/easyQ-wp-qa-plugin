<?php
/**
 * Settings screen.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Capabilities;
use EasyQ\Newsletter\Newsletter;
use EasyQ\Settings\Fields;
use EasyQ\Settings\Options;
use EasyQ\Settings\Registry;
use EasyQ\Users\Levels;
use EasyQ\Users\Permits;
use EasyQ\Util\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the easyQ admin menu and its settings page: one tab per settings section,
 * built with the Settings API and core admin markup.
 *
 * @since 1.0.0
 *
 * @phpstan-import-type Field from Fields
 */
final class Settings_Screen {

	/**
	 * Page slug of the settings screen.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PAGE = 'easyq-settings';

	/**
	 * Transient, per user, with the error of the last newsletter action.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const ERROR_TRANSIENT = 'easyq_newsletter_error_';

	/**
	 * Hooks the screen into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 14 );
		add_action( 'admin_init', array( $this, 'add_fields' ) );
		add_action( 'admin_post_easyq_newsletter', array( $this, 'newsletter_action' ) );
	}

	/**
	 * Adds the settings page to the easyQ menu.
	 *
	 * @since 1.0.0
	 */
	public function add_menu(): void {
		$hook = add_submenu_page( Dashboard_Screen::PAGE, __( 'Q&A Settings', 'easyq' ), __( 'Settings', 'easyq' ), Capabilities::MANAGE, self::PAGE, array( $this, 'render' ) );
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Prepares the settings page while it loads.
	 *
	 * @since 1.0.0
	 */
	public function load(): void {
		// Help as core's screens give it.
		get_current_screen()?->add_help_tab(
			array(
				'id'      => 'easyq-overview',
				'title'   => __( 'Overview', 'easyq' ),
				'content' => '<p>' . esc_html__( 'The settings of the Q&A area, grouped in tabs. Permissions say who may ask, answer, vote and moderate; the other tabs set how the pages look and how easyQ treats spam and data.', 'easyq' ) . '</p>',
			)
		);
		Q2A_Guide::add_help_tab( 'settings-' . $this->current_tab() );
		Help::sidebar();
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Loads the script that disables the points minimum of a permission while it is not needed.
	 *
	 * @since 1.0.0
	 */
	public static function enqueue(): void {
		$asset = Assets::get( 'settings' );
		wp_enqueue_script(
			'easyq-settings',
			plugins_url( 'build/settings.js', \EasyQ\PLUGIN_FILE ),
			array_values( array_filter( $asset['dependencies'], static fn ( $dependency ): bool => is_string( $dependency ) && '' !== $dependency ) ),
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Returns the Settings API page of a section.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section Section name.
	 * @return string
	 */
	public static function page( string $section ): string {
		return self::PAGE . '-' . $section;
	}

	/**
	 * Adds the fields of all sections to the Settings API.
	 *
	 * @since 1.0.0
	 */
	public function add_fields(): void {
		foreach ( array_keys( Fields::tabs() ) as $tab ) {
			$fields = Fields::section( $tab );

			foreach ( Settings_Layout::sections( $tab ) as $index => $section ) {
				$section_id  = Registry::group( $tab ) . '_' . $index;
				$description = $section['description'];
				add_settings_section(
					$section_id,
					$section['title'],
					static function () use ( $description ): void {
						if ( '' !== $description ) {
							printf( '<p>%s</p>', esc_html( $description ) );
						}
					},
					self::page( $tab )
				);

				foreach ( $section['rows'] as $number => $row ) {
					// Fields of the site owner are only shown to the site owner.
					$keys = array_values( array_filter( is_string( $row ) ? array( $row ) : $row['keys'], static fn ( string $key ): bool => isset( $fields[ $key ] ) && Fields::may_change( $fields[ $key ] ) ) );
					if ( array() === $keys ) {
						continue;
					}

					if ( is_string( $row ) && 'role_levels' === $fields[ $row ]['type'] ) {
						// One row per role, as core lists one setting per row.
						foreach ( wp_roles()->get_names() as $role => $role_name ) {
							add_settings_field(
								$row . '-' . $role,
								esc_html( translate_user_role( $role_name ) ),
								array( $this, 'render_role_level' ),
								self::page( $tab ),
								$section_id,
								array(
									'section'   => $tab,
									'key'       => $row,
									'role'      => $role,
									'label_for' => self::id( $tab, $row ) . '-' . $role,
								)
							);
						}
						continue;
					}

					if ( is_string( $row ) ) {
						$args = array(
							'section' => $tab,
							'key'     => $row,
						);
						if ( 'role_levels' !== $fields[ $row ]['type'] ) {
							$args['label_for'] = self::id( $tab, $row );
						}
						add_settings_field( $row, esc_html( $fields[ $row ]['short'] ?? $fields[ $row ]['label'] ), array( $this, 'render_field' ), self::page( $tab ), $section_id, $args );
						continue;
					}

					add_settings_field(
						'easyq-row-' . $index . '-' . $number,
						esc_html( $row['title'] ),
						array( $this, 'render_row' ),
						self::page( $tab ),
						$section_id,
						array(
							'section' => $tab,
							'title'   => $row['title'],
							'keys'    => $keys,
						)
					);
				}
			}
		}
	}

	/**
	 * Renders the settings page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		$tab = $this->current_tab();

		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		settings_errors();

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Settings sections', 'easyq' ) . '">';
		foreach ( Fields::tabs() as $section => $title ) {
			$url = add_query_arg(
				array(
					'page' => self::PAGE,
					'tab'  => $section,
				),
				admin_url( 'admin.php' )
			);
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( $url ),
				$section === $tab ? ' nav-tab-active' : '',
				$section === $tab ? ' aria-current="page"' : '',
				esc_html( $title )
			);
		}
		echo '</nav>';

		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( Registry::group( $tab ) );
		// The values as loaded, so that saving keeps what another screen changed meanwhile.
		foreach ( array_keys( Fields::section( $tab ) ) as $key ) {
			printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( Options::option_name( $tab ) . '[' . Fields::LOADED . '][' . $key . ']' ), esc_attr( Fields::fingerprint( Options::get( $tab, $key ) ) ) );
		}
		do_settings_sections( self::page( $tab ) );
		submit_button();
		echo '</form>';
		if ( 'newsletter' === $tab ) {
			$this->render_newsletter_actions();
		}
		echo '</div>';
	}

	/**
	 * Renders the progress of the newsletter and the buttons to send it, as Q2A's mailing page.
	 *
	 * @since 1.0.0
	 */
	private function render_newsletter_actions(): void {
		$progress = Newsletter::progress();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which of the known results to show.
		$result  = isset( $_GET['easyq_newsletter'] ) && is_string( $_GET['easyq_newsletter'] ) ? sanitize_key( $_GET['easyq_newsletter'] ) : '';
		$stored  = get_transient( self::ERROR_TRANSIENT . get_current_user_id() );
		$message = match ( $result ) {
			'started'   => __( 'The newsletter is being sent.', 'easyq' ),
			'cancelled' => __( 'Sending was cancelled.', 'easyq' ),
			'tested'    => __( 'The test email was sent to you.', 'easyq' ),
			'error'     => is_string( $stored ) ? $stored : '',
			default     => '',
		};
		delete_transient( self::ERROR_TRANSIENT . get_current_user_id() );

		echo '<h2>' . esc_html__( 'Send the newsletter', 'easyq' ) . '</h2>';
		if ( '' !== $message ) {
			wp_admin_notice(
				$message,
				array(
					'type'        => 'error' === $result ? 'error' : 'success',
					'dismissible' => true,
				)
			);
		}
		echo '<p>' . esc_html(
			$progress['running']
				/* translators: 1: users handled, 2: all users who get it. */
				? sprintf( _n( 'Sending: %1$s of %2$s user.', 'Sending: %1$s of %2$s users.', $progress['total'], 'easyq' ), number_format_i18n( $progress['done'] ), number_format_i18n( $progress['total'] ) )
				: __( 'The newsletter goes to the users who subscribed on their account page and confirmed it by email.', 'easyq' )
		) . '</p>';

		// One form whose buttons say what to do, as the buttons of core's forms do, so it needs no
		// style of its own and no field repeats its ID.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p class="submit">';
		echo '<input type="hidden" name="action" value="easyq_newsletter" />';
		wp_nonce_field( 'easyq_newsletter' );
		// Secondary buttons: the primary button of the tab is the one that saves (one per screen).
		$button = static function ( string $action, string $label ): void {
			printf( '<button type="submit" name="do" value="%1$s" class="button">%2$s</button> ', esc_attr( $action ), esc_html( $label ) );
		};
		$button( 'test', __( 'Send a Test to Me', 'easyq' ) );
		if ( $progress['running'] ) {
			$button( 'cancel', __( 'Cancel Sending', 'easyq' ) );
		} else {
			$button( 'start', __( 'Start Sending', 'easyq' ) );
		}
		echo '</p></form>';
	}

	/**
	 * Handles the buttons of the newsletter through the REST API, and returns to the tab.
	 *
	 * @since 1.0.0
	 */
	public function newsletter_action(): void {
		check_admin_referer( 'easyq_newsletter' );
		$action = isset( $_POST['do'] ) && is_string( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

		// Starting and cancelling change whether it runs; a test has a route of its own.
		$request = new \WP_REST_Request( 'test' === $action ? 'POST' : 'PATCH', '/easyq/v1/newsletter' . ( 'test' === $action ? '/test' : '' ) );
		if ( 'test' !== $action ) {
			$request->set_param( 'running', 'start' === $action );
		}
		$response = rest_do_request( $request );
		$error    = $response->as_error();
		if ( null !== $error ) {
			// The text of an error stays on the server; the address only says that there is one.
			set_transient( self::ERROR_TRANSIENT . get_current_user_id(), $error->get_error_message(), MINUTE_IN_SECONDS );
		}
		$result = null !== $error ? 'error' : match ( $action ) {
			'start'  => 'started',
			'cancel' => 'cancelled',
			default  => 'tested',
		};

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => self::PAGE,
					'tab'              => 'newsletter',
					'easyq_newsletter' => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the control of a field.
	 *
	 * @since 1.0.0
	 *
	 * @param array{section: string, key: string, defaults?: bool} $args Section and setting name; `defaults` shows the default value instead of the stored one.
	 */
	public function render_field( array $args ): void {
		$section = $args['section'];
		$key     = $args['key'];
		$field   = Fields::section( $section )[ $key ] ?? null;
		// Not reachable: settings fields are registered only for keys of their section.
		if ( null === $field ) {
			return;
		}

		$description = $field['description'] ?? '';
		$this->render_control( $section, $key, ! empty( $args['defaults'] ), '' === $description ? '' : self::id( $section, $key ) . '-description' );
		if ( '' !== $description ) {
			printf( '<p class="description" id="%1$s">%2$s</p>', esc_attr( self::id( $section, $key ) . '-description' ), esc_html( $description ) );
		}
	}

	/**
	 * Renders several related settings in one row, as core does under Settings →
	 * Discussion: each control with its text after it.
	 *
	 * A description that several settings share is shown once.
	 *
	 * @since 1.0.0
	 *
	 * @param array{section: string, title: string, keys: string[], defaults?: bool} $args Section, row title and settings; `defaults` shows the default values.
	 */
	public function render_row( array $args ): void {
		$defaults = ! empty( $args['defaults'] );
		$section  = $args['section'];
		$fields   = Fields::section( $section );
		$keys     = array_values( array_filter( $args['keys'], static fn ( string $key ): bool => isset( $fields[ $key ] ) ) );

		// Descriptions follow the controls of the row, each once.
		$descriptions = array();
		foreach ( $keys as $key ) {
			$description = $fields[ $key ]['description'] ?? '';
			if ( '' !== $description && ! isset( $descriptions[ $description ] ) ) {
				$descriptions[ $description ] = self::id( $section, $key ) . '-description';
			}
		}

		printf( '<fieldset><legend class="screen-reader-text"><span>%s</span></legend>', esc_html( $args['title'] ) );
		foreach ( $keys as $position => $key ) {
			$field     = $fields[ $key ];
			$id        = self::id( $section, $key );
			$label     = $field['short'] ?? $field['label'];
			$described = $descriptions[ $field['description'] ?? '' ] ?? '';

			if ( $position > 0 ) {
				echo '<br />';
			}
			// The control comes first, so that the controls of a row line up.
			if ( 'bool' === $field['type'] ) {
				printf( '<label for="%s">', esc_attr( $id ) );
				$this->render_control( $section, $key, $defaults, $described );
				echo ' ' . esc_html( $label ) . '</label>';
			} else {
				$this->render_control( $section, $key, $defaults, $described );
				printf( ' <label for="%1$s">%2$s</label>', esc_attr( $id ), esc_html( $label ) );
			}
		}
		foreach ( $descriptions as $description => $description_id ) {
			printf( '<p class="description" id="%1$s">%2$s</p>', esc_attr( $description_id ), esc_html( $description ) );
		}
		echo '</fieldset>';
	}

	/**
	 * Renders the control of a setting, without its description.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section   Section name.
	 * @param string $key       Setting name.
	 * @param bool   $defaults  Whether to show the default value instead of the stored one.
	 * @param string $described ID of the element that describes the control; empty for none.
	 */
	private function render_control( string $section, string $key, bool $defaults, string $described ): void {
		$fields = Fields::section( $section );
		$field  = $fields[ $key ] ?? null;
		// Not reachable: both callers pass a key of the section.
		if ( null === $field ) {
			return;
		}

		$value     = $defaults ? ( Options::defaults()[ $section ][ $key ] ?? null ) : Options::get( $section, $key );
		$id        = self::id( $section, $key );
		$name      = Options::option_name( $section ) . '[' . $key . ']';
		$described = '' === $described ? '' : ' aria-describedby="' . esc_attr( $described ) . '"';

		switch ( $field['type'] ) {
			case 'bool':
				// The hidden field submits "off" for an unchecked box.
				printf(
					'<input type="hidden" name="%1$s" value="0" /><input type="checkbox" id="%2$s" name="%1$s" value="1"%3$s%4$s />',
					esc_attr( $name ),
					esc_attr( $id ),
					checked( (bool) $value, true, false ),
					$described // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				);
				break;

			case 'int':
				printf(
					'<input type="number" class="small-text" id="%1$s" name="%2$s" value="%3$s" min="%4$s"%5$s%6$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_numeric( $value ) ? (string) (int) $value : '' ),
					esc_attr( (string) ( $field['min'] ?? 0 ) ),
					isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '',
					$described // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				);
				break;

			case 'choice':
				$points = isset( $fields[ $key . '_points' ] ) ? $key . '_points' : null;
				// Permissions get one width, so that their points line up.
				$this->render_select( $id, $name, $field['choices'] ?? array(), $value, $described, 'permissions' === $section ? 'regular-text' : '', null === $points ? null : self::id( $section, $points ) );
				if ( null !== $points ) {
					$this->render_points( $section, $points, $defaults );
				}
				break;

			case 'email':
				printf(
					'<input type="email" class="regular-text ltr" id="%1$s" name="%2$s" value="%3$s"%4$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_string( $value ) ? $value : '' ),
					$described // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				);
				break;

			case 'lines':
			case 'html':
				printf(
					'<textarea class="large-text" rows="4" id="%1$s" name="%2$s"%3$s>%4$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					$described, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
					esc_textarea( is_string( $value ) ? $value : '' )
				);
				break;

			default:
				printf(
					'<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s"%4$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_scalar( $value ) ? (string) $value : '' ),
					$described // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				);
		}
	}

	/**
	 * Renders a select box.
	 *
	 * @since 1.0.0
	 *
	 * @param string                    $id        Element ID.
	 * @param string                    $name      Field name.
	 * @param array<int|string, string> $choices   Values with their names.
	 * @param mixed                     $value     Current value.
	 * @param string                    $described Escaped aria-describedby attribute, or an empty string.
	 * @param string                    $css_class Class of the box, e.g. `regular-text` for the core width; empty for none.
	 * @param string|null               $points    ID of the points minimum that only choices with points need, or null.
	 */
	private function render_select( string $id, string $name, array $choices, mixed $value, string $described = '', string $css_class = '', ?string $points = null ): void {
		printf(
			'<select id="%1$s" name="%2$s"%3$s%4$s%5$s>',
			esc_attr( $id ),
			esc_attr( $name ),
			'' === $css_class ? '' : ' class="' . esc_attr( $css_class ) . '"',
			null === $points ? '' : ' data-easyq-points="' . esc_attr( $points ) . '"',
			$described // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
		);
		foreach ( $choices as $choice => $label ) {
			printf(
				'<option value="%1$s"%2$s%3$s>%4$s</option>',
				esc_attr( (string) $choice ),
				null !== $points && is_int( $choice ) && Permits::uses_points( $choice ) ? ' data-points' : '',
				selected( is_scalar( $value ) && (string) $choice === (string) $value, true, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Renders the points minimum of a permission.
	 *
	 * The script of the screen disables it while the chosen threshold needs no points;
	 * a disabled field is not sent, so its stored value stays.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section  Section name.
	 * @param string $key      Setting name of the points minimum.
	 * @param bool   $defaults Whether to show the default value instead of the stored one.
	 */
	private function render_points( string $section, string $key, bool $defaults = false ): void {
		$id    = self::id( $section, $key );
		$value = $defaults ? ( Options::defaults()[ $section ][ $key ] ?? 0 ) : Options::get_int( $section, $key );

		printf(
			' <label for="%1$s">%2$s</label> <input type="number" class="small-text" id="%1$s" name="%3$s" value="%4$s" min="0" />',
			esc_attr( $id ),
			esc_html__( 'Points needed', 'easyq' ),
			esc_attr( Options::option_name( $section ) . '[' . $key . ']' ),
			esc_attr( is_numeric( $value ) ? (string) (int) $value : '0' )
		);
	}

	/**
	 * Renders the Q&A level of one role.
	 *
	 * @since 1.0.0
	 *
	 * @param array{section: string, key: string, role: string} $args Section, setting name and role.
	 */
	public function render_role_level( array $args ): void {
		$levels = Options::get( $args['section'], $args['key'] );
		$id     = self::id( $args['section'], $args['key'] ) . '-' . $args['role'];

		$this->render_select(
			$id,
			Options::option_name( $args['section'] ) . '[' . $args['key'] . '][' . $args['role'] . ']',
			Fields::role_level_choices(),
			is_array( $levels ) ? ( $levels[ $args['role'] ] ?? Levels::BASIC ) : Levels::BASIC,
			'',
			'regular-text'
		);
	}

	/**
	 * Returns the element ID of a field.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section Section name.
	 * @param string $key     Setting name.
	 * @return string
	 */
	private static function id( string $section, string $key ): string {
		return 'easyq-' . $section . '-' . str_replace( '_', '-', $key );
	}

	/**
	 * Returns the tab to show.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects the tab to show; nothing is changed.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';

		return isset( Fields::tabs()[ $tab ] ) ? $tab : 'general';
	}
}
