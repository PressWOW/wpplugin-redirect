/**
 * PressWOW Redirect E2E tests.
 *
 * @package
 */

const { test, expect, resetRedirectState } = require( './helpers/test-fixture' );

async function selectAutocompleteTarget( page ) {
	const targetInput = page.locator( '#pwredir-target-url' );
	await targetInput.fill( 'PressWOW Redirect E2E Target' );
	const results = page.getByRole( 'listbox' );
	await expect( results ).toContainText( 'PressWOW Redirect E2E Target' );
	await results.getByRole( 'option', { name: /PressWOW Redirect E2E Target/ } ).first().click();
	await expect( targetInput ).toHaveValue( '/pwredir-e2e-target/' );
}

async function expectRedirect( page, path, status, locationPattern ) {
	const response = await page.request.get( path, { maxRedirects: 0 } );
	expect( response.status() ).toBe( status );
	expect( response.headers().location ).toMatch( locationPattern );
}

async function createManualRedirect( page, admin, sourcePath, targetUrl = '/pwredir-e2e-target/', httpCode = '301' ) {
	await admin.visitAdminPage( 'post-new.php', 'post_type=pwredir_redirect' );
	await page.locator( '#pwredir-source-path' ).fill( sourcePath );
	await page.locator( '#pwredir-target-url' ).fill( targetUrl );
	await page.locator( '#pwredir-http-code' ).selectOption( httpCode );
	await page.locator( '#publish' ).click();
	await expect( page.locator( '#message.updated' ) ).toBeVisible();
}

