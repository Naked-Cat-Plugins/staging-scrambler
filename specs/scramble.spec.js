/**
 * The scrambling tools, run for real on seeded customers and orders: from WP-CLI with HPOS on and
 * off, and from wp-admin in the background.
 */
const path = require( 'path' );
const { test, expect } = require( '@playwright/test' );
const { cli, address, reset, run, nc } = require( './support' );

const SEED = path.join( __dirname, '..', 'tests', 'fixtures', 'seed.php' );
const WIPE = path.join( __dirname, '..', 'tests', 'fixtures', 'wipe.php' );

test.describe.configure( { timeout: 240000 } );

/**
 * Seed customers, guests, a staff account and a plugin table with a copy of one email.
 *
 * @param {number} customers Customers, each with an order and a review.
 * @param {number} guests    Guest orders.
 * @return {{emails: string[], staff_id: number, staff_email: string, staff_order: number}}
 */
function seed( customers, guests ) {
	return JSON.parse( nc.wp( [ 'eval-file', SEED, String( customers ), String( guests ) ] ) );
}

/**
 * Where the original emails still are, by table, through direct queries.
 *
 * @param {string[]} emails The original emails.
 * @return {Object<string, number>} Table => rows with any of them.
 */
function survivors( emails ) {
	const data = Buffer.from( JSON.stringify( emails ) ).toString( 'base64' );
	return JSON.parse(
		nc.wpEval( `
			global $wpdb;
			$emails = json_decode( base64_decode( '${ data }' ) );
			$where  = array(
				$wpdb->users                            => array( 'user_email', 'user_login' ),
				$wpdb->usermeta                         => array( 'meta_value' ),
				$wpdb->comments                         => array( 'comment_author_email', 'comment_content' ),
				$wpdb->postmeta                         => array( 'meta_value' ),
				$wpdb->prefix . 'wc_orders'             => array( 'billing_email' ),
				$wpdb->prefix . 'wc_order_addresses'    => array( 'email' ),
				$wpdb->prefix . 'wc_customer_lookup'    => array( 'email' ),
				$wpdb->prefix . 'nss_fake_plugin_log'   => array( 'message' ),
			);
			$found = array();
			foreach ( $where as $table => $columns ) {
				if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
					continue;
				}
				$n = 0;
				foreach ( $emails as $email ) {
					foreach ( $columns as $column ) {
						$n += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$column} LIKE %s", '%' . $wpdb->esc_like( $email ) . '%' ) );
					}
				}
				if ( $n ) {
					$found[ $table ] = $n;
				}
			}
			echo wp_json_encode( (object) $found );
		` )
	);
}

/**
 * The staff account and its order, as they are now.
 *
 * @param {Object} seeded What seed() returned.
 * @return {{user: string, order: string}}
 */
function staff( seeded ) {
	return JSON.parse( nc.wpEval( `echo wp_json_encode( array( 'user' => get_userdata( ${ seeded.staff_id } )->user_email, 'order' => wc_get_order( ${ seeded.staff_order } )->get_billing_email() ) );` ) );
}

/**
 * Prefixed table name.
 *
 * @param {string} name Table name without the prefix.
 * @return {string}
 */
function table( name ) {
	return nc.wpEval( `global $wpdb; echo $wpdb->prefix . '${ name }';` );
}

