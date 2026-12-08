/**
 * Helpers for these specs: the plugin's WP-CLI command, and a clean state before each spec.
 */
const { spawnSync } = require( 'child_process' );
const nc = require( process.env.NAKEDCAT_TESTS_LIB + '/js/helpers.js' );

/**
 * Run a plugin command and return its exit code and output, without throwing on failure.
 *
 * @param {string[]} args Arguments after "nakedcat-staging-scrambler".
 * @return {{code: number, out: string}}
 */
function cli( args ) {
	const result = spawnSync( process.env.WP_CLI_BIN || 'wp', [ `--path=${ process.env.WP_PATH }`, 'nakedcat-staging-scrambler', ...args ], { encoding: 'utf8' } );
	return { code: result.status, out: ( result.stdout || '' ) + ( result.stderr || '' ) };
}

/**
 * This copy's address, as the plugin shows it.
 *
 * @return {string}
 */
function address() {
	return JSON.parse( cli( [ 'status', '--format=json' ] ).out ).address;
}

/**
 * Restore everything and forget the plugin's settings.
 */
function reset() {
	cli( [ 'restore', '--yes' ] );
	nc.wpEval( 'foreach ( array( "settings", "ledger", "history", "mail_log", "job", "report", "run_key", "job_lock" ) as $o ) { delete_option( "nakedcat_staging_scrambler_" . $o ); }' );
}

/**
 * Run tools from WP-CLI, confirmed.
 *
 * @param {string[]} extra More arguments.
 * @return {{code: number, out: string}}
 */
function run( extra = [] ) {
	return cli( [ 'run', `--confirm-url=${ address() }`, '--production-url=production.example.com', ...extra ] );
}

module.exports = { cli, address, reset, run, nc };
