<?php
/**
 * Block outside requests: the copy sends no HTTP request to a host that is not on the allowlist,
 * and logs each blocked request with its time, method and host.
 *
 * The guard acts on pre_http_request, so it covers everything that uses the WordPress HTTP API
 * (wp_remote_get(), wp_remote_post(), webhooks, API clients). Code that opens its own connection
 * (direct cURL calls, SDKs with their own HTTP client) does not pass through it.
 *
 * The log never holds the path, the query string, the headers or the body: they can carry keys and
 * personal data.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Environment;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block outside requests tool.
 */
class Block_Outbound extends Tool {

	/**
	 * Option with the log of blocked requests, not autoloaded.
	 */
	const LOG_OPTION = 'nakedcat_staging_scrambler_outbound_log';

	/**
	 * How many requests the log keeps.
	 */
	const LOG_SIZE = 100;

	/**
	 * Hosts that WordPress calls for updates, translations, plugin and theme data, and its assets.
	 * A leading "*." matches subdomains only.
	 */
	const WORDPRESS_HOSTS = array( 'wordpress.org', '*.wordpress.org', 'w.org', '*.w.org' );

	/**
	 * Hosts that are the machine itself.
	 */
	const LOCAL_HOSTS = array( 'localhost', '127.0.0.1', '::1' );

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'block-outbound';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Block outside requests', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'WordPress sends no HTTP request to a host outside the allowlist (webhooks, API calls, automation services). Blocked requests are logged with their method and host. This copy\'s own address, localhost and WordPress.org stay allowed.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guard() {
		add_filter( 'pre_http_request', array( $this, 'block_request' ), PHP_INT_MIN, 3 );
	}

	/**
	 * Refuse a request to a host that is not allowed, and log it.
	 *
	 * @param false|array|\WP_Error $pre  The answer so far.
	 * @param array                 $args Request arguments.
	 * @param string                $url  The address.
	 * @return false|array|\WP_Error
	 */
	public function block_request( $pre, $args, $url ) {
		if ( false !== $pre ) {
			return $pre;
		}
		if ( $this->is_allowed( $url, $args ) ) {
			return $pre;
		}
		$host = self::normalize_host( wp_parse_url( (string) $url, PHP_URL_HOST ) );
		$this->log( is_array( $args ) && isset( $args['method'] ) ? $args['method'] : 'GET', $host );
		return new \WP_Error(
			'nakedcat_staging_scrambler_outbound_blocked',
			sprintf(
				/* translators: %s: host */
				__( 'Request to %s blocked by Staging Scrambler: the host is not on the allowlist.', 'nakedcat-staging-scrambler' ),
				'' !== $host ? $host : __( '(unknown host)', 'nakedcat-staging-scrambler' )
			)
		);
	}

	/**
	 * Whether a request is allowed.
	 *
	 * @param string $url  The address.
	 * @param array  $args Request arguments.
	 * @return bool
	 */
	public function is_allowed( $url, $args = array() ) {
		$url     = (string) $url;
		$host    = self::normalize_host( wp_parse_url( $url, PHP_URL_HOST ) );
		$allowed = '' !== $host && self::host_matches( $host, $this->allowed_hosts() );
		if ( '' !== $host && Environment::is_production_host( $host ) ) {
			// The production website has its own filter, and the allowlist never opens it.
			$allowed = (bool) apply_filters( 'nakedcat_staging_scrambler_allow_production_request', false, $url );
		}
		/**
		 * Filters whether a request to a host outside the copy is allowed while outside requests are
		 * blocked. The default is whether the host is on the allowlist.
		 *
		 * @param bool   $allowed Whether it is allowed.
		 * @param string $url     The address.
		 * @param array  $args    Request arguments.
		 */
		return (bool) apply_filters( 'nakedcat_staging_scrambler_allow_outbound_request', $allowed, $url, $args );
	}

	/**
	 * The hosts of this copy: where home_url() and site_url() point.
	 *
	 * @return string[]
	 */
	public static function own_hosts() {
		$hosts = array();
		foreach ( array( home_url(), site_url() ) as $address ) {
			$host = self::normalize_host( wp_parse_url( $address, PHP_URL_HOST ) );
			if ( '' !== $host ) {
				$hosts[] = $host;
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * The hosts that are always allowed.
	 *
	 * @return string[]
	 */
	public static function builtin_hosts() {
		return array_merge( self::own_hosts(), self::LOCAL_HOSTS, self::WORDPRESS_HOSTS );
	}

	/**
	 * The hosts added in the options.
	 *
	 * @return string[]
	 */
	public function saved_hosts() {
		$settings = $this->settings();
		return isset( $settings['allowed_hosts'] ) && is_array( $settings['allowed_hosts'] ) ? array_map( 'strval', $settings['allowed_hosts'] ) : array();
	}

	/**
	 * The allowlist: the built-in hosts, the hosts of the options and the hosts of the filter.
	 *
	 * @param string[]|null $extra Hosts to use in place of the saved ones.
	 * @return string[] Hosts, some with a leading "*.".
	 */
	public function allowed_hosts( $extra = null ) {
		$hosts = array_merge( self::builtin_hosts(), null === $extra ? $this->saved_hosts() : $extra );
		/**
		 * Filters the hosts the copy may send requests to while outside requests are blocked. A host
		 * with a leading "*." matches its subdomains, not the host itself.
		 *
		 * @param string[] $hosts Hosts.
		 */
		$hosts = (array) apply_filters( 'nakedcat_staging_scrambler_allowed_hosts', $hosts );
		$list  = array();
		foreach ( $hosts as $host ) {
			if ( is_string( $host ) && '' !== trim( $host ) ) {
				$list[] = strtolower( trim( $host ) );
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Lowercase a host, without brackets (IPv6) or a trailing dot.
	 *
	 * @param mixed $host A host from wp_parse_url().
	 * @return string
	 */
	public static function normalize_host( $host ) {
		if ( ! is_string( $host ) ) {
			return '';
		}
		return rtrim( trim( strtolower( $host ), "[] \t\n\r\0\x0B" ), '.' );
	}

	/**
	 * Whether a host matches one of the allowed hosts.
	 *
	 * @param string   $host  A normalized host.
	 * @param string[] $allow Allowed hosts, some with a leading "*.".
	 * @return bool
	 */
	public static function host_matches( $host, $allow ) {
		foreach ( $allow as $pattern ) {
			if ( 0 === strpos( $pattern, '*.' ) ) {
				$suffix = substr( $pattern, 1 );
				if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
					return true;
				}
			} elseif ( $host === $pattern ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Read a list of hosts typed by a person: separated by commas, spaces or new lines. An address
	 * is cut down to its host.
	 *
	 * @param string|array $value The typed list.
	 * @return array{valid:string[],invalid:string[]}
	 */
	public static function parse_hosts( $value ) {
		$items = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value );
		$valid = array();
		$bad   = array();
		foreach ( (array) $items as $item ) {
			$item = trim( (string) $item );
			if ( '' === $item ) {
				continue;
			}
			$host = strtolower( $item );
			$host = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $host );
			$host = (string) preg_replace( '#[/?\#].*$#', '', $host );
			$host = (string) preg_replace( '#:\d+$#', '', $host );
			$host = rtrim( $host, '.' );
			if ( preg_match( '/^(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $host ) ) {
				$valid[] = $host;
			} else {
				$bad[] = $item;
			}
		}
		return array(
			'valid'   => array_values( array_unique( $valid ) ),
			'invalid' => $bad,
		);
	}

	/**
	 * Add a request to the log: the time, the method and the host, nothing else.
	 *
	 * @param mixed  $method The HTTP method.
	 * @param string $host   The host.
	 */
	protected function log( $method, $host ) {
		$method = strtoupper( (string) preg_replace( '/[^A-Za-z]/', '', (string) $method ) );
		$log    = self::get_log();
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'method' => '' !== $method ? substr( $method, 0, 10 ) : 'GET',
				'host'   => substr( $host, 0, 255 ),
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	/**
	 * The log, newest first.
	 *
	 * @return array
	 */
	public static function get_log() {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The tool's part of the posted form.
	 */
	public function options_from_form( $input ) {
		if ( ! isset( $input['allowed_hosts'] ) ) {
			return array();
		}
		$parsed = self::parse_hosts( is_array( $input['allowed_hosts'] ) ? '' : (string) $input['allowed_hosts'] );
		return array( 'allowed_hosts' => $parsed['valid'] );
	}

	/**
	 * {@inheritDoc}
	 *
	 * --allow-hosts=<host,host> Extra hosts that stay allowed. An empty value clears them. Without
	 * the argument, the saved hosts stay.
	 *
	 * @param array $assoc_args The associative arguments.
	 */
	public function options_from_cli( $assoc_args ) {
		if ( ! isset( $assoc_args['allow-hosts'] ) ) {
			return array();
		}
		if ( ! is_string( $assoc_args['allow-hosts'] ) ) {
			return new \WP_Error( 'invalid_allow_hosts', __( 'Invalid --allow-hosts value: use a comma-separated list of hosts.', 'nakedcat-staging-scrambler' ) );
		}
		$parsed = self::parse_hosts( $assoc_args['allow-hosts'] );
		if ( $parsed['invalid'] ) {
			/* translators: %s: the values that are not hosts */
			return new \WP_Error( 'invalid_allow_hosts', sprintf( __( 'Invalid --allow-hosts value "%s": use host names such as api.example.com or *.example.com.', 'nakedcat-staging-scrambler' ), implode( ', ', $parsed['invalid'] ) ) );
		}
		return array( 'allowed_hosts' => $parsed['valid'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_options() {
		printf(
			'<p><label for="nss-allowed-hosts"><strong>%1$s</strong></label><br><textarea id="nss-allowed-hosts" name="%2$s" rows="3" class="large-text code" placeholder="api.example.com&#10;*.example.org">%3$s</textarea></p>',
			esc_html__( 'Extra allowed hosts', 'nakedcat-staging-scrambler' ),
			esc_attr( $this->field_name( 'allowed_hosts' ) ),
			esc_textarea( implode( "\n", $this->saved_hosts() ) )
		);
		echo '<p class="description">' . esc_html__( 'One host per line. A leading *. allows the subdomains of a host. Always allowed:', 'nakedcat-staging-scrambler' ) . ' <code>' . esc_html( implode( ', ', self::builtin_hosts() ) ) . '</code></p>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		$extra = isset( $options['allowed_hosts'] ) && is_array( $options['allowed_hosts'] ) ? array_map( 'strval', $options['allowed_hosts'] ) : null;
		$lines = array(
			__( 'Requests to hosts outside the allowlist are blocked and logged with their time, method and host.', 'nakedcat-staging-scrambler' ),
			/* translators: %s: hosts */
			sprintf( __( 'Stays allowed, this copy: %s', 'nakedcat-staging-scrambler' ), implode( ', ', self::own_hosts() ) ),
			/* translators: %s: hosts */
			sprintf( __( 'Stays allowed, this machine: %s', 'nakedcat-staging-scrambler' ), implode( ', ', self::LOCAL_HOSTS ) ),
			/* translators: %s: hosts */
			sprintf( __( 'Stays allowed, WordPress updates and translations: %s', 'nakedcat-staging-scrambler' ), implode( ', ', self::WORDPRESS_HOSTS ) ),
		);
		$added = array_values( array_diff( $this->allowed_hosts( $extra ), self::builtin_hosts() ) );
		if ( $added ) {
			/* translators: %s: hosts */
			$lines[] = sprintf( __( 'Stays allowed, added by option or filter: %s', 'nakedcat-staging-scrambler' ), implode( ', ', $added ) );
		} else {
			$lines[] = __( 'No other host is allowed. Add hosts with --allow-hosts or the nakedcat_staging_scrambler_allowed_hosts filter.', 'nakedcat-staging-scrambler' );
		}
		return $lines;
	}

	/**
	 * {@inheritDoc}
	 */
	public function status() {
		if ( ! $this->is_enabled() ) {
			return parent::status();
		}
		$count = count( self::get_log() );
		/* translators: %d: number of requests */
		return sprintf( _n( 'on, %d request blocked', 'on, %d requests blocked', $count, 'nakedcat-staging-scrambler' ), $count );
	}
}
