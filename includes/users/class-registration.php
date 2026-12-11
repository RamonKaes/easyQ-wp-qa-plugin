<?php
/**
 * Q&A parts of the registration form.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\Users;

use EasyQ\Database\DB;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Util\Text;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the registration settings of Question2Answer (`pages/register.php`) to the WordPress
 * registration form: a text above the form, the profile fields marked for registration,
 * the terms to accept and the newsletter. Blocked usernames are checked by Blocked_Names.
 *
 * @since 1.0.0
 */
final class Registration {

	/**
	 * User meta: time and text of the terms a user accepted on registration, as proof.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public const TERMS_META = 'easyq_terms_consent';

	/**
	 * Nonce action and field name.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const NONCE = 'easyq_register';

	/**
	 * Hooks the parts into the registration form.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'login_form_register', array( $this, 'add_message' ) );
		add_action( 'register_form', array( $this, 'render' ) );
		add_filter( 'registration_errors', array( $this, 'validate' ) );
		add_action( 'user_register', array( $this, 'save' ) );
		// The sign-up of a network (`wp-signup.php`), where `register_form` never runs: core creates
		// the user only when the account is activated, so the input waits in the sign-up meta.
		add_action( 'before_signup_form', array( $this, 'print_signup_message' ) );
		add_action( 'signup_extra_fields', array( $this, 'render' ) );
		add_filter( 'wpmu_validate_user_signup', array( $this, 'validate_signup' ) );
		add_filter( 'add_signup_meta', array( $this, 'add_signup_meta' ) );
		add_action( 'wpmu_activate_user', array( $this, 'activate' ), 10, 3 );
		// A sign-up with a site of its own goes through a second form, the site form, and is
		// activated as a site (`wp-signup.php`, `wpmu_activate_signup()`).
		add_action( 'signup_hidden_fields', array( $this, 'carry' ) );
		add_action( 'wpmu_activate_blog', array( $this, 'activate_blog' ), 10, 5 );
	}

	/**
	 * Adds the text above the form, where Question2Answer shows it, on the registration screen only.
	 *
	 * @since 1.0.0
	 */
	public function add_message(): void {
		add_filter( 'login_message', array( $this, 'message' ) );
	}

	/**
	 * Appends the text above the form to the message of the registration screen.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $message Message above the form.
	 * @return string
	 */
	public function message( mixed $message ): string {
		$message = is_string( $message ) ? $message : '';
		$text    = Options::get_bool( 'users', 'show_custom_register' ) ? trim( Options::get_string( 'users', 'custom_register' ) ) : '';
		if ( '' === $text ) {
			return $message;
		}

		return $message . wp_get_admin_notice(
			wp_kses_post( wpautop( $text ) ),
			array(
				'type'               => 'info',
				'additional_classes' => array( 'message' ),
				'paragraph_wrap'     => false,
			)
		);
	}

