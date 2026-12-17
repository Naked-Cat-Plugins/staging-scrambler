/**
 * The WP-CLI command, run for real on the temporary install.
 */
const { test, expect } = require( '@playwright/test' );
const { cli, address, reset, run, nc } = require( './support' );

test.describe( 'WP-CLI', () => {
	test.afterEach( () => reset() );

	test( 'dry run lists every default tool and changes nothing', () => {
		const result = cli( [ 'run', '--dry-run' ] );
		expect( result.code ).toBe( 0 );
		for ( const id of [ 'block-email', 'block-outbound', 'payments', 'hold-scheduled-tasks', 'deactivate-plugins', 'discourage-search', 'login-wall', 'environment-type' ] ) {
			expect( result.out ).toContain( `(${ id })` );
		}
		expect( result.out ).toContain( 'nss_fake_online): hidden' );
		expect( JSON.parse( cli( [ 'status', '--format=json' ] ).out ).confirmed ).toBe( false );
	} );

	test( 'run refuses without the right address or a production address', () => {
		expect( cli( [ 'run', '--confirm-url=wrong.example.com', '--production-url=production.example.com' ] ).code ).not.toBe( 0 );
		expect( cli( [ 'run', `--confirm-url=${ address() }` ] ).code ).not.toBe( 0 );
		expect( cli( [ 'run', `--confirm-url=${ address() }`, `--production-url=${ address() }` ] ).code ).not.toBe( 0 );
		expect( JSON.parse( cli( [ 'status', '--format=json' ] ).out ).confirmed ).toBe( false );
	} );

	test( 'run arms the copy, restore undoes it', () => {
		const result = run( [ '--skip=login-wall,scramble-users-orders,scramble-comments' ] );
		expect( result.out ).toContain( 'Success' );
		let status = JSON.parse( cli( [ 'status', '--format=json' ] ).out );
		expect( status.armed ).toBe( true );
		expect( status.production_address ).toBe( 'production.example.com' );
		expect( status.environment_type ).toBe( 'staging' );
		expect( fsRead( 'wp-config.php' ) ).toContain( 'BEGIN Staging Scrambler' );
		expect( nc.wpEval( 'echo get_option( "blog_public" );' ) ).toBe( '0' );

		expect( cli( [ 'restore', '--yes' ] ).code ).toBe( 0 );
		status = JSON.parse( cli( [ 'status', '--format=json' ] ).out );
		expect( status.tools.filter( ( t ) => t.status.startsWith( 'on' ) ) ).toEqual( [] );
		expect( fsRead( 'wp-config.php' ) ).not.toContain( 'BEGIN Staging Scrambler' );
		expect( status.environment_type ).toBe( 'production' );
	} );

	test( 'email is blocked and logged', () => {
		run( [ '--tools=block-email' ] );
		expect( nc.wpEval( 'var_export( wp_mail( "customer@example.com", "Your order", "Hello" ) );' ) ).toBe( 'true' );
		expect( nc.wpEval( '$log = get_option( "nakedcat_staging_scrambler_mail_log" ); echo $log[0]["to"];' ) ).toBe( 'customer@example.com' );
	} );

	test( 'a copy moved to another address stops acting', () => {
		run( [ '--tools=block-email' ] );
		const home = nc.wp( [ 'option', 'get', 'home' ] );
		try {
			nc.wp( [ 'option', 'update', 'home', 'http://moved.example.com' ] );
			const status = JSON.parse( cli( [ 'status', '--format=json' ] ).out );
			expect( status.armed ).toBe( false );
			expect( cli( [ 'status' ] ).out ).toContain( 'confirmed at another address' );
		} finally {
			nc.wp( [ 'option', 'update', 'home', home ] );
		}
		expect( JSON.parse( cli( [ 'status', '--format=json' ] ).out ).armed ).toBe( true );
	} );

	test( 'requests to the production website are blocked', () => {
		run( [ '--tools=block-email' ] );
		expect( nc.wpEval( '$r = wp_remote_get( "https://production.example.com/wp-json/" ); echo is_wp_error( $r ) ? $r->get_error_code() : "sent";' ) ).toBe( 'nakedcat_staging_scrambler_blocked' );
	} );

	test( 'gateway choices from the command line', () => {
		run( [ '--tools=payments', '--gateways=nss_fake_online:on' ] );
		expect( cli( [ 'run', '--dry-run', '--tools=payments' ] ).out ).toContain( 'nss_fake_online): left on' );
		expect( cli( [ 'run', '--tools=payments', `--confirm-url=${ address() }`, '--gateways=nss_fake_online:test' ] ).code ).not.toBe( 0 );
	} );

	test( 'known plugins are listed', () => {
		const result = cli( [ 'known-plugins', '--all', '--format=csv' ] );
		expect( result.code ).toBe( 0 );
		expect( result.out ).toMatch( /^mailpoet,MailPoet,newsletter,yes,(yes|no),/m );
	} );
} );

/**
 * Read a file of the install.
 *
 * @param {string} file Path relative to the install.
 * @return {string}
 */
function fsRead( file ) {
	return require( 'fs' ).readFileSync( require( 'path' ).join( process.env.WP_PATH, file ), 'utf8' );
}
