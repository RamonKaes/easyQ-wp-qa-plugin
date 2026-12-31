<?php
/**
 * Tests for user profile fields.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Integration;

use EasyQ\Actor;
use EasyQ\Events\Activity_Tracker;
use EasyQ\Services;
use EasyQ\Settings\Options;
use EasyQ\Users\Permits;
use EasyQ\Users\Site_Meta;
use EasyQ\Users\User_Field;
use EasyQ\Users\User_Fields;
use WP_Error;

/**
 * @covers \EasyQ\Users\User_Fields
 * @covers \EasyQ\Users\User_Field
 */
final class User_Fields_Test extends Test_Case {

	/**
	 * Service under test.
	 *
	 * @var User_Fields
	 */
	private User_Fields $fields;

	public function set_up(): void {
		parent::set_up();
		$this->fields = Services::user_fields();
	}

	/**
	 * Returns a field that must exist.
	 *
	 * @param int $id Field ID.
	 * @return User_Field
	 */
	private function field( int $id ): User_Field {
		$field = $this->fields->find( $id );
		$this->assertNotNull( $field );

		return $field;
	}

	public function test_installs_the_location_field(): void {
		$names = array_map( static fn ( User_Field $field ): string => $field->name, $this->fields->all() );

		$this->assertSame( array( 'location' ), $names );
	}

	public function test_creates_updates_and_orders_fields(): void {
		$id = $this->fields->create( 'twitter', 'Twitter', User_Field::FLAG_LINK | User_Field::FLAG_ON_REGISTER, Permits::USERS );
		$this->assertIsInt( $id );

		$field = $this->field( $id );
		$this->assertSame( 2, $field->position );
		$this->assertTrue( $field->is_link() );
		$this->assertTrue( $field->on_register() );
		$this->assertFalse( $field->is_multi_line() );
		$this->assertSame( Permits::USERS, $field->permit );

		$this->assertTrue( $this->fields->update( $id, '', User_Field::FLAG_MULTI_LINE, null ) );
		$this->assertSame( 'twitter', $this->field( $id )->display_label() );
		$this->assertTrue( $this->field( $id )->is_multi_line() );

		$this->fields->move( $id, 1 );
		$this->assertSame( array( 'twitter', 'location' ), array_map( static fn ( User_Field $field ): string => $field->name, $this->fields->all() ) );
	}

	public function test_rejects_invalid_or_duplicate_names(): void {
		$this->assertInstanceOf( WP_Error::class, $this->fields->create( 'location', '', 0, null ) );
		$this->assertInstanceOf( WP_Error::class, $this->fields->create( '!!!', '', 0, null ) );
		$this->assertInstanceOf( WP_Error::class, $this->fields->create( 'ok', str_repeat( 'x', 41 ), 0, null ) );
		$this->assertInstanceOf( WP_Error::class, $this->fields->update( 999, 'x', 0, null ) );
		// F-492: the longest name is kept, one character more is refused.
		$this->assertIsInt( $this->fields->create( str_repeat( 'n', \EasyQ\Users\User_Fields::MAX_NAME_LENGTH ), 'The longest name', 0, null ) );
		$this->assertInstanceOf( WP_Error::class, $this->fields->create( str_repeat( 'm', \EasyQ\Users\User_Fields::MAX_NAME_LENGTH + 1 ), 'One character too long', 0, null ) );
	}

	public function test_a_label_names_one_field_as_a_name_names_one_term(): void {
		$fields = Services::user_fields();
		$first  = $fields->create( '', 'Company', 0, null );
		$this->assertIsInt( $first );

		// A form sent twice, e.g. by a double click, made a second field company-2.
		$twice = $fields->create( '', 'company ', 0, null );
		$this->assertInstanceOf( \WP_Error::class, $twice );
		$this->assertSame( array( 'label' ), $twice->get_error_codes() );

		// The field keeps its own label when it changes.
		$this->assertTrue( $fields->update( $first, 'Company', 0, null ) );
	}

