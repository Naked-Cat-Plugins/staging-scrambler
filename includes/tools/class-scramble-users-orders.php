<?php
/**
 * Scramble users and orders: accounts, WooCommerce orders in both storages (posts and HPOS,
 * addresses table included), their notes, the customer lookup table, download permissions,
 * payment tokens and sessions. Staff and their orders are never touched.
 *
 * Everything is written with direct queries, never through the WooCommerce order classes, so no
 * hook fires that would send a scrambled order to an outside service.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Context;
use NakedCatPlugins\Staging_Scrambler\Hasher;
use NakedCatPlugins\Staging_Scrambler\Note_Cleaner;
use NakedCatPlugins\Staging_Scrambler\Scope;
use NakedCatPlugins\Staging_Scrambler\Staff;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scramble users and orders.
 */
class Scramble_Users_Orders extends Scramble_Tool {

	/**
	 * Address fields that are scrambled, and the fake value each gets. City, state, postcode and
	 * country are kept: they drive shipping and tax.
	 */
	const ADDRESS_FIELDS = array(
		'first_name' => 'first_name',
		'last_name'  => 'last_name',
		'company'    => 'company',
		'address_1'  => 'street',
		'address_2'  => 'address_2',
		'email'      => 'email',
		'phone'      => 'phone',
	);