test.describe( 'PressWOW Redirect browser flows', () => {
	test( 'starts a manual redirect from the frontend 404 toolbar', async ( { page, requestUtils } ) => {
		await resetRedirectState( requestUtils );

		const missingPath = '/pwredir-e2e-toolbar-404/';
		expect( ( await page.goto( `${ missingPath }?campaign=e2e` ) ).status() ).toBe( 404 );

		const toolbarLink = page.locator( '#wp-admin-bar-pwredir-create-redirect > .ab-item' );
		await expect( toolbarLink ).toBeVisible();
		await toolbarLink.click();
		await expect( page.locator( '#pwredir-source-path' ) ).toHaveValue( missingPath );
	} );

	test( 'serves manual redirects across status codes, queries, and case variants', async ( { page, requestUtils } ) => {
		await resetRedirectState( requestUtils, { seed_redirects: true } );

		await page.goto( '/pwredir-e2e-old?campaign=e2e' );
		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?campaign=e2e$/ );
		await expect( page.getByText( 'PressWOW redirect target reached.' ) ).toBeVisible();

		for ( const status of [ 301, 302, 307, 308 ] ) {
			await expectRedirect( page, `/pwredir-e2e-code-${ status }?status=e2e`, status, /\/pwredir-e2e-target\/\?status=e2e$/ );
		}

		await expectRedirect( page, '/pwredir-e2e-target-has-query?from=source', 301, /\/pwredir-e2e-target\/\?seed=1&from=source$/ );

		await page.goto( '/PWREDIR-E2E-CASE-SOURCE/?case=e2e' );
		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?case=e2e$/ );
	} );

	test( 'creates a manual redirect via autocomplete and blocks protected sources', async ( { page, admin, requestUtils } ) => {
		await resetRedirectState( requestUtils, { seed_redirects: true } );

		await admin.visitAdminPage( 'post-new.php', 'post_type=pwredir_redirect' );
		await page.locator( '#pwredir-source-path' ).fill( '/pwredir-e2e-admin' );
		await selectAutocompleteTarget( page );
		await page.locator( '#pwredir-http-code' ).selectOption( '302' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toBeVisible();

		await page.goto( '/pwredir-e2e-admin?created=e2e' );
		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?created=e2e$/ );

		// Trashing the redirect from wp-admin immediately stops the HTTP redirect.
		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect' );
		const createdRow = page.locator( '#the-list tr', { hasText: '/pwredir-e2e-admin' } );
		await createdRow.hover();
		await createdRow.locator( '.trash a' ).click();
		expect( ( await page.request.get( '/pwredir-e2e-admin', { maxRedirects: 0 } ) ).status() ).toBe( 404 );

		await admin.visitAdminPage( 'post-new.php', 'post_type=pwredir_redirect' );
		await page.locator( '#pwredir-source-path' ).fill( '/wp-admin/blocked' );
		await page.locator( '#pwredir-target-url' ).fill( '/pwredir-e2e-target/' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '.notice-error' ) ).toBeVisible();
	} );

	test( 'prioritizes exact over specific and broad wildcards and preserves target fragments', async ( { page, admin, requestUtils } ) => {
		await resetRedirectState( requestUtils, { seed_redirects: true } );

		await createManualRedirect( page, admin, '/pwredir-e2e-wild/*', '/pwredir-e2e-target/?winner=broad#section' );
		await createManualRedirect( page, admin, '/pwredir-e2e-wild/special/*', '/pwredir-e2e-target/?winner=specific' );
		await createManualRedirect( page, admin, '/pwredir-e2e-wild/special/item', '/pwredir-e2e-target/?winner=exact' );

		await expectRedirect( page, '/pwredir-e2e-wild/?from=empty', 301, /\/pwredir-e2e-target\/\?winner=broad&from=empty#section$/ );
		await expectRedirect( page, '/pwredir-e2e-wild/nested/item?from=nested', 301, /\/pwredir-e2e-target\/\?winner=broad&from=nested#section$/ );
		expect( ( await page.request.get( '/pwredir-e2e-wild', { maxRedirects: 0 } ) ).status() ).toBe( 404 );

		await expectRedirect( page, '/pwredir-e2e-wild/special/item?request=1', 301, /\/pwredir-e2e-target\/\?winner=exact&request=1$/ );
		await expectRedirect( page, '/pwredir-e2e-wild/special/other?request=1', 301, /\/pwredir-e2e-target\/\?winner=specific&request=1$/ );
	} );

	test( 'moves conflicting exact and wildcard redirects to review and shows review status', async ( { page, admin, requestUtils } ) => {
		await resetRedirectState( requestUtils, { seed_redirects: true } );

		await createManualRedirect( page, admin, '/pwredir-e2e-conflict/' );
		await createManualRedirect( page, admin, '/pwredir-e2e-wconf*' );

		await requestUtils.createRecord( 'pages', {
			title: 'PressWOW Conflict Page',
			slug: 'pwredir-e2e-conflict',
			status: 'publish',
			content: 'PressWOW exact conflict reached.',
		} );
		await requestUtils.createRecord( 'pages', {
			title: 'PressWOW Wildcard Conflict Page',
			slug: 'pwredir-e2e-wconf-page',
			status: 'publish',
			content: 'PressWOW wildcard conflict reached.',
		} );

		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect' );
		await expect( page.locator( '.notice-warning a[href*="post_status=pwredir_review"]' ) ).toBeVisible();

		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect&post_status=pwredir_review' );
		const reviewRow = page.locator( '#the-list tr', { hasText: '/pwredir-e2e-conflict/' } );
		await expect( reviewRow ).toBeVisible();
		await reviewRow.locator( 'a.row-title' ).click();

		await expect( page.locator( '#post_status' ) ).toHaveValue( 'pwredir_review' );
		await expect( page.locator( '#post_status option[value="pending"]' ) ).toHaveCount( 0 );

		await page.goto( '/pwredir-e2e-conflict/' );
		await expect( page.getByText( 'PressWOW exact conflict reached.' ) ).toBeVisible();
		await page.goto( '/pwredir-e2e-wconf-page/' );
		await expect( page.getByText( 'PressWOW wildcard conflict reached.' ) ).toBeVisible();
	} );

	test( 'creates automatic redirects on Quick Edit and REST slug changes', async ( { page, admin, requestUtils } ) => {
		await resetRedirectState( requestUtils );

		const quickPage = await requestUtils.createRecord( 'pages', {
			title: 'PressWOW Quick Auto Source',
			slug: 'pwredir-e2e-auto-quick-old',
			status: 'publish',
		} );

		await admin.visitAdminPage( 'edit.php', 'post_type=page' );
		const row = page.locator( `#post-${ quickPage.id }` );
		await row.hover();
		await row.locator( 'button.editinline' ).click();

		const inlineEditor = page.locator( `#edit-${ quickPage.id }` );
		await inlineEditor.locator( 'input[name="post_name"]' ).fill( 'pwredir-e2e-auto-quick-new' );
		await inlineEditor.locator( 'button.save' ).click();
		await expect( inlineEditor ).toBeHidden();
		await expectRedirect( page, '/pwredir-e2e-auto-quick-old/', 301, /\/pwredir-e2e-auto-quick-new\/$/ );

		const restPage = await requestUtils.createRecord( 'pages', {
			title: 'PressWOW REST Auto Source',
			slug: 'pwredir-e2e-auto-rest-old',
			status: 'publish',
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ restPage.id }`,
			data: { slug: 'pwredir-e2e-auto-rest-new' },
		} );
		await expectRedirect( page, '/pwredir-e2e-auto-rest-old/', 301, /\/pwredir-e2e-auto-rest-new\/$/ );
	} );

	test( 'repairs trailing-segment 404s, toggles features, and persists native settings', async ( { page, admin, requestUtils } ) => {
		const seeded = await resetRedirectState( requestUtils, { seed_redirects: true } );
		const categoryId = String( seeded.category_id );
		expect( Number( categoryId ) ).toBeGreaterThan( 0 );

		await page.goto( '/pwredir-e2e-target/junk-segment?trail=e2e' );
		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?trail=e2e$/ );

		await admin.visitAdminPage( 'tools.php', 'page=pwredir-404-log' );
		await expect( page.locator( 'tr', { hasText: '/pwredir-e2e-target/junk-segment' } ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'tools.php' );
		const trailingRow = page.locator( '#pwredir-feature-trailing-segment-redirect' );
		await trailingRow.locator( '.deactivate a' ).click();
		await expect( trailingRow.locator( '.activate a' ) ).toBeVisible();
		expect( ( await page.request.get( '/pwredir-e2e-target/feature-off', { maxRedirects: 0 } ) ).status() ).toBe( 404 );

		await trailingRow.locator( '.activate a' ).click();
		await expect( trailingRow.locator( '.deactivate a' ) ).toBeVisible();
		await expectRedirect( page, '/pwredir-e2e-target/feature-on', 301, /\/pwredir-e2e-target\/$/ );

		for ( const [ slug, selector, action, value ] of [
			[ '404-log', '#pwredir_404_log_retention_days', 'fill', '14' ],
			[ 'auto-redirects', '#pwredir_auto_redirect_category', 'selectOption', categoryId ],
		] ) {
			await admin.visitAdminPage( 'tools.php', `pwredir_settings=${ slug }#pwredir-feature-${ slug }` );
			await page.locator( selector )[ action ]( value );
			await page.locator( '.pwredir-settings-row button[type="submit"], .pwredir-settings-row input[type="submit"]' ).click();
			await expect( page ).toHaveURL( /pwredir_saved=1/ );
			await expect( page.locator( selector ) ).toHaveValue( value );
		}
	} );

	test( 'toggles disable-random-redirect through Tools UI and updates /random/ immediately', async ( { page, admin, requestUtils } ) => {
		await resetRedirectState( requestUtils, { active_features: [ 'manual-redirects' ], flush_rewrites: true } );
		await requestUtils.createPost( { title: 'PressWOW Random Candidate', status: 'publish' } );
		expect( [ 301, 302 ] ).toContain( ( await page.request.get( '/random/', { maxRedirects: 0 } ) ).status() );

		await admin.visitAdminPage( 'tools.php' );
		const row = page.locator( '#pwredir-feature-disable-random-redirect' );
		await row.locator( '.activate a' ).click();
		await expect( row.locator( '.deactivate a' ) ).toBeVisible();
		expect( ( await page.request.get( '/random/', { maxRedirects: 0 } ) ).status() ).toBe( 404 );

		await row.locator( '.deactivate a' ).click();
		await expect( row.locator( '.activate a' ) ).toBeVisible();
		expect( [ 301, 302 ] ).toContain( ( await page.request.get( '/random/', { maxRedirects: 0 } ) ).status() );
	} );

	test( 'logs real 404s, ignores scanners and admin referrers, creates redirects, sorts, paginates, and deletes', async ( { page, admin, baseURL, requestUtils } ) => {
		await resetRedirectState( requestUtils, { seed_redirects: true, seed_404_logs: true } );

		const real404 = '/mmm-pwredir-e2e-real-404/';
		expect( ( await page.goto( real404 ) ).status() ).toBe( 404 );

		// Scanner probes and same-site wp-admin referrers must not be logged.
		await page.request.get( '/pwredir-e2e-scanner/.env', { maxRedirects: 0 } );
		await page.request.get( '/pwredir-e2e-from-admin/', {
			headers: { Referer: new URL( '/wp-admin/edit.php', baseURL ).href },
			maxRedirects: 0,
		} );

		await admin.visitAdminPage( 'tools.php', 'page=pwredir-404-log&orderby=url&order=asc' );
		await expect( page.locator( '#the-list tr' ).first() ).toContainText( '/aaa-pwredir-e2e-sort/' );
		await expect( page.locator( 'tr', { hasText: real404 } ) ).toBeVisible();
		await expect( page.locator( 'tr', { hasText: '/pwredir-e2e-scanner/.env' } ) ).toHaveCount( 0 );
		await expect( page.locator( 'tr', { hasText: '/pwredir-e2e-from-admin/' } ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'tools.php', 'page=pwredir-404-log&orderby=url&order=asc&paged=2' );
		await expect( page.locator( '#the-list' ) ).toContainText( '/zzz-pwredir-e2e-sort/' );

		await admin.visitAdminPage( 'tools.php', 'page=pwredir-404-log&orderby=url&order=asc' );
		const fromLogRow = page.locator( 'tr', { hasText: '/pwredir-e2e-missing-from-log/' } );
		await fromLogRow.hover();
		await fromLogRow.locator( '.create_redirect a' ).click();
		await expect( page.locator( '#pwredir-source-path' ) ).toHaveValue( '/pwredir-e2e-missing-from-log/' );
		await selectAutocompleteTarget( page );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toBeVisible();
		await page.goto( '/pwredir-e2e-missing-from-log/?from-log=e2e' );
		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?from-log=e2e$/ );

		await admin.visitAdminPage( 'tools.php', 'page=pwredir-404-log&orderby=url&order=asc' );
		const singleRow = page.locator( 'tr', { hasText: '/pwredir-e2e-delete-one/' } );
		await singleRow.hover();
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await singleRow.locator( '.delete a' ).click();
		await expect( page.locator( 'tr', { hasText: '/pwredir-e2e-delete-one/' } ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'tools.php', 'page=pwredir-404-log&orderby=url&order=asc' );
		const bulkRow = page.locator( 'tr', { hasText: '/pwredir-e2e-bulk-delete/' } );
		await bulkRow.locator( 'input[name="log_entry[]"]' ).check();
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'delete' );
		await page.locator( '#doaction' ).click();
		await expect( page.locator( 'tr', { hasText: '/pwredir-e2e-bulk-delete/' } ) ).toHaveCount( 0 );

		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.locator( 'a.page-title-action[href*="pwredir_delete_all_404"]' ).click();
		await expect( page.locator( '#the-list .no-items' ) ).toBeVisible();
	} );

	test( 'runs auto-redirects cleanly without manual-redirects and clears .htaccess on deactivation', async ( { page, admin, requestUtils } ) => {
		await resetRedirectState( requestUtils, { active_features: [ 'auto-redirects' ] } );

		// Default "Auto Redirect" category is available and pre-selected in Tools > Available Tools > Auto Redirects > Settings.
		await admin.visitAdminPage( 'tools.php', 'pwredir_settings=auto-redirects#pwredir-feature-auto-redirects' );
		const categorySelect = page.locator( '#pwredir_auto_redirect_category' );
		await expect( categorySelect ).toBeVisible();
		await expect( categorySelect.locator( 'option', { hasText: 'Auto Redirect' } ) ).toHaveCount( 1 );
		const autoTermValue = await categorySelect.locator( 'option', { hasText: 'Auto Redirect' } ).getAttribute( 'value' );
		expect( Number( autoTermValue ) ).toBeGreaterThan( 0 );
		await expect( categorySelect ).toHaveValue( autoTermValue );

		// Renaming a published page creates an auto-redirect that serves via Apache.
		const autoPage = await requestUtils.createRecord( 'pages', {
			title: 'PressWOW Auto Only Source',
			slug: 'pwredir-e2e-auto-only-old',
			status: 'publish',
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ autoPage.id }`,
			data: { slug: 'pwredir-e2e-auto-only-new' },
		} );
		await expectRedirect( page, '/pwredir-e2e-auto-only-old/', 301, /\/pwredir-e2e-auto-only-new\/$/ );

		// Tools > Redirects renders custom columns and the Redirect Details meta box without manual-redirects active.
		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect' );
		await expect( page.locator( 'thead th#pwredir_source' ) ).toBeVisible();
		await expect( page.locator( 'thead th#pwredir_target' ) ).toBeVisible();
		await expect( page.locator( 'thead th#pwredir_code' ) ).toBeVisible();

		const redirectRow = page.locator( '#the-list tr', { hasText: '/pwredir-e2e-auto-only-old/' } );
		await expect( redirectRow ).toBeVisible();
		await redirectRow.locator( 'a.row-title' ).click();

		// Editing target to include a #fragment exercises PHP fallback matching with auto-redirects alone.
		await expect( page.locator( '#pwredir-source-path' ) ).toHaveValue( '/pwredir-e2e-auto-only-old/' );
		await page.locator( '#pwredir-target-url' ).fill( '/pwredir-e2e-auto-only-new/#details' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toBeVisible();
		await expectRedirect( page, '/pwredir-e2e-auto-only-old/?from=auto', 301, /\/pwredir-e2e-auto-only-new\/\?from=auto#details$/ );

		// Removing the fragment restores an Apache rule, and trashing immediately clears it from .htaccess.
		await page.locator( '#pwredir-target-url' ).fill( '/pwredir-e2e-auto-only-new/' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toBeVisible();
		await expectRedirect( page, '/pwredir-e2e-auto-only-old/', 301, /\/pwredir-e2e-auto-only-new\/$/ );

		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect' );
		const trashedRow = page.locator( '#the-list tr', { hasText: '/pwredir-e2e-auto-only-old/' } );
		await trashedRow.hover();
		await trashedRow.locator( '.trash a' ).click();
		expect( ( await page.request.get( '/pwredir-e2e-auto-only-old/', { maxRedirects: 0 } ) ).status() ).toBe( 404 );

		// Restoring the redirect re-syncs .htaccess, and deactivating auto-redirects clears .htaccess immediately.
		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect&post_status=trash' );
		const restoreRow = page.locator( '#the-list tr', { hasText: '/pwredir-e2e-auto-only-old/' } );
		await restoreRow.hover();
		await restoreRow.locator( '.untrash a' ).click();
		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect' );
		const restoredRow = page.locator( '#the-list tr', { hasText: '/pwredir-e2e-auto-only-old/' } );
		await restoredRow.locator( 'a.row-title' ).click();
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toBeVisible();
		await expectRedirect( page, '/pwredir-e2e-auto-only-old/', 301, /\/pwredir-e2e-auto-only-new\/$/ );

		await admin.visitAdminPage( 'tools.php' );
		const autoRow = page.locator( '#pwredir-feature-auto-redirects' );
		await autoRow.locator( '.deactivate a' ).click();
		await expect( autoRow.locator( '.activate a' ) ).toBeVisible();
		expect( ( await page.request.get( '/pwredir-e2e-auto-only-old/', { maxRedirects: 0 } ) ).status() ).toBe( 404 );

		// Re-activating auto-redirects re-syncs the existing published redirect into .htaccess.
		await autoRow.locator( '.activate a' ).click();
		await expect( autoRow.locator( '.deactivate a' ) ).toBeVisible();
		await expectRedirect( page, '/pwredir-e2e-auto-only-old/', 301, /\/pwredir-e2e-auto-only-new\/$/ );
	} );
} );
