<?php
/**
 * The scrambling tools, run for real but limited to the records each test creates: the scope
 * filter limits the queries, the results are filtered again, and a dry run that must count only
 * the test's records runs before anything is written.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Environment;
use NakedCatPlugins\Staging_Scrambler\Hasher;
use NakedCatPlugins\Staging_Scrambler\Job;
use NakedCatPlugins\Staging_Scrambler\Originals;
use NakedCatPlugins\Staging_Scrambler\Runner;
use NakedCatPlugins\Staging_Scrambler\Tools\Scramble_Users_Orders;

/**
 * Scramble tests.
 */
class ScrambleTest extends Staging_Scrambler_TestCase {

	/**
	 * The records the test created, by scope kind.
	 *
	 * @var array
	 */
	protected $scope = array();

	/**
	 * Limit the scrambling to the test's records, and the report to a few tables.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! function_exists( 'wc_create_order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Scrambling is not available on multisite networks.' );
		}
		$this->scope = array(
			'users'    => array(),
			'orders'   => array(),
			'comments' => array(),
		);
		$this->add_test_filter(
			'nakedcat_staging_scrambler_scope',
			function () {
				return $this->scope;
			}
		);
		$this->add_test_filter(
			'nakedcat_staging_scrambler_report_tables',
			function () {
				global $wpdb;
				return array( $wpdb->users, $wpdb->usermeta, $wpdb->comments, $wpdb->prefix . 'wc_order_addresses' );
			}
		);
		$this->on_teardown(
			function () {
				if ( Job::is_unfinished() ) {
					Job::stop();
				}
				Originals::drop();
			}
		);
	}

	/**
	 * A unique email.
	 *
	 * @param string $name Local part.
	 * @return string
	 */
	protected function email( $name ) {
		return $name . '-' . wp_rand( 100000, 999999 ) . '@example.com';
	}

	/**
	 * A customer account with a billing address.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @return WP_User
	 */
	protected function customer( $first, $last ) {
		$email = $this->email( strtolower( $first ) );
		$user  = $this->make_user(
			'customer',
			array(
				'user_email' => $email,
				'first_name' => $first,
				'last_name'  => $last,
			)
		);
		foreach ( array(
			'billing_first_name' => $first,
			'billing_last_name'  => $last,
			'billing_email'      => $email,
			'billing_phone'      => '+351 912 345 678',
			'billing_address_1'  => 'Rua das Flores 12',
			'billing_city'       => 'Porto',
			'billing_postcode'   => '4000-123',
			'billing_country'    => 'PT',
		) as $key => $value ) {
			update_user_meta( $user->ID, $key, $value );
		}
		$this->scope['users'][] = $user->ID;
		return get_userdata( $user->ID );
	}

	/**
	 * An order with a billing address.
	 *
	 * @param int    $customer_id The customer.
	 * @param string $first       First name.
	 * @param string $last        Last name.
	 * @param string $email       Email.
	 * @param string $note        The customer's checkout note.
	 * @return WC_Order
	 */
	protected function order( $customer_id, $first, $last, $email, $note = '' ) {
		$order = $this->make_order( $customer_id );
		$order->set_billing_first_name( $first );
		$order->set_billing_last_name( $last );
		$order->set_billing_email( $email );
		$order->set_billing_phone( '+351 912 345 678' );
		$order->set_billing_address_1( 'Rua das Flores 12' );
		$order->set_billing_city( 'Porto' );
		$order->set_billing_postcode( '4000-123' );
		$order->set_billing_country( 'PT' );
		$order->set_shipping_first_name( $first );
		$order->set_shipping_last_name( $last );
		$order->set_shipping_address_1( 'Rua das Flores 12' );
		$order->set_shipping_city( 'Porto' );
		$order->set_customer_note( $note );
		$order->set_customer_ip_address( '203.0.113.7' );
		$order->save();
		$this->scope['orders'][] = $order->get_id();
		return $order;
	}

