<?php
/**
 * WP-CLI command: wp nakedcat-staging-scrambler run | status | restore | known-plugins.
 */

namespace NakedCatPlugins\Staging_Scrambler;

use WP_CLI;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes a staging copy safe to work on: scrambles personal data and stops the copy from reaching
 * customers, payment providers and other services.
 *
 * ## EXAMPLES
 *
 *     # See what a run with the default tools would do.
 *     $ wp nakedcat-staging-scrambler run --dry-run
 *
 *     # Run the default tools.
 *     $ wp nakedcat-staging-scrambler run --confirm-url=staging.example.com --production-url=example.com
 *
 *     # Scramble customers and comments, and lock the copy down.
 *     $ wp nakedcat-staging-scrambler run --confirm-url=staging.example.com --production-url=example.com --backup-confirmed
 *
 *     # Show what is on.
 *     $ wp nakedcat-staging-scrambler status
 *
 *     # Undo everything that can be undone.
 *     $ wp nakedcat-staging-scrambler restore
 */
class CLI {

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
	 * Run tools on this copy.
	 *
	 * Without --tools, runs the tools that are on by default. Run with --dry-run first to see what
	 * each tool will do: the tools that cannot be undone refuse to run without a dry run of the same
	 * tools in the last day.
	 *
	 * The tools that scramble data run as a job, in batches. If the command is interrupted, run it
	 * again with --resume to go on from where it stopped.
	 *
	 * Tools:
	 *
	 * - scramble-users-orders: fake names, emails, phones and street addresses for customer accounts and orders; notes cleaned, payment methods and sessions deleted. Staff kept. Cannot be undone.
	 * - scramble-comments: fake author name, email, IP and website for comments and reviews; text kept. Staff kept. Cannot be undone.
	 * - block-email: wp_mail() sends nothing and logs every message. Reversible.
	 * - block-outbound: HTTP requests to hosts outside an allowlist are blocked and logged. Reversible.
	 * - payments: online payment gateways in test mode or hidden; no Subscriptions renewals, no webhooks. Reversible.
	 * - hold-scheduled-tasks: WP-Cron and Action Scheduler hold every task except WordPress maintenance. Reversible.
	 * - deactivate-plugins: deactivates known plugins that reach the outside world. Reversible.
	 * - discourage-search: search engines are asked not to index the copy. Reversible.
	 * - login-wall: visitors who are not logged in get a 503 page; a bypass link lets testers in as guests. Reversible.
	 * - environment-type: adds WP_ENVIRONMENT_TYPE "staging" to wp-config.php, for this folder only. Reversible.
	 *
	 * ## OPTIONS
	 *
	 * [--tools=<tools>]
	 * : Comma-separated tool IDs, "default" or "all".
	 * ---
	 * default: default
	 * ---
	 *
	 * [--skip=<tools>]
	 * : Comma-separated tool IDs to leave out.
	 *
	 * [--confirm-url=<url>]
	 * : This copy's address, typed to confirm it is the right site. Required unless --dry-run.
	 *
	 * [--production-url=<url>]
	 * : The production website's address. Required the first time. Requests from the copy to it are
	 * blocked, and if this database is later used at that address, the tools refuse to run there.
	 *
	 * [--backup-confirmed]
	 * : Confirms that a backup of this copy exists. Required when a selected tool cannot be undone.
	 *
	 * [--customer-notes=<mode>]
	 * : scramble-users-orders: what happens to notes customers wrote at checkout. "remove" replaces
	 * them with "[customer note removed]"; "clean" keeps them, cleaned like order notes.
	 * ---
	 * default: remove
	 * options:
	 *   - remove
	 *   - clean
	 * ---
	 *
	 * [--resume]
	 * : Go on with an unfinished scrambling job, from where it stopped. Other arguments are ignored.
	 *
	 * [--stop]
	 * : Stop an unfinished scrambling job for good. What was scrambled stays scrambled.
	 *
	 * [--dry-run]
	 * : Show what each tool would do, without doing it.
	 *
	 * [--gateways=<choices>]
	 * : payments: comma-separated <gateway ID or known key>:<test|hide|on>. Gateways not named keep
	 * their saved choice, or the default: test mode for known gateways, hidden for the others.
	 *
	 * [--deactivate=<plugins>]
	 * : deactivate-plugins: "default" (the plugins selected by default), "all", "none", or
	 * comma-separated plugin folders. See the known-plugins command.
	 * ---
	 * default: default
	 * ---
	 *
	 * [--allow-hosts=<hosts>]
	 * : block-outbound: comma-separated hosts that stay allowed, besides this copy, localhost and
	 * WordPress.org. A leading *. allows subdomains, as in *.example.com. An empty value clears the
	 * saved hosts; without the argument they stay.
	 *
	 * [--rotate-bypass]
	 * : login-wall: create a new bypass link; the current one stops working.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp nakedcat-staging-scrambler run --dry-run
	 *     $ wp nakedcat-staging-scrambler run --confirm-url=staging.example.com --production-url=example.com --backup-confirmed
	 *     $ wp nakedcat-staging-scrambler run --resume
	 *     $ wp nakedcat-staging-scrambler run --tools=payments --gateways=stripe:test,my_gateway:hide --confirm-url=staging.example.com
	 *     $ wp nakedcat-staging-scrambler run --skip=login-wall,environment-type --deactivate=none --confirm-url=staging.example.com
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function run( $args, $assoc_args ) {
		unset( $args );
		if ( ! empty( $assoc_args['stop'] ) ) {
			if ( ! Job::is_unfinished() ) {
				WP_CLI::error( __( 'There is no unfinished scrambling job.', 'nakedcat-staging-scrambler' ) );
				return;
			}
			Job::stop();
			WP_CLI::success( __( 'Job stopped. What was scrambled stays scrambled.', 'nakedcat-staging-scrambler' ) );
			return;
		}
		if ( ! empty( $assoc_args['resume'] ) ) {
			if ( ! Job::resume() ) {
				WP_CLI::error( __( 'There is no unfinished scrambling job.', 'nakedcat-staging-scrambler' ) );
				return;
			}
			if ( ! Environment::is_armed() ) {
				WP_CLI::error( __( 'This copy is not confirmed here. Run again with --confirm-url, or stop the job.', 'nakedcat-staging-scrambler' ) );
				return;
			}
			$this->process_job();
			return;
		}
		$runner   = new Runner( $this->plugin );
		$tool_ids = $this->parse_tools( isset( $assoc_args['tools'] ) ? $assoc_args['tools'] : 'default', $runner );
		if ( ! empty( $assoc_args['skip'] ) ) {
			$tool_ids = array_values( array_diff( $tool_ids, $this->split( $assoc_args['skip'] ) ) );
		}
		$options = array();
		foreach ( $tool_ids as $id ) {
			$tool = $this->plugin->tool( $id );
			if ( ! $tool ) {
				/* translators: %s: tool ID */
				WP_CLI::error( sprintf( __( 'Unknown tool "%s".', 'nakedcat-staging-scrambler' ), $id ) );
				return;
			}
			$tool_options = $tool->options_from_cli( $assoc_args );
			if ( is_wp_error( $tool_options ) ) {
				WP_CLI::error( $tool_options->get_error_message() );
				return;
			}
			$options[ $id ] = $tool_options;
		}

		if ( ! empty( $assoc_args['dry-run'] ) ) {
			$this->print_environment();
			foreach ( $runner->dry_run( $tool_ids, $options ) as $id => $lines ) {
				WP_CLI::log( '' );
				WP_CLI::log( WP_CLI::colorize( '%B' . $this->plugin->tool( $id )->label() . ' (' . $id . ')%n' ) );
				foreach ( $lines as $line ) {
					WP_CLI::log( '  ' . $line );
				}
			}
			$reason = Environment::refusal_reason();
			if ( '' !== $reason ) {
				WP_CLI::warning( $reason . ' ' . __( 'The tools will refuse to run.', 'nakedcat-staging-scrambler' ) );
			}
			return;
		}

		$request = array(
			'tools'            => $tool_ids,
			'confirm_url'      => isset( $assoc_args['confirm-url'] ) ? (string) $assoc_args['confirm-url'] : '',
			'production_url'   => isset( $assoc_args['production-url'] ) ? (string) $assoc_args['production-url'] : '',
			'backup_confirmed' => ! empty( $assoc_args['backup-confirmed'] ),
		);
		$errors  = $runner->validate( $request );
		if ( $errors ) {
			foreach ( array_slice( $errors, 0, -1 ) as $error ) {
				WP_CLI::warning( $error );
			}
			WP_CLI::error( end( $errors ) );
			return;
		}
		if ( Environment::looks_like_live_address() ) {
			WP_CLI::warning( __( 'This copy\'s address looks like a live website\'s address (a domain with no subdomain).', 'nakedcat-staging-scrambler' ) );
		}
		$failed = $this->print_results( $runner->run( $request, $options, 'cli' ) );
		if ( $failed ) {
			WP_CLI::error( __( 'Some tools did not finish: see above.', 'nakedcat-staging-scrambler' ) );
			return;
		}
		if ( Job::is_unfinished() ) {
			$this->process_job();
			return;
		}
		WP_CLI::success( __( 'Done. Guards act from the next request.', 'nakedcat-staging-scrambler' ) );
	}

