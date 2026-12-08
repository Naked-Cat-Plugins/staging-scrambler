<?php
/**
 * Runs and restores tools, the same way for wp-admin and WP-CLI: checks the confirmation, confirms
 * the copy, applies each tool, and records the run.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runner.
 */
class Runner {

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
	}

	/**
	 * The tools selected by default and usable here.
	 *
	 * @return string[]
	 */
	public function default_tool_ids() {
		$ids = array();
		foreach ( $this->plugin->tools() as $id => $tool ) {
			if ( $tool->default_on() && '' === $tool->unavailable_reason() ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Check a request to run tools.
	 *
	 * @param array $request {
	 *     The request.
	 *
	 *     @type string[] $tools            Tool IDs.
	 *     @type string   $confirm_url      The copy's address, as typed.
	 *     @type string   $production_url   The production address; may be empty when one is saved.
	 *     @type bool     $backup_confirmed Whether a backup exists.
	 * }
	 * @return string[] Errors; empty when the run can go ahead.
	 */
	public function validate( $request ) {
		$errors = array();
		$reason = Environment::refusal_reason();
		if ( '' !== $reason ) {
			$errors[] = $reason;
		}
		$tools = isset( $request['tools'] ) ? (array) $request['tools'] : array();
		if ( ! $tools ) {
			$errors[] = __( 'Select at least one tool.', 'nakedcat-staging-scrambler' );
		}
		$irreversible = false;
		foreach ( $tools as $id ) {
			$tool = $this->plugin->tool( $id );
			if ( ! $tool ) {
				/* translators: %s: tool ID */
				$errors[] = sprintf( __( 'Unknown tool "%s".', 'nakedcat-staging-scrambler' ), $id );
				continue;
			}
			$unavailable = $tool->unavailable_reason();
			if ( '' !== $unavailable ) {
				/* translators: 1: tool name, 2: reason */
				$errors[] = sprintf( __( '%1$s cannot be used: %2$s', 'nakedcat-staging-scrambler' ), $tool->label(), $unavailable );
			}
			if ( ! $tool->reversible() ) {
				$irreversible = true;
			}
		}
		$production_url = isset( $request['production_url'] ) ? (string) $request['production_url'] : '';
		if ( '' !== $production_url ) {
			$production_error = Environment::validate_production_url( $production_url );
			if ( '' !== $production_error ) {
				$errors[] = $production_error;
			}
		} elseif ( '' === Environment::production_address() ) {
			$errors[] = __( 'Enter the address of the production website.', 'nakedcat-staging-scrambler' );
		}
		if ( ! Environment::matches_current_address( isset( $request['confirm_url'] ) ? (string) $request['confirm_url'] : '' ) ) {
			/* translators: %s: this copy's address */
			$errors[] = sprintf( __( 'Type this copy\'s address, %s, to confirm.', 'nakedcat-staging-scrambler' ), Environment::current_address() );
		}
		if ( $irreversible ) {
			if ( empty( $request['backup_confirmed'] ) ) {
				$errors[] = __( 'Confirm that a backup of this copy exists: some selected tools cannot be undone.', 'nakedcat-staging-scrambler' );
			}
			if ( Job::is_unfinished() ) {
				$errors[] = __( 'A scrambling job has not finished yet. Resume or stop it first.', 'nakedcat-staging-scrambler' );
			}
			if ( ! $this->dry_run_covers( $tools ) ) {
				$errors[] = __( 'Run a dry run with the same tools first: some selected tools cannot be undone, and the dry run shows what they will change.', 'nakedcat-staging-scrambler' );
			}
		}
		return $errors;
	}

	/**
	 * What a run would do.
	 *
	 * @param string[] $tool_ids Tool IDs.
	 * @param array    $options  Options by tool ID.
	 * @return array Tool ID => lines.
	 */
	public function dry_run( $tool_ids, $options ) {
		$report       = array();
		$irreversible = array();
		foreach ( $tool_ids as $id ) {
			$tool = $this->plugin->tool( $id );
			if ( $tool ) {
				$report[ $id ] = $tool->dry_run( isset( $options[ $id ] ) ? $options[ $id ] : array() );
				if ( ! $tool->reversible() ) {
					$irreversible[] = $id;
				}
			}
		}
		if ( $irreversible ) {
			Settings::set(
				'dry_run',
				array(
					'time'        => time(),
					'tools'       => $irreversible,
					'fingerprint' => Environment::current_fingerprint(),
				)
			);
		}
		return $report;
	}

	/**
	 * Whether a dry run in the last day, on this copy, covered every irreversible tool requested.
	 *
	 * @param string[] $tool_ids Tool IDs.
	 * @return bool
	 */
	protected function dry_run_covers( $tool_ids ) {
		$last = Settings::get( 'dry_run', array() );
		if ( empty( $last['time'] ) || time() - (int) $last['time'] > DAY_IN_SECONDS || ! hash_equals( (string) $last['fingerprint'], Environment::current_fingerprint() ) ) {
			return false;
		}
		foreach ( $tool_ids as $id ) {
			$tool = $this->plugin->tool( $id );
			if ( $tool && ! $tool->reversible() && ! in_array( $id, (array) $last['tools'], true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Run tools, after validate() returned no errors.
	 *
	 * @param array  $request See validate().
	 * @param array  $options Options by tool ID.
	 * @param string $source  "admin" or "cli".
	 * @return array Tool ID => result from Tool::apply().
	 */
	public function run( $request, $options, $source ) {
		Environment::confirm( isset( $request['production_url'] ) ? (string) $request['production_url'] : '' );
		$results  = array();
		$scramble = array();
		foreach ( (array) $request['tools'] as $id ) {
			$tool = $this->plugin->tool( $id );
			if ( $tool instanceof Tools\Scramble_Tool ) {
				$scramble[ $id ] = $tool;
			} elseif ( $tool ) {
				$results[ $id ] = $tool->apply( isset( $options[ $id ] ) ? $options[ $id ] : array() );
			}
		}
		if ( $scramble ) {
			Settings::set( 'dry_run', array() );
			foreach ( $scramble as $id => $tool ) {
				Settings::set_tool( $id, array_merge( $tool->settings(), isset( $options[ $id ] ) ? $options[ $id ] : array(), array( 'started_at' => time() ) ) );
			}
			Job::start( $scramble, $options, $source );
			$queued = 'admin' === $source ? Job::schedule() : true;
			foreach ( array_keys( $scramble ) as $id ) {
				$results[ $id ] = array(
					'ok'       => $queued,
					'messages' => array(
						$queued
							? ( 'admin' === $source ? __( 'Started in the background. Progress is shown below.', 'nakedcat-staging-scrambler' ) : __( 'Started.', 'nakedcat-staging-scrambler' ) )
							: __( 'Action Scheduler is not available, so the job cannot run in the background. Run it with WP-CLI: wp nakedcat-staging-scrambler run --resume', 'nakedcat-staging-scrambler' ),
					),
				);
			}
		}
		$this->record( 'run', $results, $source );
		return $results;
	}

	/**
	 * Restore reversible tools.
	 *
	 * @param string[]|null $tool_ids Tool IDs, or null for every reversible tool that is on.
	 * @param string        $source   "admin" or "cli".
	 * @return array Tool ID => result from Tool::restore().
	 */
	public function restore( $tool_ids, $source ) {
		$results = array();
		$ledger  = Ledger::all();
		foreach ( $this->plugin->tools() as $id => $tool ) {
			if ( ! $tool->reversible() ) {
				continue;
			}
			if ( null === $tool_ids ? ( ! $tool->is_enabled() && empty( $ledger[ $id ] ) ) : ! in_array( $id, $tool_ids, true ) ) {
				continue;
			}
			$results[ $id ] = $tool->restore();
		}
		$this->record( 'restore', $results, $source );
		return $results;
	}

	/**
	 * Add a run or restore to the history.
	 *
	 * @param string $action  "run" or "restore".
	 * @param array  $results Results by tool ID.
	 * @param string $source  "admin" or "cli".
	 */
	protected function record( $action, $results, $source ) {
		$user = wp_get_current_user();
		Ledger::add_history(
			array(
				'time'    => time(),
				'action'  => $action,
				'source'  => $source,
				'user'    => $user && $user->exists() ? $user->user_login : '',
				'results' => $results,
			)
		);
	}
}
