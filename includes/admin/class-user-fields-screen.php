<?php
/**
 * User fields screen.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Admin;

use EasyQ\Capabilities;
use EasyQ\REST\User_Fields_Controller;
use EasyQ\Services;
use EasyQ\Users\Permits;
use EasyQ\Users\User_Field;
use EasyQ\Users\User_Fields;
use EasyQ\Util\Number;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Adds, changes, orders and deletes the profile fields, like the Question2Answer
 * page `admin/userfields`, laid out like the core category screen.
 *
 * @since 1.0.0
 */
final class User_Fields_Screen {

	/**
	 * The list table, built when the screen loads, as `wp-admin/edit.php` builds its own, so
	 * that Screen Options can offer its columns.
	 *
	 * @since 1.0.0
	 *
	 * @var User_Fields_List_Table|null
	 */
	private ?User_Fields_List_Table $table = null;

	/**
	 * Page slug of the screen.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const PAGE = 'easyq-user-fields';

	/**
	 * Nonce action of the forms.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const NONCE = 'easyq-user-fields';

	/**
	 * Errors of the last submitted form, keyed by field.
	 *
	 * @since 1.0.0
	 *
	 * @var WP_Error|null
	 */
	private ?WP_Error $errors = null;

	/**
	 * Values of the last submitted form, shown again with its errors.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, string>
	 */
	private array $input = array();

	/**
	 * IDs of the fields chosen for the bulk action Delete, or null when none were chosen.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, int>|null
	 */
	private ?array $bulk = null;

