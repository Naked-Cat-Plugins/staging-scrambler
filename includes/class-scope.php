<?php
/**
 * Limits what the scrambling can see. Empty by default (everything); the tests use it so they only
 * ever touch the records they created, on installs that hold real data.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scope.
 */
class Scope {

	/**
	 * The scope: null for everything, or IDs by kind (users, orders, comments, lookup, permissions,
	 * sessions). With a scope, a kind that is not listed is not touched at all.
	 *
	 * @return array|null
	 */
	public static function get() {
		/**
		 * Filters the records the scrambling may touch. Null (the default) means every record.
		 * Otherwise an array of IDs by kind: users, orders, comments, lookup (customer lookup IDs),
		 * permissions (download permission IDs) and sessions (session keys). A kind left out is not
		 * touched at all.
		 *
		 * @param array|null $scope The scope.
		 */
		$scope = apply_filters( 'nakedcat_staging_scrambler_scope', null );
		return is_array( $scope ) ? $scope : null;
	}

	/**
	 * Whether a scope is set.
	 *
	 * @return bool
	 */
	public static function is_limited() {
		return null !== self::get();
	}

	/**
	 * SQL to add to a WHERE clause: nothing without a scope, an IN list with one.
	 *
	 * @param string $kind   The kind.
	 * @param string $column The column, already escaped.
	 * @return string
	 */
	public static function sql( $kind, $column ) {
		global $wpdb;
		$scope = self::get();
		if ( null === $scope ) {
			return '';
		}
		$ids = isset( $scope[ $kind ] ) ? array_values( (array) $scope[ $kind ] ) : array();
		if ( ! $ids ) {
			return ' AND 1 = 0';
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), is_int( $ids[0] ) ? '%d' : '%s' ) );
		return ' AND ' . $column . ' IN (' . $wpdb->prepare( $placeholders, $ids ) . ')'; // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
	}

	/**
	 * Drop IDs outside the scope: the second check, after the query.
	 *
	 * @param string $kind The kind.
	 * @param array  $ids  IDs.
	 * @return array
	 */
	public static function filter( $kind, $ids ) {
		$scope = self::get();
		if ( null === $scope ) {
			return $ids;
		}
		$allowed = isset( $scope[ $kind ] ) ? array_map( 'strval', (array) $scope[ $kind ] ) : array();
		return array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $allowed ) {
					return in_array( (string) $id, $allowed, true );
				}
			)
		);
	}
}
