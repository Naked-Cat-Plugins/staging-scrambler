/**
 * Start every run from a copy that was never confirmed, and leave it that way.
 */
const { reset } = require( './support' );

module.exports = async () => {
	reset();
	return async () => reset();
};
