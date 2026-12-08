// @ts-check
/**
 * End-to-end tests. They run the tools for real (deactivate plugins, write wp-config.php, put up
 * the login wall), so they only run on a throwaway install made by tests/bin/temp-install.sh,
 * which leaves a marker file in its root. On any other install no spec runs.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { defineConfig, devices } = require( '@playwright/test' );

const onTempInstall = !! process.env.WP_PATH && fs.existsSync( path.join( process.env.WP_PATH, '.nss-temp-install' ) );
if ( ! onTempInstall ) {
	// eslint-disable-next-line no-console
	console.log( 'Staging Scrambler: end-to-end tests skipped, this is not a temporary install (see tests/bin/temp-install.sh).' );
}

module.exports = defineConfig( {
	testDir: './specs',
	testMatch: onTempInstall ? '*.spec.js' : 'elsewhere/*.spec.js',
	testIgnore: onTempInstall ? 'elsewhere/**' : undefined,
	fullyParallel: false,
	workers: 1,
	retries: 0,
	reporter: 'list',
	timeout: 90000,
	globalSetup: onTempInstall ? require.resolve( './specs/global-setup.js' ) : undefined,
	use: {
		...devices[ 'Desktop Chrome' ],
		baseURL: process.env.WP_BASE_URL,
		ignoreHTTPSErrors: true,
		screenshot: 'only-on-failure',
		contextOptions: { reducedMotion: 'reduce' },
		trace: 'retain-on-failure',
	},
} );
