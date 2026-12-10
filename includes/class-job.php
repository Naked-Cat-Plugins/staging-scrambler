<?php
/**
 * A scrambling job: the irreversible tools of one run, as a list of steps done in batches, then
 * the final report. The state is saved after every batch, so a job stopped by a timeout, an error
 * or a server restart goes on from where it stopped.
 *
 * From wp-admin the batches run in the background through Action Scheduler, with retries; from
 * WP-CLI they run in the command itself.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job.
 */
class Job {

	/**
	 * Option with the job.
	 */
	const OPTION = 'nakedcat_staging_scrambler_job';

	/**
	 * Option with the run key, deleted when the job ends.
	 */
	const KEY_OPTION = 'nakedcat_staging_scrambler_run_key';

	/**
	 * Option used as a lock, so two batches never run at once.
	 */
	const LOCK_OPTION = 'nakedcat_staging_scrambler_job_lock';

	/**
	 * Option with the last final report.
	 */
	const REPORT_OPTION = 'nakedcat_staging_scrambler_report';

	/**
	 * Action Scheduler hook.
	 */
	const ACTION = 'nakedcat_staging_scrambler_batch';

	/**
	 * Attempts before a failing batch stops the job.
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Hook the Action Scheduler callback.
	 */
	public static function hooks() {
		add_action( self::ACTION, array( __CLASS__, 'handle_action' ) );
	}