	/**
	 * Run the scrambling job to the end, printing each step as it finishes.
	 */
	protected function process_job() {
		$printed  = array();
		$progress = function ( $job ) use ( &$printed ) {
			foreach ( $job['steps'] as $index => $step ) {
				if ( $step['done'] && empty( $printed[ $index ] ) ) {
					$printed[ $index ] = true;
					$lines             = Job::progress_lines( array( 'steps' => array( $step ) ) );
					WP_CLI::log( '  ' . $lines[0] );
				}
			}
		};
		WP_CLI::log( __( 'Scrambling:', 'nakedcat-staging-scrambler' ) );
		try {
			$job = Job::process( $this->plugin, 0, $progress );
		} catch ( \Throwable $e ) {
			WP_CLI::error( $e->getMessage() . ' ' . __( 'Run again with --resume to go on from where it stopped.', 'nakedcat-staging-scrambler' ) );
			return;
		}
		if ( ! $job || 'done' !== $job['status'] ) {
			WP_CLI::error( __( 'The job did not finish (another batch may be running). Check with the status command, or run again with --resume.', 'nakedcat-staging-scrambler' ) );
			return;
		}
		WP_CLI::log( '' );
		foreach ( Survivor_Report::lines( $job['report'] ) as $line ) {
			WP_CLI::log( $line );
		}
		WP_CLI::success( __( 'Done. Guards act from the next request.', 'nakedcat-staging-scrambler' ) );
	}

