<?php
/**
 * Fake values, the same for the same original value: each one comes from an HMAC with a key made
 * for the run and deleted when it ends, so nobody can tell an original value from its fake one
 * afterwards, while an account, its orders, notes and reviews keep matching.
 *
 * Values that are already fake (fake emails, logins) are left as they are, so a second pass over
 * the same data changes nothing.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hasher.
 */
class Hasher {

	/**
	 * Domain of fake emails: .invalid can never deliver.
	 */
	const EMAIL_DOMAIN = 'example.invalid';

	/**
	 * Prefix of fake logins and of the local part of fake emails.
	 */
	const PREFIX = 'u-';

	/**
	 * Text that replaces a customer's checkout note.
	 */
	const NOTE_REMOVED = '[customer note removed]';

	/**
	 * The key.
	 *
	 * @var string
	 */
	protected $key;

	/**
	 * Constructor.
	 *
	 * @param string $key The run key, binary or hex.
	 */
	public function __construct( $key ) {
		$this->key = (string) $key;
	}

	/**
	 * A new random key.
	 *
	 * @return string Hex.
	 */
	public static function new_key() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * HMAC of a value, for one kind of field.
	 *
	 * @param string $kind  The kind of field (email, name...).
	 * @param string $value The value.
	 * @return string Hex.
	 */
	public function hmac( $kind, $value ) {
		return hash_hmac( 'sha256', $kind . '|' . $value, $this->key );
	}

	/**
	 * The hash kept of an original email, to find it later if it survived somewhere.
	 *
	 * @param string $email The email.
	 * @return string 32 hex characters.
	 */
	public function original_email_hash( $email ) {
		return substr( $this->hmac( 'original', self::normalize_email( $email ) ), 0, 32 );
	}

	/**
	 * Lowercase and trim an email.
	 *
	 * @param string $email The email.
	 * @return string
	 */
	public static function normalize_email( $email ) {
		return strtolower( trim( (string) $email ) );
	}

	/**
	 * Whether an email is one of ours.
	 *
	 * @param string $email The email.
	 * @return bool
	 */
	public static function is_fake_email( $email ) {
		$email = self::normalize_email( $email );
		return '@' . self::EMAIL_DOMAIN === substr( $email, -strlen( '@' . self::EMAIL_DOMAIN ) );
	}

	/**
	 * Fake email.
	 *
	 * @param string $email The original.
	 * @return string
	 */
	public function email( $email ) {
		$email = self::normalize_email( $email );
		if ( '' === $email || self::is_fake_email( $email ) ) {
			return $email;
		}
		return self::PREFIX . substr( $this->hmac( 'email', $email ), 0, 12 ) . '@' . self::EMAIL_DOMAIN;
	}

	/**
	 * Fake login. An email used as a login gets the local part of its fake email.
	 *
	 * @param string $login The original.
	 * @return string
	 */
	public function login( $login ) {
		$login = (string) $login;
		if ( '' === $login || self::is_fake_login( $login ) ) {
			return $login;
		}
		if ( is_email( $login ) ) {
			return strstr( $this->email( $login ), '@', true );
		}
		return self::PREFIX . substr( $this->hmac( 'login', strtolower( trim( $login ) ) ), 0, 12 );
	}

	/**
	 * Whether a login is one of ours.
	 *
	 * @param string $login The login.
	 * @return bool
	 */
	public static function is_fake_login( $login ) {
		return 1 === preg_match( '/^' . preg_quote( self::PREFIX, '/' ) . '[0-9a-f]{12}$/', (string) $login );
	}

	/**
	 * A visibly fake value: a label and four characters of the HMAC, such as First-3F9A, so nobody
	 * mistakes it for a real person's data, while the same original always gets the same value.
	 *
	 * @param string $label The label.
	 * @param string $value The original value.
	 * @return string
	 */
	protected function tag( $label, $value ) {
		return $label . '-' . strtoupper( substr( $this->hmac( strtolower( $label ), self::normalize_text( $value ) ), 0, 4 ) );
	}

