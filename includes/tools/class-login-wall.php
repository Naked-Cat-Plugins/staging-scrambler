<?php
/**
 * Login wall: visitors who are not logged in get a 503 page with noindex.
 *
 * The login page, wp-admin, the REST API, admin-ajax, cron and WooCommerce's ?wc-api= callbacks
 * (payment notifications) never reach template_redirect, so they keep working. robots.txt and the
 * favicon are served normally.
 *
 * A secret bypass link sets a cookie that lets a tester browse as a guest, to test guest checkout.
 * The cookie's name contains "wordpress_no_cache", which the usual server cache rules (Nginx
 * FastCGI cache, WordOps, many hosts) already skip, so pages seen with it are never cached.
 *
 * On a multisite network the cookie name ends with the site ID: the sites of a network share the
 * cookie path, and on a subdomain network the cookie domain too, and each site has its own secret.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Page_Cache;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login wall tool.
 */
class Login_Wall extends Tool {

	/**
	 * Query argument of the bypass link.
	 */
	const QUERY_ARG = 'nakedcat-staging-scrambler-bypass';

	/**
	 * Bypass cookie name.
	 */
	const COOKIE = 'wordpress_no_cache_nakedcat_staging_scrambler_bypass';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'login-wall';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Login wall for visitors', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Visitors who are not logged in get a "staging copy" page (HTTP 503, noindex). Login, the REST API, AJAX, cron and payment notifications keep working. A secret link lets a tester browse as a guest.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guard() {
		add_action( 'init', array( $this, 'handle_bypass_link' ), 0 );
		add_action( 'template_redirect', array( $this, 'wall' ), -1000 );
	}

	/**
	 * The secret, created when missing.
	 *
	 * @return string
	 */
	protected function secret() {
		$settings = $this->settings();
		return isset( $settings['secret'] ) ? (string) $settings['secret'] : '';
	}

	/**
	 * The token in the bypass link.
	 *
	 * @return string
	 */
	protected function link_token() {
		return substr( hash_hmac( 'sha256', 'link', $this->secret() ), 0, 32 );
	}

	/**
	 * The value of the bypass cookie.
	 *
	 * @return string
	 */
	protected function cookie_value() {
		return hash_hmac( 'sha256', 'cookie', $this->secret() );
	}

	/**
	 * The bypass link.
	 *
	 * @return string
	 */
	public function bypass_link() {
		if ( '' === $this->secret() ) {
			return '';
		}
		return add_query_arg( self::QUERY_ARG, $this->link_token(), home_url( '/' ) );
	}

	/**
	 * The name of the bypass cookie for this site.
	 *
	 * @return string
	 */
	public static function cookie_name() {
		return is_multisite() ? self::COOKIE . '_' . get_current_blog_id() : self::COOKIE;
	}

	/**
	 * Whether the request carries a valid bypass cookie.
	 *
	 * @return bool
	 */
	public function has_bypass_cookie() {
		$name = self::cookie_name();
		if ( '' === $this->secret() || empty( $_COOKIE[ $name ] ) ) {
			return false;
		}
		return hash_equals( $this->cookie_value(), sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) );
	}

	/**
	 * Set or remove the bypass cookie when the bypass link is visited.
	 */
	public function handle_bypass_link() {
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) || '' === $this->secret() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$path  = COOKIEPATH ? COOKIEPATH : '/';
		if ( 'off' === $token ) {
			setcookie( self::cookie_name(), '', time() - YEAR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
		} elseif ( hash_equals( $this->link_token(), $token ) ) {
			setcookie(
				self::cookie_name(),
				$this->cookie_value(),
				array(
					'expires'  => time() + 30 * DAY_IN_SECONDS,
					'path'     => $path,
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		} else {
			return;
		}
		nocache_headers();
		wp_safe_redirect( remove_query_arg( self::QUERY_ARG ) );
		exit;
	}

	/**
	 * Who passes the wall.
	 *
	 * @return bool
	 */
	public function passes() {
		if ( is_user_logged_in() || is_robots() || is_favicon() ) {
			return true;
		}
		if ( $this->has_bypass_cookie() ) {
			// A guest page must never be cached and then served to other visitors.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			return true;
		}
		/**
		 * Filters whether the current request passes the login wall.
		 *
		 * @param bool $passes Whether it passes.
		 */
		return (bool) apply_filters( 'nakedcat_staging_scrambler_login_wall_passes', false );
	}

	/**
	 * Send the wall page to visitors who do not pass.
	 */
	public function wall() {
		if ( $this->passes() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		status_header( 503 );
		header( 'Retry-After: 3600' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		$title = get_bloginfo( 'name' );
		$text  = __( 'This is a copy of the website, used for testing. It is not open to visitors.', 'nakedcat-staging-scrambler' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php echo esc_attr( get_option( 'blog_charset' ) ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $title ); ?></title>
	<style>
		body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f6f7f7; color: #1d2327; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; line-height: 1.6; text-align: center; }
		main { max-width: 600px; padding: 2em 1.5em; }
		h1 { margin: 0 0 0.75em; font-size: 2em; line-height: 1.2; }
		p { margin: 0 0 1em; font-size: 1.125em; }
	</style>
</head>
<body>
	<main>
		<h1><?php echo esc_html( $title ); ?></h1>
		<p><?php echo esc_html( $text ); ?></p>
		<p><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Log in', 'nakedcat-staging-scrambler' ); ?></a></p>
	</main>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The tool's part of the posted form.
	 */
	public function options_from_form( $input ) {
		return array( 'rotate' => ! empty( $input['rotate'] ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * --rotate-bypass creates a new bypass link; the current one stops working.
	 *
	 * @param array $assoc_args The associative arguments.
	 */
	public function options_from_cli( $assoc_args ) {
		return array( 'rotate' => ! empty( $assoc_args['rotate-bypass'] ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_options() {
		$link = $this->is_enabled() ? $this->bypass_link() : '';
		if ( '' !== $link ) {
			echo '<p>' . esc_html__( 'Bypass link, to browse as a guest (sets a cookie for 30 days):', 'nakedcat-staging-scrambler' ) . '<br><input type="text" readonly class="large-text code" value="' . esc_attr( $link ) . '" onclick="this.select()"></p>';
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: query argument */
					__( 'To stop browsing as a guest, add ?%s=off to any address.', 'nakedcat-staging-scrambler' ),
					self::QUERY_ARG
				)
			) . '</p>';
		}
		printf(
			'<p><label><input type="checkbox" name="%1$s" value="1"> %2$s</label></p>',
			esc_attr( $this->field_name( 'rotate' ) ),
			esc_html__( 'Create a new bypass link (the current one stops working)', 'nakedcat-staging-scrambler' )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function apply( $options ) {
		$rotate = ! empty( $options['rotate'] );
		unset( $options['rotate'] );
		if ( $rotate || '' === $this->secret() ) {
			$options['secret'] = wp_generate_password( 64, false, false );
		}
		$this->save_enabled( $options );
		$purged = Page_Cache::purge_all();
		if ( $purged ) {
			/* translators: %s: list of caches */
			$cache_message = sprintf( __( 'Page caches cleared: %s. Check that no other cache (hosting, CDN) still serves pages to visitors.', 'nakedcat-staging-scrambler' ), implode( ', ', $purged ) );
		} else {
			$cache_message = __( 'No page cache plugin found. If the hosting or a CDN caches pages, clear that cache, or visitors keep seeing cached pages.', 'nakedcat-staging-scrambler' );
		}
		return array(
			'ok'       => true,
			'messages' => array_filter(
				array(
					/* translators: %s: bypass link */
					sprintf( __( 'Bypass link: %s', 'nakedcat-staging-scrambler' ), $this->bypass_link() ),
					$cache_message,
				)
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore() {
		$this->save_disabled();
		Page_Cache::purge_all();
		return array(
			'ok'       => true,
			'messages' => array(),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		return array( __( 'Visitors who are not logged in get the "staging copy" page. A bypass link is created.', 'nakedcat-staging-scrambler' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function status() {
		if ( ! $this->is_enabled() ) {
			return parent::status();
		}
		/* translators: %s: bypass link */
		return sprintf( __( 'on, bypass link %s', 'nakedcat-staging-scrambler' ), $this->bypass_link() );
	}
}
