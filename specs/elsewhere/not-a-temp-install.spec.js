/**
 * Runs only on installs that are not temporary: says why the real specs were skipped.
 */
const { test } = require( '@playwright/test' );

test( 'end-to-end tests run only on a temporary install (tests/bin/temp-install.sh)', () => {
	test.skip( true, 'Not a temporary install: the tools are never run for real here.' );
} );