	/**
	 * Show what is on, what was run, and when.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp nakedcat-staging-scrambler status
	 *     $ wp nakedcat-staging-scrambler status --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function status( $args, $assoc_args ) {
		unset( $args );
		$rows = array();
		foreach ( $this->plugin->tools() as $id => $tool ) {
			$rows[] = array(
				'tool'       => $id,
				'reversible' => $tool->reversible() ? 'yes' : 'no',
				'status'     => '' !== $tool->unavailable_reason() ? $tool->unavailable_reason() : $tool->status(),
			);
		}
		$history = Ledger::history();
		$job     = Job::get();
		$report  = Job::last_report();
		if ( 'json' === ( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table' ) ) {
			WP_CLI::log(
				(string) wp_json_encode(
					array(
						'address'            => Environment::current_address(),
						'production_address' => Environment::production_address(),
						'confirmed'          => Environment::is_confirmed(),
						'armed'              => Environment::is_armed(),
						'refusal_reason'     => Environment::refusal_reason(),
						'environment_type'   => wp_get_environment_type(),
						'tools'              => $rows,
						'job'                => $job ? array(
							'status'   => $job['status'],
							'error'    => $job['error'],
							'progress' => Job::progress_lines( $job ),
						) : null,
						'report'             => $report ? Survivor_Report::lines( $report['report'] ) : null,
						'last'               => $history ? $history[0] : null,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				)
			);
			return;
		}
		$this->print_environment();
		WP_CLI::log( '' );
		WP_CLI\Utils\format_items( 'table', $rows, array( 'tool', 'reversible', 'status' ) );
		if ( $job && 'done' !== $job['status'] ) {
			WP_CLI::log( '' );
			/* translators: %s: job status */
			WP_CLI::log( sprintf( __( 'Scrambling job: %s', 'nakedcat-staging-scrambler' ), $job['status'] ) . ( '' !== $job['error'] ? ' (' . $job['error'] . ')' : '' ) );
			foreach ( Job::progress_lines( $job ) as $line ) {
				WP_CLI::log( '  ' . $line );
			}
		}
		if ( $report ) {
			WP_CLI::log( '' );
			/* translators: %s: date */
			WP_CLI::log( sprintf( __( 'Last scrambling report, %s:', 'nakedcat-staging-scrambler' ), wp_date( 'Y-m-d H:i', $report['finished_at'] ) ) );
			foreach ( Survivor_Report::lines( $report['report'] ) as $line ) {
				WP_CLI::log( '  ' . $line );
			}
		}
		if ( $history ) {
			WP_CLI::log( '' );
			WP_CLI::log(
				sprintf(
					/* translators: 1: run or restore, 2: date, 3: source, 4: user */
					__( 'Last: %1$s on %2$s from %3$s by %4$s', 'nakedcat-staging-scrambler' ),
					$history[0]['action'],
					wp_date( 'Y-m-d H:i', $history[0]['time'] ),
					$history[0]['source'],
					'' !== $history[0]['user'] ? $history[0]['user'] : '-'
				)
			);
		}
	}

	/**
	 * Undo the reversible tools.
	 *
	 * Activates the plugins that were deactivated, removes the wp-config.php lines, and switches
	 * the guards off. Scrambled data cannot be restored.
	 *
	 * ## OPTIONS
	 *
	 * [--tools=<tools>]
	 * : Comma-separated tool IDs. Default: every reversible tool that is on.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp nakedcat-staging-scrambler restore
	 *     $ wp nakedcat-staging-scrambler restore --tools=login-wall --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function restore( $args, $assoc_args ) {
		unset( $args );
		$tool_ids = ! empty( $assoc_args['tools'] ) ? $this->split( $assoc_args['tools'] ) : null;
		if ( null !== $tool_ids ) {
			foreach ( $tool_ids as $id ) {
				$tool = $this->plugin->tool( $id );
				if ( ! $tool ) {
					/* translators: %s: tool ID */
					WP_CLI::error( sprintf( __( 'Unknown tool "%s".', 'nakedcat-staging-scrambler' ), $id ) );
					return;
				}
				if ( ! $tool->reversible() ) {
					/* translators: %s: tool ID */
					WP_CLI::error( sprintf( __( '"%s" cannot be undone.', 'nakedcat-staging-scrambler' ), $id ) );
					return;
				}
			}
		}
		WP_CLI::confirm( __( 'Restore the copy? Email, payments, scheduled tasks and the deactivated plugins will act on the outside world again.', 'nakedcat-staging-scrambler' ), $assoc_args );
		$failed = $this->print_results( ( new Runner( $this->plugin ) )->restore( $tool_ids, 'cli' ) );
		if ( $failed ) {
			WP_CLI::error( __( 'Some tools were not restored: see above.', 'nakedcat-staging-scrambler' ) );
			return;
		}
		WP_CLI::success( __( 'Restored.', 'nakedcat-staging-scrambler' ) );
	}

	/**
	 * List the known plugins that are active on this copy, and the ones selected by default.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : List every known plugin, active or not.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp nakedcat-staging-scrambler known-plugins
	 *     $ wp nakedcat-staging-scrambler known-plugins --all --format=csv
	 *
	 * @subcommand known-plugins
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function known_plugins( $args, $assoc_args ) {
		unset( $args );
		$found  = Tools\Deactivate_Plugins::found();
		$active = wp_list_pluck( $found, 'folder' );
		$rows   = array();
		foreach ( Tools\Deactivate_Plugins::known_plugins() as $folder => $entry ) {
			$is_active = in_array( $folder, $active, true );
			if ( ! $is_active && empty( $assoc_args['all'] ) ) {
				continue;
			}
			$rows[] = array(
				'folder'   => $folder,
				'name'     => $entry['name'],
				'category' => $entry['category'],
				'default'  => ! empty( $entry['default'] ) ? 'yes' : 'no',
				'active'   => $is_active ? 'yes' : 'no',
				'reason'   => $entry['reason'],
			);
		}
		if ( ! $rows ) {
			WP_CLI::log( __( 'None of the known plugins is active.', 'nakedcat-staging-scrambler' ) );
			return;
		}
		WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table', $rows, array( 'folder', 'name', 'category', 'default', 'active', 'reason' ) );
	}

	/**
	 * Tool IDs from --tools.
	 *
	 * @param string $value  The value.
	 * @param Runner $runner The runner.
	 * @return string[]
	 */
	protected function parse_tools( $value, Runner $runner ) {
		if ( 'default' === $value ) {
			return $runner->default_tool_ids();
		}
		if ( 'all' === $value ) {
			return array_keys( $this->plugin->tools() );
		}
		return $this->split( $value );
	}

	/**
	 * Split a comma-separated list.
	 *
	 * @param string $value The value.
	 * @return string[]
	 */
	protected function split( $value ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) $value ) ) ) );
	}

	/**
	 * Print where this copy is and whether the guards act.
	 */
	protected function print_environment() {
		$production = Environment::production_address();
		WP_CLI::log( __( 'This copy:', 'nakedcat-staging-scrambler' ) . ' ' . Environment::current_address() );
		WP_CLI::log( __( 'Production:', 'nakedcat-staging-scrambler' ) . ' ' . ( '' !== $production ? $production : __( 'not set', 'nakedcat-staging-scrambler' ) ) );
		if ( Environment::is_armed() ) {
			WP_CLI::log( __( 'Guards: acting on this copy.', 'nakedcat-staging-scrambler' ) );
		} elseif ( Environment::was_moved() ) {
			WP_CLI::log( __( 'Guards: NOT acting, this copy was confirmed at another address or folder. Run again to confirm it here.', 'nakedcat-staging-scrambler' ) );
		} else {
			WP_CLI::log( __( 'Guards: NOT acting, this copy was not confirmed yet.', 'nakedcat-staging-scrambler' ) );
		}
	}

	/**
	 * Print the results of a run or restore.
	 *
	 * @param array $results Tool ID => result.
	 * @return bool Whether any tool failed.
	 */
	protected function print_results( $results ) {
		$failed = false;
		foreach ( $results as $id => $result ) {
			$label = $this->plugin->tool( $id )->label() . ' (' . $id . ')';
			if ( empty( $result['ok'] ) ) {
				$failed = true;
				WP_CLI::warning( $label );
			} else {
				WP_CLI::log( WP_CLI::colorize( '%G✓%n ' ) . $label );
			}
			foreach ( (array) $result['messages'] as $message ) {
				WP_CLI::log( '  ' . str_replace( "\n", "\n  ", rtrim( $message ) ) );
			}
		}
		return $failed;
	}
}
