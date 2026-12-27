/**
 * PressWOW Redirect target URL autocomplete tests.
 *
 * @package
 */

const path = require( 'path' );

let autocompleteLoaded = false;
const originalAbortController = global.AbortController;
const originalFetch = global.fetch;

function loadAutocompleteScript() {
	if ( ! autocompleteLoaded ) {
		require(
			path.resolve(
				__dirname,
				'../../assets/js/target-url-autocomplete.js'
			)
		);
		autocompleteLoaded = true;
	}

	document.dispatchEvent(
		new Event( 'DOMContentLoaded', { bubbles: true } )
	);
}

function flushPromises() {
	return Promise.resolve().then( () => Promise.resolve() );
}

describe( 'target URL autocomplete', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		document.body.innerHTML = `
			<div class="pwredir-autocomplete-wrap">
				<input id="pwredir-target-url" type="text" value="" />
			</div>
		`;
		window.pwredirAutocomplete = {
			restUrl: '/wp-json/pwredir/v1/',
			nonce: 'rest-nonce',
			i18n: {
				loading: 'Searching...',
				noResults: 'No pages found.',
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

	it( 'searches the protected REST endpoint and selects a result by keyboard', async () => {
		global.fetch.mockResolvedValueOnce( {
			ok: true,
			json: () =>
				Promise.resolve( [
					{
						title: 'PressWOW Target Page',
						url: '/presswow-target-page/',
						post_type_label: 'Page',
					},
				] ),
		} );

		loadAutocompleteScript();

		const input = document.getElementById( 'pwredir-target-url' );
		const changed = jest.fn();
		input.addEventListener( 'change', changed );

		input.value = 'Target Page';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );

		jest.advanceTimersByTime( 299 );
		expect( global.fetch ).not.toHaveBeenCalled();

		jest.advanceTimersByTime( 1 );

		const listbox = document.querySelector( '.pwredir-autocomplete' );
		expect( listbox.hidden ).toBe( false );
		expect( listbox.textContent ).toContain( 'Searching...' );

		await flushPromises();

		expect( global.fetch ).toHaveBeenCalledWith(
			'/wp-json/pwredir/v1/post-search?q=Target%20Page&per_page=10',
			expect.objectContaining( {
				headers: { 'X-WP-Nonce': 'rest-nonce' },
			} )
		);
		expect( listbox.textContent ).toContain( 'PressWOW Target Page' );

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

		expect( input.value ).toBe( '/presswow-target-page/' );
		expect( changed ).toHaveBeenCalledTimes( 1 );
		expect( listbox.hidden ).toBe( true );
	} );

	it( 'does not query for short terms and hides the dropdown', async () => {
		global.fetch.mockResolvedValueOnce( {
			ok: true,
			json: () =>
				Promise.resolve( [
					{
						title: 'Old Result',
						url: '/old-result/',
						post_type_label: 'Page',
					},
				] ),
		} );

		loadAutocompleteScript();

		const input = document.getElementById( 'pwredir-target-url' );
		input.value = 'Old';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 300 );
		await flushPromises();

		const listbox = document.querySelector( '.pwredir-autocomplete' );
		expect( listbox.hidden ).toBe( false );

		input.value = 'x';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 300 );

		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		expect( listbox.hidden ).toBe( true );
	} );

	it( 'renders the configured empty-state text when no posts match', async () => {
		global.fetch.mockResolvedValueOnce( {
			ok: true,
			json: () => Promise.resolve( [] ),
		} );

		loadAutocompleteScript();

		const input = document.getElementById( 'pwredir-target-url' );
		input.value = 'Missing';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 300 );
		await flushPromises();

		const listbox = document.querySelector( '.pwredir-autocomplete' );
		expect( listbox.hidden ).toBe( false );
		expect( listbox.textContent ).toContain( 'No pages found.' );
	} );

	it( 'aborts an in-flight search before starting the next one', () => {
		const abort = jest.fn();

		global.AbortController = jest.fn( () => ( {
			abort,
			signal: {},
		} ) );
		window.AbortController = global.AbortController;
		global.fetch.mockReturnValue( new Promise( () => {} ) );

		loadAutocompleteScript();

		const input = document.getElementById( 'pwredir-target-url' );
		input.value = 'First';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 300 );

		input.value = 'Second';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 300 );

		expect( abort ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'hides the dropdown on non-OK HTTP responses and handles missing i18n with combobox ARIA attributes', async () => {
		delete window.pwredirAutocomplete.i18n;
		global.fetch.mockResolvedValueOnce( {
			ok: false,
			json: () => Promise.resolve( {} ),
		} );

		loadAutocompleteScript();

		const input = document.getElementById( 'pwredir-target-url' );
		expect( input.getAttribute( 'role' ) ).toBe( 'combobox' );
		expect( input.getAttribute( 'aria-autocomplete' ) ).toBe( 'list' );
		expect( input.getAttribute( 'aria-expanded' ) ).toBe( 'false' );

		input.value = 'Error';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 300 );

		const listbox = document.querySelector( '.pwredir-autocomplete' );
		expect( listbox.hidden ).toBe( false );
		expect( listbox.textContent ).toContain( 'Searching' );

		await flushPromises();

		expect( listbox.hidden ).toBe( true );
		expect( input.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
	} );

	it( 'prevents blur before selection on result mousedown', async () => {
		global.fetch.mockResolvedValueOnce( {
			ok: true,
			json: () =>
				Promise.resolve( [
					{
						title: 'Clickable Target Page',
						url: '/clickable-target-page/',
						post_type_label: 'Page',
					},
				] ),
		} );

		loadAutocompleteScript();

		const input = document.getElementById( 'pwredir-target-url' );
		input.value = 'Clickable';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 300 );
		await flushPromises();

		const option = document.querySelector( '.pwredir-autocomplete__item' );
		const mousedownEvent = new window.MouseEvent( 'mousedown', {
			bubbles: true,
			cancelable: true,
		} );
		const notCancelled = option.dispatchEvent( mousedownEvent );

		expect( notCancelled ).toBe( false );
		expect( mousedownEvent.defaultPrevented ).toBe( true );
		expect( input.value ).toBe( '/clickable-target-page/' );
		expect( document.querySelector( '.pwredir-autocomplete' ).hidden ).toBe(
			true
		);
	} );
} );