	/**
	 * The job, or null.
	 *
	 * @return array|null
	 */
	public static function get() {
		wp_cache_delete( self::OPTION, 'options' );
		$job = get_option( self::OPTION, null );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Save the job.
	 *
	 * @param array $job The job.
	 */
	protected static function save( $job ) {
		$job['updated_at'] = time();
		update_option( self::OPTION, $job, false );
	}

	/**
	 * Whether a job was started and has not finished or been stopped.
	 *
	 * @return bool
	 */
	public static function is_unfinished() {
		$job = self::get();
		return $job && in_array( $job['status'], array( 'running', 'failed' ), true );
	}

	/**
	 * The last final report.
	 *
	 * @return array|null
	 */
	public static function last_report() {
		$report = get_option( self::REPORT_OPTION, null );
		return is_array( $report ) ? $report : null;
	}

	/**
	 * Start a job.
	 *
	 * @param Tools\Scramble_Tool[] $tools   The tools, by ID.
	 * @param array                 $options Options by tool ID.
	 * @param string                $source  "admin" or "cli".
	 * @return array The job.
	 */
	public static function start( $tools, $options, $source ) {
		Originals::drop();
		Originals::create();
		update_option( self::KEY_OPTION, Hasher::new_key(), false );
		$steps = array();
		foreach ( $tools as $id => $tool ) {
			foreach ( $tool->steps( isset( $options[ $id ] ) ? $options[ $id ] : array() ) as $step => $info ) {
				if ( ! empty( $info['count_only'] ) ) {
					continue;
				}
				$steps[] = array(
					'tool'    => $id,
					'step'    => $step,
					'label'   => $info['label'],
					'total'   => (int) $info['total'],
					'cursor'  => 0,
					'done'    => false,
					'changed' => 0,
					'kept'    => 0,
				);
			}
		}
		$steps[] = array(
			'tool'    => 'report',
			'step'    => 'report',
			'label'   => __( 'final report: tables searched for original emails', 'nakedcat-staging-scrambler' ),
			'total'   => 0,
			'cursor'  => array(),
			'done'    => false,
			'changed' => 0,
			'kept'    => 0,
		);
		$user    = wp_get_current_user();
		$job     = array(
			'status'        => 'running',
			'source'        => $source,
			'user'          => $user && $user->exists() ? $user->user_login : '',
			'tools'         => array_keys( $tools ),
			'options'       => $options,
			'steps'         => $steps,
			'staff'         => Staff::snapshot(),
			'password_hash' => wp_hash_password( wp_generate_password( 64, true, true ) ),
			'report'        => Survivor_Report::empty_report(),
			'started_at'    => time(),
			'attempts'      => 0,
			'error'         => '',
		);
		self::save( $job );
		return $job;
	}

	/**
	 * Run batches until the job is done or the time is up.
	 *
	 * @param Plugin        $plugin   The plugin.
	 * @param int           $seconds  Time limit; 0 for none.
	 * @param callable|null $progress Called after every batch with the job.
	 * @return array|null The job.
	 * @throws \RuntimeException When the run key is missing or a step fails; the job is saved as it
	 *                           was after the last batch that finished.
	 */
	public static function process( Plugin $plugin, $seconds = 20, $progress = null ) {
		$job = self::get();
		if ( ! $job || 'running' !== $job['status'] ) {
			return $job;
		}
		if ( ! self::lock() ) {
			return $job;
		}
		$start = microtime( true );
		try {
			$key = (string) get_option( self::KEY_OPTION, '' );
			if ( '' === $key ) {
				throw new \RuntimeException( 'The run key is missing.' );
			}
			$hasher                 = new Hasher( $key );
			$context                = new Context( $hasher, $job['staff'] );
			$context->tools         = $job['tools'];
			$context->password_hash = $job['password_hash'];
			/**
			 * Filters how many rows each batch of a scrambling job goes through.
			 *
			 * @param int $size Rows per batch. Default 100.
			 */
			$context->batch_size = max( 1, (int) apply_filters( 'nakedcat_staging_scrambler_batch_size', 100 ) );
			foreach ( $job['steps'] as $index => $step ) {
				while ( ! $job['steps'][ $index ]['done'] ) {
					if ( $seconds && microtime( true ) - $start > $seconds ) {
						break 2;
					}
					$step = $job['steps'][ $index ];
					if ( 'report' === $step['tool'] ) {
						$result = Survivor_Report::run_batch( $step['cursor'], $job['report'], $hasher );
					} else {
						$tool = $plugin->tool( $step['tool'] );
						if ( ! $tool instanceof Tools\Scramble_Tool ) {
							throw new \RuntimeException( 'Unknown tool ' . $step['tool'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
						}
						if ( '' !== $tool->unavailable_reason() ) {
							throw new \RuntimeException( $tool->unavailable_reason() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
						}
						$context->options   = isset( $job['options'][ $step['tool'] ] ) ? $job['options'][ $step['tool'] ] : array();
						$context->originals = array();
						$result             = $tool->run_step( $step['step'], $step['cursor'], $context );
						Originals::add( $context->originals );
						$job['staff'] = array(
							'ids'    => array_keys( $context->staff_ids ),
							'emails' => array_keys( $context->staff_emails ),
						);
					}
					$job['steps'][ $index ]['cursor']   = $result['cursor'];
					$job['steps'][ $index ]['done']     = $result['done'];
					$job['steps'][ $index ]['changed'] += $result['changed'];
					$job['steps'][ $index ]['kept']    += $result['kept'];
					$job['attempts']                    = 0;
					self::save( $job );
					self::free_memory();
					if ( $progress ) {
						call_user_func( $progress, $job );
					}
				}
			}
			if ( ! array_filter(
				$job['steps'],
				function ( $step ) {
					return ! $step['done'];
				}
			) ) {
				$job = self::finish( $job );
			}
		} finally {
			self::unlock();
		}
		return $job;
	}

	/**
	 * Mark the job done, keep the report, and delete the key and the hashes.
	 *
	 * @param array $job The job.
	 * @return array
	 */
	protected static function finish( $job ) {
		$job['status']      = 'done';
		$job['finished_at'] = time();
		$report             = array(
			'finished_at' => $job['finished_at'],
			'tools'       => $job['tools'],
			'steps'       => $job['steps'],
			'report'      => $job['report'],
		);
		update_option( self::REPORT_OPTION, $report, false );
		foreach ( $job['tools'] as $id ) {
			Settings::set_tool( $id, array_merge( Settings::tool( $id ), array( 'finished_at' => $job['finished_at'] ) ) );
		}
		self::cleanup();
		unset( $job['password_hash'], $job['staff'] );
		self::save( $job );
		Ledger::add_history(
			array(
				'time'    => $job['finished_at'],
				'action'  => 'scramble',
				'source'  => $job['source'],
				'user'    => $job['user'],
				'results' => array_fill_keys(
					$job['tools'],
					array(
						'ok'       => true,
						'messages' => array(),
					)
				),
			)
		);
		return $job;
	}

	/**
	 * Delete the key and the hashes of the originals.
	 */
	protected static function cleanup() {
		delete_option( self::KEY_OPTION );
		Originals::drop();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::ACTION, array(), Plugin::AS_GROUP );
		}
	}

	/**
	 * Stop the job for good. What was scrambled stays scrambled.
	 */
	public static function stop() {
		$job = self::get();
		if ( ! $job ) {
			return;
		}
		self::cleanup();
		$job['status'] = 'stopped';
		unset( $job['password_hash'] );
		self::save( $job );
	}

	/**
	 * Set a failed job running again.
	 *
	 * @return bool Whether there was a job to resume.
	 */
	public static function resume() {
		$job = self::get();
		if ( ! $job || ! in_array( $job['status'], array( 'running', 'failed' ), true ) ) {
			return false;
		}
		$job['status']   = 'running';
		$job['attempts'] = 0;
		$job['error']    = '';
		self::save( $job );
		return true;
	}

	/**
	 * Queue the next background batch.
	 *
	 * @param int $delay Seconds to wait.
	 * @return bool Whether it was queued.
	 */
	public static function schedule( $delay = 0 ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return false;
		}
		if ( as_has_scheduled_action( self::ACTION, array(), Plugin::AS_GROUP ) ) {
			return true;
		}
		if ( $delay ) {
			as_schedule_single_action( time() + $delay, self::ACTION, array(), Plugin::AS_GROUP );
		} else {
			as_enqueue_async_action( self::ACTION, array(), Plugin::AS_GROUP );
		}
		return true;
	}

	/**
	 * Action Scheduler callback: run batches for a while, then queue the next run; on an error,
	 * retry a minute later, up to MAX_ATTEMPTS times.
	 */
	public static function handle_action() {
		$plugin = Plugin::instance();
		try {
			$job = self::process( $plugin, 20 );
		} catch ( \Throwable $e ) {
			$job = self::get();
			if ( $job ) {
				++$job['attempts'];
				$job['error'] = $e->getMessage();
				if ( $job['attempts'] >= self::MAX_ATTEMPTS ) {
					$job['status'] = 'failed';
				}
				self::save( $job );
				if ( 'running' === $job['status'] ) {
					self::schedule( MINUTE_IN_SECONDS );
				}
			}
			return;
		}
		if ( $job && 'running' === $job['status'] ) {
			self::schedule();
		}
	}

	/**
	 * Take the lock. A lock older than five minutes is from a batch that died, and is taken over.
	 *
	 * @return bool
	 */
	protected static function lock() {
		if ( add_option( self::LOCK_OPTION, time(), '', false ) ) {
			return true;
		}
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		$since = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $since && time() - $since > 5 * MINUTE_IN_SECONDS ) {
			update_option( self::LOCK_OPTION, time(), false );
			return true;
		}
		return false;
	}