	public function test_sanitizes_values_by_kind(): void {
		$user  = self::factory()->user->create();
		$link  = $this->field( (int) $this->fields->create( 'homepage', '', User_Field::FLAG_LINK, null ) );
		$about = $this->field( (int) $this->fields->create( 'about', '', User_Field::FLAG_MULTI_LINE, null ) );
		$plain = $this->field( (int) $this->fields->create( 'city', '', 0, null ) );

		$this->fields->set_value( $user, $link, 'javascript:alert(1)' );
		$this->fields->set_value( $user, $about, "Line one\n<script>x</script>Line two" );
		$this->fields->set_value( $user, $plain, "Berlin\n<b>Mitte</b>" );

		$this->assertSame( '', $this->fields->value( $user, $link ) );
		// Text as typed, escaped where it is printed (F-420); a single line loses its line break.
		$this->assertSame( "Line one\n<script>x</script>Line two", $this->fields->value( $user, $about ) );
		$this->assertSame( 'Berlin <b>Mitte</b>', $this->fields->value( $user, $plain ) );

		$this->fields->set_value( $user, $link, 'https://example.com/me' );
		$this->assertSame( 'https://example.com/me', $this->fields->value( $user, $link ) );
	}

	public function test_a_backslash_in_a_value_stays(): void {
		$user  = self::factory()->user->create();
		$about = $this->field( (int) $this->fields->create( 'about', '', User_Field::FLAG_MULTI_LINE, null ) );
		$plain = $this->field( (int) $this->fields->create( 'city', '', 0, null ) );

		// WordPress unslashes what it stores as meta; the value must arrive slashed.
		$this->fields->set_value( $user, $about, 'Paths like C:\\temp\\new and "quotes"' );
		$this->fields->set_value( $user, $plain, '\\\\server\\share' );

		$this->assertSame( 'Paths like C:\\temp\\new and "quotes"', $this->fields->value( $user, $about ) );
		$this->assertSame( '\\\\server\\share', $this->fields->value( $user, $plain ) );
	}

	public function test_deleting_a_field_removes_its_values(): void {
		$user  = self::factory()->user->create();
		$field = $this->field( (int) $this->fields->create( 'temporary', '', 0, null ) );
		$this->fields->set_value( $user, $field, 'value' );

		$this->fields->delete( $field->id );

		$this->assertNull( $this->fields->find( $field->id ) );
		$this->assertSame( '', get_user_meta( $user, $field->meta_key(), true ) );
		$this->assertSame( 1, $this->fields->all()[0]->position );
	}

	/**
	 * The fields are defined per site, and so are their values, as the other user meta of easyQ.
	 *
	 * @group ms-required
	 */
	public function test_values_and_the_last_write_belong_to_one_site(): void {
		$user  = self::factory()->user->create();
		$field = $this->field( (int) $this->fields->create( 'shoesize', '', 0, null ) );
		$this->fields->set_value( $user, $field, 'Berlin' );
		$this->ask( new Actor( $user, null, '192.0.2.1' ) );
		$other = self::factory()->blog->create();

		switch_to_blog( $other );
		$value = $this->fields->value( $user, $field );
		$write = Site_Meta::get( $user, Activity_Tracker::LAST_WRITE_META );
		restore_current_blog();

		$this->assertSame( '', $value );
		$this->assertSame( '', $write );
		$this->assertSame( 'Berlin', $this->fields->value( $user, $field ) );
		$this->assertNotSame( '', Site_Meta::get( $user, Activity_Tracker::LAST_WRITE_META ) );
	}

	public function test_derives_a_free_name_from_the_label(): void {
		$first  = $this->fields->create( '', 'Favourite Book', 0, null );
		$second = $this->fields->create( '', 'Favourite book!', 0, null );
		$this->assertIsInt( $first );
		$this->assertIsInt( $second );

		$this->assertSame( 'favourite-book', $this->field( $first )->name );
		$this->assertSame( 'favourite-book-2', $this->field( $second )->name );
		$this->assertInstanceOf( WP_Error::class, $this->fields->create( '', '???', 0, null ) );
	}

	public function test_offers_the_visibility_choices_of_question2answer(): void {
		$this->assertSame( array( Permits::ALL, Permits::USERS, Permits::EXPERTS, Permits::EDITORS, Permits::MODERATORS, Permits::ADMINS ), array_keys( User_Fields::permit_choices() ) );
		$this->assertInstanceOf( WP_Error::class, $this->fields->create( 'secret', '', 0, Permits::APPROVED ) );

		Options::update( 'spam', array( 'moderate_users' => true ) );
		$this->assertContains( Permits::APPROVED, array_keys( User_Fields::permit_choices() ) );
		$this->assertIsInt( $this->fields->create( 'secret', '', 0, Permits::APPROVED ) );
	}
}