	/**
	 * A comment, removed at the end.
	 *
	 * @param array $data Comment data.
	 * @return int
	 */
	protected function comment( $data ) {
		$id = wp_insert_comment(
			array_merge(
				array(
					'comment_post_ID'   => (int) get_option( 'page_on_front' ) ? (int) get_option( 'page_on_front' ) : 1,
					'comment_content'   => 'Great product, would buy again.',
					'comment_approved'  => 1,
					'comment_author_IP' => '203.0.113.9',
					'comment_agent'     => 'Test browser',
				),
				$data
			)
		);
		$this->on_teardown(
			function () use ( $id ) {
				wp_delete_comment( $id, true );
			}
		);
		$this->scope['comments'][] = $id;
		return $id;
	}

	/**
	 * Fresh order from the database.
	 *
	 * @param int $id The order.
	 * @return WC_Order
	 */
	protected function reload_order( $id ) {
		wp_cache_flush();
		return wc_get_order( $id );
	}

	/**
	 * Dry run, check the counts, run, and finish the job.
	 *
	 * @param array $expected Step => expected total in the dry run.
	 * @param array $options  Options by tool.
	 * @return array The finished job.
	 */
	protected function scramble( $expected, $options = array() ) {
		$runner  = new Runner( $this->plugin() );
		$tools   = array( 'scramble-users-orders', 'scramble-comments' );
		$request = array(
			'tools'            => $tools,
			'confirm_url'      => Environment::current_address(),
			'production_url'   => 'production.example.com',
			'backup_confirmed' => true,
		);
		$this->assertNotSame( array(), $runner->validate( $request ), 'Refused without a dry run' );

		// The dry run must count the test's records and nothing else.
		$totals = array();
		foreach ( $tools as $id ) {
			foreach ( $this->tool( $id )->steps( array() ) as $step => $info ) {
				$totals[ $step ] = $info['total'];
			}
		}
		foreach ( $expected as $step => $total ) {
			$this->assertSame( $total, $totals[ $step ], "Dry run count for {$step}" );
		}
		$runner->dry_run( $tools, $options );
		$this->assertSame( array(), $runner->validate( $request ) );
		$runner->run( $request, $options, 'cli' );
		$job = Job::process( $this->plugin(), 0 );
		$this->assertSame( 'done', $job['status'] );
		wp_cache_flush();
		return $job;
	}

	/**
	 * An account, its orders, notes and reviews keep matching; staff and their orders are kept.
	 */
	public function test_scramble_users_orders_comments() {
		$customer = $this->customer( 'Joana', 'Ferreira' );
		$original = $customer->user_email;
		$order    = $this->order( $customer->ID, 'Joana', 'Ferreira', $original, 'Please ring the bell, Joana' );
		$order->add_order_note( 'Payment from ' . $original . ' for Joana Ferreira, IBAN PT50 0002 0123 1234 5678 9015 4.' );
		$guest_email = $this->email( 'guest' );
		$guest       = $this->order( 0, 'Pedro', 'Santos', $guest_email );
		$staff       = $this->make_user( 'shop_manager', array( 'first_name' => 'Staff' ) );
		$this->scope['users'][] = $staff->ID;
		$staff_order = $this->order( $staff->ID, 'Staff', 'Member', $staff->user_email );
		$review      = $this->comment(
			array(
				'user_id'              => $customer->ID,
				'comment_author'       => 'Joana Ferreira',
				'comment_author_email' => $original,
				'comment_type'         => 'review',
			)
		);
		$visitor     = $this->comment(
			array(
				'comment_author'       => 'Rui Lopes',
				'comment_author_email' => $this->email( 'rui' ),
				'comment_author_url'   => 'https://example.org',
			)
		);
		// A copy of the email somewhere nothing scrambles, for the report to find.
		update_user_meta( $customer->ID, 'nss_test_contact', $original );
		// The search index Shop as Customer Pro keeps, a known plugin's user meta: deleted, so it is not a survivor.
		update_user_meta( $customer->ID, 'shop_as_client_index', 'Joana Ferreira ' . $customer->user_login . ' ' . $original );
		update_user_meta( $customer->ID, 'shop_as_client_index_last_update', '2026-12-17 10:00:00' );

		$job = $this->scramble(
			array(
				'users'       => 1,
				'orders_hpos' => 2,
				'order_notes' => count( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) ) + count( wc_get_order_notes( array( 'order_id' => $guest->get_id() ) ) ) + count( wc_get_order_notes( array( 'order_id' => $staff_order->get_id() ) ) ),
				'comments'    => 2,
			)
		);