	/**
	 * Fields of the address index WooCommerce keeps for searches, in its order.
	 */
	const INDEX_FIELDS = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );

	/**
	 * Values of the customer note option.
	 */
	const CUSTOMER_NOTES = array( 'remove', 'clean' );

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'scramble-users-orders';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Scramble users and orders', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Replaces the names, emails, phone numbers, companies and street addresses of every customer account and order (city, state, postcode and country are kept) with fake ones. The same person gets the same fake values everywhere. Order notes are cleaned, checkout notes removed, saved payment methods and sessions deleted, and every customer password replaced. Staff accounts and their orders are kept.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Warning.
	 *
	 * @return string
	 */
	public function warning() {
		return __( 'Cannot be undone. Make sure this is the staging copy and that a backup exists. Names of other people typed in order notes cannot be detected and are kept.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Options from the form.
	 *
	 * @param array $input The posted values.
	 * @return array
	 */
	public function options_from_form( $input ) {
		return array( 'customer_notes' => isset( $input['customer_notes'] ) && 'clean' === $input['customer_notes'] ? 'clean' : 'remove' );
	}

	/**
	 * Options from WP-CLI.
	 *
	 * @param array $assoc_args The arguments.
	 * @return array|\WP_Error
	 */
	public function options_from_cli( $assoc_args ) {
		$value = isset( $assoc_args['customer-notes'] ) ? (string) $assoc_args['customer-notes'] : 'remove';
		if ( ! in_array( $value, self::CUSTOMER_NOTES, true ) ) {
			/* translators: %s: value */
			return new \WP_Error( 'nakedcat_staging_scrambler_customer_notes', sprintf( __( '--customer-notes must be "remove" or "clean", not "%s".', 'nakedcat-staging-scrambler' ), $value ) );
		}
		return array( 'customer_notes' => $value );
	}

	/**
	 * Form options.
	 */
	public function render_options() {
		$value = isset( $this->settings()['customer_notes'] ) ? $this->settings()['customer_notes'] : 'remove';
		echo '<p>' . esc_html__( 'Notes customers wrote at checkout:', 'nakedcat-staging-scrambler' ) . '</p>';
		printf(
			'<label><input type="radio" name="%1$s" value="remove" %2$s> %3$s</label><br><label><input type="radio" name="%1$s" value="clean" %4$s> %5$s</label>',
			esc_attr( $this->field_name( 'customer_notes' ) ),
			checked( 'remove', $value, false ),
			esc_html( sprintf( /* translators: %s: replacement text */ __( 'Replace with "%s"', 'nakedcat-staging-scrambler' ), Hasher::NOTE_REMOVED ) ),
			checked( 'clean', $value, false ),
			esc_html__( 'Keep, cleaned like order notes', 'nakedcat-staging-scrambler' )
		);
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	protected function has_woocommerce() {
		return function_exists( 'wc_get_order_types' );
	}

	/**
	 * HPOS orders table.
	 *
	 * @return string
	 */
	protected function orders_table() {
		global $wpdb;
		return $wpdb->prefix . 'wc_orders';
	}

	/**
	 * Whether order notes are cleaned while going through the HPOS tables (when they are the
	 * authoritative storage) rather than the posts tables.
	 *
	 * @return bool
	 */
	protected function notes_in_hpos() {
		return $this->has_woocommerce()
			&& class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
			&& $this->table_exists( $this->orders_table() );
	}

	/**
	 * Order post types.
	 *
	 * @return string[]
	 */
	protected function order_types() {
		return $this->has_woocommerce() ? array_values( array_diff( wc_get_order_types(), array( 'shop_order_placehold' ) ) ) : array();
	}

	/**
	 * Extra order meta to scramble.
	 *
	 * @return array Meta key => kind.
	 */
	protected function extra_order_meta() {
		/**
		 * Filters extra order meta to scramble, in both storages. Kinds: email, first_name,
		 * last_name, full_name, company, street, address_2, phone, text (cleaned like order notes),
		 * remove (emptied).
		 *
		 * @param array $meta Meta key => kind.
		 */
		return (array) apply_filters( 'nakedcat_staging_scrambler_order_meta', array() );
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
		$staff        = Staff::snapshot();
		$steps        = array();
		$sql_in       = function ( $values, $type = '%d' ) use ( $wpdb ) {
			return $values ? $wpdb->prepare( implode( ',', array_fill( 0, count( $values ), $type ) ), $values ) : ( '%d' === $type ? '0' : "''" ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared
		};
		$staff_ids    = $sql_in( $staff['ids'] );
		$staff_emails = $sql_in( $staff['emails'], '%s' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$steps['users'] = array(
			'label' => __( 'customer accounts', 'nakedcat-staging-scrambler' ),
			'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE ID NOT IN ({$staff_ids})" . Scope::sql( 'users', 'ID' ) ),
		);
		if ( $this->has_woocommerce() ) {
			$orders = $this->orders_table();
			if ( $this->table_exists( $orders ) ) {
				$steps['orders_hpos'] = array(
					'label' => __( 'orders in the order tables (HPOS)', 'nakedcat-staging-scrambler' ),
					'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$orders} WHERE customer_id NOT IN ({$staff_ids}) AND COALESCE(billing_email, '') NOT IN ({$staff_emails})" . Scope::sql( 'orders', 'id' ) ),
				);
			}
			$types = $sql_in( $this->order_types(), '%s' );
			$total = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_customer_user'
				WHERE p.post_type IN ({$types}) AND COALESCE(m.meta_value, '0') NOT IN (" . $sql_in( array_map( 'strval', $staff['ids'] ), '%s' ) . ')' . Scope::sql( 'orders', 'p.ID' )
			);
			if ( $total ) {
				$steps['orders_posts'] = array(
					'label' => __( 'orders in the posts tables', 'nakedcat-staging-scrambler' ),
					'total' => $total,
				);
			}
			$steps['order_notes'] = array(
				'count_only' => true,
				'label'      => __( 'order notes, cleaned with their orders', 'nakedcat-staging-scrambler' ),
				'total'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type = 'order_note'" . Scope::sql( 'orders', 'comment_post_ID' ) ),
			);
			$lookup               = $wpdb->prefix . 'wc_customer_lookup';
			if ( $this->table_exists( $lookup ) ) {
				$steps['customer_lookup'] = array(
					'label' => __( 'rows in the customer lookup table', 'nakedcat-staging-scrambler' ),
					'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$lookup} WHERE COALESCE(user_id, 0) NOT IN ({$staff_ids}) AND COALESCE(email, '') NOT IN ({$staff_emails})" . Scope::sql( 'lookup', 'customer_id' ) ),
				);
			}
			$permissions = $wpdb->prefix . 'woocommerce_downloadable_product_permissions';
			if ( $this->table_exists( $permissions ) ) {
				$steps['downloads'] = array(
					'label' => __( 'download permissions', 'nakedcat-staging-scrambler' ),
					'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$permissions} WHERE COALESCE(user_id, 0) NOT IN ({$staff_ids}) AND COALESCE(user_email, '') NOT IN ({$staff_emails})" . Scope::sql( 'permissions', 'permission_id' ) ),
				);
			}
			$sessions = $wpdb->prefix . 'woocommerce_sessions';
			if ( $this->table_exists( $sessions ) ) {
				$steps['sessions'] = array(
					'label' => __( 'customer sessions, to delete', 'nakedcat-staging-scrambler' ),
					'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sessions} WHERE session_key NOT IN (" . $sql_in( array_map( 'strval', $staff['ids'] ), '%s' ) . ')' . Scope::sql( 'sessions', 'session_key' ) ),
				);
			}
		}
		$mail_log = Block_Email::get_log();
		if ( $mail_log ) {
			$steps['mail_log'] = array(
				'label' => __( 'messages in the blocked email log', 'nakedcat-staging-scrambler' ),
				'total' => Scope::is_limited() ? 0 : count( $mail_log ),
			);
		}
		foreach ( self::plugin_tables() as $table => $info ) {
			$steps[ 'plugin_table:' . $table ] = array(
				/* translators: 1: plugin name, 2: table */
				'label' => sprintf( __( 'rows of %1$s (%2$s)', 'nakedcat-staging-scrambler' ), $info['plugin'], $table ),
				'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE 1 = 1" . Scope::sql( 'plugin_table:' . $table, $info['id'] ) ),
			);
		}
		// phpcs:enable
		return $steps;
	}

	/**
	 * The tables of known plugins that hold personal data and exist in this database.
	 *
	 * @return array Table, with the prefix => id, user, columns and plugin name.
	 */
	public static function plugin_tables() {
		global $wpdb;
		$tables = array();
		foreach ( Deactivate_Plugins::known_plugins() as $entry ) {
			if ( empty( $entry['tables'] ) ) {
				continue;
			}
			foreach ( (array) $entry['tables'] as $name => $info ) {
				$table = $wpdb->prefix . $name;
				if ( empty( $info['id'] ) || empty( $info['columns'] ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $table . $info['id'] . ( isset( $info['user'] ) ? $info['user'] : '' ) . implode( '', array_keys( $info['columns'] ) ) ) ) {
					continue;
				}
				if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					continue;
				}
				$tables[ $table ] = array(
					'id'      => $info['id'],
					'user'    => isset( $info['user'] ) ? $info['user'] : '',
					'columns' => (array) $info['columns'],
					'plugin'  => $entry['name'],
				);
			}
		}
		return $tables;
	}

	/**
	 * The user meta keys of known plugins that hold personal data, deleted from every scrambled
	 * account whether the plugin is active or not.
	 *
	 * @return string[]
	 */
	public static function plugin_user_meta() {
		$keys = array();
		foreach ( Deactivate_Plugins::known_plugins() as $entry ) {
			foreach ( isset( $entry['user_meta'] ) ? (array) $entry['user_meta'] : array() as $key ) {
				if ( is_string( $key ) && preg_match( '/^[A-Za-z0-9_\-]+$/', $key ) ) {
					$keys[] = $key;
				}
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Run one batch.
	 *
	 * @param string  $step    The step.
	 * @param mixed   $cursor  The cursor.
	 * @param Context $context The context.
	 * @return array
	 */
	public function run_step( $step, $cursor, Context $context ) {
		switch ( $step ) {
			case 'users':
				return $this->users_batch( (int) $cursor, $context );
			case 'orders_hpos':
				return $this->hpos_batch( (int) $cursor, $context );
			case 'orders_posts':
				return $this->posts_batch( (int) $cursor, $context );
			case 'customer_lookup':
				return $this->lookup_batch( (int) $cursor, $context );
			case 'downloads':
				return $this->downloads_batch( (int) $cursor, $context );
			case 'sessions':
				return $this->sessions_batch( $context );
			case 'mail_log':
				return $this->mail_log_batch( $context );
			default:
				if ( 0 === strpos( $step, 'plugin_table:' ) ) {
					return $this->plugin_table_batch( substr( $step, strlen( 'plugin_table:' ) ), (int) $cursor, $context );
				}
				return $this->batch_result( 0, true );
		}
	}

	/**
	 * Fake value of an address field.
	 *
	 * @param string  $field   The field (first_name, email...).
	 * @param string  $value   The original.
	 * @param Context $context The context.
	 * @return string
	 */
	protected function fake_field( $field, $value, Context $context ) {
		return $this->fake_kind( isset( self::ADDRESS_FIELDS[ $field ] ) ? self::ADDRESS_FIELDS[ $field ] : 'remove', $value, $context );
	}

	/**
	 * Fake value of a kind.
	 *
	 * @param string            $kind    The kind.
	 * @param string            $value   The original.
	 * @param Context           $context The context.
	 * @param Note_Cleaner|null $cleaner For the text kind.
	 * @param array             $values  Original => fake, for the text kind.
	 * @return string
	 */
	protected function fake_kind( $kind, $value, Context $context, $cleaner = null, $values = array() ) {
		$value = (string) $value;
		switch ( $kind ) {
			case 'email':
				return $context->email( $value );
			case 'first_name':
			case 'last_name':
			case 'full_name':
			case 'company':
			case 'street':
			case 'address_2':
			case 'phone':
				return $context->hasher->$kind( $value );
			case 'text':
				return $cleaner ? $cleaner->clean( $value, $values ) : $value;
			default:
				return '';
		}
	}

	/**
	 * Add the original => fake pairs of one address to the values cleaned in notes.
	 *
	 * @param array $values   The values, by reference.
	 * @param array $original Field => original value.
	 * @param array $fake     Field => fake value.
	 */
	protected function add_values( &$values, $original, $fake ) {
		foreach ( $original as $field => $value ) {
			if ( '' !== trim( (string) $value ) && isset( $fake[ $field ] ) ) {
				$values[ (string) $value ] = $fake[ $field ];
			}
		}
		if ( ! empty( $original['first_name'] ) && ! empty( $original['last_name'] ) ) {
			$values[ $original['first_name'] . ' ' . $original['last_name'] ] = $fake['first_name'] . ' ' . $fake['last_name'];
		}
	}

	/**
	 * The address index WooCommerce keeps for searches: the address fields joined by spaces.
	 *
	 * @param array $address Field => value.
	 * @return string
	 */
	protected function address_index( $address ) {
		$values = array();
		foreach ( self::INDEX_FIELDS as $field ) {
			$values[] = isset( $address[ $field ] ) ? (string) $address[ $field ] : '';
		}
		return implode( ' ', $values );
	}

	/**
	 * One batch of accounts.
	 *
	 * @param int     $cursor  The last user ID done.
	 * @param Context $context The context.
	 * @return array
	 */
	protected function users_batch( $cursor, Context $context ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID > %d" . Scope::sql( 'users', 'ID' ) . ' ORDER BY ID LIMIT %d', $cursor, $context->batch_size ) ) );
		if ( ! $ids ) {
			return $this->batch_result( $cursor, true );
		}
		$next    = max( $ids );
		$done    = count( $ids ) < $context->batch_size;
		$changed = 0;
		$kept    = 0;
		foreach ( Scope::filter( 'users', $ids ) as $id ) {
			$user = get_userdata( (int) $id );
			if ( ! $user ) {
				continue;
			}
			if ( $context->is_staff_id( $user->ID ) || Staff::is_staff( $user ) ) {
				$context->staff_ids[ $user->ID ]                                       = true;
				$context->staff_emails[ Hasher::normalize_email( $user->user_email ) ] = true;
				++$kept;
				continue;
			}
			$this->scramble_user( $user, $context );
			++$changed;
		}
		return $this->batch_result( $next, $done, $changed, $kept );
	}

	/**
	 * Scramble one account.
	 *
	 * @param \WP_User $user    The user.
	 * @param Context  $context The context.
	 */
	protected function scramble_user( $user, Context $context ) {
		global $wpdb;
		$hasher = $context->hasher;
		$keys   = array( 'first_name', 'last_name', 'nickname', 'description' );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			foreach ( array_keys( self::ADDRESS_FIELDS ) as $field ) {
				$keys[] = $type . '_' . $field;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$meta   = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key IN (" . $this->placeholders( $keys, '%s' ) . ')', array_merge( array( $user->ID ), $keys ) ) );
		$values = array();
		foreach ( $meta as $row ) {
			$values[ $row->meta_key ] = (string) $row->meta_value;
		}
		$first   = $hasher->first_name( isset( $values['first_name'] ) ? $values['first_name'] : '' );
		$last    = $hasher->last_name( isset( $values['last_name'] ) ? $values['last_name'] : '' );
		$login   = $hasher->login( $user->user_login );
		$email   = $context->email( $user->user_email );
		$display = trim( $first . ' ' . $last );
		$display = '' !== $display ? $display : $login;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$wpdb->update(
			$wpdb->users,
			array(
				'user_login'          => $login,
				'user_nicename'       => sanitize_title( $login ),
				'user_email'          => $email,
				'display_name'        => $display,
				'user_url'            => '',
				'user_pass'           => $context->password_hash,
				'user_activation_key' => '',
			),
			array( 'ID' => $user->ID )
		);
		$this->check_db();
		foreach ( $meta as $row ) {
			$key = $row->meta_key;
			if ( 'first_name' === $key ) {
				$new = $first;
			} elseif ( 'last_name' === $key ) {
				$new = $last;
			} elseif ( 'nickname' === $key ) {
				$new = $login;
			} elseif ( 'description' === $key ) {
				$new = '';
			} else {
				$new = $this->fake_field( substr( $key, strpos( $key, '_' ) + 1 ), $row->meta_value, $context );
			}
			if ( $new !== (string) $row->meta_value ) {
				$wpdb->update( $wpdb->usermeta, array( 'meta_value' => $new ), array( 'umeta_id' => $row->umeta_id ) );
			}
		}
		$wpdb->delete(
			$wpdb->usermeta,
			array(
				'user_id'  => $user->ID,
				'meta_key' => 'session_tokens',
			)
		);
		foreach ( self::plugin_user_meta() as $key ) {
			$wpdb->delete(
				$wpdb->usermeta,
				array(
					'user_id'  => $user->ID,
					'meta_key' => $key,
				)
			);
		}
		$tokens = $wpdb->prefix . 'woocommerce_payment_tokens';
		if ( $this->has_woocommerce() && $this->table_exists( $tokens ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$token_ids = $wpdb->get_col( $wpdb->prepare( "SELECT token_id FROM {$tokens} WHERE user_id = %d", $user->ID ) );
			foreach ( $token_ids as $token_id ) {
				$wpdb->delete( $wpdb->prefix . 'woocommerce_payment_tokenmeta', array( 'payment_token_id' => $token_id ) );
				$wpdb->delete( $tokens, array( 'token_id' => $token_id ) );
			}
		}
		// phpcs:enable
		$this->check_db();
		clean_user_cache( $user );
	}

	/**
	 * Whether an order belongs to staff.
	 *
	 * @param int     $customer_id   The customer.
	 * @param string  $billing_email The billing email.
	 * @param Context $context       The context.
	 * @return bool
	 */
	protected function is_staff_order( $customer_id, $billing_email, Context $context ) {
		return $context->is_staff_id( $customer_id ) || $context->is_staff_email( $billing_email );
	}

	/**
	 * Clean the notes of an order.
	 *
	 * @param int          $order_id The order.
	 * @param array        $values   Original => fake.
	 * @param Note_Cleaner $cleaner  The cleaner.
	 */
	protected function clean_notes( $order_id, $values, Note_Cleaner $cleaner ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$notes = $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID, comment_content FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_type = 'order_note'", $order_id ) );
		foreach ( $notes as $note ) {
			$clean = $cleaner->clean( $note->comment_content, $values );
			if ( $clean !== $note->comment_content ) {
				$wpdb->update( $wpdb->comments, array( 'comment_content' => $clean ), array( 'comment_ID' => $note->comment_ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				clean_comment_cache( (int) $note->comment_ID );
			}
		}
	}

	/**
	 * The customer's checkout note, removed or cleaned.
	 *
	 * @param string       $note    The note.
	 * @param array        $values  Original => fake.
	 * @param Note_Cleaner $cleaner The cleaner.
	 * @param Context      $context The context.
	 * @return string
	 */
	protected function customer_note( $note, $values, Note_Cleaner $cleaner, Context $context ) {
		if ( '' === trim( (string) $note ) ) {
			return (string) $note;
		}
		$mode = isset( $context->options['customer_notes'] ) ? $context->options['customer_notes'] : 'remove';
		return 'clean' === $mode ? $cleaner->clean( $note, $values ) : Hasher::NOTE_REMOVED;
	}

	/**
	 * Forget an order in the caches.
	 *
	 * @param int $order_id The order.
	 */
	protected function clean_order_cache( $order_id ) {
		clean_post_cache( $order_id );
		wp_cache_delete( $order_id, 'orders' );
		wp_cache_delete( 'order-' . $order_id, 'orders' );
	}

	/**
	 * One batch of orders in the HPOS tables.
	 *
	 * @param int     $cursor  The last order ID done.
	 * @param Context $context The context.
	 * @return array
	 */
	protected function hpos_batch( $cursor, Context $context ) {
		global $wpdb;
		$orders    = $this->orders_table();
		$addresses = $wpdb->prefix . 'wc_order_addresses';
		$meta      = $wpdb->prefix . 'wc_orders_meta';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.SlowDBQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, customer_id, billing_email, customer_note FROM {$orders} WHERE id > %d" . Scope::sql( 'orders', 'id' ) . ' ORDER BY id LIMIT %d', $cursor, $context->batch_size ), OBJECT_K );
		if ( ! $rows ) {
			return $this->batch_result( $cursor, true );
		}
		$next    = max( array_keys( $rows ) );
		$done    = count( $rows ) < $context->batch_size;
		$ids     = Scope::filter( 'orders', array_keys( $rows ) );
		$changed = 0;
		$kept    = 0;
		if ( ! $ids ) {
			return $this->batch_result( $next, $done );
		}
		$address_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$addresses} WHERE order_id IN (" . $this->placeholders( $ids ) . ')', $ids ) );
		$by_order     = array();
		foreach ( $address_rows as $row ) {
			$by_order[ (int) $row->order_id ][] = $row;
		}
		$extra   = $this->extra_order_meta();
		$notes   = $this->notes_in_hpos();
		$cleaner = new Note_Cleaner( $context );
		$fields  = array_keys( self::ADDRESS_FIELDS );
		foreach ( $ids as $id ) {
			$order = $rows[ $id ];
			if ( $this->is_staff_order( (int) $order->customer_id, (string) $order->billing_email, $context ) ) {
				++$kept;
				continue;
			}
			$values  = array();
			$indexes = array();
			foreach ( isset( $by_order[ $id ] ) ? $by_order[ $id ] : array() as $row ) {
				$original = array();
				$fake     = array();
				foreach ( $fields as $field ) {
					$original[ $field ] = (string) $row->$field;
					$fake[ $field ]     = $this->fake_field( $field, $row->$field, $context );
				}
				$this->add_values( $values, $original, $fake );
				$wpdb->update( $addresses, $fake, array( 'id' => $row->id ) );
				// The copy WooCommerce keeps in the order meta for searches.
				$indexes[ '_' . $row->address_type . '_address_index' ] = $this->address_index( array_merge( (array) $row, $fake ) );
			}
			foreach ( $indexes as $key => $index ) {
				$wpdb->update(
					$meta,
					array( 'meta_value' => $index ),
					array(
						'order_id' => $id,
						'meta_key' => $key,
					)
				);
			}
			$billing_email = $context->email( (string) $order->billing_email );
			if ( '' !== (string) $order->billing_email ) {
				$values[ (string) $order->billing_email ] = $billing_email;
			}
			$wpdb->update(
				$orders,
				array(
					'billing_email' => $billing_email,
					'customer_note' => $this->customer_note( $order->customer_note, $values, $cleaner, $context ),
					'ip_address'    => '',
					'user_agent'    => '',
				),
				array( 'id' => $id )
			);
			if ( $extra ) {
				$meta_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, meta_key, meta_value FROM {$meta} WHERE order_id = %d AND meta_key IN (" . $this->placeholders( $extra, '%s' ) . ')', array_merge( array( $id ), array_keys( $extra ) ) ) );
				foreach ( $meta_rows as $meta_row ) {
					$new = $this->fake_kind( $extra[ $meta_row->meta_key ], $meta_row->meta_value, $context, $cleaner, $values );
					if ( $new !== (string) $meta_row->meta_value ) {
						$wpdb->update( $meta, array( 'meta_value' => $new ), array( 'id' => $meta_row->id ) );
					}
				}
			}
			if ( $notes ) {
				$this->clean_notes( $id, $values, $cleaner );
			}
			$this->check_db();
			$this->clean_order_cache( $id );
			++$changed;
		}
		// phpcs:enable
		return $this->batch_result( $next, $done, $changed, $kept );
	}

	/**
	 * One batch of orders in the posts tables.
	 *
	 * @param int     $cursor  The last order ID done.
	 * @param Context $context The context.
	 * @return array
	 */
	protected function posts_batch( $cursor, Context $context ) {
		global $wpdb;
		$types = $this->order_types();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.SlowDBQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND post_type IN (" . $this->placeholders( $types, '%s' ) . ')' . Scope::sql( 'orders', 'ID' ) . ' ORDER BY ID LIMIT %d',
				array_merge( array( $cursor ), $types, array( $context->batch_size ) )
			),
			OBJECT_K
		);
		if ( ! $rows ) {
			return $this->batch_result( $cursor, true );
		}
		$next    = max( array_keys( $rows ) );
		$done    = count( $rows ) < $context->batch_size;
		$ids     = Scope::filter( 'orders', array_keys( $rows ) );
		$changed = 0;
		$kept    = 0;
		if ( ! $ids ) {
			return $this->batch_result( $next, $done );
		}
		$extra = $this->extra_order_meta();
		$keys  = array_merge( array( '_customer_user', '_customer_ip_address', '_customer_user_agent', '_billing_address_index', '_shipping_address_index' ), array_keys( $extra ) );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			foreach ( array_keys( self::ADDRESS_FIELDS ) as $field ) {
				$keys[] = '_' . $type . '_' . $field;
			}
		}
		$meta_rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . $this->placeholders( $ids ) . ') AND meta_key IN (' . $this->placeholders( $keys, '%s' ) . ')', array_merge( $ids, $keys ) ) );
		$by_order  = array();
		foreach ( $meta_rows as $row ) {
			$by_order[ (int) $row->post_id ][ $row->meta_key ] = $row;
		}
		$notes   = ! $this->notes_in_hpos();
		$cleaner = new Note_Cleaner( $context );
		foreach ( $ids as $id ) {
			$meta  = isset( $by_order[ $id ] ) ? $by_order[ $id ] : array();
			$value = function ( $key ) use ( $meta ) {
				return isset( $meta[ $key ] ) ? (string) $meta[ $key ]->meta_value : '';
			};
			if ( $this->is_staff_order( (int) $value( '_customer_user' ), $value( '_billing_email' ), $context ) ) {
				++$kept;
				continue;
			}
			$values = array();
			$final  = array();
			foreach ( array( 'billing', 'shipping' ) as $type ) {
				$original = array();
				$fake     = array();
				foreach ( array_keys( self::ADDRESS_FIELDS ) as $field ) {
					$key = '_' . $type . '_' . $field;
					if ( ! isset( $meta[ $key ] ) ) {
						continue;
					}
					$original[ $field ] = $value( $key );
					$fake[ $field ]     = $this->fake_field( $field, $original[ $field ], $context );
					$final[ $key ]      = $fake[ $field ];
				}
				$this->add_values( $values, $original, $fake + array_fill_keys( array( 'first_name', 'last_name' ), '' ) );
			}
			$final['_customer_ip_address'] = '';
			$final['_customer_user_agent'] = '';
			foreach ( $extra as $key => $kind ) {
				if ( isset( $meta[ $key ] ) ) {
					$final[ $key ] = $this->fake_kind( $kind, $value( $key ), $context, $cleaner, $values );
				}
			}
			foreach ( array( 'billing', 'shipping' ) as $type ) {
				$address = array();
				foreach ( self::INDEX_FIELDS as $field ) {
					$key               = '_' . $type . '_' . $field;
					$address[ $field ] = isset( $final[ $key ] ) ? $final[ $key ] : get_post_meta( $id, $key, true );
				}
				$final[ '_' . $type . '_address_index' ] = $this->address_index( $address );
			}
			foreach ( $final as $key => $new ) {
				if ( isset( $meta[ $key ] ) && $new !== (string) $meta[ $key ]->meta_value ) {
					$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'meta_id' => $meta[ $key ]->meta_id ) );
				}
			}
			$excerpt = $this->customer_note( $rows[ $id ]->post_excerpt, $values, $cleaner, $context );
			if ( $excerpt !== (string) $rows[ $id ]->post_excerpt ) {
				$wpdb->update( $wpdb->posts, array( 'post_excerpt' => $excerpt ), array( 'ID' => $id ) );
			}
			if ( $notes ) {
				$this->clean_notes( $id, $values, $cleaner );
			}
			$this->check_db();
			$this->clean_order_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			++$changed;
		}
		// phpcs:enable
		return $this->batch_result( $next, $done, $changed, $kept );
	}

	/**
	 * The blocked email log, in one go (it keeps 100 messages at most): the recipients' and any
	 * other email in the subject get the same fake emails as their accounts and orders.
	 *
	 * @param Context $context The context.
	 * @return array
	 */
	protected function mail_log_batch( Context $context ) {
		if ( Scope::is_limited() ) {
			return $this->batch_result( 0, true );
		}
		$log     = Block_Email::get_log();
		$changed = 0;
		$replace = function ( $text ) use ( $context ) {
			return preg_replace_callback(
				'/[A-Za-z0-9._%+\'-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/',
				function ( $found ) use ( $context ) {
					return $context->email( $found[0] );
				},
				(string) $text
			);
		};
		foreach ( $log as $index => $message ) {
			$to      = $replace( isset( $message['to'] ) ? $message['to'] : '' );
			$subject = $replace( isset( $message['subject'] ) ? $message['subject'] : '' );
			if ( $to !== $message['to'] || $subject !== $message['subject'] ) {
				$log[ $index ]['to']      = $to;
				$log[ $index ]['subject'] = $subject;
				++$changed;
			}
		}
		update_option( Block_Email::LOG_OPTION, $log, false );
		return $this->batch_result( 0, true, $changed, count( $log ) - $changed );
	}

	/**
	 * One batch of a known plugin's table.
	 *
	 * @param string  $table   The table, with the prefix.
	 * @param int     $cursor  The last ID done.
	 * @param Context $context The context.
	 * @return array
	 */
	protected function plugin_table_batch( $table, $cursor, Context $context ) {
		global $wpdb;
		$tables = self::plugin_tables();
		if ( ! isset( $tables[ $table ] ) ) {
			return $this->batch_result( $cursor, true );
		}
		$info    = $tables[ $table ];
		$columns = array_keys( $info['columns'] );
		$select  = array_unique( array_merge( array( $info['id'] ), '' !== $info['user'] ? array( $info['user'] ) : array(), $columns ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- names checked in plugin_tables().
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT `' . implode( '`, `', $select ) . "` FROM `{$table}` WHERE `{$info['id']}` > %d" . Scope::sql( 'plugin_table:' . $table, '`' . $info['id'] . '`' ) . " ORDER BY `{$info['id']}` LIMIT %d", $cursor, $context->batch_size ), ARRAY_A );
		if ( ! $rows ) {
			return $this->batch_result( $cursor, true );
		}
		$by_id   = array_column( $rows, null, $info['id'] );
		$next    = max( array_keys( $by_id ) );
		$done    = count( $rows ) < $context->batch_size;
		$changed = 0;
		$kept    = 0;
		$email   = array_search( 'email', $info['columns'], true );
		foreach ( Scope::filter( 'plugin_table:' . $table, array_keys( $by_id ) ) as $id ) {
			$row     = $by_id[ $id ];
			$user_id = '' !== $info['user'] ? (int) $row[ $info['user'] ] : 0;
			if ( $this->is_staff_order( $user_id, false !== $email ? (string) $row[ $email ] : '', $context ) ) {
				++$kept;
				continue;
			}
			$fake = array();
			foreach ( $info['columns'] as $column => $kind ) {
				if ( null === $row[ $column ] ) {
					continue;
				}
				$fake[ $column ] = $this->fake_kind( $kind, $row[ $column ], $context );
			}
			if ( $fake ) {
				$wpdb->update( $table, $fake, array( $info['id'] => $id ) );
			}
			++$changed;
		}
		// phpcs:enable
		$this->check_db();
		return $this->batch_result( $next, $done, $changed, $kept );
	}

	/**
	 * One batch of the customer lookup table.
	 *
	 * @param int     $cursor  The last ID done.
	 * @param Context $context The context.
	 * @return array
	 */
	protected function lookup_batch( $cursor, Context $context ) {
		global $wpdb;
		$table = $wpdb->prefix . 'wc_customer_lookup';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT customer_id, user_id, username, first_name, last_name, email FROM {$table} WHERE customer_id > %d" . Scope::sql( 'lookup', 'customer_id' ) . ' ORDER BY customer_id LIMIT %d', $cursor, $context->batch_size ), OBJECT_K );
		if ( ! $rows ) {
			return $this->batch_result( $cursor, true );
		}
		$next    = max( array_keys( $rows ) );
		$done    = count( $rows ) < $context->batch_size;
		$changed = 0;
		$kept    = 0;
		foreach ( Scope::filter( 'lookup', array_keys( $rows ) ) as $id ) {
			$row = $rows[ $id ];
			if ( $this->is_staff_order( (int) $row->user_id, (string) $row->email, $context ) ) {
				++$kept;
				continue;
			}
			$wpdb->update(
				$table,
				array(
					'username'   => $context->hasher->login( (string) $row->username ),
					'first_name' => $context->hasher->first_name( (string) $row->first_name ),
					'last_name'  => $context->hasher->last_name( (string) $row->last_name ),
					'email'      => $context->email( (string) $row->email ),
				),
				array( 'customer_id' => $id )
			);
			++$changed;
		}
		// phpcs:enable
		$this->check_db();
		return $this->batch_result( $next, $done, $changed, $kept );
	}

	/**
	 * One batch of download permissions; the download log's IP addresses go with the last batch.
	 *
	 * @param int     $cursor  The last ID done.
	 * @param Context $context The context.
	 * @return array
	 */
	protected function downloads_batch( $cursor, Context $context ) {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_downloadable_product_permissions';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.SlowDBQuery
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT permission_id, user_id, user_email FROM {$table} WHERE permission_id > %d" . Scope::sql( 'permissions', 'permission_id' ) . ' ORDER BY permission_id LIMIT %d', $cursor, $context->batch_size ), OBJECT_K );
		$next    = $rows ? max( array_keys( $rows ) ) : $cursor;
		$done    = count( $rows ) < $context->batch_size;
		$changed = 0;
		$kept    = 0;
		foreach ( Scope::filter( 'permissions', array_keys( $rows ) ) as $id ) {
			$row = $rows[ $id ];
			if ( $this->is_staff_order( (int) $row->user_id, (string) $row->user_email, $context ) ) {
				++$kept;
				continue;
			}
			$wpdb->update( $table, array( 'user_email' => $context->email( (string) $row->user_email ) ), array( 'permission_id' => $id ) );
			++$changed;
		}
		$log = $wpdb->prefix . 'wc_download_log';
		if ( $done && $this->table_exists( $log ) ) {
			$staff = array_keys( $context->staff_ids );
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$log} SET user_ip_address = '' WHERE (user_id IS NULL OR user_id NOT IN (" . $this->placeholders( $staff ) . '))' . Scope::sql( 'permissions', 'permission_id' ),
					$staff ? $staff : array( 0 )
				)
			);
		}
		// phpcs:enable
		$this->check_db();
		return $this->batch_result( $next, $done, $changed, $kept );
	}

	/**
	 * Delete the sessions of everyone but staff, in one go.
	 *
	 * @param Context $context The context.
	 * @return array
	 */
	protected function sessions_batch( Context $context ) {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_sessions';
		$staff = array_map( 'strval', array_keys( $context->staff_ids ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.SlowDBQuery
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE session_key NOT IN (" . $this->placeholders( $staff, '%s' ) . ')' . Scope::sql( 'sessions', 'session_key' ), $staff ? $staff : array( '' ) ) );
		$this->check_db();
		return $this->batch_result( 0, true, $deleted );
	}
}