	/**
	 * Whether a value is one of ours, so a second pass leaves it alone.
	 *
	 * @param string $value The value.
	 * @return bool
	 */
	public static function is_fake_text( $value ) {
		return 1 === preg_match( '/^(?:(?:First|Last|Name|Street)-[0-9A-F]{4}(?: \d+)?(?: Last-[0-9A-F]{4})?|Apt-\d+|Company [0-9A-F]{6})$/', trim( (string) $value ) );
	}

	/**
	 * Whether a value needs no fake: empty, or already fake.
	 *
	 * @param string $value The value.
	 * @return bool
	 */
	protected static function keep( $value ) {
		return '' === trim( (string) $value ) || self::is_fake_text( $value );
	}

	/**
	 * Lowercase, trim and collapse spaces, so "Ana  Silva" and "ana silva" give the same fake.
	 *
	 * @param string $value The value.
	 * @return string
	 */
	public static function normalize_text( $value ) {
		$value = trim( preg_replace( '/\s+/u', ' ', (string) $value ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/**
	 * Fake first name.
	 *
	 * @param string $value The original.
	 * @return string
	 */
	public function first_name( $value ) {
		return self::keep( $value ) ? (string) $value : $this->tag( 'First', $value );
	}

	/**
	 * Fake last name.
	 *
	 * @param string $value The original.
	 * @return string
	 */
	public function last_name( $value ) {
		return self::keep( $value ) ? (string) $value : $this->tag( 'Last', $value );
	}

	/**
	 * Fake full name, for a name that comes in one field (a comment author, a display name).
	 *
	 * @param string $value The original.
	 * @return string
	 */
	public function full_name( $value ) {
		return self::keep( $value ) ? (string) $value : $this->tag( 'Name', $value );
	}

	/**
	 * Fake company.
	 *
	 * @param string $value The original.
	 * @return string
	 */
	public function company( $value ) {
		if ( self::keep( $value ) ) {
			return (string) $value;
		}
		return 'Company ' . strtoupper( substr( $this->hmac( 'company', self::normalize_text( $value ) ), 0, 6 ) );
	}

	/**
	 * Fake first address line.
	 *
	 * @param string $value The original.
	 * @return string
	 */
	public function street( $value ) {
		if ( self::keep( $value ) ) {
			return (string) $value;
		}
		$number = 1 + hexdec( substr( $this->hmac( 'street-number', self::normalize_text( $value ) ), 0, 4 ) ) % 299;
		return $this->tag( 'Street', $value ) . ' ' . $number;
	}

	/**
	 * Fake second address line.
	 *
	 * @param string $value The original.
	 * @return string
	 */
	public function address_2( $value ) {
		if ( self::keep( $value ) ) {
			return (string) $value;
		}
		return 'Apt-' . ( 1 + hexdec( substr( $this->hmac( 'address-2', self::normalize_text( $value ) ), 0, 4 ) ) % 99 );
	}

	/**
	 * Fake phone number: the same length and punctuation, with the country prefix kept (the first
	 * three digits after + or 00, or the first two otherwise) and every other digit replaced.
	 *
	 * @param string $value The original.
	 * @return string
	 */
	public function phone( $value ) {
		$value  = (string) $value;
		$digits = preg_replace( '/\D/', '', $value );
		if ( '' === $digits ) {
			return $value;
		}
		$international = 1 === preg_match( '/^\s*(\+|00)/', $value );
		$keep          = $international ? ( 0 === strpos( ltrim( $value ), '00' ) ? 5 : 3 ) : 2;
		$hash          = $this->hmac( 'phone', $digits );
		$position      = 0;
		$out           = '';
		$length        = strlen( $value );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $value[ $i ];
			if ( ctype_digit( $char ) ) {
				$out .= $position < $keep ? $char : (string) ( hexdec( $hash[ $position % 64 ] ) % 10 );
				++$position;
			} else {
				$out .= $char;
			}
		}
		return $out;
	}
}
