/**
 * Domain correction at the HTTP boundary and through the feature toggle.
 *
 * @package
 */

const { test, expect, resetRedirectState } = require( './helpers/test-fixture' );

const alternateHostname = 'pwredir-alternate.example.test';
const basePort = new URL( process.env.WP_BASE_URL || 'http://localhost:8929' ).port;
const alternateHost = alternateHostname + ( basePort ? `:${ basePort }` : '' );

async function expectDomainRedirect( page, baseURL, method, path, status, options = {} ) {
	const response = await page.request.fetch( path, {
		method,
		headers: { Host: alternateHost, ...( options.headers || {} ) },
		form: options.form,
		maxRedirects: 0,
	} );
	expect( response.status() ).toBe( status );
	expect( response.headers().location ).toBe( new URL( options.expectedPath || path, baseURL ).href );
	if ( options.redirectBy ) {
		expect( response.headers()[ 'x-redirect-by' ] ).toBe( options.redirectBy );
	}
	return response;
}

test.describe( 'Redirect Domain', () => {
	test( 'corrects missing pages, combines port and manual redirects, and leaves canonical URLs alone', async ( { page, baseURL, requestUtils } ) => {
		await resetRedirectState( requestUtils, { active_features: [ 'manual-redirects', 'redirect-domain' ], seed_redirects: true } );

		await expectDomainRedirect( page, baseURL, 'GET', '/pwredir-domain-nonexistent/deep/?q=a%2Fb&repeat=1&repeat=2', 301, { redirectBy: 'PressWOW Redirect' } );

		if ( new URL( baseURL ).port ) {
			await expectDomainRedirect( page, baseURL, 'GET', '/pwredir-domain-nonexistent/deep/?keep=1', 301, {
				headers: { Host: alternateHostname },
				redirectBy: 'WordPress',
			} );
		}

		const manual = await expectDomainRedirect( page, baseURL, 'GET', '/pwredir-e2e-old?campaign=domain', 302, {
			expectedPath: '/pwredir-e2e-target/?campaign=domain',
		} );
		expect( ( await page.request.get( manual.headers().location, { maxRedirects: 0 } ) ).status() ).toBe( 200 );

		const canonical = await page.request.get( '/pwredir-e2e-target/', { maxRedirects: 0 } );
		expect( canonical.status() ).toBe( 200 );
		expect( canonical.headers().location ).toBeUndefined();
	} );

	test( 'preserves POST and OPTIONS preflight semantics with 308 across endpoints', async ( { page, baseURL, requestUtils } ) => {
		await resetRedirectState( requestUtils, { active_features: [ 'redirect-domain' ] } );

		for ( const path of [
			'/wp-json/pwredir-domain/nonexistent?keep=1',
			'/wp-login.php?keep=1',
			'/wp-admin/admin-post.php?keep=1',
			'/wp-admin/admin-ajax.php?keep=1',
			'/wp-comments-post.php?keep=1',
		] ) {
			await expectDomainRedirect( page, baseURL, 'POST', path, 308, {
				form: { domain_probe: 'value to preserve' },
				redirectBy: 'PressWOW Redirect',
			} );
		}

		await expectDomainRedirect( page, baseURL, 'OPTIONS', '/wp-admin/admin-ajax.php?keep=1', 308, {
			headers: { Origin: new URL( baseURL ).origin, 'Access-Control-Request-Method': 'POST' },
		} );
	} );

	test( 'corrects direct PHP endpoints before processing', async ( { page, baseURL, requestUtils } ) => {
		await resetRedirectState( requestUtils, { active_features: [ 'redirect-domain' ] } );

		for ( const path of [ '/wp-links-opml.php?keep=1', '/wp-mail.php?keep=1' ] ) {
			await expectDomainRedirect( page, baseURL, 'GET', path, 301 );
		}
	} );

	test( 'toggles domain correction through the Tools UI while manual targets stay canonical', async ( { page, admin, baseURL, requestUtils } ) => {
		await resetRedirectState( requestUtils, { active_features: [ 'manual-redirects', 'redirect-domain' ], seed_redirects: true } );

		await admin.visitAdminPage( 'tools.php' );
		const row = page.locator( '#pwredir-feature-redirect-domain' );
		await row.locator( '.deactivate a' ).click();
		await expect( row.locator( '.activate a' ) ).toBeVisible();

		const offResp = await page.request.get( '/pwredir-domain-nonexistent/', { headers: { Host: alternateHost }, maxRedirects: 0 } );
		expect( offResp.status() ).toBe( 404 );
		expect( offResp.headers().location ).toBeUndefined();

		await expectDomainRedirect( page, baseURL, 'GET', '/pwredir-e2e-old?domain=off', 302, { expectedPath: '/pwredir-e2e-target/?domain=off' } );

		await row.locator( '.activate a' ).click();
		await expect( row.locator( '.deactivate a' ) ).toBeVisible();
	} );
} );
