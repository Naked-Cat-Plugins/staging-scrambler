<?php
/**
 * Fake values and the note cleaner.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Context;
use NakedCatPlugins\Staging_Scrambler\Hasher;
use NakedCatPlugins\Staging_Scrambler\Note_Cleaner;

/**
 * Hasher tests.
 */
class HasherTest extends Staging_Scrambler_TestCase {

	/**
	 * Same value, same fake; another key, another fake.
	 */
	public function test_deterministic() {
		$a = new Hasher( 'key-one' );
		$b = new Hasher( 'key-two' );
		$this->assertSame( $a->email( 'Ana@Example.com ' ), $a->email( 'ana@example.com' ) );
		$this->assertNotSame( $a->email( 'ana@example.com' ), $b->email( 'ana@example.com' ) );
		$this->assertSame( $a->first_name( 'Ana' ), $a->first_name( ' ana ' ) );
		$this->assertSame( $a->street( 'Rua  das Flores 12' ), $a->street( 'rua das flores 12' ) );
	}

	/**
	 * Names, streets and companies are visibly fake, and left alone the second time.
	 */
	public function test_visibly_fake() {
		$hasher = new Hasher( 'key' );
		$values = array(
			$hasher->first_name( 'Joana' )       => '/^First-[0-9A-F]{4}$/',
			$hasher->last_name( 'Ferreira' )     => '/^Last-[0-9A-F]{4}$/',
			$hasher->full_name( 'Joana F.' )     => '/^Name-[0-9A-F]{4}$/',
			$hasher->street( 'Rua das Flores' )  => '/^Street-[0-9A-F]{4} \d+$/',
			$hasher->address_2( '2.º Esq.' )     => '/^Apt-\d+$/',
			$hasher->company( 'Flores, Lda.' )   => '/^Company [0-9A-F]{6}$/',
		);
		foreach ( $values as $fake => $pattern ) {
			$this->assertMatchesRegularExpression( $pattern, $fake );
			$this->assertTrue( Hasher::is_fake_text( $fake ) );
		}
		$first = $hasher->first_name( 'Joana' );
		$this->assertSame( $first, $hasher->first_name( $first ) );
		$this->assertSame( $first . ' ' . $hasher->last_name( 'Ferreira' ), $hasher->full_name( $first . ' ' . $hasher->last_name( 'Ferreira' ) ) );
		$this->assertSame( '', $hasher->first_name( '' ) );
	}

	/**
	 * Fake emails never deliver, and are left alone the second time.
	 */
	public function test_fake_email() {
		$hasher = new Hasher( 'key' );
		$fake   = $hasher->email( 'ana@example.com' );
		$this->assertMatchesRegularExpression( '/^u-[0-9a-f]{12}@example\.invalid$/', $fake );
		$this->assertSame( $fake, $hasher->email( $fake ) );
		$this->assertSame( '', $hasher->email( '' ) );
	}

	/**
	 * Logins: an email used as a login gets the local part of its fake email.
	 */
	public function test_login() {
		$hasher = new Hasher( 'key' );
		$this->assertSame( strstr( $hasher->email( 'ana@example.com' ), '@', true ), $hasher->login( 'ana@example.com' ) );
		$login = $hasher->login( 'ana.silva' );
		$this->assertTrue( Hasher::is_fake_login( $login ) );
		$this->assertSame( $login, $hasher->login( $login ) );
	}

	/**
	 * Phones keep their length, punctuation and country prefix.
	 *
	 * @param string $phone  The original.
	 * @param string $prefix What must be kept.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'phones' )]
	public function test_phone( $phone, $prefix ) {
		$fake = ( new Hasher( 'key' ) )->phone( $phone );
		$this->assertSame( strlen( $phone ), strlen( $fake ) );
		$this->assertStringStartsWith( $prefix, $fake );
		$this->assertSame( preg_replace( '/\d/', '0', $phone ), preg_replace( '/\d/', '0', $fake ) );
		$this->assertNotSame( $phone, $fake );
	}

	/**
	 * Phones.
	 *
	 * @return array
	 */
	public static function phones() {
		return array(
			'international' => array( '+351 912 345 678', '+351' ),
			'00'            => array( '00351912345678', '00351' ),
			'national'      => array( '(555) 123-4567', '(55' ),
		);
	}

	/**
	 * Notes: the order's own values first, then emails, phones and IBANs.
	 */
	public function test_note_cleaner() {
		$hasher  = new Hasher( 'key' );
		$context = new Context(
			$hasher,
			array(
				'ids'    => array(),
				'emails' => array( 'shop@example.com' ),
			)
		);
		$cleaner = new Note_Cleaner( $context );
		$note    = 'Ana Silva (ana@example.com) asked to call +351 912 345 678. Refund to PT50 0002 0123 1234 5678 9015 4. Copy to shop@example.com. Bananas are fine.';
		$clean   = $cleaner->clean(
			$note,
			array(
				'Ana Silva' => 'Rosa Costa',
				'Ana'       => 'Rosa',
			)
		);
		$this->assertStringContainsString( 'Rosa Costa (' . $hasher->email( 'ana@example.com' ) . ')', $clean );
		$this->assertStringContainsString( $hasher->phone( '+351 912 345 678' ), $clean );
		$this->assertStringContainsString( '[IBAN removed]', $clean );
		$this->assertStringContainsString( 'shop@example.com', $clean, 'Staff emails are kept' );
		$this->assertStringContainsString( 'Bananas', $clean, 'Only whole words are replaced' );
		$this->assertCount( 1, $context->originals, 'The original email is remembered for the report' );
	}

	/**
	 * Country-specific patterns come in through a filter.
	 */
	public function test_note_patterns_filter() {
		$this->add_test_filter(
			'nakedcat_staging_scrambler_note_patterns',
			function ( $patterns ) {
				$patterns['/\bNIF \d{9}\b/'] = 'NIF [removed]';
				return $patterns;
			}
		);
		$context = new Context(
			new Hasher( 'key' ),
			array(
				'ids'    => array(),
				'emails' => array(),
			)
		);
		$this->assertSame( 'Invoice to NIF [removed].', ( new Note_Cleaner( $context ) )->clean( 'Invoice to NIF 123456789.', array() ) );
	}
}
