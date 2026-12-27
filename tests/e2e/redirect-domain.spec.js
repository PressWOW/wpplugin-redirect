/**
 * Domain correction at the HTTP boundary and through the feature toggle.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const alternateHostname = 'pwredir-alternate.example.test';
const basePort = new URL( process.env.WP_BASE_URL || 'http://localhost:8929' )
	.port;
const alternateHost = alternateHostname + ( basePort ? `:${ basePort }` : '' );

test.describe( 'Redirect Domain', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeEach( async ( { page, admin, requestUtils } ) => {
		await requestUtils.activatePlugin( 'presswow-redirect' );
		await admin.visitAdminPage( 'tools.php' );
		const row = page.locator( '#pwredir-feature-redirect-domain' );
		await expect( row ).toContainText( 'Redirect Domain' );
		await row
			.getByRole( 'link', { name: 'Activate', exact: true } )
			.click();
		await expect(
			row.getByRole( 'link', { name: 'Deactivate', exact: true } )
		).toBeVisible();
	} );

	test.afterEach( async ( { page, admin } ) => {
		await admin.visitAdminPage( 'tools.php' );
		const deactivate = page
			.locator( '#pwredir-feature-redirect-domain' )
			.getByRole( 'link', { name: 'Deactivate', exact: true } );
		if ( await deactivate.isVisible() ) {
			await deactivate.click();
		}
	} );

	test( 'corrects a missing page without changing its path or query', async ( {
		page,
		baseURL,
	} ) => {
		const path =
			'/pwredir-domain-nonexistent/deep/?q=a%2Fb&repeat=1&repeat=2';
		const response = await page.request.get( path, {
			headers: { Host: alternateHost },
			maxRedirects: 0,
		} );

		expect( response.status() ).toBe( 301 );
		expect( response.headers().location ).toBe(
			new URL( path, baseURL ).href
		);
		expect( response.headers()[ 'x-redirect-by' ] ).toBe(
			'PressWOW Redirect'
		);
	} );

	test( 'combines core port correction with the canonical domain in one hop', async ( {
		page,
		baseURL,
	} ) => {
		test.skip(
			! new URL( baseURL ).port,
			'Requires a non-default site port.'
		);
		const path = '/pwredir-domain-nonexistent/deep/?keep=1';
		const response = await page.request.get( path, {
			headers: { Host: alternateHostname },
			maxRedirects: 0,
		} );
		expect( response.status() ).toBe( 301 );
		expect( response.headers().location ).toBe(
			new URL( path, baseURL ).href
		);
		expect( response.headers()[ 'x-redirect-by' ] ).toBe( 'WordPress' );
	} );

	for ( const path of [
		'/wp-json/pwredir-domain/nonexistent?keep=1',
		'/wp-login.php?keep=1',
		'/wp-admin/admin-post.php?keep=1',
		'/wp-admin/admin-ajax.php?keep=1',
		'/wp-comments-post.php?keep=1',
	] ) {
		test( `preserves POST semantics for ${ path }`, async ( {
			page,
			baseURL,
		} ) => {
			const response = await page.request.post( path, {
				headers: { Host: alternateHost },
				form: { domain_probe: 'value to preserve' },
				maxRedirects: 0,
			} );

			expect( response.status() ).toBe( 308 );
			expect( response.headers().location ).toBe(
				new URL( path, baseURL ).href
			);
			expect( response.headers()[ 'x-redirect-by' ] ).toBe(
				'PressWOW Redirect'
			);
		} );
	}

	for ( const path of [
		'/wp-links-opml.php?keep=1',
		'/wp-mail.php?keep=1',
	] ) {
		test( `corrects the direct endpoint ${ path } before processing`, async ( {
			page,
			baseURL,
		} ) => {
			const response = await page.request.get( path, {
				headers: { Host: alternateHost },
				maxRedirects: 0,
			} );
			expect( response.status() ).toBe( 301 );
			expect( response.headers().location ).toBe(
				new URL( path, baseURL ).href
			);
			expect( response.headers()[ 'x-redirect-by' ] ).toBe(
				'PressWOW Redirect'
			);
		} );
	}

	test( 'corrects AJAX preflight requests before the CORS handler exits', async ( {
		page,
		baseURL,
	} ) => {
		const path = '/wp-admin/admin-ajax.php?keep=1';
		const response = await page.request.fetch( path, {
			method: 'OPTIONS',
			headers: {
				Host: alternateHost,
				Origin: new URL( baseURL ).origin,
				'Access-Control-Request-Method': 'POST',
			},
			maxRedirects: 0,
		} );
		expect( response.status() ).toBe( 308 );
		expect( response.headers().location ).toBe(
			new URL( path, baseURL ).href
		);
		expect( response.headers()[ 'x-redirect-by' ] ).toBe(
			'PressWOW Redirect'
		);
	} );

	test( 'lets a manual redirect reach the canonical destination in one hop', async ( {
		page,
		baseURL,
	} ) => {
		const response = await page.request.get(
			'/pwredir-e2e-old?campaign=domain',
			{
				headers: { Host: alternateHost },
				maxRedirects: 0,
			}
		);

		expect( response.status() ).toBe( 302 );
		expect( response.headers().location ).toBe(
			new URL( '/pwredir-e2e-target/?campaign=domain', baseURL ).href
		);
		const destination = await page.request.get(
			response.headers().location,
			{
				maxRedirects: 0,
			}
		);
		expect( destination.status() ).toBe( 200 );
	} );

	test( 'leaves canonical requests alone', async ( { page } ) => {
		const response = await page.request.get( '/pwredir-e2e-target/', {
			maxRedirects: 0,
		} );
		expect( response.status() ).toBe( 200 );
		expect( response.headers().location ).toBeUndefined();
	} );

	test( 'stops correcting missing pages when deactivated', async ( {
		page,
		admin,
		baseURL,
	} ) => {
		await admin.visitAdminPage( 'tools.php' );
		const row = page.locator( '#pwredir-feature-redirect-domain' );
		await row
			.getByRole( 'link', { name: 'Deactivate', exact: true } )
			.click();
		await expect(
			row.getByRole( 'link', { name: 'Activate', exact: true } )
		).toBeVisible();

		const response = await page.request.get(
			'/pwredir-domain-nonexistent/',
			{
				headers: { Host: alternateHost },
				maxRedirects: 0,
			}
		);
		expect( response.status() ).toBe( 404 );
		expect( response.headers().location ).toBeUndefined();

		const manual = await page.request.get( '/pwredir-e2e-old?domain=off', {
			headers: { Host: alternateHost },
			maxRedirects: 0,
		} );
		expect( manual.status() ).toBe( 302 );
		expect( manual.headers().location ).toBe(
			new URL( '/pwredir-e2e-target/?domain=off', baseURL ).href
		);
	} );
} );