test.describe( 'Scrambling', () => {
	test.beforeEach( () => {
		reset();
		nc.wp( [ 'eval-file', WIPE ] );
	} );
	test.afterAll( () => {
		reset();
		nc.wp( [ 'eval-file', WIPE ] );
		nc.wp( [ 'wc', 'hpos', 'enable' ] );
	} );

	for ( const hpos of [ 'enable', 'disable' ] ) {
		test( `from WP-CLI, HPOS ${ hpos }d`, () => {
			nc.wp( [ 'wc', 'hpos', hpos ] );
			const seeded = seed( 30, 5 );
			expect( Object.keys( survivors( seeded.emails ) ).length ).toBeGreaterThan( 3 );

			// Refused without a dry run and a backup.
			const tools = '--tools=scramble-users-orders,scramble-comments,block-email';
			expect( run( [ tools, '--backup-confirmed' ] ).out ).toContain( 'dry run' );
			const dry = cli( [ 'run', '--dry-run', tools ] );
			expect( dry.out ).toContain( '30 customer accounts' );
			expect( dry.out ).toContain( `35 orders in the ${ 'enable' === hpos ? 'order tables (HPOS)' : 'posts tables' }` );
			expect( dry.out ).toContain( '30 comments and reviews' );
			expect( dry.out ).toMatch( /Kept: \d+ staff accounts/ );
			expect( dry.out ).toContain( 'manager' );
			expect( run( [ tools ] ).out ).toContain( 'backup' );

			const result = run( [ tools, '--backup-confirmed' ] );
			expect( result.code ).toBe( 0 );
			expect( result.out ).toContain( '30 of 30 customer accounts changed' );
			expect( result.out ).toContain( 'Original emails are still in 1 place:' );
			expect( result.out ).toContain( `${ table( 'nss_fake_plugin_log' ) }.message: 1` );

			// Only the plugin table nobody knew about still has one.
			expect( survivors( seeded.emails ) ).toEqual( { [ table( 'nss_fake_plugin_log' ) ]: 1 } );
			expect( staff( seeded ) ).toEqual( { user: seeded.staff_email, order: seeded.staff_email } );

			// Nothing of the run is left behind.
			expect( nc.wpEval( 'var_export( get_option( "nakedcat_staging_scrambler_run_key" ) );' ) ).toBe( 'false' );
			expect( nc.wpEval( 'global $wpdb; echo (int) (bool) $wpdb->get_var( "SHOW TABLES LIKE \'{$wpdb->prefix}nakedcat_staging_scrambler_originals\'" );' ) ).toBe( '0' );

			// The same customer has the same fake email on the account, the order and the review.
			const match = JSON.parse(
				nc.wpEval( `
					$user   = get_user_by( 'id', (int) get_users( array( 'role' => 'customer', 'number' => 1, 'fields' => 'ID' ) )[0] );
					$orders = wc_get_orders( array( 'customer_id' => $user->ID, 'limit' => 1 ) );
					$review = get_comments( array( 'user_id' => $user->ID, 'type' => 'review', 'number' => 1 ) )[0];
					echo wp_json_encode( array( $user->user_email, $orders[0]->get_billing_email(), $review->comment_author_email, $user->display_name, $review->comment_author ) );
				` )
			);
			expect( match[ 0 ] ).toMatch( /^u-[0-9a-f]{12}@example\.invalid$/ );
			expect( match[ 1 ] ).toBe( match[ 0 ] );
			expect( match[ 2 ] ).toBe( match[ 0 ] );
			expect( match[ 4 ] ).toBe( match[ 3 ] );
		} );
	}

	test( 'from wp-admin, in the background', async ( { page } ) => {
		const seeded = seed( 10, 2 );
		await nc.login( page );
		await page.goto( '/wp-admin/tools.php?page=nakedcat-staging-scrambler' );
		for ( const id of [ 'login-wall', 'environment-type', 'deactivate-plugins' ] ) {
			await page.locator( `input[name="nakedcat_staging_scrambler[tools][${ id }]"]` ).uncheck();
		}
		await page.locator( '#nss-production-url' ).fill( 'production.example.com' );
		await page.locator( '#nss-confirm-url' ).fill( address() );
		await page.locator( 'input[name="nakedcat_staging_scrambler[backup_confirmed]"]' ).check();

		// The first Run shows the dry run instead of running.
		await page.getByRole( 'button', { name: 'Run', exact: true } ).click();
		await expect( page.locator( '.notice-error' ) ).toContainText( 'dry run' );
		await expect( page.getByText( '10 customer accounts' ) ).toBeVisible();

		await page.locator( '#nss-confirm-url' ).fill( address() );
		await page.locator( 'input[name="nakedcat_staging_scrambler[backup_confirmed]"]' ).check();
		await page.getByRole( 'button', { name: 'Run', exact: true } ).click();
		await expect( page.getByText( 'Started in the background. Progress is shown below.' ).first() ).toBeVisible();

		// Action Scheduler runs the batches; the page reloads itself until the report is there.
		await expect( page.locator( '.nakedcat-staging-scrambler-report' ) ).toBeVisible( { timeout: 180000 } );
		await expect( page.locator( '.nakedcat-staging-scrambler-report' ) ).toContainText( '10 of 10 customer accounts changed' );
		expect( survivors( seeded.emails ) ).toEqual( { [ table( 'nss_fake_plugin_log' ) ]: 1 } );
	} );
} );