		// The account.
		$user = get_userdata( $customer->ID );
		$this->assertStringEndsWith( '@' . Hasher::EMAIL_DOMAIN, $user->user_email );
		$this->assertTrue( Hasher::is_fake_login( $user->user_login ) );
		$this->assertMatchesRegularExpression( '/^First-[0-9A-F]{4}$/', $user->first_name );
		$this->assertSame( $user->first_name . ' ' . $user->last_name, $user->display_name );
		$this->assertSame( $user->user_email, get_user_meta( $user->ID, 'billing_email', true ) );
		$this->assertSame( $user->first_name, get_user_meta( $user->ID, 'billing_first_name', true ) );
		$this->assertSame( 'Porto', get_user_meta( $user->ID, 'billing_city', true ) );
		$this->assertSame( '4000-123', get_user_meta( $user->ID, 'billing_postcode', true ) );
		$this->assertStringStartsWith( '+351', get_user_meta( $user->ID, 'billing_phone', true ) );
		$this->assertNotSame( '+351 912 345 678', get_user_meta( $user->ID, 'billing_phone', true ) );
		$this->assertSame( '', $user->user_url );

		// Its order matches the account, in both storages.
		$order = $this->reload_order( $order->get_id() );
		$this->assertSame( $user->user_email, $order->get_billing_email() );
		$this->assertSame( $user->first_name, $order->get_billing_first_name() );
		$this->assertSame( $user->first_name, $order->get_shipping_first_name() );
		$this->assertMatchesRegularExpression( '/^Street-[0-9A-F]{4} \d+$/', $order->get_billing_address_1() );
		$this->assertSame( 'Porto', $order->get_billing_city() );
		$this->assertSame( 'PT', $order->get_billing_country() );
		$this->assertSame( '', $order->get_customer_ip_address() );
		$this->assertSame( Hasher::NOTE_REMOVED, $order->get_customer_note() );
		$this->assertSame( $user->user_email, get_post_meta( $order->get_id(), '_billing_email', true ), 'Posts storage too' );

