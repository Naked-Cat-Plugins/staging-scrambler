/**
 * The login wall and the payments tool, seen by a browser.
 */
const { test, expect } = require( '@playwright/test' );
const { cli, reset, run, nc } = require( './support' );

test.describe( 'Login wall', () => {
	test.beforeAll( () => {
		reset();
		run( [ '--tools=login-wall,discourage-search' ] );
	} );
	test.afterAll( () => reset() );

	test( 'guests get the 503 page with noindex', async ( { request } ) => {
		const response = await request.get( '/', { maxRedirects: 0 } );
		expect( response.status() ).toBe( 503 );
		expect( response.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
		expect( response.headers()[ 'retry-after' ] ).toBe( '3600' );
		expect( await response.text() ).toContain( 'not open to visitors' );
	} );

	test( 'login, robots.txt, REST and wc-api are let through', async ( { request } ) => {
		expect( ( await request.get( '/wp-login.php' ) ).status() ).toBe( 200 );
		const robots = await request.get( '/robots.txt' );
		expect( robots.status() ).toBe( 200 );
		expect( await robots.text() ).toContain( 'Disallow: /' );
		expect( ( await request.get( '/?rest_route=/' ) ).status() ).toBe( 200 );
		expect( ( await request.get( '/?wc-api=nss_test_callback' ) ).status() ).not.toBe( 503 );
	} );

	test( 'the bypass link lets a guest in, and off locks them out again', async ( { page } ) => {
		const link = JSON.parse( cli( [ 'status', '--format=json' ] ).out ).tools.find( ( t ) => t.tool === 'login-wall' ).status.replace( /^on, bypass link /, '' );
		const response = await page.goto( link );
		expect( response.status() ).toBe( 200 );
		expect( page.url() ).not.toContain( 'nakedcat-staging-scrambler-bypass' );
		expect( ( await page.goto( '/cart/' ) ).status() ).toBe( 200 );
		expect( ( await page.goto( '/?nakedcat-staging-scrambler-bypass=off' ) ).status() ).toBe( 503 );
	} );

	test( 'a forged cookie does not pass', async ( { page, context } ) => {
		const url = new URL( process.env.WP_BASE_URL );
		await context.addCookies( [ { name: 'wordpress_no_cache_nakedcat_staging_scrambler_bypass', value: 'forged', domain: url.hostname, path: '/' } ] );
		expect( ( await page.goto( '/' ) ).status() ).toBe( 503 );
	} );

	test( 'logged-in users see the site', async ( { page } ) => {
		const user = nc.createUser( 'customer' );
		try {
			await nc.login( page, user );
			expect( ( await page.goto( '/' ) ).status() ).toBe( 200 );
		} finally {
			nc.deleteUser( user );
		}
	} );
} );

test.describe( 'Payments at checkout', () => {
	let product;
	test.beforeAll( () => {
		reset();
		product = nc.createProduct( 10 );
	} );
	test.afterAll( () => {
		nc.deleteProduct( product );
		reset();
	} );

	/**
	 * The gateways offered by the Store API to a fresh guest cart.
	 *
	 * @param {import('@playwright/test').APIRequestContext} request
	 * @return {Promise<string[]>}
	 */
	async function gateways( request ) {
		const cart = await request.get( '/?rest_route=/wc/store/v1/cart' );
		return ( await cart.json() ).payment_methods;
	}

	test( 'an unknown online gateway is hidden, bank transfer stays', async ( { request } ) => {
		expect( await gateways( request ) ).toEqual( expect.arrayContaining( [ 'bacs', 'nss_fake_online' ] ) );
		run( [ '--tools=payments' ] );
		const after = await gateways( request );
		expect( after ).toContain( 'bacs' );
		expect( after ).not.toContain( 'nss_fake_online' );
	} );

	test( 'a gateway left on stays', async ( { request } ) => {
		run( [ '--tools=payments', '--gateways=nss_fake_online:on' ] );
		expect( await gateways( request ) ).toContain( 'nss_fake_online' );
	} );
} );
