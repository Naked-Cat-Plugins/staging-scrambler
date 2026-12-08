<?php
/**
 * Cleans free text written about an order (its notes, and the customer's checkout note when it is
 * kept): first every email, then the exact values of that order, replaced with the same fake
 * values the order got, then generic patterns (international phone numbers, IBANs).
 *
 * Names of other people typed in free text cannot be detected.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Note cleaner.
 */
class Note_Cleaner {

	/**
	 * The step context.
	 *
	 * @var Context
	 */
	protected $context;

	/**
	 * The patterns.
	 *
	 * @var array|null
	 */
	protected $patterns = null;

	/**
	 * Constructor.
	 *
	 * @param Context $context The step context.
	 */
	public function __construct( Context $context ) {
		$this->context = $context;
	}

	/**
	 * The generic patterns: regular expression => replacement (a string, or a callable that gets
	 * the match and returns the replacement).
	 *
	 * @return array
	 */
	public function patterns() {
		if ( null === $this->patterns ) {
			$hasher   = $this->context->hasher;
			$patterns = array(
				// IBANs: two letters, two check digits, then 11 to 30 letters and digits, spaces allowed.
				'/\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]){11,30}\b/' => '[IBAN removed]',
				// International phone numbers: + or 00, then at least 8 digits with spaces, dots, dashes or brackets.
				'/(?<![\w+])(?:\+|00)\d(?:[\s.\-()]*\d){7,14}/' => function ( $found ) use ( $hasher ) {
					return $hasher->phone( $found );
				},
			);
			/**
			 * Filters the patterns replaced in order notes, after the exact values of the order. Add
			 * country-specific identifiers (tax numbers, national phone formats) here.
			 *
			 * @param array  $patterns Regular expression => replacement: a string, or a callable that
			 *                         gets the matched text and returns its replacement.
			 * @param Hasher $hasher   The hasher, for fake values that match the rest of the run.
			 */
			$this->patterns = (array) apply_filters( 'nakedcat_staging_scrambler_note_patterns', $patterns, $hasher );
		}
		return $this->patterns;
	}

	/**
	 * Clean a text.
	 *
	 * @param string $text   The text.
	 * @param array  $values Original => fake, the exact values of the order.
	 * @return string
	 */
	public function clean( $text, $values ) {
		$text = (string) $text;
		if ( '' === trim( $text ) ) {
			return $text;
		}
		// Emails first, so a name is never replaced inside an address. Staff emails (the shop's own)
		// are kept.
		$context = $this->context;
		$text    = (string) preg_replace_callback(
			'/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i',
			function ( $found ) use ( $context ) {
				return $context->email( $found[0] );
			},
			$text
		);
		// Longest first, so "Ana Silva" is replaced before "Ana".
		uksort(
			$values,
			function ( $a, $b ) {
				return strlen( (string) $b ) - strlen( (string) $a );
			}
		);
		foreach ( $values as $original => $fake ) {
			$original = trim( (string) $original );
			if ( mb_strlen( $original ) < 3 || $original === $fake ) {
				continue;
			}
			$text = (string) preg_replace( '/(?<![\p{L}\p{N}])' . preg_quote( $original, '/' ) . '(?![\p{L}\p{N}])/iu', str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), (string) $fake ), $text );
		}
		foreach ( $this->patterns() as $pattern => $replacement ) {
			$text = is_callable( $replacement )
				? (string) preg_replace_callback(
					$pattern,
					function ( $found ) use ( $replacement ) {
						return (string) call_user_func( $replacement, $found[0] );
					},
					$text
				)
				: (string) preg_replace( $pattern, (string) $replacement, $text );
		}
		return $text;
	}
}
