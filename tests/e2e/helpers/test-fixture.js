/**
 * Shared Playwright test fixture with pageerror + failed-asset guards and fast REST state reset.
 *
 * @package
 */

const {
	test: baseTest,
	expect,
} = require( '@wordpress/e2e-test-utils-playwright' );

const ASSET_PATTERN = /\/presswow-redirect\/|\.(?:js|css)(?:\?|$)/i;

const test = baseTest.extend( {
	page: async ( { page }, use, testInfo ) => {
		const browserErrors = [];

		page.on( 'pageerror', ( error ) => {
			browserErrors.push( `pageerror: ${ error.message }` );
		} );

		page.on( 'requestfailed', ( request ) => {
			const errorText = request.failure()?.errorText || '';
			if ( errorText.includes( 'ERR_ABORTED' ) ) {
				return;
			}
			const url = request.url();
			if (
				ASSET_PATTERN.test( url ) ||
				url.includes( '/wp-json/pwredir/' ) ||
				url.includes( '/wp-includes/' )
			) {
				browserErrors.push( `requestfailed: ${ url } (${ errorText })` );
			}
		} );

		page.on( 'response', ( response ) => {
			const status = response.status();
			const url = response.url();

			if ( status >= 500 ) {
				browserErrors.push( `http ${ status }: ${ url }` );
			} else if ( status >= 400 && ASSET_PATTERN.test( url ) ) {
				browserErrors.push( `asset ${ status }: ${ url }` );
			}
		} );

		await use( page );

		if ( testInfo.status === testInfo.expectedStatus ) {
			expect(
				browserErrors,
				`Unexpected browser/asset errors:\n${ browserErrors.join( '\n' ) }`
			).toEqual( [] );
		}
	},
} );

async function resetRedirectState( requestUtils, data = {} ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwredir-test/v1/reset',
		data,
	} );
}

module.exports = {
	test,
	expect,
	resetRedirectState,
};