		// Its notes.
		$notes = implode( "\n", wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) );
		$this->assertStringNotContainsString( $original, $notes );
		$this->assertStringNotContainsString( 'Joana', $notes );
		$this->assertStringContainsString( $user->user_email, $notes );
		$this->assertStringContainsString( $user->first_name . ' ' . $user->last_name, $notes );
		$this->assertStringContainsString( '[IBAN removed]', $notes );

		// Guest order.
		$guest = $this->reload_order( $guest->get_id() );
		$this->assertStringEndsWith( '@' . Hasher::EMAIL_DOMAIN, $guest->get_billing_email() );
		$this->assertNotSame( 'Pedro', $guest->get_billing_first_name() );

		// Staff and their order.
		$this->assertSame( $staff->user_email, get_userdata( $staff->ID )->user_email );
		$this->assertSame( $staff->user_email, $this->reload_order( $staff_order->get_id() )->get_billing_email() );
		$this->assertSame( 'Rua das Flores 12', $this->reload_order( $staff_order->get_id() )->get_billing_address_1() );

		// Comments.
		$review = get_comment( $review );
		$this->assertSame( $user->display_name, $review->comment_author );
		$this->assertSame( $user->user_email, $review->comment_author_email );
		$this->assertSame( '', $review->comment_author_IP );
		$this->assertSame( 'Great product, would buy again.', $review->comment_content );
		$visitor = get_comment( $visitor );
		$this->assertMatchesRegularExpression( '/^Name-[0-9A-F]{4}$/', $visitor->comment_author );
		$this->assertStringEndsWith( '@' . Hasher::EMAIL_DOMAIN, $visitor->comment_author_email );
		$this->assertSame( '', $visitor->comment_author_url );

		$this->assertFalse( metadata_exists( 'user', $customer->ID, 'shop_as_client_index' ), 'Known plugin user meta deleted' );
		$this->assertFalse( metadata_exists( 'user', $customer->ID, 'shop_as_client_index_last_update' ) );

		// Passwords, sessions, key, hashes.
		$this->assertSame( $job['steps'][0]['changed'], 1 );
		$this->assertFalse( get_option( Job::KEY_OPTION ) );
		$this->assertFalse( $this->table_exists( Originals::table() ) );

		// The report found the copy left in user meta, and only that.
		$report = Job::last_report();
		global $wpdb;
		$this->assertSame( array( $wpdb->usermeta => array( 'meta_value' => 1 ) ), $report['report']['found'] );
	}

	/**
	 * The user meta keys a known plugin declares are deleted from scrambled accounts, and kept on
	 * staff, whether or not the plugin is active.
	 */
	public function test_known_plugin_user_meta_deleted() {
		$this->add_test_filter(
			'nakedcat_staging_scrambler_known_plugins',
			function ( $known ) {
				$known['nss-test-index-plugin'] = array(
					'name'       => 'Test index plugin',
					'category'   => 'data',
					'reason'     => 'Test.',
					'default'    => false,
					'deactivate' => false,
					'user_meta'  => array( 'nss_test_index', 'bad key;DROP' ),
				);
				return $known;
			}
		);
		$this->assertContains( 'nss_test_index', Scramble_Users_Orders::plugin_user_meta() );
		$this->assertNotContains( 'bad key;DROP', Scramble_Users_Orders::plugin_user_meta(), 'Keys are checked' );

		$customer = $this->customer( 'Ana', 'Silva' );
		$staff    = $this->make_user( 'shop_manager', array( 'first_name' => 'Staff' ) );
		$this->scope['users'][] = $staff->ID;
		foreach ( array( $customer->ID, $staff->ID ) as $id ) {
			update_user_meta( $id, 'nss_test_index', 'Name ' . $customer->user_email );
			update_user_meta( $id, 'nss_test_other', 'kept' );
		}

		$this->scramble( array( 'users' => 1 ) );

		$this->assertFalse( metadata_exists( 'user', $customer->ID, 'nss_test_index' ), 'Customer: deleted' );
		$this->assertSame( 'kept', get_user_meta( $customer->ID, 'nss_test_other', true ), 'Other keys stay' );
		$this->assertTrue( metadata_exists( 'user', $staff->ID, 'nss_test_index' ), 'Staff is never touched' );
	}

	/**
	 * The checkout note can be kept, cleaned.
	 */
	public function test_customer_note_cleaned() {
		$email = $this->email( 'maria' );
		$order = $this->order( 0, 'Maria', 'Costa', $email, 'Maria Costa here, call +351 912 345 678' );
		$this->scramble( array( 'orders_hpos' => 1 ), array( 'scramble-users-orders' => array( 'customer_notes' => 'clean' ) ) );
		$note = $this->reload_order( $order->get_id() )->get_customer_note();
		$this->assertStringNotContainsString( 'Maria', $note );
		$this->assertStringNotContainsString( '912 345 678', $note );
		$this->assertStringContainsString( 'here, call +351', $note );
	}

	/**
	 * A job that stops halfway goes on from where it stopped, and nothing is scrambled twice.
	 */
	public function test_resume() {
		$this->add_test_filter(
			'nakedcat_staging_scrambler_batch_size',
			function () {
				return 1;
			}
		);
		$a      = $this->customer( 'Ana', 'Silva' );
		$b      = $this->customer( 'Rita', 'Lopes' );
		$runner = new Runner( $this->plugin() );
		$tools  = array( 'scramble-users-orders' );
		$runner->dry_run( $tools, array() );
		$runner->run(
			array(
				'tools'            => $tools,
				'confirm_url'      => Environment::current_address(),
				'production_url'   => 'production.example.com',
				'backup_confirmed' => true,
			),
			array(),
			'cli'
		);
		try {
			Job::process(
				$this->plugin(),
				0,
				function () {
					throw new RuntimeException( 'Stopped on purpose' );
				}
			);
			$this->fail( 'The job should have stopped' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Stopped on purpose', $e->getMessage() );
		}
		wp_cache_flush();
		$first = get_userdata( $a->ID )->user_email;
		$this->assertStringEndsWith( '@' . Hasher::EMAIL_DOMAIN, $first );
		$this->assertSame( $b->user_email, get_userdata( $b->ID )->user_email, 'Second account not reached yet' );
		$this->assertTrue( Job::is_unfinished() );

		$job = Job::process( $this->plugin(), 0 );
		$this->assertSame( 'done', $job['status'] );
		wp_cache_flush();
		$this->assertSame( $first, get_userdata( $a->ID )->user_email, 'First account not scrambled again' );
		$this->assertStringEndsWith( '@' . Hasher::EMAIL_DOMAIN, get_userdata( $b->ID )->user_email );
		$this->assertSame( 2, $job['steps'][0]['changed'] );
	}

	/**
	 * A known plugin's own table is scrambled with the same fake values as the account; staff rows
	 * and the same table's other rows are kept.
	 */
	public function test_plugin_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'nss_test_subscribers';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "CREATE TABLE {$table} ( id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, wp_user_id BIGINT NULL, email VARCHAR(150) NOT NULL, first_name VARCHAR(255) NOT NULL, ip VARCHAR(45) NULL )" );
		$this->on_teardown(
			function () use ( $wpdb, $table ) {
				$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
			}
		);
		$this->add_test_filter(
			'nakedcat_staging_scrambler_known_plugins',
			function ( $plugins ) {
				$plugins['nss-test-newsletter'] = array(
					'name'     => 'Test newsletter',
					'category' => 'newsletter',
					'reason'   => 'Test.',
					'default'  => false,
					'tables'   => array(
						'nss_test_subscribers' => array(
							'id'      => 'id',
							'user'    => 'wp_user_id',
							'columns' => array(
								'email'      => 'email',
								'first_name' => 'first_name',
								'ip'         => 'remove',
							),
						),
					),
				);
				return $plugins;
			}
		);
		$customer = $this->customer( 'Rita', 'Matos' );
		$staff    = $this->make_user( 'shop_manager' );
		$guest    = $this->email( 'reader' );
		$rows     = array(
			'customer' => array( $customer->ID, $customer->user_email, 'Rita', '192.0.2.10' ),
			'staff'    => array( $staff->ID, $staff->user_email, 'Staff', '192.0.2.11' ),
			'guest'    => array( null, $guest, 'Reader', null ),
			'outside'  => array( null, $this->email( 'outside' ), 'Outside', '192.0.2.12' ),
		);
		$ids = array();
		foreach ( $rows as $key => $row ) {
			$wpdb->insert(
				$table,
				array(
					'wp_user_id' => $row[0],
					'email'      => $row[1],
					'first_name' => $row[2],
					'ip'         => $row[3],
				)
			);
			$ids[ $key ] = (int) $wpdb->insert_id;
		}
		$this->scope[ 'plugin_table:' . $table ] = array( $ids['customer'], $ids['staff'], $ids['guest'] );
		$this->scope['users'][]                  = $staff->ID;

		$this->scramble(
			array(
				'users'                        => 1,
				'plugin_table:' . $table => 3,
			)
		);

		$get = function ( $id ) use ( $wpdb, $table ) {
			return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		};
		// phpcs:enable
		$account = get_userdata( $customer->ID );
		$row     = $get( $ids['customer'] );
		$this->assertSame( $account->user_email, $row->email, 'Same fake email as the account' );
		$this->assertSame( $account->first_name, $row->first_name, 'Same fake first name as the account' );
		$this->assertSame( '', $row->ip );
		$this->assertSame( $staff->user_email, $get( $ids['staff'] )->email, 'Staff kept' );
		$this->assertStringEndsWith( '@' . Hasher::EMAIL_DOMAIN, $get( $ids['guest'] )->email );
		$this->assertNull( $get( $ids['guest'] )->ip, 'NULL stays NULL' );
		$this->assertSame( $rows['outside'][1], $get( $ids['outside'] )->email, 'Rows outside the scope are not touched' );
	}

	/**
	 * Without a scope match, nothing is touched.
	 */
	public function test_scope_limits_everything() {
		$customer = $this->customer( 'Ines', 'Neves' );
		$email    = $customer->user_email;
		$this->scope['users'] = array();
		$this->scramble(
			array(
				'users'       => 0,
				'orders_hpos' => 0,
				'comments'    => 0,
			)
		);
		$this->assertSame( $email, get_userdata( $customer->ID )->user_email );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table The table.
	 * @return bool
	 */
	protected function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
