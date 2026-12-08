<?php
/**
 * Deactivate known plugins: plugins from data/known-plugins.php that are active are deactivated,
 * without running their deactivation code (which may call their own service). Restore activates
 * the same plugins again, the same way.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Ledger;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivate known plugins tool.
 */
class Deactivate_Plugins extends Tool {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'deactivate-plugins';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Deactivate known plugins', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Deactivates plugins that reach the outside world on their own: newsletters, marketing, invoicing, catalog sync, shipping and backups.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * The known plugins.
	 *
	 * @return array Folder => entry.
	 */
	public static function known_plugins() {
		/**
		 * Filters the known plugins. See data/known-plugins.php for the format.
		 *
		 * @param array $plugins Folder => entry.
		 */
		return (array) apply_filters( 'nakedcat_staging_scrambler_known_plugins', require NAKEDCAT_STAGING_SCRAMBLER_DIR . '/data/known-plugins.php' );
	}

	/**
	 * The folder of a plugin file, or the file itself for a single-file plugin.
	 *
	 * @param string $plugin_file Plugin file, relative to the plugins folder.
	 * @return string
	 */
	public static function folder( $plugin_file ) {
		$dir = dirname( $plugin_file );
		return '.' === $dir ? $plugin_file : $dir;
	}

	/**
	 * The known plugins that are active.
	 *
	 * @return array Plugin file => entry, with "folder" added.
	 */
	public static function found() {
		$known = self::known_plugins();
		$found = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin_file ) {
			$folder = self::folder( $plugin_file );
			if ( isset( $known[ $folder ] ) ) {
				$found[ $plugin_file ] = array_merge( $known[ $folder ], array( 'folder' => $folder ) );
			}
		}
		return $found;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The tool's part of the posted form.
	 */
	public function options_from_form( $input ) {
		$selected = isset( $input['plugins'] ) && is_array( $input['plugins'] ) ? array_map( 'sanitize_text_field', array_keys( $input['plugins'] ) ) : array();
		return array( 'plugins' => array_values( array_intersect( $selected, array_keys( self::found() ) ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * --deactivate=default (the default: the plugins selected by default), all, none, or a comma
	 * list of folders.
	 *
	 * @param array $assoc_args The associative arguments.
	 */
	public function options_from_cli( $assoc_args ) {
		$value = isset( $assoc_args['deactivate'] ) ? trim( (string) $assoc_args['deactivate'] ) : 'default';
		$found = self::found();
		if ( 'none' === $value ) {
			return array( 'plugins' => array() );
		}
		if ( 'all' === $value ) {
			return array( 'plugins' => array_keys( $found ) );
		}
		if ( 'default' === $value ) {
			return array( 'plugins' => self::default_selection( $found ) );
		}
		$plugins = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $folder ) {
			$match = array_keys( wp_list_filter( $found, array( 'folder' => $folder ) ) );
			if ( ! $match ) {
				/* translators: %s: plugin folder */
				return new \WP_Error( 'unknown_plugin', sprintf( __( '"%s" is not an active known plugin. Run the known-plugins command to see them.', 'nakedcat-staging-scrambler' ), $folder ) );
			}
			$plugins = array_merge( $plugins, $match );
		}
		return array( 'plugins' => $plugins );
	}

	/**
	 * The plugins selected by default.
	 *
	 * @param array $found Active known plugins.
	 * @return string[]
	 */
	public static function default_selection( $found ) {
		return array_keys( wp_list_filter( $found, array( 'default' => true ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_options() {
		$found = self::found();
		$known = self::known_plugins();
		if ( ! $found ) {
			/* translators: %s: number of plugins on the list */
			echo '<p>' . esc_html( sprintf( _n( 'The %s plugin on the list is not active on this site, so there is nothing to deactivate.', 'None of the %s plugins on the list is active on this site, so there is nothing to deactivate.', count( $known ), 'nakedcat-staging-scrambler' ), number_format_i18n( count( $known ) ) ) ) . '</p>';
			$this->render_known_list( $known );
			return;
		}
		echo '<p>' . esc_html__( 'Found on this site:', 'nakedcat-staging-scrambler' ) . '</p>';
		$selected = self::default_selection( $found );
		echo '<table class="widefat striped"><tbody>';
		foreach ( $found as $plugin_file => $entry ) {
			printf(
				'<tr><td><label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> <strong>%4$s</strong></label> <code>%5$s</code></td><td>%6$s</td><td>%7$s</td></tr>',
				esc_attr( $this->field_name( 'plugins' ) ),
				esc_attr( $plugin_file ),
				checked( in_array( $plugin_file, $selected, true ), true, false ),
				esc_html( $entry['name'] ),
				esc_html( $entry['folder'] ),
				esc_html( $entry['category'] ),
				esc_html( $entry['reason'] )
			);
		}
		echo '</tbody></table>';
		$this->render_known_list( $known );
	}

	/**
	 * The whole list, folded, so it is clear what is looked for.
	 *
	 * @param array $known The known plugins.
	 */
	protected function render_known_list( $known ) {
		echo '<details><summary>' . esc_html__( 'The plugins on the list', 'nakedcat-staging-scrambler' ) . '</summary><ul>';
		foreach ( $known as $folder => $entry ) {
			printf( '<li><strong>%1$s</strong> <code>%2$s</code>: %3$s</li>', esc_html( $entry['name'] ), esc_html( $folder ), esc_html( $entry['reason'] ) );
		}
		echo '</ul></details>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		$plugins = isset( $options['plugins'] ) ? (array) $options['plugins'] : array();
		$found   = self::found();
		$lines   = array();
		foreach ( $plugins as $plugin_file ) {
			if ( isset( $found[ $plugin_file ] ) ) {
				/* translators: 1: plugin name, 2: why */
				$lines[] = sprintf( __( 'Deactivate %1$s: %2$s', 'nakedcat-staging-scrambler' ), $found[ $plugin_file ]['name'], $found[ $plugin_file ]['reason'] );
			}
		}
		if ( ! $lines ) {
			$lines[] = __( 'None of the plugins on the list is active on this site.', 'nakedcat-staging-scrambler' );
		}
		return $lines;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function apply( $options ) {
		$found   = self::found();
		$plugins = array_values( array_intersect( isset( $options['plugins'] ) ? (array) $options['plugins'] : array(), array_keys( $found ) ) );
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( $plugins ) {
			deactivate_plugins( $plugins, true );
		}
		$changes = Ledger::get( $this->id() );
		$before  = isset( $changes['plugins'] ) ? (array) $changes['plugins'] : array();
		Ledger::set( $this->id(), array( 'plugins' => array_values( array_unique( array_merge( $before, $plugins ) ) ) ) );
		$this->save_enabled( array() );
		$messages = array();
		foreach ( $plugins as $plugin_file ) {
			/* translators: %s: plugin name */
			$messages[] = sprintf( __( 'Deactivated %s.', 'nakedcat-staging-scrambler' ), $found[ $plugin_file ]['name'] );
		}
		return array(
			'ok'       => true,
			'messages' => $messages,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore() {
		$changes = Ledger::get( $this->id() );
		$plugins = isset( $changes['plugins'] ) ? (array) $changes['plugins'] : array();
		if ( ! function_exists( 'activate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$messages = array();
		$ok       = true;
		foreach ( $plugins as $plugin_file ) {
			if ( is_plugin_active( $plugin_file ) ) {
				continue;
			}
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
				/* translators: %s: plugin file */
				$messages[] = sprintf( __( '%s is no longer installed: not activated.', 'nakedcat-staging-scrambler' ), $plugin_file );
				continue;
			}
			$result = activate_plugin( $plugin_file, '', false, true );
			if ( is_wp_error( $result ) ) {
				$ok = false;
				/* translators: 1: plugin file, 2: error */
				$messages[] = sprintf( __( '%1$s could not be activated: %2$s', 'nakedcat-staging-scrambler' ), $plugin_file, $result->get_error_message() );
			} else {
				/* translators: %s: plugin file */
				$messages[] = sprintf( __( 'Activated %s.', 'nakedcat-staging-scrambler' ), $plugin_file );
			}
		}
		if ( $ok ) {
			Ledger::set( $this->id(), array() );
			$this->save_disabled();
		}
		return array(
			'ok'       => $ok,
			'messages' => $messages,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function status() {
		$changes = Ledger::get( $this->id() );
		$plugins = isset( $changes['plugins'] ) ? (array) $changes['plugins'] : array();
		if ( ! $plugins ) {
			return parent::status();
		}
		/* translators: %s: list of plugins */
		return sprintf( __( 'on, deactivated: %s', 'nakedcat-staging-scrambler' ), implode( ', ', $plugins ) );
	}
}
