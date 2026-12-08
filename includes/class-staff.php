<?php
/**
 * Who is staff: accounts the scrambling never touches, together with their orders and comments.
 * There is no option to include them, only a filter.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff.
 */
class Staff {

	/**
	 * Capabilities that make an account staff.
	 *
	 * @return string[]
	 */
	public static function capabilities() {
		/**
		 * Filters the capabilities that make an account staff. Staff accounts, their orders and their
		 * comments are never scrambled.
		 *
		 * @param string[] $capabilities Default: edit_posts and manage_woocommerce.
		 */
		return (array) apply_filters( 'nakedcat_staging_scrambler_staff_capabilities', array( 'edit_posts', 'manage_woocommerce' ) );
	}

	/**
	 * Whether a user is staff.
	 *
	 * @param \WP_User|int $user The user.
	 * @return bool
	 */
	public static function is_staff( $user ) {
		$user = $user instanceof \WP_User ? $user : get_userdata( (int) $user );
		if ( ! $user ) {
			return false;
		}
		$is_staff = false;
		foreach ( self::capabilities() as $capability ) {
			if ( $user->has_cap( $capability ) ) {
				$is_staff = true;
				break;
			}
		}
		/**
		 * Filters whether a user is staff, and so never scrambled.
		 *
		 * @param bool     $is_staff Whether the user is staff.
		 * @param \WP_User $user     The user.
		 */
		return (bool) apply_filters( 'nakedcat_staging_scrambler_is_staff', $is_staff, $user );
	}

	/**
	 * Every staff account: users in a role with a staff capability, plus users given one directly.
	 *
	 * @return \WP_User[] By ID.
	 */
	public static function users() {
		global $wpdb;
		$roles = array();
		foreach ( wp_roles()->role_objects as $name => $role ) {
			foreach ( self::capabilities() as $capability ) {
				if ( $role->has_cap( $capability ) ) {
					$roles[] = $name;
					break;
				}
			}
		}
		$ids = $roles ? get_users(
			array(
				'role__in' => $roles,
				'fields'   => 'ID',
			)
		) : array();
		// Capabilities given to a user directly, outside a role.
		$like   = array();
		$params = array( $wpdb->get_blog_prefix() . 'capabilities' );
		foreach ( self::capabilities() as $capability ) {
			$like[]   = 'meta_value LIKE %s';
			$params[] = '%' . $wpdb->esc_like( '"' . $capability . '";b:1' ) . '%';
		}
		if ( $like ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
			$direct = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND (" . implode( ' OR ', $like ) . ')', $params ) );
			$ids    = array_merge( $ids, $direct );
		}
		$users = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$user = get_userdata( $id );
			if ( $user && self::is_staff( $user ) ) {
				$users[ $id ] = $user;
			}
		}
		ksort( $users );
		return $users;
	}

	/**
	 * Staff user IDs and their emails, as kept in the job.
	 *
	 * @return array{ids:int[],emails:string[]}
	 */
	public static function snapshot() {
		$ids    = array();
		$emails = array();
		foreach ( self::users() as $id => $user ) {
			$ids[]    = (int) $id;
			$emails[] = Hasher::normalize_email( $user->user_email );
		}
		return array(
			'ids'    => $ids,
			'emails' => array_values( array_unique( array_filter( $emails ) ) ),
		);
	}

	/**
	 * Lines listing the staff accounts kept, for the dry run.
	 *
	 * @param int $max How many to name.
	 * @return string[]
	 */
	public static function kept_lines( $max = 30 ) {
		$users = self::users();
		$names = array();
		foreach ( array_slice( $users, 0, $max ) as $user ) {
			$names[] = $user->user_login . ' (' . implode( ', ', $user->roles ? $user->roles : array( '-' ) ) . ')';
		}
		$lines = array(
			sprintf(
				/* translators: %d: number of accounts */
				_n( 'Kept: %d staff account, with its orders and comments:', 'Kept: %d staff accounts, with their orders and comments:', count( $users ), 'nakedcat-staging-scrambler' ),
				count( $users )
			),
			'  ' . implode( ', ', $names ) . ( count( $users ) > $max ? ', ...' : '' ),
		);
		return $lines;
	}
}
