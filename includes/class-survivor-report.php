<?php
/**
 * The final report of a scrambling job: searches every table of the site, plugin tables included,
 * for original emails that survived (by comparing hashes, so no email is ever printed), and lists
 * the order meta keys nothing touched, so the user can decide what else to scramble.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Survivor report.
 */
class Survivor_Report {

	/**
	 * Rows read per batch.
	 */
	const BATCH = 500;

	/**
	 * Emails in free text.
	 */
	const EMAIL_PATTERN = '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i';

	/**
	 * Order meta keys the users and orders tool changes, in the posts storage.
	 *
	 * @return string[]
	 */
	public static function handled_order_meta() {
		$keys = array( '_customer_user', '_customer_ip_address', '_customer_user_agent', '_billing_address_index', '_shipping_address_index' );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			foreach ( array_keys( Tools\Scramble_Users_Orders::ADDRESS_FIELDS ) as $field ) {
				$keys[] = '_' . $type . '_' . $field;
			}
		}
		/** This filter is documented in includes/tools/class-scramble-users-orders.php */
		return array_merge( $keys, array_keys( (array) apply_filters( 'nakedcat_staging_scrambler_order_meta', array() ) ) );
	}

	/**
	 * The tables searched.
	 *
	 * @return string[]
	 */
	public static function tables() {
		global $wpdb;
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$tables = array_values( array_diff( $tables, array( Originals::table() ) ) );
		/**
		 * Filters the tables the final report searches for surviving emails.
		 *
		 * @param string[] $tables Every table with the site's prefix.
		 */
		return array_values( (array) apply_filters( 'nakedcat_staging_scrambler_report_tables', $tables ) );
	}

	/**
	 * A new, empty report.
	 *
	 * @return array
	 */
	public static function empty_report() {
		return array(
			'tables'     => self::tables(),
			'columns'    => array(),
			'found'      => array(),
			'scanned'    => 0,
			'originals'  => 0,
			'order_meta' => array(),
		);
	}

	/**
	 * The primary key and text columns of a table.
	 *
	 * @param string $table The table.
	 * @return array{pk:string,numeric:bool,columns:string[]}
	 */
	protected static function describe( $table ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`" );
		$keys    = $wpdb->get_results( "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'" );
		// phpcs:enable
		$pk      = 1 === count( $keys ) ? $keys[0]->Column_name : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$numeric = false;
		$text    = array();
		foreach ( $columns as $column ) {
			$type = strtolower( $column->Type ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( $column->Field === $pk ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$numeric = 1 === preg_match( '/int/', $type );
				continue;
			}
			if ( preg_match( '/char|text/', $type ) ) {
				$text[] = $column->Field; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		}
		return array(
			'pk'      => $pk,
			'numeric' => $numeric,
			'columns' => $text,
		);
	}

	/**
	 * Search one batch of rows.
	 *
	 * @param array  $cursor Table index, last key or offset.
	 * @param array  $report The report so far, updated.
	 * @param Hasher $hasher The hasher of the run.
	 * @return array{cursor:array,done:bool,changed:int,kept:int}
	 */
	public static function run_batch( $cursor, &$report, Hasher $hasher ) {
		global $wpdb;
		$cursor = is_array( $cursor ) ? $cursor : array();
		$cursor = array_merge(
			array(
				't'   => 0,
				'pk'  => null,
				'off' => 0,
			),
			$cursor
		);
		if ( ! isset( $report['tables'][ $cursor['t'] ] ) ) {
			$report['originals']  = Originals::count();
			$report['order_meta'] = self::untouched_order_meta();
			return array(
				'cursor'  => $cursor,
				'done'    => true,
				'changed' => 0,
				'kept'    => 0,
			);
		}
		$table = $report['tables'][ $cursor['t'] ];
		if ( ! isset( $report['columns'][ $table ] ) ) {
			$report['columns'][ $table ] = self::describe( $table );
		}
		$info = $report['columns'][ $table ];
		$next = array(
			't'   => $cursor['t'] + 1,
			'pk'  => null,
			'off' => 0,
		);
		if ( $info['columns'] ) {
			$cols  = '`' . implode( '`, `', $info['columns'] ) . '`';
			$where = array();
			foreach ( $info['columns'] as $column ) {
				$where[] = "`{$column}` LIKE '%@%'";
			}
			$where = '(' . implode( ' OR ', $where ) . ')';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			if ( $info['numeric'] ) {
				$pk   = $info['pk'];
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `{$pk}` AS nss_pk, {$cols} FROM `{$table}` WHERE `{$pk}` > %d AND {$where} ORDER BY `{$pk}` LIMIT %d", null === $cursor['pk'] ? -1 : (int) $cursor['pk'], self::BATCH ), ARRAY_A );
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM `{$table}` WHERE {$where} LIMIT %d, %d", (int) $cursor['off'], self::BATCH ), ARRAY_A );
			}
			// phpcs:enable
			$hashes = array();
			foreach ( $rows as $row ) {
				foreach ( $info['columns'] as $column ) {
					if ( null === $row[ $column ] || false === strpos( $row[ $column ], '@' ) ) {
						continue;
					}
					preg_match_all( self::EMAIL_PATTERN, $row[ $column ], $matches );
					foreach ( $matches[0] as $email ) {
						$hashes[ $hasher->original_email_hash( $email ) ][] = $column;
					}
				}
			}
			foreach ( Originals::matching( array_keys( $hashes ) ) as $hash ) {
				foreach ( $hashes[ $hash ] as $column ) {
					$report['found'][ $table ][ $column ] = ( isset( $report['found'][ $table ][ $column ] ) ? $report['found'][ $table ][ $column ] : 0 ) + 1;
				}
			}
			$report['scanned'] += count( $rows );
			if ( count( $rows ) === self::BATCH ) {
				$last = end( $rows );
				$next = array(
					't'   => $cursor['t'],
					'pk'  => $info['numeric'] ? (int) $last['nss_pk'] : null,
					'off' => $cursor['off'] + self::BATCH,
				);
			}
		}
		return array(
			'cursor'  => $next,
			'done'    => false,
			'changed' => 0,
			'kept'    => 0,
		);
	}

	/**
	 * Order meta keys that nothing touched, with how many orders have each.
	 *
	 * @param int $max How many keys.
	 * @return array Key => count, most used first.
	 */
	public static function untouched_order_meta( $max = 100 ) {
		global $wpdb;
		if ( ! function_exists( 'wc_get_order_types' ) ) {
			return array();
		}
		$handled = self::handled_order_meta();
		$types   = wc_get_order_types();
		$counts  = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.meta_key, COUNT(*) AS n FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND m.meta_key NOT IN (' . implode( ',', array_fill( 0, count( $handled ), '%s' ) ) . ')
				GROUP BY m.meta_key ORDER BY n DESC LIMIT %d',
				array_merge( $types, $handled, array( $max ) )
			)
		);
		foreach ( $rows as $row ) {
			$counts[ $row->meta_key ] = (int) $row->n;
		}
		$hpos = $wpdb->prefix . 'wc_orders_meta';
		if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, COUNT(*) AS n FROM {$hpos} WHERE meta_key NOT IN (" . implode( ',', array_fill( 0, count( $handled ), '%s' ) ) . ') GROUP BY meta_key ORDER BY n DESC LIMIT %d', array_merge( $handled, array( $max ) ) ) );
			foreach ( $rows as $row ) {
				$counts[ $row->meta_key ] = max( isset( $counts[ $row->meta_key ] ) ? $counts[ $row->meta_key ] : 0, (int) $row->n );
			}
		}
		// phpcs:enable
		arsort( $counts );
		return array_slice( $counts, 0, $max, true );
	}

	/**
	 * The report as lines of text.
	 *
	 * @param array $report The report.
	 * @return string[]
	 */
	public static function lines( $report ) {
		$lines = array();
		$total = 0;
		foreach ( $report['found'] as $columns ) {
			$total += array_sum( $columns );
		}
		/* translators: 1: rows searched, 2: tables */
		$lines[] = sprintf( _n( 'Searched %1$s rows with an email in %2$s table.', 'Searched %1$s rows with an email in %2$s tables.', count( $report['tables'] ), 'nakedcat-staging-scrambler' ), number_format_i18n( $report['scanned'] ), number_format_i18n( count( $report['tables'] ) ) );
		if ( ! $total ) {
			/* translators: %s: number of emails */
			$lines[] = sprintf( _n( 'The %s original email was not found anywhere.', 'None of the %s original emails was found anywhere.', $report['originals'], 'nakedcat-staging-scrambler' ), number_format_i18n( $report['originals'] ) );
		} else {
			/* translators: %s: number of places */
			$lines[] = sprintf( _n( 'Original emails are still in %s place:', 'Original emails are still in %s places:', $total, 'nakedcat-staging-scrambler' ), number_format_i18n( $total ) );
			foreach ( $report['found'] as $table => $columns ) {
				foreach ( $columns as $column => $count ) {
					$lines[] = '  ' . $table . '.' . $column . ': ' . number_format_i18n( $count );
				}
			}
		}
		if ( $report['order_meta'] ) {
			$lines[] = __( 'Order meta keys that were not changed (orders that have each):', 'nakedcat-staging-scrambler' );
			foreach ( $report['order_meta'] as $key => $count ) {
				$lines[] = '  ' . $key . ': ' . number_format_i18n( $count );
			}
		}
		return $lines;
	}
}
