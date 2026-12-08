<?php
/**
 * Hold scheduled tasks: WP-Cron runs only WordPress's own maintenance tasks, and Action Scheduler
 * runs only this plugin's batches. Everything else stays queued, unchanged, and runs again once
 * the tool is switched off. Nothing is deleted, so there is nothing to restore.
 *
 * Tasks run by hand (wp cron event run, wp action-scheduler run) are not held: whoever runs them
 * chose to.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Plugin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hold scheduled tasks tool.
 */
class Hold_Scheduled_Tasks extends Tool {

	/**
	 * Whether this plugin has pending Action Scheduler actions, cached for the request.
	 *
	 * @var bool|null
	 */
	protected $own_pending = null;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'hold-scheduled-tasks';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Hold scheduled tasks', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'WP-Cron runs only WordPress maintenance tasks and Action Scheduler runs only this plugin\'s batches. Every other task (renewals, syncs, follow-up emails, exports) stays queued, without being deleted.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * WP-Cron hooks that keep running.
	 *
	 * @return string[]
	 */
	public static function allowed_cron_hooks() {
		/**
		 * Filters the WP-Cron hooks that keep running while scheduled tasks are held.
		 *
		 * @param string[] $hooks Hook names.
		 */
		return (array) apply_filters(
			'nakedcat_staging_scrambler_allowed_cron_hooks',
			array(
				'action_scheduler_run_queue',
				'delete_expired_transients',
				'recovery_mode_clean_expired_keys',
				'wp_delete_temp_updater_backups',
				'wp_privacy_delete_old_export_files',
				'wp_scheduled_auto_draft_delete',
				'wp_scheduled_delete',
				'wp_site_health_scheduled_check',
				'wp_update_user_counts',
				'wp_version_check',
				'wp_update_plugins',
				'wp_update_themes',
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function guard() {
		add_filter( 'pre_get_ready_cron_jobs', array( $this, 'ready_cron_jobs' ), PHP_INT_MAX );
		add_filter( 'action_scheduler_queue_runner_concurrent_batches', array( $this, 'concurrent_batches' ), PHP_INT_MAX );
		add_action( 'action_scheduler_before_process_queue', array( $this, 'claim_own_group_only' ), PHP_INT_MAX );
	}

	/**
	 * The WP-Cron jobs that are due, allowed hooks only.
	 *
	 * @param null|array $pre The answer so far.
	 * @return array
	 */
	public function ready_cron_jobs( $pre ) {
		$crons = is_array( $pre ) ? $pre : _get_cron_array();
		$now   = microtime( true );
		$ready = array();
		foreach ( (array) $crons as $timestamp => $hooks ) {
			if ( ! is_numeric( $timestamp ) || $timestamp > $now ) {
				continue;
			}
			foreach ( (array) $hooks as $hook => $events ) {
				if ( in_array( $hook, self::allowed_cron_hooks(), true ) ) {
					$ready[ $timestamp ][ $hook ] = $events;
				}
			}
		}
		ksort( $ready );
		return $ready;
	}

	/**
	 * Whether this plugin has pending Action Scheduler actions.
	 *
	 * @return bool
	 */
	protected function own_pending() {
		if ( null === $this->own_pending ) {
			$this->own_pending = function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( null, null, Plugin::AS_GROUP );
		}
		return $this->own_pending;
	}

	/**
	 * No Action Scheduler batch at all unless this plugin has actions waiting.
	 *
	 * @param int $batches Concurrent batches.
	 * @return int
	 */
	public function concurrent_batches( $batches ) {
		return $this->own_pending() ? $batches : 0;
	}

	/**
	 * When the queue runs for this plugin's actions, claim only those.
	 */
	public function claim_own_group_only() {
		if ( ! $this->own_pending() || ! class_exists( 'ActionScheduler' ) ) {
			return;
		}
		$store = \ActionScheduler::store();
		if ( method_exists( $store, 'set_claim_filter' ) ) {
			$store->set_claim_filter( 'group', Plugin::AS_GROUP );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		return array( __( 'Scheduled tasks are held, except WordPress maintenance tasks and this plugin\'s batches.', 'nakedcat-staging-scrambler' ) );
	}
}
