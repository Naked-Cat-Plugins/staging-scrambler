<?php
/**
 * Base class for a tool: one checkbox in wp-admin and one value of --tools in WP-CLI, with the
 * same ID.
 *
 * Reversible tools act through guard(), which runs on every request while the tool is on and the
 * copy is armed (see Environment::is_armed()), plus any change apply() records in the Ledger for
 * restore() to undo. Irreversible tools change data once, in batches, and have nothing to restore.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Settings;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tool.
 */
abstract class Tool {

	/**
	 * The ID: the checkbox name in wp-admin and the value in --tools.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Short name.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * What the tool does, one or two sentences.
	 *
	 * @return string
	 */
	abstract public function description();

	/**
	 * Whether restore can undo the tool.
	 *
	 * @return bool
	 */
	public function reversible() {
		return true;
	}

	/**
	 * Whether the tool is selected by default.
	 *
	 * @return bool
	 */
	public function default_on() {
		return true;
	}

	/**
	 * Why the tool cannot be used on this install, or an empty string.
	 *
	 * @return string
	 */
	public function unavailable_reason() {
		return '';
	}

	/**
	 * Warning shown in red next to the tool, for irreversible tools.
	 *
	 * @return string
	 */
	public function warning() {
		return '';
	}

	/**
	 * The tool's saved settings.
	 *
	 * @return array
	 */
	public function settings() {
		return Settings::tool( $this->id() );
	}

	/**
	 * Whether the tool is on.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		$settings = $this->settings();
		return ! empty( $settings['enabled'] );
	}

	/**
	 * Hook the guards. Called on every request while the tool is on and the copy is armed.
	 */
	public function guard() {
	}

	/**
	 * Options taken from the wp-admin form.
	 *
	 * @param array $input The tool's part of the posted form, unslashed.
	 * @return array
	 */
	public function options_from_form( $input ) {
		unset( $input );
		return array();
	}

	/**
	 * Options taken from the WP-CLI arguments.
	 *
	 * @param array $assoc_args The associative arguments.
	 * @return array|\WP_Error
	 */
	public function options_from_cli( $assoc_args ) {
		unset( $assoc_args );
		return array();
	}

	/**
	 * Print the tool's options in the wp-admin form. Field names go under
	 * nakedcat_staging_scrambler[options][<tool id>].
	 */
	public function render_options() {
	}

	/**
	 * What running the tool would do, without doing it.
	 *
	 * @param array $options The options.
	 * @return string[] Lines of text.
	 */
	public function dry_run( $options ) {
		unset( $options );
		return array();
	}

	/**
	 * Switch the tool on, and make any change it needs.
	 *
	 * @param array $options The options.
	 * @return array{ok:bool,messages:string[]}
	 */
	public function apply( $options ) {
		$this->save_enabled( $options );
		return array(
			'ok'       => true,
			'messages' => array(),
		);
	}

	/**
	 * Undo what apply() changed and switch the tool off.
	 *
	 * @return array{ok:bool,messages:string[]}
	 */
	public function restore() {
		$this->save_disabled();
		return array(
			'ok'       => true,
			'messages' => array(),
		);
	}

	/**
	 * One line on the tool's state, for status.
	 *
	 * @return string
	 */
	public function status() {
		return $this->is_enabled() ? __( 'on', 'nakedcat-staging-scrambler' ) : __( 'off', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Save the tool as on, with its options.
	 *
	 * @param array $options The options.
	 */
	protected function save_enabled( $options ) {
		Settings::set_tool(
			$this->id(),
			array_merge(
				$this->settings(),
				$options,
				array(
					'enabled'    => true,
					'applied_at' => time(),
				)
			)
		);
	}

	/**
	 * Save the tool as off, keeping settings worth keeping (a secret, chosen options).
	 */
	protected function save_disabled() {
		Settings::set_tool( $this->id(), array_merge( $this->settings(), array( 'enabled' => false ) ) );
	}

	/**
	 * Field name for an option in the wp-admin form.
	 *
	 * @param string $name The option name.
	 * @return string
	 */
	protected function field_name( $name ) {
		return 'nakedcat_staging_scrambler[options][' . $this->id() . '][' . $name . ']';
	}
}
