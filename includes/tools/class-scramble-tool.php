<?php
/**
 * Base class for the tools that change data for good. They run as a job of steps, each step in
 * batches (see Job), and have nothing to restore.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Context;
use NakedCatPlugins\Staging_Scrambler\Job;
use NakedCatPlugins\Staging_Scrambler\Staff;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scramble tool.
 */
abstract class Scramble_Tool extends Tool {

	/**
	 * These tools cannot be undone.
	 *
	 * @return bool
	 */
	public function reversible() {
		return false;
	}

	/**
	 * Not on a multisite network: the scrambling and its final report work on one site's tables.
	 *
	 * @return string
	 */
	public function unavailable_reason() {
		return is_multisite() ? __( 'Scrambling is not available on multisite networks. Only the guards work there.', 'nakedcat-staging-scrambler' ) : '';
	}

	/**
	 * The steps and how many rows each one will go through.
	 *
	 * @param array $options The options.
	 * @return array Step => array{label:string,total:int,count_only?:bool}. A count_only step is
	 *               only shown in the dry run (its rows are changed by another step).
	 */
	abstract public function steps( $options );

	/**
	 * Run one batch of a step.
	 *
	 * @param string  $step    The step.
	 * @param mixed   $cursor  Where the last batch stopped (0 at the start).
	 * @param Context $context The context.
	 * @return array{cursor:mixed,done:bool,changed:int,kept:int}
	 */
	abstract public function run_step( $step, $cursor, Context $context );

	/**
	 * Counts, and the staff accounts kept.
	 *
	 * @param array $options The options.
	 * @return string[]
	 */
	public function dry_run( $options ) {
		$unavailable = $this->unavailable_reason();
		if ( '' !== $unavailable ) {
			return array( $unavailable );
		}
		$lines = array();
		foreach ( $this->steps( $options ) as $step ) {
			$lines[] = number_format_i18n( $step['total'] ) . ' ' . $step['label'];
		}
		return array_merge( $lines, Staff::kept_lines() );
	}

	/**
	 * Not used: the Runner starts a Job instead.
	 *
	 * @param array $options The options.
	 * @return array{ok:bool,messages:string[]}
	 */
	public function apply( $options ) {
		unset( $options );
		return array(
			'ok'       => false,
			'messages' => array( __( 'This tool runs as a job.', 'nakedcat-staging-scrambler' ) ),
		);
	}

	/**
	 * Nothing to restore.
	 *
	 * @return array{ok:bool,messages:string[]}
	 */
	public function restore() {
		return array(
			'ok'       => false,
			'messages' => array( __( 'Scrambled data cannot be restored.', 'nakedcat-staging-scrambler' ) ),
		);
	}

	/**
	 * When the tool last ran.
	 *
	 * @return string
	 */
	public function status() {
		$settings = $this->settings();
		if ( ! empty( $settings['finished_at'] ) ) {
			/* translators: %s: date */
			return sprintf( __( 'done on %s', 'nakedcat-staging-scrambler' ), wp_date( 'Y-m-d H:i', (int) $settings['finished_at'] ) );
		}
		$job = Job::get();
		if ( $job && in_array( $this->id(), $job['tools'], true ) && 'done' !== $job['status'] ) {
			/* translators: %s: job status */
			return sprintf( __( 'job %s', 'nakedcat-staging-scrambler' ), $job['status'] );
		}
		return __( 'never run', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table The table, with the prefix.
	 * @return bool
	 */
	protected function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Placeholders for an IN list.
	 *
	 * @param array  $values Values.
	 * @param string $type   %d or %s.
	 * @return string
	 */
	protected function placeholders( $values, $type = '%d' ) {
		return implode( ',', array_fill( 0, max( 1, count( $values ) ), $type ) );
	}

	/**
	 * Result of a batch.
	 *
	 * @param mixed $cursor  The new cursor.
	 * @param bool  $done    Whether the step is done.
	 * @param int   $changed Rows changed.
	 * @param int   $kept    Rows kept (staff).
	 * @return array
	 */
	protected function batch_result( $cursor, $done, $changed = 0, $kept = 0 ) {
		return array(
			'cursor'  => $cursor,
			'done'    => $done,
			'changed' => $changed,
			'kept'    => $kept,
		);
	}

	/**
	 * Fail the batch on a database error, so the job retries it.
	 *
	 * @throws \RuntimeException On a database error.
	 */
	protected function check_db() {
		global $wpdb;
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'Database error: ' . $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- logged, not printed.
		}
	}
}
