<?php
/**
 * Tests for stored IP addresses that are none.
 *
 * @package easyQ
 */

namespace EasyQ\Tests\Unit;

use EasyQ\Util\IP;
use PHPUnit\Framework\TestCase;

/**
 * @covers \EasyQ\Util\IP
 */
final class IP_Binary_Test extends TestCase {

	/**
	 * @dataProvider provide_values_of_another_length
	 *
	 * @param string $binary Stored value.
	 */
	public function test_a_stored_value_that_has_not_the_length_of_an_address_is_none( string $binary ): void {
		$this->assertNull( IP::from_binary( $binary ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_values_of_another_length(): array {
		return array(
			'one byte'                  => array( "\x7f" ),
			'three bytes'               => array( "\xc0\x00\x02" ),
			'five bytes'                => array( "\xc0\x00\x02\x01\x00" ),
			'an address as text'        => array( '192.0.2.1' ),
			'fifteen bytes'             => array( str_repeat( "\x20", 15 ) ),
			'seventeen bytes'           => array( str_repeat( "\x20", 17 ) ),
			'an address, cut by a byte' => array( substr( (string) inet_pton( '2001:db8::1' ), 0, 15 ) ),
		);
	}

	public function test_the_two_lengths_of_an_address_are_read(): void {
		$this->assertSame( '192.0.2.1', IP::from_binary( "\xc0\x00\x02\x01" ) );
		$this->assertSame( '2001:db8::1', IP::from_binary( (string) inet_pton( '2001:db8::1' ) ) );
	}
}
