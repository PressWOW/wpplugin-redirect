/**
 * PressWOW Redirect E2E tests.
 *
 * @package PressWOW\Redirect\Tests
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

async function selectAutocompleteTarget( page ) {
	const targetInput = page.locator( '#pwredir-target-url' );

	await targetInput.fill( 'PressWOW Redirect E2E Target' );

	const results = page.locator( '.pwredir-autocomplete' );
	await expect( results ).toContainText( 'PressWOW Redirect E2E Target' );
	await results
		.locator( '.pwredir-autocomplete__item', {
			hasText: 'PressWOW Redirect E2E Target',
		} )
		.first()
		.click();

	await expect( targetInput ).toHaveValue( '/pwredir-e2e-target/' );
}

async function expectRedirectResponse( page, path, status, locationPattern ) {
	const response = await page.request.get( path, {
		maxRedirects: 0,
	} );

	expect( response.status() ).toBe( status );
	expect( response.headers().location ).toMatch( locationPattern );
}

async function createManualRedirect(
	page,
	admin,
	sourcePath,
	targetUrl = '/pwredir-e2e-target/',
	httpCode = '301'
) {
	await admin.visitAdminPage( 'post-new.php', 'post_type=pwredir_redirect' );

	await page.locator( '#pwredir-source-path' ).fill( sourcePath );
	await page.locator( '#pwredir-target-url' ).fill( targetUrl );
	await page.locator( '#pwredir-http-code' ).selectOption( httpCode );

	await page.locator( '#publish' ).click();
	await expect( page.locator( '#message' ) ).toContainText( 'Redirect published.' );
}

test.describe( 'PressWOW Redirect browser flows', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'presswow-redirect' );
	} );

	test( 'starts a manual redirect from the frontend 404 toolbar', async ( {
		page,
	} ) => {
		const missingPath = `/pwredir-e2e-toolbar-404-${ Date.now() }/`;
		const response = await page.goto( `${ missingPath }?campaign=e2e` );

		expect( response.status() ).toBe( 404 );

		const toolbarLink = page.locator(
			'#wp-admin-bar-pwredir-create-redirect > .ab-item'
		);
		await expect( toolbarLink ).toHaveText( 'Create Redirect' );
		await toolbarLink.click();

		await expect( page.locator( '#pwredir-source-path' ) ).toHaveValue(
			missingPath
		);
	} );

	test( 'redirects a frontend request with the original query string', async ( {
		page,
	} ) => {
		await page.goto( '/pwredir-e2e-old?campaign=e2e' );

		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?campaign=e2e$/ );
		await expect( page.getByText( 'PressWOW redirect target reached.' ) ).toBeVisible();
	} );

	test( 'returns configured redirect status codes without following the redirect', async ( {
		page,
	} ) => {
		for ( const status of [ 301, 302, 307, 308 ] ) {
			await expectRedirectResponse(
				page,
				`/pwredir-e2e-code-${ status }?status=e2e`,
				status,
				/\/pwredir-e2e-target\/\?status=e2e$/
			);
		}
	} );

	test( 'preserves source queries when the target already has a query string', async ( {
		page,
	} ) => {
		await expectRedirectResponse(
			page,
			'/pwredir-e2e-target-has-query?from=source',
			301,
			/\/pwredir-e2e-target\/\?seed=1&from=source$/
		);
	} );

	test( 'matches manual redirects case-insensitively with trailing slash variants', async ( {
		page,
	} ) => {
		await page.goto( '/PWREDIR-E2E-CASE-SOURCE/?case=e2e' );

		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?case=e2e$/ );
		await expect( page.getByText( 'PressWOW redirect target reached.' ) ).toBeVisible();
	} );

	test( 'repairs a trailing segment 404 and preserves the query string', async ( {
		page,
		admin,
	} ) => {
		await page.goto( '/pwredir-e2e-target/junk-segment?trail=e2e' );

		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?trail=e2e$/ );
		await expect( page.getByText( 'PressWOW redirect target reached.' ) ).toBeVisible();

		await admin.visitAdminPage(
			'tools.php',
			'page=pwredir-404-log&orderby=url&order=asc'
		);
		await expect(
			page.locator( 'tr', { hasText: '/pwredir-e2e-target/junk-segment' } )
		).toHaveCount( 0 );
	} );

	test( 'feature toggles affect trailing-segment behavior', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'tools.php' );

		const trailingRow = page.locator(
			'#pwredir-feature-trailing-segment-redirect'
		);

		await trailingRow.getByRole( 'link', { name: 'Deactivate' } ).click();
		await expect(
			trailingRow.getByRole( 'link', { name: 'Activate' } )
		).toBeVisible();

		const inactiveResponse = await page.request.get(
			'/pwredir-e2e-target/feature-off',
			{ maxRedirects: 0 }
		);
		expect( inactiveResponse.status() ).toBe( 404 );

		await trailingRow.getByRole( 'link', { name: 'Activate' } ).click();
		await expect(
			trailingRow.getByRole( 'link', { name: 'Deactivate' } )
		).toBeVisible();

		await expectRedirectResponse(
			page,
			'/pwredir-e2e-target/feature-on',
			301,
			/\/pwredir-e2e-target\/$/
		);
	} );

	test( 'renders the feature list for administrators', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'tools.php' );

		await expect( page.getByRole( 'heading', { name: 'Redirect Features' } ) ).toBeVisible();

		const manualRow = page.locator( '#pwredir-feature-manual-redirects' );
		await expect( manualRow ).toContainText( 'Manual Redirects' );
		await expect( manualRow.getByRole( 'link', { name: 'Deactivate' } ) ).toBeVisible();

		const logRow = page.locator( '#pwredir-feature-404-log' );
		await expect( logRow ).toContainText( '404 Log' );
		await expect( logRow.getByRole( 'link', { name: 'Deactivate' } ) ).toBeVisible();

		await expect( page.locator( '#pwredir-feature-auto-redirects' ) ).toContainText(
			'Auto Redirects'
		);
		await expect(
			page.locator( '#pwredir-feature-trailing-segment-redirect' )
		).toContainText( 'Trailing Segment Redirect' );
	} );

	test( 'creates an automatic redirect when a page slug changes through Quick Edit', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const stamp = Date.now();
		const oldSlug = `pwredir-e2e-auto-source-${ stamp }`;
		const newSlug = `pwredir-e2e-auto-target-${ stamp }`;
		const createdPage = await requestUtils.createRecord( 'pages', {
			title: `PressWOW Redirect Auto Source ${ stamp }`,
			slug: oldSlug,
			status: 'publish',
			content: 'PressWOW auto redirect target reached.',
		} );

		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		const row = page.locator( `#post-${ createdPage.id }` );
		await row.hover();
		await row.getByRole( 'button', { name: 'Quick Edit' } ).click();

		const inlineEditor = page.locator( `#edit-${ createdPage.id }` );
		await inlineEditor.locator( 'input[name="post_name"]' ).fill( newSlug );
		await inlineEditor.getByRole( 'button', { name: 'Update' } ).click();
		await expect( inlineEditor ).toBeHidden();

		await expectRedirectResponse(
			page,
			`/${ oldSlug }/`,
			301,
			new RegExp( `/${ newSlug }/$` )
		);
	} );

	test( 'creates a manual redirect through the admin screen using autocomplete', async ( {
		page,
		admin,
	} ) => {
		const sourcePath = `/pwredir-e2e-admin-${ Date.now() }`;

		await admin.visitAdminPage( 'post-new.php', 'post_type=pwredir_redirect' );

		await page.locator( '#pwredir-source-path' ).fill( sourcePath );
		await selectAutocompleteTarget( page );
		await page.locator( '#pwredir-http-code' ).selectOption( '302' );

		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message' ) ).toContainText( 'Redirect published.' );

		await page.goto( `${ sourcePath }?created=e2e` );

		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?created=e2e$/ );
		await expect( page.getByText( 'PressWOW redirect target reached.' ) ).toBeVisible();
	} );

	test( 'creates a fixed-destination wildcard redirect through the admin screen', async ( {
		page,
		admin,
	} ) => {
		const sourceBase = `/pwredir-e2e-wildcard-${ Date.now() }`;

		await createManualRedirect(
			page,
			admin,
			`${ sourceBase }/*`,
			'/pwredir-e2e-target/?seed=1#section'
		);

		await expectRedirectResponse(
			page,
			`${ sourceBase }/?from=empty`,
			301,
			/\/pwredir-e2e-target\/\?seed=1&from=empty#section$/
		);

		await expectRedirectResponse(
			page,
			`${ sourceBase }/nested/item?from=nested`,
			301,
			/\/pwredir-e2e-target\/\?seed=1&from=nested#section$/
		);

		const baseResponse = await page.request.get( sourceBase, {
			maxRedirects: 0,
		} );
		expect( baseResponse.status() ).toBe( 404 );
	} );

	test( 'prioritizes exact and more specific wildcard rules', async ( {
		page,
		admin,
	} ) => {
		const sourceBase = `/pwredir-e2e-priority-${ Date.now() }`;

		await createManualRedirect(
			page,
			admin,
			`${ sourceBase }/*`,
			'/pwredir-e2e-target/?winner=broad'
		);
		await createManualRedirect(
			page,
			admin,
			`${ sourceBase }/special/*`,
			'/pwredir-e2e-target/?winner=specific'
		);
		await createManualRedirect(
			page,
			admin,
			`${ sourceBase }/special/item`,
			'/pwredir-e2e-target/?winner=exact'
		);

		await expectRedirectResponse(
			page,
			`${ sourceBase }/special/item?request=1`,
			301,
			/\/pwredir-e2e-target\/\?winner=exact&request=1$/
		);
		await expectRedirectResponse(
			page,
			`${ sourceBase }/special/other?request=1`,
			301,
			/\/pwredir-e2e-target\/\?winner=specific&request=1$/
		);
	} );

	test( 'moves a wildcard redirect to review when matching content is published', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const stamp = Date.now();
		const slug = `pwredir-e2e-wild-conflict-${ stamp }`;

		await createManualRedirect( page, admin, `/${ slug }*` );

		await requestUtils.createRecord( 'pages', {
			title: `PressWOW Wildcard Conflict ${ stamp }`,
			slug: `${ slug }-page`,
			status: 'publish',
			content: 'PressWOW wildcard conflict page reached.',
		} );

		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect' );
		await expect( page.getByText( /redirects? need(?:s)? review/ ) ).toBeVisible();

		await page.goto( `/${ slug }-page/` );
		await expect(
			page.getByText( 'PressWOW wildcard conflict page reached.' )
		).toBeVisible();
	} );

	test( 'displays Review status when editing a conflict-flagged redirect', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const stamp = Date.now();
		const slug = `pwredir-e2e-review-edit-${ stamp }`;

		await createManualRedirect( page, admin, `/${ slug }/` );
		await requestUtils.createRecord( 'pages', {
			title: `PressWOW Review Edit Page ${ stamp }`,
			slug,
			status: 'publish',
			content: 'Conflict page content.',
		} );

		await admin.visitAdminPage(
			'edit.php',
			'post_type=pwredir_redirect&post_status=pwredir_review'
		);
		const reviewRow = page.locator( '#the-list tr', { hasText: `/${ slug }/` } );
		await expect( reviewRow ).toBeVisible();
		await reviewRow.locator( 'a.row-title' ).click();

		await expect( page.locator( '#post-status-display' ) ).toHaveText( 'Review' );
		await expect( page.locator( '#post_status' ) ).toHaveValue( 'pwredir_review' );
	} );

	test( 'starts a redirect from a logged 404 entry', async ( { page, admin } ) => {
		await admin.visitAdminPage(
			'tools.php',
			'page=pwredir-404-log&orderby=url&order=asc'
		);

		const logRow = page.locator( 'tr', {
			hasText: '/pwredir-e2e-missing-from-log/',
		} );
		await expect( logRow ).toBeVisible();

		await logRow.hover();
		await logRow.getByRole( 'link', { name: 'Create Redirect' } ).click();

		await expect( page.locator( '#pwredir-source-path' ) ).toHaveValue(
			'/pwredir-e2e-missing-from-log/'
		);

		await selectAutocompleteTarget( page );
		await page.locator( '#pwredir-http-code' ).selectOption( '302' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message' ) ).toContainText( 'Redirect published.' );

		await page.goto( '/pwredir-e2e-missing-from-log/?from-log=e2e' );

		await expect( page ).toHaveURL( /\/pwredir-e2e-target\/\?from-log=e2e$/ );
		await expect( page.getByText( 'PressWOW redirect target reached.' ) ).toBeVisible();
	} );

	test( 'logs a real browser 404 and shows it in the admin table', async ( {
		page,
		admin,
	} ) => {
		const missingPath = `/mmm-pwredir-e2e-real-404-${ Date.now() }/`;
		const response = await page.goto( missingPath );

		expect( response.status() ).toBe( 404 );

		await admin.visitAdminPage(
			'tools.php',
			'page=pwredir-404-log&orderby=url&order=asc'
		);

		await expect( page.locator( 'tr', { hasText: missingPath } ) ).toBeVisible();
	} );

	test( 'moves conflicting redirects to review and stops the redirect', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const stamp = Date.now();
		const slug = `pwredir-e2e-conflict-${ stamp }`;
		const sourcePath = `/${ slug }/`;

		await createManualRedirect( page, admin, sourcePath );

		await requestUtils.createRecord( 'pages', {
			title: `PressWOW Redirect Conflict ${ stamp }`,
			slug,
			status: 'publish',
			content: 'PressWOW conflict page reached.',
		} );

		await admin.visitAdminPage( 'edit.php', 'post_type=pwredir_redirect' );

		await expect(
			page.getByText( /redirects? need(?:s)? review/ )
		).toBeVisible();

		await page.goto( sourcePath );
		await expect( page.getByText( 'PressWOW conflict page reached.' ) ).toBeVisible();
		await expect( page ).toHaveURL( new RegExp( `/${ slug }/$` ) );
	} );

	test( 'saves native settings for the 404 log feature', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage(
			'tools.php',
			'pwredir_settings=404-log#pwredir-feature-404-log'
		);

		await expect(
			page.locator( '#pwredir_404_log_retention_days' )
		).toBeVisible();

		const settingsRow = page.locator( '.pwredir-settings-row', {
			has: page.locator( '#pwredir_404_log_retention_days' ),
		} );

		await page.locator( '#pwredir_404_log_retention_days' ).fill( '14' );
		await settingsRow.getByRole( 'button', { name: 'Save Settings' } ).click();

		await expect( page ).toHaveURL( /pwredir_saved=1/ );
		await expect( page.locator( '#pwredir_404_log_retention_days' ) ).toHaveValue(
			'14'
		);
	} );

	test( 'saves native settings for the auto-redirect feature', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage(
			'tools.php',
			'pwredir_settings=auto-redirects#pwredir-feature-auto-redirects'
		);

		await expect(
			page.locator( '#pwredir_auto_redirect_category' )
		).toBeVisible();

		const settingsRow = page.locator( '.pwredir-settings-row', {
			has: page.locator( '#pwredir_auto_redirect_category' ),
		} );

		await page.locator( '#pwredir_auto_redirect_category' ).selectOption( '0' );
		await settingsRow.getByRole( 'button', { name: 'Save Settings' } ).click();

		await expect( page ).toHaveURL( /pwredir_saved=1/ );
		await expect( page.locator( '#pwredir_auto_redirect_category' ) ).toHaveValue(
			'0'
		);
	} );

	test( 'sorts and paginates the 404 log table', async ( { page, admin } ) => {
		await admin.visitAdminPage(
			'tools.php',
			'page=pwredir-404-log&orderby=url&order=asc'
		);

		await expect( page.locator( '#the-list tr' ).first() ).toContainText(
			'/aaa-pwredir-e2e-sort/'
		);

		await admin.visitAdminPage(
			'tools.php',
			'page=pwredir-404-log&orderby=url&order=asc&paged=2'
		);

		await expect( page.locator( '#the-list' ) ).toContainText(
			'/zzz-pwredir-e2e-sort/'
		);
	} );

	test( 'deletes one 404 log entry from the row action', async ( { page, admin } ) => {
		await admin.visitAdminPage(
			'tools.php',
			'page=pwredir-404-log&orderby=url&order=asc'
		);

		const logRow = page.locator( 'tr', {
			hasText: '/pwredir-e2e-delete-one/',
		} );

		await expect( logRow ).toBeVisible();
		await logRow.hover();
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await logRow.getByRole( 'link', { name: 'Delete' } ).click();

		await expect(
			page.locator( 'tr', { hasText: '/pwredir-e2e-delete-one/' } )
		).toHaveCount( 0 );
	} );

	test( 'bulk deletes selected 404 log entries', async ( { page, admin } ) => {
		await admin.visitAdminPage(
			'tools.php',
			'page=pwredir-404-log&orderby=url&order=asc'
		);

		const logRow = page.locator( 'tr', {
			hasText: '/pwredir-e2e-bulk-delete/',
		} );

		await expect( logRow ).toBeVisible();
		await logRow.locator( 'input[name="log_entry[]"]' ).check();
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'delete' );
		await page.getByRole( 'button', { name: 'Apply' } ).click();

		await expect(
			page.locator( 'tr', { hasText: '/pwredir-e2e-bulk-delete/' } )
		).toHaveCount( 0 );
	} );

	test( 'deletes all 404 log entries', async ( { page, admin } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=pwredir-404-log' );

		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.getByRole( 'link', { name: 'Delete All' } ).click();

		await expect(
			page.getByText( 'No 404 errors have been logged yet.' )
		).toBeVisible();
	} );
} );