	/**
	 * Hooks the screen into WordPress.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 13 );
	}

	/**
	 * Adds the screen to the easyQ menu.
	 *
	 * @since 1.0.0
	 */
	public function add_menu(): void {
		$hook = add_submenu_page( Dashboard_Screen::PAGE, __( 'User Fields', 'easyq' ), __( 'User Fields', 'easyq' ), Capabilities::MANAGE, self::PAGE, array( $this, 'render' ) );
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Returns the address of the screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, int|string> $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Returns the address of the page that edits a field.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Field ID.
	 * @return string
	 */
	public static function edit_url( int $id ): string {
		return self::url(
			array(
				'action' => 'edit',
				'field'  => $id,
			)
		);
	}

	/**
	 * Handles a submitted form before the screen is shown; redirects after a change.
	 *
	 * @since 1.0.0
	 */
	public function load(): void {
		// Help as core's screens give it.
		Help::add( 'user-fields' );
		$this->table = new User_Fields_List_Table();
		get_current_screen()?->set_screen_reader_content(
			array(
				'heading_views'      => __( 'Filter user fields list', 'easyq' ),
				'heading_pagination' => __( 'User fields list navigation', 'easyq' ),
				'heading_list'       => __( 'User fields list', 'easyq' ),
			)
		);

		// The bulk action of the list, with the nonce core's list tables print (`WP_List_Table::display_tablenav()`).
		if ( 'delete' === $this->table->current_action() && isset( $_POST['fields'] ) ) {
			check_admin_referer( 'bulk-easyq-user-fields' );
			$this->choose( wp_unslash( $_POST['fields'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read as IDs in choose().

			return;
		}

		if ( ! isset( $_POST['easyq_action'] ) ) {
			return;
		}

		$form = is_string( $_POST['easyq_action'] ) ? sanitize_key( $_POST['easyq_action'] ) : '';
		check_admin_referer( self::NONCE, self::nonce_name( $form ) );

		$redirect = $this->handle( wp_unslash( $_POST ) );
		if ( null !== $redirect ) {
			wp_safe_redirect( $redirect );
			// Not covered: exit ends the process of the test; the redirect before it is tested.
			exit;
		}
	}

	/**
	 * Takes the fields chosen in the list for the bulk action Delete; the screen then asks to
	 * confirm, as deleting one field does.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $ids Field IDs from the form; the nonce has been checked.
	 */
	public function choose( mixed $ids ): void {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			Refusal::stop( __( 'Sorry, you are not allowed to manage the user fields.', 'easyq' ) );
		}

		$this->bulk = self::ids( $ids );
	}

	/**
	 * Carries out a submitted form.
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $post Unslashed form data; the nonce has been checked.
	 * @return string|null Address to go to after a change, or null to show the form again with its errors.
	 */
	public function handle( array $post ): ?string {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			Refusal::stop( __( 'Sorry, you are not allowed to manage the user fields.', 'easyq' ) );
		}

		foreach ( array( 'easyq_action', 'field', 'name', 'label', 'type', 'permit', 'position', 'on_register', 'confirm' ) as $key ) {
			$this->input[ $key ] = isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ? (string) $post[ $key ] : '';
		}

		$fields   = Services::user_fields();
		$label    = sanitize_text_field( $this->input['label'] );
		$flags    = User_Fields_Controller::flags( $this->input['type'], '' !== $this->input['on_register'] );
		$permit   = User_Fields_Controller::permit( is_numeric( $this->input['permit'] ) ? (int) $this->input['permit'] : null );
		$field    = $fields->find( (int) $this->input['field'] );
		$position = is_numeric( $this->input['position'] ) ? max( 1, (int) $this->input['position'] ) : null;

		switch ( $this->input['easyq_action'] ) {
			case 'add':
				$result = $fields->create( sanitize_key( $this->input['name'] ), $label, $flags, $permit );
				if ( is_int( $result ) ) {
					return self::url( array( 'message' => 'added' ) );
				}
				break;

			case 'save':
				if ( null === $field ) {
					return self::url( array( 'message' => 'missing' ) );
				}

				$result = $fields->update( $field->id, $label, $flags, $permit );
				if ( true === $result ) {
					if ( null !== $position ) {
						$fields->move( $field->id, $position );
					}

					return add_query_arg( 'message', 'saved', self::edit_url( $field->id ) );
				}
				break;

			case 'delete':
				// The values of every user go with the field: as Question2Answer, only after a check box.
				if ( null === $field ) {
					return self::url( array( 'message' => 'missing' ) );
				}
				if ( '' !== $this->input['confirm'] ) {
					$fields->delete( $field->id );

					return self::url( array( 'message' => 'deleted' ) );
				}

				$result = new WP_Error( 'confirm', __( 'Please confirm first.', 'easyq' ) );
				break;

			case 'bulk_delete':
				// Fields deleted in the meantime are neither asked for nor counted, as a single field that
				// is gone (`missing`); the categories screen lists only the categories that still exist.
				$this->bulk = array_values( array_filter( self::ids( $post['fields'] ?? array() ), static fn ( int $id ): bool => null !== $fields->find( $id ) ) );
				if ( array() === $this->bulk ) {
					return self::url( array( 'message' => 'missing' ) );
				}
				if ( '' !== $this->input['confirm'] ) {
					foreach ( $this->bulk as $field_id ) {
						$fields->delete( $field_id );
					}

					return self::url( array( 'message' => 'bulk_deleted' ) );
				}

				$result = new WP_Error( 'confirm', __( 'Please confirm first.', 'easyq' ) );
				break;

			default:
				$result = new WP_Error( 'action', __( 'Unknown action.', 'easyq' ) );
		}

		$this->errors = $result instanceof WP_Error ? $result : null;

		return null;
	}

	/**
	 * Renders the screen.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only selects what to show; changes are posted with a nonce.
		$action  = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		$id      = isset( $_GET['field'] ) && is_string( $_GET['field'] ) ? Number::id( sanitize_text_field( wp_unslash( $_GET['field'] ) ) ) : 0;
		$message = isset( $_GET['message'] ) && is_string( $_GET['message'] ) ? sanitize_key( $_GET['message'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$field = Services::user_fields()->find( $id );

		echo '<div class="wrap">';
		if ( null !== $this->bulk && array() !== $this->bulk ) {
			$this->render_bulk_delete( $this->bulk );
		} elseif ( 'edit' === $action && null !== $field ) {
			$this->render_edit( $field, $message );
		} else {
			$this->render_list( $message );
		}
		echo '</div>';
	}

	/**
	 * Renders the list with the form to add a field.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message Message key from the last change.
	 */
	private function render_list( string $message ): void {
		$adding = 'add' === ( $this->input['easyq_action'] ?? '' );

		$table = $this->table ?? new User_Fields_List_Table();
		$table->prepare_items();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only filters the list, as core's search of terms.
		$search = isset( $_REQUEST['s'] ) && is_string( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : '';

		// As wp-admin/edit-tags.php: the title inline, the search terms, the end of the header for the notices of common.js.
		printf( '<h1 class="wp-heading-inline">%s</h1>', esc_html__( 'User Fields', 'easyq' ) );
		if ( '' !== $search ) {
			/* translators: %s: Search query. */
			printf( '<span class="subtitle">' . esc_html__( 'Search results for: %s', 'easyq' ) . '</span>', '<strong>' . esc_html( $search ) . '</strong>' );
		}
		echo '<hr class="wp-header-end" />';
		$this->render_notices( $message );
		printf( '<p>%s</p>', esc_html__( 'Users fill in these fields in their profile. Name, email address, website and biography come from the WordPress profile.', 'easyq' ) );

		echo '<form class="search-form wp-clearfix" method="get">';
		printf( '<input type="hidden" name="page" value="%s" />', esc_attr( self::PAGE ) );
		$table->search_box( __( 'Search User Fields', 'easyq' ), 'easyq-user-field' );
		echo '</form>';

		echo '<div id="col-container" class="wp-clearfix"><div id="col-left"><div class="col-wrap"><div class="form-wrap">';
		printf( '<h2>%s</h2>', esc_html__( 'Add User Field', 'easyq' ) );
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE, self::nonce_name( 'add' ) );
		echo '<input type="hidden" name="easyq_action" value="add" />';

		printf( '<div class="%s">', esc_attr( $this->field_classes( 'label', true ) ) );
		$this->render_label( 'label', __( 'Label', 'easyq' ) );
		$this->render_text( 'label', $adding ? $this->input['label'] : '', true );
		printf( '</div><div class="%s">', esc_attr( $this->field_classes( 'name' ) ) );
		$this->render_label( 'name', __( 'Name', 'easyq' ) );
		$this->render_text( 'name', $adding ? $this->input['name'] : '', false, __( 'Lowercase letters, digits, hyphens and underscores; derived from the label if left empty. It cannot change later.', 'easyq' ) );
		echo '</div><div class="form-field">';
		$this->render_label( 'type', __( 'Type', 'easyq' ) );
		$this->render_select( 'type', User_Fields_List_Table::type_labels(), $adding ? $this->input['type'] : 'text' );
		printf( '</div><div class="%s">', esc_attr( $this->field_classes( 'permit' ) ) );
		$this->render_label( 'permit', __( 'Visible to', 'easyq' ) );
		$this->render_select( 'permit', User_Fields::permit_choices(), $adding ? $this->input['permit'] : (string) Permits::ALL );
		echo '</div><div class="form-field">';
		$this->render_checkbox( $adding && '' !== $this->input['on_register'] );
		echo '</div>';
		submit_button( __( 'Add User Field', 'easyq' ) );
		echo '</form></div></div></div>';

		echo '<div id="col-right"><div class="col-wrap">';
		printf( '<form id="posts-filter" method="post" action="%s">', esc_url( self::url( '' === $search ? array() : array( 's' => $search ) ) ) );
		$table->display();
		echo '</form>';
		echo '</div></div></div>';
	}

	/**
	 * Renders the page that deletes the fields chosen in the list: it names them and asks to
	 * confirm, as `wp-admin/users.php` names the users it deletes.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, int> $ids IDs of the chosen fields.
	 */
	private function render_bulk_delete( array $ids ): void {
		$fields = Services::user_fields();
		$chosen = array_values( array_filter( array_map( array( $fields, 'find' ), $ids ) ) );

		printf( '<h1>%s</h1>', esc_html__( 'Delete User Fields', 'easyq' ) );
		// Chosen fields that were all deleted in the meantime leave nothing to confirm.
		$this->render_notices( array() === $chosen ? 'missing' : '' );
		if ( array() === $chosen ) {
			printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( self::url() ), esc_html__( 'Cancel', 'easyq' ) );
			return;
		}
		printf( '<p>%s</p>', esc_html( _n( 'You have chosen this field for deletion:', 'You have chosen these fields for deletion:', count( $chosen ), 'easyq' ) ) );

		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE, self::nonce_name( 'bulk_delete' ) );
		echo '<input type="hidden" name="easyq_action" value="bulk_delete" />';
		echo '<ul>';
		foreach ( $chosen as $field ) {
			printf( '<li><input type="hidden" name="fields[]" value="%1$d" />%2$s</li>', (int) $field->id, esc_html( $field->display_label() ) );
		}
		echo '</ul>';
		printf( '<p>%s</p>', esc_html( _n( 'Deleting the field also deletes what users entered in it.', 'Deleting the fields also deletes what users entered in them.', count( $chosen ), 'easyq' ) ) );
		$this->render_confirm( _n( 'I understand that the field and its values are deleted for good.', 'I understand that the fields and their values are deleted for good.', count( $chosen ), 'easyq' ) );
		echo '<p class="submit">';
		// As wp-admin/users.php confirms the deletion of users.
		submit_button( __( 'Confirm Deletion', 'easyq' ), 'primary', 'easyq-delete', false );
		printf( ' <a class="button" href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Cancel', 'easyq' ) );
		echo '</p></form>';
	}

	/**
	 * Renders the form to edit a field, and the form to delete it.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $field   Field.
	 * @param string     $message Message key from the last change.
	 */
	private function render_edit( User_Field $field, string $message ): void {
		$saving = 'save' === ( $this->input['easyq_action'] ?? '' );

		printf( '<h1>%s</h1>', esc_html__( 'Edit User Field', 'easyq' ) );
		$this->render_notices( $message );
		printf( '<p><a href="%s">%s</a></p>', esc_url( self::url() ), esc_html__( '← Back to User Fields', 'easyq' ) );

		echo '<form method="post" action="' . esc_url( self::edit_url( $field->id ) ) . '">';
		wp_nonce_field( self::NONCE, self::nonce_name( 'save' ) );
		echo '<input type="hidden" name="easyq_action" value="save" />';
		printf( '<input type="hidden" name="field" value="%d" />', (int) $field->id );
		echo '<table class="form-table" role="presentation"><tbody>';

		printf( '<tr class="%s"><th scope="row">', esc_attr( $this->field_classes( 'label', true ) ) );
		$this->render_label( 'label', __( 'Label', 'easyq' ) );
		echo '</th><td>';
		$this->render_text( 'label', $saving ? $this->input['label'] : $field->display_label(), true );
		echo '</td></tr>';

		printf( '<tr><th scope="row">%1$s</th><td><code>%2$s</code></td></tr>', esc_html__( 'Name', 'easyq' ), esc_html( $field->name ) );

		echo '<tr><th scope="row">';
		$this->render_label( 'type', __( 'Type', 'easyq' ) );
		echo '</th><td>';
		$this->render_select( 'type', User_Fields_List_Table::type_labels(), $saving ? $this->input['type'] : User_Fields_Controller::type( $field ) );
		printf( '</td></tr><tr class="%s"><th scope="row">', esc_attr( $this->field_classes( 'permit' ) ) );
		$this->render_label( 'permit', __( 'Visible to', 'easyq' ) );
		echo '</th><td>';
		$this->render_select( 'permit', User_Fields::permit_choices(), $saving ? $this->input['permit'] : (string) ( $field->permit ?? Permits::ALL ) );
		echo '</td></tr><tr><th scope="row">';
		$this->render_label( 'position', __( 'Position', 'easyq' ) );
		echo '</th><td>';
		$this->render_select( 'position', $this->position_choices( $field ), (string) $field->position );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Registration form', 'easyq' ) . '</th><td>';
		$this->render_checkbox( $saving ? '' !== $this->input['on_register'] : $field->on_register() );
		echo '</td></tr></tbody></table>';
		submit_button( __( 'Update', 'easyq' ) );
		echo '</form>';

		printf( '<h2>%s</h2>', esc_html__( 'Delete User Field', 'easyq' ) );
		printf( '<p>%s</p>', esc_html__( 'Deleting the field also deletes what users entered in it.', 'easyq' ) );
		echo '<form method="post" action="' . esc_url( self::edit_url( $field->id ) ) . '">';
		wp_nonce_field( self::NONCE, self::nonce_name( 'delete' ) );
		echo '<input type="hidden" name="easyq_action" value="delete" />';
		printf( '<input type="hidden" name="field" value="%d" />', (int) $field->id );
		$this->render_confirm( __( 'I understand that the field and its values are deleted for good.', 'easyq' ) );
		// A name of its own: the edit form above has the button `submit`, and an ID must not repeat.
		submit_button( __( 'Delete User Field', 'easyq' ), 'delete', 'easyq-delete', false );
		echo '</form>';
	}

	/**
	 * Renders the check box that confirms a deletion, with its error.
	 *
	 * @since 1.0.0
	 *
	 * @param string $label Label.
	 */
	private function render_confirm( string $label ): void {
		$message = $this->error( 'confirm' );
		printf(
			'<p><label for="easyq-user-field-confirm"><input type="checkbox" id="easyq-user-field-confirm" name="confirm" value="1" required%1$s /> %2$s</label></p>',
			'' === $message ? '' : ' aria-invalid="true" aria-describedby="easyq-user-field-confirm-error"',
			esc_html( $label )
		);
		if ( '' !== $message ) {
			printf( '<p class="description" id="easyq-user-field-confirm-error"><strong>%s</strong></p>', esc_html( $message ) );
		}
	}

	/**
	 * Returns the positions a field can take: first, or after one of the others.
	 *
	 * @since 1.0.0
	 *
	 * @param User_Field $field Field.
	 * @return array<int, string>
	 */
	private function position_choices( User_Field $field ): array {
		$choices = array( 1 => __( 'First', 'easyq' ) );
		$others  = array_values( array_filter( Services::user_fields()->all(), static fn ( User_Field $other ): bool => $other->id !== $field->id ) );
		foreach ( $others as $index => $other ) {
			/* translators: %s: name of the item it comes after, e.g. a category or a field. */
			$choices[ $index + 2 ] = sprintf( __( 'After “%s”', 'easyq' ), $other->display_label() );
		}

		return $choices;
	}

	/**
	 * Renders the message of the last change and the errors of the submitted form.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message Message key from the last change.
	 */
	private function render_notices( string $message ): void {
		$text = match ( $message ) {
			'added'   => __( 'User field added.', 'easyq' ),
			'saved'   => __( 'User field saved.', 'easyq' ),
			'deleted' => __( 'User field deleted.', 'easyq' ),
			// As wp-admin/edit-tags.php reports the bulk action Delete.
			'bulk_deleted' => __( 'User fields deleted.', 'easyq' ),
			'missing' => __( 'The field does not exist.', 'easyq' ),
			default   => '',
		};
		if ( '' !== $text ) {
			wp_admin_notice(
				esc_html( $text ),
				array(
					'type'        => 'missing' === $message ? 'error' : 'success',
					'dismissible' => true,
				)
			);
		}

		if ( null !== $this->errors && $this->errors->has_errors() ) {
			wp_admin_notice( esc_html__( 'The field could not be saved. Please correct the marked fields.', 'easyq' ), array( 'type' => 'error' ) );
		}
	}

	/**
	 * Renders the label of a field.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field Field name.
	 * @param string $label Label.
	 */
	private function render_label( string $field, string $label ): void {
		printf( '<label for="easyq-user-field-%s">%s</label>', esc_attr( $field ), esc_html( $label ) );
	}

	/**
	 * Renders a text input with its error and description.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field       Field name.
	 * @param string $value       Value.
	 * @param bool   $required    Whether the field is required.
	 * @param string $description Description.
	 */
	private function render_text( string $field, string $value, bool $required, string $description = '' ): void {
		$id      = 'easyq-user-field-' . $field;
		$message = $this->error( $field );
		$ids     = array_filter( array( '' === $message ? '' : $id . '-error', '' === $description ? '' : $id . '-description' ) );

		printf(
			'<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s" maxlength="%4$d"%5$s%6$s%7$s />',
			esc_attr( $id ),
			esc_attr( $field ),
			esc_attr( $value ),
			(int) User_Fields::MAX_NAME_LENGTH,
			$required ? ' aria-required="true"' : '',
			'' === $message ? '' : ' aria-invalid="true"',
			array() === $ids ? '' : ' aria-describedby="' . esc_attr( implode( ' ', $ids ) ) . '"'
		);
		if ( '' !== $message ) {
			printf( '<p class="description" id="%1$s-error"><strong>%2$s</strong></p>', esc_attr( $id ), esc_html( $message ) );
		}
		if ( '' !== $description ) {
			printf( '<p id="%1$s-description">%2$s</p>', esc_attr( $id ), esc_html( $description ) );
		}
	}

	/**
	 * Renders a selection.
	 *
	 * @since 1.0.0
	 *
	 * @param string                    $field    Field name.
	 * @param array<int|string, string> $choices  Values with their names.
	 * @param string                    $selected Selected value.
	 */
	private function render_select( string $field, array $choices, string $selected ): void {
		$message = $this->error( $field );

		printf(
			'<select id="easyq-user-field-%1$s" name="%1$s"%2$s>',
			esc_attr( $field ),
			'' === $message ? '' : ' aria-invalid="true" aria-describedby="easyq-user-field-' . esc_attr( $field ) . '-error"'
		);
		foreach ( $choices as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $value ), selected( $selected, (string) $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		if ( '' !== $message ) {
			printf( '<p class="description" id="easyq-user-field-%1$s-error"><strong>%2$s</strong></p>', esc_attr( $field ), esc_html( $message ) );
		}
	}

	/**
	 * Renders the checkbox that puts the field on the registration form.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $checked Whether the box is checked.
	 */
	private function render_checkbox( bool $checked ): void {
		printf(
			'<label for="easyq-user-field-on-register"><input type="checkbox" id="easyq-user-field-on-register" name="on_register" value="1"%1$s /> %2$s</label>',
			checked( $checked, true, false ),
			esc_html__( 'Show on the registration form', 'easyq' )
		);
	}

	/**
	 * Returns the classes of the row of a field, with `form-invalid` after an error, as core
	 * marks a field it refused (`wp-admin/css/forms.css`).
	 *
	 * @since 1.0.0
	 *
	 * @param string $field    Field name.
	 * @param bool   $required Whether the field is required.
	 * @return string
	 */
	private function field_classes( string $field, bool $required = false ): string {
		return 'form-field' . ( $required ? ' form-required' : '' ) . ( '' === $this->error( $field ) ? '' : ' form-invalid' );
	}

	/**
	 * Returns the error message of a field from the last submitted form.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field Field name.
	 * @return string Empty if the field has no error.
	 */
	private function error( string $field ): string {
		return null === $this->errors ? '' : implode( ' ', $this->errors->get_error_messages( $field ) );
	}

	/**
	 * Returns the field IDs of a list from a form, without repeats and without what is no ID.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $values Form values.
	 * @return array<int, int>
	 */
	private static function ids( mixed $values ): array {
		$ids = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			$id = Number::id( $value );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}

		return array_values( $ids );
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
