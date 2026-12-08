/**
 * Tools > Staging Scrambler.
 */
const { test, expect } = require( '@playwright/test' );
const { address, reset, nc } = require( './support' );

test.describe( 'wp-admin screen', () => {
	test.beforeEach( () => reset() );
	test.afterEach( () => reset() );

	test( 'dry run, refused run, run, restore', async ( { page } ) => {
		await nc.login( page );
		await page.goto( '/wp-admin/tools.php?page=nakedcat-staging-scrambler' );
		await expect( page.getByText( 'NOT acting: no tool has been run on this copy yet.' ) ).toBeVisible();

		// Dry run.
		await page.getByRole( 'button', { name: 'Dry run' } ).click();
		await expect( page.getByText( 'Dry run finished. Nothing was changed.' ) ).toBeVisible();
		await expect( page.getByText( 'Fake online gateway (nss_fake_online): hidden' ) ).toBeVisible();

		// Wrong address.
		await page.locator( '#nss-production-url' ).fill( 'production.example.com' );
		await page.locator( '#nss-confirm-url' ).fill( 'wrong.example.com' );
		await page.getByRole( 'button', { name: 'Run', exact: true } ).click();
		await expect( page.locator( '.notice-error' ) ).toContainText( 'to confirm' );

		// Right address, without the login wall so the browser keeps its session simple.
		for ( const id of [ 'login-wall', 'scramble-users-orders', 'scramble-comments' ] ) {
			await page.locator( `input[name="nakedcat_staging_scrambler[tools][${ id }]"]` ).uncheck();
		}
		await page.locator( '#nss-confirm-url' ).fill( address() );
		await page.getByRole( 'button', { name: 'Run', exact: true } ).click();
		await expect( page.getByText( 'Done. The guards act from the next page load:' ) ).toBeVisible();
		await page.reload();
		await expect( page.getByText( 'Acting on this copy.' ) ).toBeVisible();
		await expect( page.locator( '#wp-admin-bar-nakedcat-staging-scrambler' ) ).toContainText( 'Staging: protected' );

		// Restore needs the box ticked.
		await page.getByRole( 'button', { name: 'Restore' } ).click();
		await expect( page.locator( '.notice-error' ) ).toContainText( 'Tick the box' );
		await page.locator( 'input[name="nakedcat_staging_scrambler[restore_confirmed]"]' ).check();
		await page.getByRole( 'button', { name: 'Restore' } ).click();
		await expect( page.getByText( 'Restored:' ) ).toBeVisible();
		await expect( page.locator( '#wp-admin-bar-nakedcat-staging-scrambler' ) ).toContainText( 'Staging: NOT protected' );
	} );
} );
