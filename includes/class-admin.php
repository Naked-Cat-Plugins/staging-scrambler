<?php
/**
 * The wp-admin screen: Tools > Staging Scrambler.
 *
 * On a multisite network, each site has its own screen, for super admins only: some guards act on
 * the whole network (wp-config.php, plugins active for the network). The Network Admin plugins
 * list links to the main site's screen.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen.
 */
class Admin {

	/**
	 * Page slug.
	 */
	const PAGE = 'nakedcat-staging-scrambler';

	/**
	 * Capability needed on a single site.
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Capability needed on a multisite network.
	 */
	const NETWORK_CAPABILITY = 'manage_network_options';

	/**
	 * The plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_' . self::PAGE, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'moved_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( NAKEDCAT_STAGING_SCRAMBLER_FILE ), array( $this, 'action_links' ) );
		add_filter( 'network_admin_plugin_action_links_' . plugin_basename( NAKEDCAT_STAGING_SCRAMBLER_FILE ), array( $this, 'network_action_links' ) );
	}

	/**
	 * The capability needed to use the screen.
	 *
	 * @return string
	 */
	public static function capability() {
		return is_multisite() ? self::NETWORK_CAPABILITY : self::CAPABILITY;
	}

	/**
	 * Add the page under Tools.
	 */
	public function menu() {
		add_management_page(
			__( 'Staging Scrambler', 'nakedcat-staging-scrambler' ),
			__( 'Staging Scrambler', 'nakedcat-staging-scrambler' ),
			self::capability(),
			self::PAGE,
			array( $this, 'page' )
		);
	}

	/**
	 * Link to the page from the plugins list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( $this->page_url() ) . '">' . esc_html__( 'Tools', 'nakedcat-staging-scrambler' ) . '</a>' );
		return $links;
	}

	/**
	 * Link to the main site's page from the Network Admin plugins list, when the plugin is active
	 * there.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function network_action_links( $links ) {
		if ( ! Plugin::is_active_on_site() ) {
			return $links;
		}
		array_unshift( $links, '<a href="' . esc_url( get_admin_url( get_main_site_id(), 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Tools (main site)', 'nakedcat-staging-scrambler' ) . '</a>' );
		return $links;
	}

	/**
	 * The page address.
	 *
	 * @return string
	 */
	protected function page_url() {
		return admin_url( 'tools.php?page=' . self::PAGE );
	}

	/**
	 * Warn on every admin page when the copy was moved and the guards stopped.
	 */
	public function moved_notice() {
		if ( ! current_user_can( self::capability() ) || ! Environment::was_moved() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'tools_page_' . self::PAGE === $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Staging Scrambler: this copy was confirmed at another address or folder, so email, payments and the other guards are NOT acting here.', 'nakedcat-staging-scrambler' ),
			esc_url( $this->page_url() ),
			esc_html__( 'Confirm this copy', 'nakedcat-staging-scrambler' )
		);
	}

	/**
	 * Key of the transient with the last result for the current user.
	 *
	 * @return string
	 */
	protected function result_key() {
		return 'nakedcat_staging_scrambler_result_' . get_current_user_id();
	}

	/**
	 * Handle the form.
	 */
	public function handle() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nakedcat-staging-scrambler' ), 403 );
		}
		check_admin_referer( self::PAGE );
		$input  = isset( $_POST['nakedcat_staging_scrambler'] ) && is_array( $_POST['nakedcat_staging_scrambler'] ) ? wp_unslash( $_POST['nakedcat_staging_scrambler'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$runner = new Runner( $this->plugin );
		$result = array( 'do' => $do );

		if ( 'resume' === $do ) {
			if ( Job::resume() && Job::schedule() ) {
				$result['notice'] = __( 'The job goes on in the background.', 'nakedcat-staging-scrambler' );
			} else {
				$result['errors'] = array( __( 'The job could not be resumed.', 'nakedcat-staging-scrambler' ) );
			}
		} elseif ( 'stop' === $do ) {
			if ( empty( $input['stop_confirmed'] ) ) {
				$result['errors'] = array( __( 'Tick the box to confirm stopping the job.', 'nakedcat-staging-scrambler' ) );
			} else {
				Job::stop();
				$result['notice'] = __( 'Job stopped. What was scrambled stays scrambled.', 'nakedcat-staging-scrambler' );
			}
		} elseif ( 'restore' === $do ) {
			if ( empty( $input['restore_confirmed'] ) ) {
				$result['errors'] = array( __( 'Tick the box to confirm the restore.', 'nakedcat-staging-scrambler' ) );
			} else {
				$result['results'] = $runner->restore( null, 'admin' );
			}
		} else {
			$tool_ids = isset( $input['tools'] ) && is_array( $input['tools'] ) ? array_map( 'sanitize_key', array_keys( $input['tools'] ) ) : array();
			$options  = array();
			foreach ( $tool_ids as $id ) {
				$tool = $this->plugin->tool( $id );
				if ( $tool ) {
					$options[ $id ] = $tool->options_from_form( isset( $input['options'][ $id ] ) && is_array( $input['options'][ $id ] ) ? $input['options'][ $id ] : array() );
				}
			}
			$request        = array(
				'tools'            => $tool_ids,
				'confirm_url'      => isset( $input['confirm_url'] ) ? sanitize_text_field( $input['confirm_url'] ) : '',
				'production_url'   => isset( $input['production_url'] ) ? sanitize_text_field( $input['production_url'] ) : '',
				'backup_confirmed' => ! empty( $input['backup_confirmed'] ),
			);
			$result['form'] = array(
				'tools'          => $tool_ids,
				'production_url' => $request['production_url'],
			);
			// Checked before the dry run below, which counts as the dry run a later Run needs.
			$errors = 'run' === $do ? $runner->validate( $request ) : array();
			if ( 'run' === $do && ! $errors ) {
				$result['results'] = $runner->run( $request, $options, 'admin' );
			} else {
				$result['errors'] = $errors;
				$result['report'] = $runner->dry_run( $tool_ids, $options );
			}
		}
		set_transient( $this->result_key(), $result, HOUR_IN_SECONDS );
		wp_safe_redirect( $this->page_url() );
		exit;
	}

	/**
	 * Print the page.
	 */
	public function page() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$result = get_transient( $this->result_key() );
		delete_transient( $this->result_key() );
		$result = is_array( $result ) ? $result : array();
		$form   = isset( $result['form'] ) ? $result['form'] : array();
		include __DIR__ . '/views/page.php';
	}

	/**
	 * The plugin, for the view.
	 *
	 * @return Plugin
	 */
	public function plugin() {
		return $this->plugin;
	}

	/**
	 * A button that copies a value to the clipboard.
	 *
	 * @param string $value The value.
	 * @param bool   $display Print it, or return it.
	 * @return string
	 */
	public function copy_button( $value, $display = true ) {
		$html = sprintf(
			'<button type="button" class="button button-small nss-copy" data-copy="%1$s" title="%2$s"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="screen-reader-text">%2$s</span></button>',
			esc_attr( $value ),
			esc_attr__( 'Copy', 'nakedcat-staging-scrambler' )
		);
		if ( $display ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		return $html;
	}
}
