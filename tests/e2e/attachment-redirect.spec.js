/**
 * PressWOW Redirect — Attachment Redirect E2E tests.
 *
 * The `attachment-redirect` feature is activated by tests/e2e/seed.php.
 * These tests create their own parent posts and media at runtime and clean
 * up only what they create, so they stay isolated from the shared seed data
 * used by the serial redirect.spec.js flows.
 *
 * @package PressWOW\Redirect\Tests
 */

const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const FIXTURE = path.join( __dirname, 'fixtures', 'pwredir-attachment.png' );

test.describe( 'PressWOW Redirect attachment redirect', () => {
	const createdPosts = [];
	const createdMedia = [];

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'presswow-redirect' );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		for ( const id of createdMedia.splice( 0 ) ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `/wp/v2/media/${ id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}

		for ( const id of createdPosts.splice( 0 ) ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `/wp/v2/posts/${ id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}
	} );

	test( 'redirects an attachment page to its published parent post with a 301', async ( {
		page,
		requestUtils,
	} ) => {
		const parent = await requestUtils.createPost( {
			title: 'PressWOW Attachment Parent',
			status: 'publish',
		} );
		createdPosts.push( parent.id );

		const media = await requestUtils.uploadMedia( FIXTURE );
		createdMedia.push( media.id );

		// Reparenting moves the attachment's canonical URL under the parent
		// (e.g. /parent-slug/attachment-slug/), so use the link returned by
		// this update, not the pre-reparent top-level link from uploadMedia().
		const attachment = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/media/${ media.id }`,
			data: { post: parent.id, status: 'inherit' },
		} );

		const redirect = await page.request.get( attachment.link, {
			maxRedirects: 0,
		} );
		expect( redirect.status() ).toBe( 301 );
		expect( redirect.headers().location ).toBe( parent.link );

		const response = await page.goto( attachment.link );
		expect( response.status() ).toBe( 200 );
		await expect( page ).toHaveURL( parent.link );
	} );

	test( 'redirects an orphan attachment page to the homepage with a 301', async ( {
		page,
		requestUtils,
	} ) => {
		const media = await requestUtils.uploadMedia( FIXTURE );
		createdMedia.push( media.id );

		const redirect = await page.request.get( media.link, {
			maxRedirects: 0,
		} );
		expect( redirect.status() ).toBe( 301 );

		const location = new URL( redirect.headers().location );
		expect( location.pathname ).toBe( '/' );
	} );
} );
