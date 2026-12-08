<?php
/**
 * Scramble comments and reviews: author name, email, IP, user agent and website. The text is kept.
 * Order notes, pingbacks and other system comments are left alone; staff comments too.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Context;
use NakedCatPlugins\Staging_Scrambler\Scope;
use NakedCatPlugins\Staging_Scrambler\Staff;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scramble comments.
 */
class Scramble_Comments extends Scramble_Tool {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'scramble-comments';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Scramble comments and reviews', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Replaces the author name, email, IP address, browser and website of every comment and product review with fake ones. The text is kept. A comment left by a customer account gets the same fake name as the account. Staff comments are kept.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Warning.
	 *
	 * @return string
	 */
	public function warning() {
		return __( 'Cannot be undone. Names typed in the text of a comment are kept.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Comment types left alone.
	 *
	 * @return string[]
	 */
	protected function skipped_types() {
		/**
		 * Filters the comment types that are never scrambled. Order notes are cleaned by the users
		 * and orders tool.
		 *
		 * @param string[] $types Comment types.
		 */
		return (array) apply_filters( 'nakedcat_staging_scrambler_skipped_comment_types', array( 'order_note', 'webhook_delivery', 'action_log', 'pingback', 'trackback' ) );
	}

	/**
	 * The steps.
	 *
	 * @param array $options The options.
	 * @return array
	 */
	public function steps( $options ) {
		global $wpdb;
		unset( $options );
		$staff = Staff::snapshot();
		$types = $this->skipped_types();
		$ids   = $staff['ids'] ? $staff['ids'] : array( 0 );
		$mails = $staff['emails'] ? $staff['emails'] : array( '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type NOT IN (" . $this->placeholders( $types, '%s' ) . ') AND user_id NOT IN (' . $this->placeholders( $ids ) . ') AND comment_author_email NOT IN (' . $this->placeholders( $mails, '%s' ) . ')' . Scope::sql( 'comments', 'comment_ID' ), array_merge( $types, $ids, $mails ) ) );
		return array(
			'comments' => array(
				'label' => __( 'comments and reviews', 'nakedcat-staging-scrambler' ),
				'total' => $total,
			),
		);
	}

	/**
	 * Run one batch.
	 *
	 * @param string  $step    The step.
	 * @param mixed   $cursor  The last comment ID done.
	 * @param Context $context The context.
	 * @return array
	 */
	public function run_step( $step, $cursor, Context $context ) {
		global $wpdb;
		unset( $step );
		$types = $this->skipped_types();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT comment_ID, user_id, comment_author, comment_author_email FROM {$wpdb->comments} WHERE comment_ID > %d AND comment_type NOT IN (" . $this->placeholders( $types, '%s' ) . ')' . Scope::sql( 'comments', 'comment_ID' ) . ' ORDER BY comment_ID LIMIT %d',
				array_merge( array( (int) $cursor ), $types, array( $context->batch_size ) )
			),
			OBJECT_K
		);
		if ( ! $rows ) {
			return $this->batch_result( $cursor, true );
		}
		$next          = max( array_keys( $rows ) );
		$done          = count( $rows ) < $context->batch_size;
		$changed       = 0;
		$kept          = 0;
		$users_changed = in_array( 'scramble-users-orders', $context->tools, true );
		foreach ( Scope::filter( 'comments', array_keys( $rows ) ) as $id ) {
			$row     = $rows[ $id ];
			$user_id = (int) $row->user_id;
			if ( $context->is_staff_id( $user_id ) || $context->is_staff_email( $row->comment_author_email ) ) {
				++$kept;
				continue;
			}
			$author = '';
			if ( $user_id && $users_changed ) {
				// The account was scrambled earlier in this job: use its fake name.
				$user   = get_userdata( $user_id );
				$author = $user ? $user->display_name : '';
			}
			if ( '' === $author ) {
				$author = $context->hasher->full_name( (string) $row->comment_author );
			}
			$wpdb->update(
				$wpdb->comments,
				array(
					'comment_author'       => $author,
					'comment_author_email' => $context->email( (string) $row->comment_author_email ),
					'comment_author_url'   => '',
					'comment_author_IP'    => '',
					'comment_agent'        => '',
				),
				array( 'comment_ID' => $id )
			);
			clean_comment_cache( (int) $id );
			++$changed;
		}
		// phpcs:enable
		$this->check_db();
		return $this->batch_result( $next, $done, $changed, $kept );
	}
}
