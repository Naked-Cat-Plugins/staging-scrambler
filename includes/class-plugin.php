<?php
/**
 * Main plugin class: checks the requirements, loads the tools, and hooks their guards when the
 * copy is armed.
 *
 * On a multisite network, each site is armed on its own: the guards of a request are the ones of
 * the site it is for.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin.
 */
class Plugin {

	/**
	 * Action Scheduler group of this plugin's batches.
	 */
	const AS_GROUP = 'nakedcat-staging-scrambler';

	/**
	 * The instance.
	 *
	 * @var Plugin|null
	 */
	protected static $instance = null;

	/**
	 * The tools, by ID.
	 *
	 * @var Tools\Tool[]|null
	 */
	protected $tools = null;

	/**
	 * Get the instance, creating it on the first call.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	/**
	 * Why the plugin cannot run on this install, or an empty string.
	 *
	 * @return string
	 */
	public static function requirements_error() {
		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, NAKEDCAT_STAGING_SCRAMBLER_MIN_WC, '<' ) ) {
			return sprintf(
				/* translators: 1: required WooCommerce version, 2: installed WooCommerce version */
				__( 'Staging Scrambler needs WooCommerce %1$s or newer (this install has %2$s) and does nothing until WooCommerce is updated.', 'nakedcat-staging-scrambler' ),
				NAKEDCAT_STAGING_SCRAMBLER_MIN_WC,
				WC_VERSION
			);
		}
		return '';
	}

	/**
	 * Hook everything.
	 */
	protected function init() {
		load_plugin_textdomain( 'nakedcat-staging-scrambler', false, dirname( plugin_basename( NAKEDCAT_STAGING_SCRAMBLER_FILE ) ) . '/languages' );
		if ( '' !== self::requirements_error() ) {
			add_action( 'admin_notices', array( $this, 'requirements_notice' ) );
			return;
		}
		Job::hooks();
		if ( Environment::is_armed() ) {
			$this->arm();
		}
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 999 );
		if ( is_admin() ) {
			new Admin( $this );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'nakedcat-staging-scrambler', new CLI( $this ) );
		}
	}

	/**
	 * Whether the plugin is active on the current site, for the site or for the whole network.
	 * Used when WP-CLI goes through every site of a network: on a site where the plugin is not
	 * active, its guards never load.
	 *
	 * @return bool
	 */
	public static function is_active_on_site() {
		$basename = plugin_basename( NAKEDCAT_STAGING_SCRAMBLER_FILE );
		if ( in_array( $basename, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $basename ] );
	}

	/**
	 * Show why the plugin does not run, to users who can deal with it.
	 */
	public function requirements_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html( self::requirements_error() ) . '</p></div>';
	}

	/**
	 * The tools, in the order they run.
	 *
	 * @return Tools\Tool[] By ID.
	 */
	public function tools() {
		if ( null === $this->tools ) {
			$list = array(
				new Tools\Scramble_Users_Orders(),
				new Tools\Scramble_Comments(),
				new Tools\Block_Email(),
				new Tools\Block_Outbound(),
				new Tools\Payments(),
				new Tools\Hold_Scheduled_Tasks(),
				new Tools\Deactivate_Plugins(),
				new Tools\Discourage_Search(),
				new Tools\Login_Wall(),
				new Tools\Environment_Type(),
			);
			/**
			 * Filters the tools. Each must extend NakedCatPlugins\Staging_Scrambler\Tools\Tool.
			 *
			 * @param Tools\Tool[] $list The tools, in the order they run.
			 */
			$list        = (array) apply_filters( 'nakedcat_staging_scrambler_tools', $list );
			$this->tools = array();
			foreach ( $list as $tool ) {
				if ( $tool instanceof Tools\Tool ) {
					$this->tools[ $tool->id() ] = $tool;
				}
			}
		}
		return $this->tools;
	}

	/**
	 * One tool.
	 *
	 * @param string $id The tool ID.
	 * @return Tools\Tool|null
	 */
	public function tool( $id ) {
		$tools = $this->tools();
		return isset( $tools[ $id ] ) ? $tools[ $id ] : null;
	}

	/**
	 * Hook the guards of the tools that are on, and block requests to the production website.
	 */
	protected function arm() {
		foreach ( $this->tools() as $tool ) {
			if ( $tool->is_enabled() && '' === $tool->unavailable_reason() ) {
				$tool->guard();
			}
		}
		add_filter( 'pre_http_request', array( $this, 'block_production_requests' ), PHP_INT_MAX, 3 );
	}

	/**
	 * Refuse HTTP requests from the copy to the production website: webhooks, REST calls and
	 * anything else that would act on the real shop.
	 *
	 * @param false|array|\WP_Error $pre  The answer so far.
	 * @param array                 $args Request arguments.
	 * @param string                $url  The address.
	 * @return false|array|\WP_Error
	 */
	public function block_production_requests( $pre, $args, $url ) {
		unset( $args );
		if ( false !== $pre ) {
			return $pre;
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( Environment::is_production_host( $host ) ) {
			/**
			 * Filters whether a request to the production website is allowed.
			 *
			 * @param bool   $allowed Whether it is allowed.
			 * @param string $url     The address.
			 */
			if ( ! apply_filters( 'nakedcat_staging_scrambler_allow_production_request', false, $url ) ) {
				return new \WP_Error( 'nakedcat_staging_scrambler_blocked', __( 'Request to the production website blocked by Staging Scrambler.', 'nakedcat-staging-scrambler' ) );
			}
		}
		return $pre;
	}

	/**
	 * Admin bar node: whether the guards act on this copy.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 */
	public function admin_bar( $wp_admin_bar ) {
		if ( ! current_user_can( Admin::capability() ) ) {
			return;
		}
		$armed  = Environment::is_armed();
		$moved  = Environment::was_moved();
		$any_on = (bool) array_filter(
			$this->tools(),
			function ( $tool ) {
				return $tool->reversible() && $tool->is_enabled();
			}
		);
		if ( ! $armed && ! $moved && ! $any_on ) {
			return;
		}
		if ( $armed && $any_on ) {
			$color = '#00a32a';
			$title = __( 'Staging: protected', 'nakedcat-staging-scrambler' );
		} else {
			$color = '#d63638';
			$title = __( 'Staging: NOT protected', 'nakedcat-staging-scrambler' );
		}
		$wp_admin_bar->add_node(
			array(
				'id'    => 'nakedcat-staging-scrambler',
				'title' => '<span style="background:' . esc_attr( $color ) . ';color:#fff;padding:0 8px;display:inline-block;">' . esc_html( $title ) . '</span>',
				'href'  => admin_url( 'tools.php?page=nakedcat-staging-scrambler' ),
			)
		);
	}
}