	/**
	 * Release the lock.
	 */
	protected static function unlock() {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Drop what WordPress keeps in memory between batches.
	 */
	protected static function free_memory() {
		if ( function_exists( 'wp_cache_flush_runtime' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Progress lines: one per step.
	 *
	 * @param array $job The job.
	 * @return string[]
	 */
	public static function progress_lines( $job ) {
		$lines = array();
		foreach ( $job['steps'] as $step ) {
			if ( 'report' === $step['tool'] ) {
				$lines[] = ( $step['done'] ? '✓ ' : '… ' ) . $step['label'];
				continue;
			}
			if ( 'sessions' === $step['step'] ) {
				$lines[] = sprintf(
					/* translators: 1: done or in progress mark, 2: number of sessions */
					__( '%1$s%2$s customer sessions deleted', 'nakedcat-staging-scrambler' ),
					$step['done'] ? '✓ ' : '… ',
					number_format_i18n( $step['changed'] )
				);
				continue;
			}
			$lines[] = sprintf(
				/* translators: 1: done or in progress mark, 2: rows changed, 3: rows in total, 4: what they are, 5: rows kept */
				__( '%1$s%2$s of %3$s %4$s changed, %5$s kept', 'nakedcat-staging-scrambler' ),
				$step['done'] ? '✓ ' : '… ',
				number_format_i18n( $step['changed'] ),
				number_format_i18n( $step['total'] ),
				$step['label'],
				number_format_i18n( $step['kept'] )
			);
		}
		return $lines;
	}
}
