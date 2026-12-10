<?php
/**
 * Where this database is running: the confirmed staging address, the production address, and
 * whether the guards may act here.
 *
 * Nothing is stored as a plain address. A search-replace run when the database is copied to
 * another address rewrites plain addresses, which would make the stored value follow the copy;
 * hashes are left alone, so a copy at a new address no longer matches and the guards stop.
 *
 * On a multisite network every value is kept per site, in the site's own options: each site is
 * confirmed at its own address and has its own production address.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Environment checks.
 */
class Environment {

	/**
	 * Salt for the hashes, so they are not plain hashes of an address anyone can compute.
	 */
	const SALT = 'nakedcat-staging-scrambler/1';

	/**
	 * Normalize an address to host and path, lowercase, without scheme, "www." kept.
	 *
	 * @param string $url An address, with or without scheme.
	 * @return string Host and path, e.g. "staging.example.com/shop", or an empty string.
	 */
	public static function normalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) {
			$url = 'http://' . $url;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host ) {
			return '';
		}
		$port = wp_parse_url( $url, PHP_URL_PORT );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return strtolower( $host . ( $port ? ':' . $port : '' ) . untrailingslashit( $path ) );
	}

	/**
	 * The host of an address, lowercase.
	 *
	 * @param string $url An address.
	 * @return string
	 */
	public static function host( $url ) {
		$normalized = self::normalize_url( $url );
		return strtolower( (string) strtok( $normalized, '/' ) );
	}

	/**
	 * Salted hash of a value.
	 *
	 * @param string $value The value.
	 * @return string
	 */
	public static function hash( $value ) {
		return hash( 'sha256', self::SALT . '|' . $value );
	}

	/**
	 * The home address as saved in the database.
	 *
	 * Read from the options table, not through home_url(): some hosts define WP_HOME from the Host
	 * header of the request, which any visitor can change, and that must not decide whether the
	 * guards act.
	 *
	 * @return string
	 */
	public static function stored_home() {
		$alloptions = wp_load_alloptions();
		if ( isset( $alloptions['home'] ) ) {
			return (string) $alloptions['home'];
		}
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'home' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The current address, normalized, as the user is asked to type it.
	 *
	 * @return string
	 */
	public static function current_address() {
		return self::normalize_url( self::stored_home() );
	}

	/**
	 * Fingerprint of this copy: its address and the folder WordPress is installed in.
	 *
	 * @return string
	 */
	public static function current_fingerprint() {
		$path = (string) apply_filters( 'nakedcat_staging_scrambler_fingerprint_path', untrailingslashit( wp_normalize_path( ABSPATH ) ) );
		return self::hash( self::current_address() . '|' . $path );
	}

	/**
	 * Whether the environment type is set to production explicitly, by the constant or the
	 * environment variable. WordPress reports "production" when nothing is set, which says nothing.
	 *
	 * @return bool
	 */
	public static function is_explicit_production() {
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) ) {
			return 'production' === WP_ENVIRONMENT_TYPE;
		}
		$env = getenv( 'WP_ENVIRONMENT_TYPE' );
		return false !== $env && 'production' === $env;
	}

	/**
	 * Whether the current address is the production address the user gave.
	 *
	 * @return bool
	 */
	public static function is_production_address() {
		$production = Settings::get( 'production' );
		if ( empty( $production['address_hash'] ) ) {
			return false;
		}
		$current = self::current_address();
		return hash_equals( $production['address_hash'], self::hash( $current ) )
			|| hash_equals( $production['address_hash'], self::hash( self::toggle_www( $current ) ) );
	}

	/**
	 * Add or remove "www." at the start of an address.
	 *
	 * @param string $address A normalized address.
	 * @return string
	 */
	public static function toggle_www( $address ) {
		return 0 === strpos( $address, 'www.' ) ? substr( $address, 4 ) : 'www.' . $address;
	}

	/**
	 * Whether this looks like a live address: a bare domain or its "www.", with no subdomain.
	 * Only used to add a line to the warning, never to refuse.
	 *
	 * @param string|null $host The host; null for this copy's.
	 * @return bool
	 */
	public static function looks_like_live_address( $host = null ) {
		$host = null === $host ? self::host( self::stored_home() ) : strtolower( $host );
		if ( '' === $host || false !== strpos( $host, ':' ) || preg_match( '/^[0-9.]+$/', $host ) ) {
			return false;
		}
		if ( preg_match( '/\.(local|localhost|test|invalid|example|lan)$/', $host ) ) {
			return false;
		}
		$labels = explode( '.', preg_replace( '/^www\./', '', $host ) );
		// Two labels (example.com), or three with a two-letter second-level part (example.com.pt, example.co.uk).
		if ( count( $labels ) === 2 ) {
			return true;
		}
		return count( $labels ) === 3 && strlen( $labels[1] ) <= 3 && strlen( $labels[2] ) === 2;
	}

	/**
	 * Why the tools may not run here, or an empty string when they may.
	 *
	 * @return string
	 */
	public static function refusal_reason() {
		if ( self::is_explicit_production() ) {
			return __( 'WP_ENVIRONMENT_TYPE is set to "production" on this install.', 'nakedcat-staging-scrambler' );
		}
		if ( self::is_production_address() ) {
			return __( 'This is the production address.', 'nakedcat-staging-scrambler' );
		}
		return '';
	}

	/**
	 * Whether this copy was confirmed at the address and folder it is running at now.
	 *
	 * @return bool
	 */
	public static function is_confirmed() {
		$staging = Settings::get( 'staging' );
		return ! empty( $staging['fingerprint'] ) && hash_equals( $staging['fingerprint'], self::current_fingerprint() );
	}

	/**
	 * Whether the guards act: confirmed here, and nothing says this is production.
	 *
	 * @return bool
	 */
	public static function is_armed() {
		$armed = self::is_confirmed() && '' === self::refusal_reason();
		/**
		 * Filters whether the guards act on this request.
		 *
		 * @param bool $armed Whether the copy was confirmed at this address and is not production.
		 */
		return (bool) apply_filters( 'nakedcat_staging_scrambler_armed', $armed );
	}

	/**
	 * Whether a copy was confirmed before, at another address or folder: it was moved.
	 *
	 * @return bool
	 */
	public static function was_moved() {
		$staging = Settings::get( 'staging' );
		return ! empty( $staging['fingerprint'] ) && ! self::is_confirmed();
	}

	/**
	 * Check the address typed by the user against the current one.
	 *
	 * @param string $typed The address as typed.
	 * @return bool
	 */
	public static function matches_current_address( $typed ) {
		$typed = self::normalize_url( $typed );
		return '' !== $typed && $typed === self::current_address();
	}

	/**
	 * Remember this copy as confirmed, and the production address.
	 *
	 * @param string $production_url The production address; empty keeps the saved one.
	 */
	public static function confirm( $production_url ) {
		Settings::set(
			'staging',
			array(
				'fingerprint'  => self::current_fingerprint(),
				'confirmed_at' => time(),
			)
		);
		$address = self::normalize_url( $production_url );
		if ( '' === $address ) {
			return;
		}
		Settings::set(
			'production',
			array(
				'address_hash' => self::hash( $address ),
				'host_hash'    => self::hash( self::host( $address ) ),
				// Reversed and encoded, so a search-replace does not rewrite it, but it can still be shown.
				'display'      => base64_encode( strrev( $address ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			)
		);
	}

	/**
	 * The production address, for display.
	 *
	 * @return string
	 */
	public static function production_address() {
		$production = Settings::get( 'production' );
		if ( empty( $production['display'] ) ) {
			return '';
		}
		return strrev( (string) base64_decode( $production['display'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	/**
	 * Whether a host is the production host.
	 *
	 * @param string $host A host.
	 * @return bool
	 */
	public static function is_production_host( $host ) {
		$production = Settings::get( 'production' );
		$host       = strtolower( (string) $host );
		if ( empty( $production['host_hash'] ) || '' === $host ) {
			return false;
		}
		// A copy in a folder of the production domain shares its host: nothing can be told apart by host.
		$own = self::host( self::stored_home() );
		if ( $host === $own || self::toggle_www( $host ) === $own ) {
			return false;
		}
		return hash_equals( $production['host_hash'], self::hash( $host ) )
			|| hash_equals( $production['host_hash'], self::hash( self::toggle_www( $host ) ) );
	}

	/**
	 * The production address of a site of a network, worked out from the main site's addresses.
	 *
	 * A subdirectory site keeps its path below the production main address, and a subdomain site
	 * keeps its subdomain in front of the production main host ("www." left out). A site at any
	 * other address (a mapped domain) has no derived address.
	 *
	 * @param string $site_address       The site's address.
	 * @param string $main_address       The main site's address.
	 * @param string $main_production    The main site's production address.
	 * @return string The normalized production address, or an empty string.
	 */
	public static function derive_production_address( $site_address, $main_address, $main_production ) {
		$site       = self::normalize_url( $site_address );
		$main       = self::normalize_url( $main_address );
		$production = self::normalize_url( $main_production );
		if ( '' === $site || '' === $main || '' === $production ) {
			return '';
		}
		if ( $site === $main ) {
			return $production;
		}
		if ( 0 === strpos( $site, $main . '/' ) ) {
			return $production . substr( $site, strlen( $main ) );
		}
		$site_host       = self::host( $site );
		$main_host       = self::host( $main );
		$production_host = self::host( $production );
		$suffix          = '.' . $main_host;
		if ( substr( $site, strlen( $site_host ) ) !== substr( $main, strlen( $main_host ) ) || strlen( $site_host ) <= strlen( $suffix ) || substr( $site_host, -strlen( $suffix ) ) !== $suffix ) {
			return '';
		}
		$subdomain = substr( $site_host, 0, -strlen( $suffix ) );
		return $subdomain . '.' . preg_replace( '/^www\./', '', $production_host ) . substr( $production, strlen( $production_host ) );
	}

	/**
	 * Validate the production address given by the user.
	 *
	 * @param string $production_url The production address.
	 * @return string An error message, or an empty string when it is valid.
	 */
	public static function validate_production_url( $production_url ) {
		$address = self::normalize_url( $production_url );
		if ( '' === $address ) {
			return __( 'Enter the address of the production website.', 'nakedcat-staging-scrambler' );
		}
		$current = self::current_address();
		if ( $address === $current || self::toggle_www( $address ) === $current ) {
			return __( 'The production address cannot be this copy\'s address.', 'nakedcat-staging-scrambler' );
		}
		return '';
	}
}