	/**
	 * Outputs the profile fields, the terms and the newsletter, in the registration form and
	 * in the sign-up form of a network.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $errors Errors of the sign-up form of a network; none for the registration form.
	 */
	public function render( mixed $errors = null ): void {
		$fields     = $this->fields();
		$terms      = self::asks_for_terms();
		$newsletter = Options::get_bool( 'newsletter', 'mailing_enabled' );
		if ( array() === $fields && ! $terms && ! $newsletter ) {
			return;
		}

		wp_nonce_field( self::NONCE, self::NONCE );

		// After core refused the registration, the form shows what was entered, as core keeps the
		// username and the email address.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only fills the form again; `save()` verifies the nonce.
		$posted     = isset( $_POST['easyq_fields'] ) && is_array( $_POST['easyq_fields'] ) ? wp_unslash( $_POST['easyq_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is escaped where it is printed.
		$newsletter = $newsletter && isset( $_POST['easyq_newsletter'] ) ? 'checked' : ( $newsletter ? 'unchecked' : '' );
		$terms      = $terms && isset( $_POST['easyq_terms'] ) ? 'checked' : ( $terms ? 'unchecked' : '' );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		foreach ( $fields as $field ) {
			$id    = 'easyq-register-' . $field->id;
			$value = is_array( $posted ) && is_string( $posted[ $field->id ] ?? null ) ? $posted[ $field->id ] : '';
			?>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field->display_label() ); ?></label>
				<?php if ( $field->is_multi_line() ) : ?>
					<textarea name="easyq_fields[<?php echo esc_attr( (string) $field->id ); ?>]" id="<?php echo esc_attr( $id ); ?>" class="input" rows="3" maxlength="<?php echo esc_attr( (string) User_Fields::MAX_VALUE_LENGTH ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
				<?php else : ?>
					<input type="<?php echo $field->is_link() ? 'url' : 'text'; ?>" name="easyq_fields[<?php echo esc_attr( (string) $field->id ); ?>]" id="<?php echo esc_attr( $id ); ?>" class="input" size="25" maxlength="<?php echo esc_attr( (string) User_Fields::MAX_VALUE_LENGTH ); ?>" value="<?php echo esc_attr( $value ); ?>" />
				<?php endif; ?>
			</p>
			<?php
		}

		if ( '' !== $newsletter ) {
			?>
			<p>
				<input type="checkbox" name="easyq_newsletter" id="easyq-register-newsletter" value="1"<?php checked( 'checked', $newsletter ); ?> />
				<label for="easyq-register-newsletter"><?php esc_html_e( 'Send me the newsletter. I will confirm it with a link sent by email.', 'easyq' ); ?></label>
			</p>
			<?php
		}

		if ( '' !== $terms ) {
			?>
			<p>
				<input type="checkbox" name="easyq_terms" id="easyq-register-terms" value="1" required="required"<?php checked( 'checked', $terms ); ?> />
				<label for="easyq-register-terms"><?php echo wp_kses_post( self::terms_label() ) . ' ' . wp_required_field_indicator(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The indicator of core is escaped markup. ?></label>
			</p>
			<?php
			// The sign-up of a network shows its errors next to the fields, as core does for its own.
			if ( $errors instanceof WP_Error && '' !== $errors->get_error_message( 'easyq_terms' ) ) {
				printf( '<p class="error" id="easyq-register-terms-error">%s</p>', wp_kses_post( $errors->get_error_message( 'easyq_terms' ) ) );
			}
		}
	}

	/**
	 * Refuses registrations without accepted terms.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $errors Errors of the registration.
	 * @return mixed
	 */
	public function validate( mixed $errors ): mixed {
		// Another filter may hand on any type; it is passed on unchanged, as core does.
		if ( ! $errors instanceof WP_Error ) {
			return $errors;
		}

		// A form that came back too late says so, rather than that the ticked terms were not
		// accepted; it shows again with what was entered, so neither the fields nor the wish for
		// the newsletter get lost without a word.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only tells whether the form sent its nonce; has_valid_nonce() verifies it.
		if ( isset( $_POST[ self::NONCE ] ) && ! $this->has_valid_nonce() ) {
			$errors->add( 'easyq_expired', __( '<strong>Error:</strong> The form has expired. Please try again.', 'easyq' ) );

			return $errors;
		}

		if ( self::asks_for_terms() && ! $this->ticked( 'easyq_terms' ) ) {
			$errors->add( 'easyq_terms', __( '<strong>Error:</strong> Please accept the terms.', 'easyq' ) );
		}

		// A value longer than a field holds is refused with its field, as Question2Answer reports the length.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the length is read; core checks the request of the form.
		$posted = isset( $_POST['easyq_fields'] ) && is_array( $_POST['easyq_fields'] ) ? wp_unslash( $_POST['easyq_fields'] ) : array();
		foreach ( $this->fields() as $field ) {
			$value = is_array( $posted ) ? ( $posted[ $field->id ] ?? null ) : null;
			if ( is_string( $value ) && Text::length( $value ) > User_Fields::MAX_VALUE_LENGTH ) {
				/* translators: 1: field label, 2: number of characters. */
				$errors->add( 'easyq_field_' . $field->id, sprintf( __( '<strong>Error:</strong> %1$s can have at most %2$s characters.', 'easyq' ), esc_html( $field->display_label() ), number_format_i18n( User_Fields::MAX_VALUE_LENGTH ) ) );
			}
		}

		// The checks of other plugins, as on the account page (F-439).
		$refused = Services::user_fields()->filter_values( is_array( $posted ) ? $posted : array(), null, null, $this->fields() )['errors'];
		foreach ( $refused->get_error_codes() as $code ) {
			foreach ( $refused->get_error_messages( $code ) as $message ) {
				$errors->add( 'easyq_' . $code, $message );
			}
		}

		return $errors;
	}

	/**
	 * Saves the input of the registration form for a new user.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public function save( int $user_id ): void {
		$input = $this->input();
		if ( null !== $input ) {
			$this->apply( $user_id, $input );
		}
	}

	/**
	 * Prints the text above the sign-up form of a network, as `message()` adds it to the
	 * registration form.
	 *
	 * @since 1.0.0
	 */
	public function print_signup_message(): void {
		echo $this->message( '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- `message()` escapes the text.
	}

	/**
	 * Refuses a sign-up of a network without accepted terms, as `validate()` refuses a
	 * registration.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $result Result of `wpmu_validate_user_signup()`, with `errors`.
	 * @return mixed
	 */
	public function validate_signup( mixed $result ): mixed {
		// Only the form of `wp-signup.php`; network administrators add users without it. The second
		// stage of a sign-up with a site validates the user again (`validate_blog_signup()`), and with
		// it the input the site form carried on.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only tells which form was sent.
		$stage = isset( $_POST['stage'] ) && is_string( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';
		if ( ! in_array( $stage, array( 'validate-user-signup', 'validate-blog-signup' ), true ) || ! is_array( $result ) || ! ( $result['errors'] ?? null ) instanceof WP_Error ) {
			return $result;
		}

		$this->validate( $result['errors'] );

		return $result;
	}

	/**
	 * Carries the input of the user form of a network sign-up through the site form, as core
	 * carries the username and the email address, so that the second stage validates and keeps
	 * it; with a nonce of its own, as the form is a new one.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $context Step of the sign-up: `validate-site` for the site form of a new
	 *                       account; the other steps have no input of easyQ.
	 */
	public function carry( mixed $context ): void {
		if ( 'validate-site' !== $context ) {
			return;
		}

		$input = $this->input();
		if ( null === $input ) {
			return;
		}

		wp_nonce_field( self::NONCE, self::NONCE, false );
		foreach ( $input['fields'] as $field_id => $value ) {
			printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( 'easyq_fields[' . $field_id . ']' ), esc_attr( $value ) );
		}
		$boxes = array(
			'easyq_terms'      => $input['terms'],
			'easyq_newsletter' => $input['newsletter'],
		);
		foreach ( array_keys( array_filter( $boxes ) ) as $name ) {
			printf( '<input type="hidden" name="%s" value="1" />', esc_attr( $name ) );
		}
	}

	/**
	 * Keeps the input of the sign-up form of a network until the account is activated.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $meta Meta of the sign-up.
	 * @return mixed
	 */
	public function add_signup_meta( mixed $meta ): mixed {
		$input = $this->input();
		if ( ! is_array( $meta ) || null === $input ) {
			return $meta;
		}

		$meta['easyq_registration'] = $input + array( 'site' => get_current_blog_id() );

		return $meta;
	}

	/**
	 * Saves the input of the sign-up form of a network once its account is activated, on the
	 * site it was sent on.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $user_id  ID of the new user.
	 * @param mixed $password Password, unused.
	 * @param mixed $meta     Meta of the sign-up.
	 */
	public function activate( mixed $user_id, mixed $password, mixed $meta ): void {
		unset( $password );
		$input = is_array( $meta ) && is_array( $meta['easyq_registration'] ?? null ) ? $meta['easyq_registration'] : null;
		if ( null === $input || ! is_numeric( $user_id ) ) {
			return;
		}

		$site     = is_numeric( $input['site'] ?? null ) ? (int) $input['site'] : get_current_blog_id();
		$switched = get_current_blog_id() !== $site && switch_to_blog( $site );
		/**
		 * The input as `input()` stored it.
		 *
		 * @var array<string, mixed> $input
		 */
		$this->apply( (int) $user_id, $input );
		if ( $switched ) {
			restore_current_blog();
		}

		// Core keeps the meta of a sign-up for good (`wpmu_activate_signup()`); the input now
		// lives where export and erasure find it.
		$user = get_userdata( (int) $user_id );
		if ( false !== $user ) {
			self::forget_signup_input( 'user_login', $user->user_login );
		}
	}

	/**
	 * Removes the input of the sign-up form from the sign-ups of a network: of one login or
	 * email address, or of every sign-up.
	 *
	 * @since 1.0.2
	 *
	 * @param string|null $column `user_login` or `user_email`, or null for every sign-up.
	 * @param string      $value  Login or email address.
	 * @return int Number of sign-ups changed.
	 */
	public static function forget_signup_input( ?string $column = null, string $value = '' ): int {
		$wpdb = DB::wpdb();
		if ( ! is_multisite() || empty( $wpdb->signups ) ) {
			return 0;
		}

		$like = '%' . $wpdb->esc_like( 'easyq_registration' ) . '%';
		$rows = null === $column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The sign-ups of core have no API to change their meta.
			? $wpdb->get_results( $wpdb->prepare( 'SELECT signup_id, meta FROM %i WHERE meta LIKE %s', $wpdb->signups, $like ), ARRAY_A )
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The sign-ups of core have no API to change their meta.
			: $wpdb->get_results( $wpdb->prepare( 'SELECT signup_id, meta FROM %i WHERE %i = %s AND meta LIKE %s', $wpdb->signups, $column, $value, $like ), ARRAY_A );

		$changed = 0;
		foreach ( (array) $rows as $row ) {
			$meta = is_array( $row ) && is_string( $row['meta'] ?? null ) ? maybe_unserialize( $row['meta'] ) : null;
			if ( ! is_array( $meta ) || ! array_key_exists( 'easyq_registration', $meta ) ) {
				continue;
			}
			unset( $meta['easyq_registration'] );
			// Serialized as core stores it (`wpmu_signup_user()`).
			$changed += (int) $wpdb->update( $wpdb->signups, array( 'meta' => maybe_serialize( $meta ) ), array( 'signup_id' => $row['signup_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The sign-ups of core have no API to change their meta.
		}

		return $changed;
	}

	/**
	 * Saves the input of a network sign-up with a site of its own once it is activated, as
	 * `activate()` saves it for an account alone: core then fires `wpmu_activate_blog` instead of
	 * `wpmu_activate_user` (`wpmu_activate_signup()`).
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $blog_id  ID of the new site, unused: the input belongs to the site it was sent on.
	 * @param mixed $user_id  ID of the new user.
	 * @param mixed $password Password, unused.
	 * @param mixed $title    Title of the new site, unused.
	 * @param mixed $meta     Meta of the sign-up.
	 */
	public function activate_blog( mixed $blog_id, mixed $user_id, mixed $password, mixed $title, mixed $meta ): void {
		unset( $blog_id, $title );
		$this->activate( $user_id, $password, $meta );
	}

	/**
	 * Returns the input of the registration or sign-up form, or null without a valid nonce.
	 *
	 * @since 1.0.0
	 *
	 * @return array{fields: array<int, string>, terms: bool, terms_text: string, time: int, newsletter: bool}|null
	 */
	private function input(): ?array {
		if ( ! $this->has_valid_nonce() ) {
			return null;
		}

		$fields = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Verified in has_valid_nonce(); each value is sanitized below as its field takes it.
		$posted = isset( $_POST['easyq_fields'] ) && is_array( $_POST['easyq_fields'] ) ? wp_unslash( $_POST['easyq_fields'] ) : array();
		foreach ( $this->fields() as $field ) {
			if ( is_array( $posted ) && is_string( $posted[ $field->id ] ?? null ) ) {
				// As the profile stores it: a link keeps its percent encoding, which `sanitize_textarea_field()` removed.
				$fields[ $field->id ] = User_Fields::sanitize_value( $field, $posted[ $field->id ] );
			}
		}

		return array(
			'fields'     => $fields,
			'terms'      => self::asks_for_terms() && $this->ticked( 'easyq_terms' ),
			'terms_text' => wp_strip_all_tags( self::terms_label() ),
			'time'       => time(),
			'newsletter' => $this->ticked( 'easyq_newsletter' ),
		);
	}

	/**
	 * Saves the input of a registration for a user: profile fields, the consent to the terms
	 * with its time and text, and the request for the newsletter.
	 *
	 * @since 1.0.0
	 *
	 * @param int                  $user_id User ID.
	 * @param array<string, mixed> $input   Input, see `input()`.
	 */
	private function apply( int $user_id, array $input ): void {
		// As other plugins leave them (F-439); their refusals came with the form (`validate()`).
		$values = is_array( $input['fields'] ?? null ) ? $input['fields'] : array();
		$user   = get_userdata( $user_id );
		$values = Services::user_fields()->filter_values( $values, false === $user ? null : $user, null, $this->fields() )['values'];
		foreach ( $this->fields() as $field ) {
			if ( isset( $values[ $field->id ] ) ) {
				Services::user_fields()->set_value( $user_id, $field, $values[ $field->id ] );
			}
		}

		if ( true === ( $input['terms'] ?? false ) ) {
			Site_Meta::update(
				$user_id,
				self::TERMS_META,
				array(
					'time' => is_int( $input['time'] ?? null ) ? $input['time'] : time(),
					'text' => is_string( $input['terms_text'] ?? null ) ? $input['terms_text'] : '',
				)
			);
		}

		$user = get_userdata( $user_id );
		if ( false !== $user && true === ( $input['newsletter'] ?? false ) ) {
			// Double opt-in: the subscription starts once the user confirms the email. Without a newsletter, subscribe() refuses.
			$subscribed = Services::newsletter()->subscribe( $user );
			// The registration is done and its page tells nothing more (core's `checkemail` screen, or
			// the activation of a network): a confirmation that could not be sent waits as a notice for
			// the next visit, with the words of core for a failed email (`retrieve_password()`).
			if ( $subscribed instanceof \WP_Error && 'easyq_email_error' === $subscribed->get_error_code() ) {
				$switched = switch_to_user_locale( $user_id );
				Services::notices()->add( $user_id, __( 'The email to confirm the newsletter could not be sent. Please ask for the newsletter again in your profile later.', 'easyq' ), '', 'newsletter' );
				if ( $switched ) {
					restore_previous_locale();
				}
			}
		}
	}

	/**
	 * Whether the registration form asks new users to accept the terms.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function asks_for_terms(): bool {
		return Options::get_bool( 'users', 'show_register_terms' );
	}

	/**
	 * Returns the label of the terms checkbox: the text of the site owner, or a sentence that
	 * links the privacy policy page of WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @return string HTML.
	 */
	public static function terms_label(): string {
		$text = trim( Options::get_string( 'users', 'register_terms' ) );
		if ( '' !== $text ) {
			return $text;
		}

		$url = get_privacy_policy_url();
		if ( '' === $url ) {
			return esc_html__( 'I accept the terms of this site.', 'easyq' );
		}

		/* translators: %s: address of the privacy policy page. */
		return sprintf( __( 'I accept the terms and the <a href="%s">privacy policy</a> of this site.', 'easyq' ), esc_url( $url ) );
	}

	/**
	 * Returns the terms a user accepted on registration.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return array{time: int, text: string}|null
	 */
	public static function accepted_terms( int $user_id ): ?array {
		$consent = Site_Meta::get( $user_id, self::TERMS_META );
		if ( ! is_array( $consent ) || ! is_int( $consent['time'] ?? null ) ) {
			return null;
		}

		return array(
			'time' => $consent['time'],
			'text' => is_string( $consent['text'] ?? null ) ? $consent['text'] : '',
		);
	}

	/**
	 * Whether a checkbox of the form was ticked.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Field name.
	 * @return bool
	 */
	private function ticked( string $name ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in has_valid_nonce().
		return $this->has_valid_nonce() && isset( $_POST[ $name ] ) && '1' === $_POST[ $name ];
	}

	/**
	 * Whether the form came with a valid nonce.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private function has_valid_nonce(): bool {
		$nonce = isset( $_POST[ self::NONCE ] ) && is_string( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';

		return false !== wp_verify_nonce( $nonce, self::NONCE );
	}

	/**
	 * Returns the fields shown on registration.
	 *
	 * @since 1.0.0
	 *
	 * @return User_Field[]
	 */
	private function fields(): array {
		return array_values( array_filter( Services::user_fields()->all(), static fn ( User_Field $field ): bool => $field->on_register() ) );
	}
}
