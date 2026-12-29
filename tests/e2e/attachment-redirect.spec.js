/**
 * PressWOW Redirect - Attachment Redirect E2E tests.
 *
 * @package
 */

const path = require( 'path' );
const {
	test,
	expect,
	resetRedirectState,
} = require( './helpers/test-fixture' );

const FIXTURE = path.join( __dirname, 'fixtures', 'pwredir-attachment.png' );

test.describe( 'PressWOW Redirect attachment redirect', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await resetRedirectState( requestUtils );
	} );

	test( 'redirects an attachment page to its published parent post with a 301', async ( {
		page,
		requestUtils,
	} ) => {
		const parent = await requestUtils.createPost( {
			title: 'PressWOW Attachment Parent',
			status: 'publish',
		} );
		const media = await requestUtils.uploadMedia( FIXTURE );

		// Reparenting moves the attachment URL under the parent post.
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

		const redirect = await page.request.get( media.link, {
			maxRedirects: 0,
		} );
		expect( redirect.status() ).toBe( 301 );
		expect( new URL( redirect.headers().location ).pathname ).toBe( '/' );
	} );
} );
