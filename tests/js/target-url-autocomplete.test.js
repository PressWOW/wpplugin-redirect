/**
 * PressWOW Redirect edit-screen and target URL autocomplete tests.
 *
 * @package
 */

const path = require( 'path' );

let scriptLoaded = false;
const originalAbortController = global.AbortController;
const originalFetch = global.fetch;

const flushPromises = () => Promise.resolve().then( () => Promise.resolve() );

function mountEditScreen( extraHtml = '' ) {
	document.body.innerHTML = `<div class="pwredir-autocomplete-wrap"><input id="pwredir-target-url" type="text" value="" /></div>${ extraHtml }`;

	if ( ! scriptLoaded ) {
		require(
			path.resolve(
				__dirname,
				'../../assets/js/target-url-autocomplete.js'
			)
		);
		scriptLoaded = true;
	}

	document.dispatchEvent(
		new Event( 'DOMContentLoaded', { bubbles: true } )
	);
}

function typeTerm( input, value, advanceMs = 0 ) {
	input.value = value;
	input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	if ( advanceMs > 0 ) {
		jest.advanceTimersByTime( advanceMs );
	}
}

const okResponse = ( data ) => ( {
	ok: true,
	json: () => Promise.resolve( data ),
} );

describe( 'redirect edit-screen script', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		window.pwredirAutocomplete = {
			restUrl: '/wp-json/pwredir/v1/',
			nonce: 'rest-nonce',
			reviewStatus: 'pwredir_review',
			reviewLabel: 'Needs Review',
			i18n: {
				loading: '__loading__',
				noResults: '__empty__',
				listboxLabel: '__suggestions__',
			},
		};
		global.fetch = jest.fn();
		window.fetch = global.fetch;
		window.HTMLElement.prototype.scrollIntoView = jest.fn();
	} );

	afterEach( () => {
		jest.useRealTimers();
		delete window.pwredirAutocomplete;
		global.fetch = originalFetch;
		window.fetch = originalFetch;
		global.AbortController = originalAbortController;
		window.AbortController = originalAbortController;
		document.body.innerHTML = '';
	} );

	it( 'debounces REST search, announces status, and selects via keyboard and mousedown', async () => {
		global.fetch.mockResolvedValue(
			okResponse( [
				{
					title: 'Target Page',
					url: '/target-page/',
					post_type_label: 'Page',
				},
			] )
		);

		mountEditScreen();
		const input = document.getElementById( 'pwredir-target-url' );
		const listbox = document.querySelector( '[role="listbox"]' );
		const liveRegion = document.querySelector( '[role="status"]' );
		const changed = jest.fn();
		input.addEventListener( 'change', changed );

		expect( listbox.getAttribute( 'aria-label' ) ).toBe(
			'__suggestions__'
		);
		expect( liveRegion.getAttribute( 'aria-live' ) ).toBe( 'polite' );

		typeTerm( input, 'Target Page', 299 );
		expect( global.fetch ).not.toHaveBeenCalled();

		jest.advanceTimersByTime( 1 );
		expect( listbox.hidden ).toBe( false );
		expect( liveRegion.textContent ).toBe( '__loading__' );
		await flushPromises();

		expect( global.fetch ).toHaveBeenCalledWith(
			'/wp-json/pwredir/v1/post-search?q=Target%20Page&per_page=10',
			expect.objectContaining( {
				headers: { 'X-WP-Nonce': 'rest-nonce' },
			} )
		);

		input.dispatchEvent(
			new window.KeyboardEvent( 'keydown', {
				key: 'ArrowDown',
				bubbles: true,
			} )
		);
		input.dispatchEvent(
			new window.KeyboardEvent( 'keydown', {
				key: 'Enter',
				bubbles: true,
				cancelable: true,
			} )
		);
		expect( input.value ).toBe( '/target-page/' );
		expect( changed ).toHaveBeenCalledTimes( 1 );
		expect( listbox.hidden ).toBe( true );

		typeTerm( input, 'Target', 300 );
		await flushPromises();
		const option = document.querySelector( '[role="option"]' );
		const mousedown = new window.MouseEvent( 'mousedown', {
			bubbles: true,
			cancelable: true,
		} );
		option.dispatchEvent( mousedown );
		expect( mousedown.defaultPrevented ).toBe( true );
		expect( input.value ).toBe( '/target-page/' );
		expect( listbox.hidden ).toBe( true );
	} );

	it( 'aborts in-flight searches, clears stale items on short input, closes on blur, and handles HTTP errors', async () => {
		const abort = jest.fn();
		global.AbortController = jest.fn( () => ( { abort, signal: {} } ) );
		window.AbortController = global.AbortController;
		global.fetch
			.mockResolvedValueOnce( okResponse( [] ) )
			.mockResolvedValueOnce( {
				ok: false,
				json: () => Promise.resolve( {} ),
			} )
			.mockReturnValue( new Promise( () => {} ) );

		mountEditScreen();
		const input = document.getElementById( 'pwredir-target-url' );
		const listbox = document.querySelector( '[role="listbox"]' );
		const liveRegion = document.querySelector( '[role="status"]' );

		expect( input.getAttribute( 'role' ) ).toBe( 'combobox' );
		expect( input.getAttribute( 'aria-autocomplete' ) ).toBe( 'list' );

		typeTerm( input, 'Missing', 300 );
		await flushPromises();
		expect( listbox.hidden ).toBe( false );
		expect( liveRegion.textContent ).toBe( '__empty__' );

		input.dispatchEvent( new Event( 'blur' ) );
		expect( listbox.hidden ).toBe( true );

		typeTerm( input, 'Error', 300 );
		await flushPromises();
		expect( listbox.hidden ).toBe( true );
		expect( input.getAttribute( 'aria-expanded' ) ).toBe( 'false' );

		typeTerm( input, 'First', 300 );
		const callsBeforeShort = global.fetch.mock.calls.length;
		typeTerm( input, 'x' );
		expect( abort ).toHaveBeenCalledTimes( 1 );
		expect( listbox.hidden ).toBe( true );

		input.value = 'xx';
		input.dispatchEvent( new Event( 'focus' ) );
		expect( listbox.hidden ).toBe( true );
		expect( global.fetch ).toHaveBeenCalledTimes( callsBeforeShort );
	} );

	it( 'prevents blur on dropdown mousedown, cancels pending debounce on blur, and ignores stale responses', async () => {
		let resolveFirst;
		let resolveSecond;
		global.fetch
			.mockReturnValueOnce(
				new Promise( ( resolve ) => {
					resolveFirst = resolve;
				} )
			)
			.mockReturnValueOnce(
				new Promise( ( resolve ) => {
					resolveSecond = resolve;
				} )
			);

		mountEditScreen();
		const input = document.getElementById( 'pwredir-target-url' );
		const listbox = document.querySelector( '[role="listbox"]' );

		// Blur before debounce fires cancels the pending search.
		typeTerm( input, 'Pending', 100 );
		input.dispatchEvent( new Event( 'blur' ) );
		jest.advanceTimersByTime( 300 );
		expect( global.fetch ).not.toHaveBeenCalled();
		expect( listbox.hidden ).toBe( true );

		// Newer request wins even when an older aborted request resolves later.
		typeTerm( input, 'First', 300 );
		typeTerm( input, 'Second', 300 );
		resolveSecond(
			okResponse( [
				{ title: 'Fresh', url: '/fresh/', post_type_label: 'Page' },
			] )
		);
		await flushPromises();
		expect( listbox.textContent ).toContain( 'Fresh' );

		resolveFirst(
			okResponse( [
				{ title: 'Stale', url: '/stale/', post_type_label: 'Page' },
			] )
		);
		await flushPromises();
		expect( listbox.hidden ).toBe( false );
		expect( listbox.textContent ).toContain( 'Fresh' );
		expect( listbox.textContent ).not.toContain( 'Stale' );

		// Mousedown on the dropdown container itself prevents input blur without selecting.
		const containerDown = new window.MouseEvent( 'mousedown', {
			bubbles: true,
			cancelable: true,
		} );
		listbox.dispatchEvent( containerDown );
		expect( containerDown.defaultPrevented ).toBe( true );
		expect( input.value ).toBe( 'Second' );
		expect( listbox.hidden ).toBe( false );
	} );

	it( 'syncs HTTP status descriptions and simplifies post status options for Review posts', () => {
		mountEditScreen(
			'<select id="pwredir-http-code"><option value="301" data-description="desc-301" selected>301</option><option value="308" data-description="desc-308">308</option></select>' +
				'<p id="pwredir-http-code-description">desc-301</p>' +
				'<input id="hidden_post_status" type="hidden" value="pwredir_review" />' +
				'<span id="post-status-display">Draft</span>' +
				'<select id="post_status"><option value="publish">Published</option><option value="pending">Pending</option><option value="draft" selected>Draft</option></select>' +
				'<a class="edit-visibility">Edit</a>'
		);

		const codeSelect = document.getElementById( 'pwredir-http-code' );
		codeSelect.value = '308';
		codeSelect.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect(
			document.getElementById( 'pwredir-http-code-description' )
				.textContent
		).toBe( 'desc-308' );

		const statusSelect = document.getElementById( 'post_status' );
		expect(
			statusSelect.querySelector( 'option[value="pending"]' )
		).toBeNull();
		expect( statusSelect.value ).toBe( 'pwredir_review' );
		expect(
			document.getElementById( 'post-status-display' ).textContent
		).toBe( 'Needs Review' );
		expect(
			document.querySelector( '.edit-visibility' ).style.display
		).toBe( 'none' );
	} );
} );
