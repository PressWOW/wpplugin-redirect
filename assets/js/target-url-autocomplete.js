/**
 * Target URL autocomplete dropdown.
 *
 * Provides search-as-you-type for the redirect target URL field,
 * querying published posts/pages via the REST API.
 *
 * @package
 */
( function () {
	'use strict';

	const config = window.pwredirAutocomplete || {};
	let input = null;
	let dropdown = null;
	let debounceId = 0;
	let activeIndex = -1;
	let items = [];
	let controller = null;

	function init() {
		input = document.getElementById( 'pwredir-target-url' );

		if ( ! input ) {
			return;
		}

		dropdown = document.createElement( 'div' );
		dropdown.id = 'pwredir-autocomplete-listbox';
		dropdown.className = 'pwredir-autocomplete';
		dropdown.setAttribute( 'role', 'listbox' );
		dropdown.hidden = true;
		input.parentNode.insertBefore( dropdown, input.nextSibling );

		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-controls', dropdown.id );
		input.setAttribute( 'aria-expanded', 'false' );

		input.addEventListener( 'input', onInput );
		input.addEventListener( 'keydown', onKeydown );
		input.addEventListener( 'focus', onFocus );
		document.addEventListener( 'click', onOutsideClick );
	}

	function onInput() {
		const term = input.value.trim();

		clearTimeout( debounceId );

		if ( term.length < 2 ) {
			hide();
			return;
		}

		debounceId = setTimeout( function () {
			search( term );
		}, 300 );
	}

	function onFocus() {
		if ( items.length > 0 && input.value.trim().length >= 2 ) {
			show();
		}
	}

	function search( term ) {
		if ( controller ) {
			controller.abort();
		}

		controller = new AbortController();

		showLoading();

		fetch(
			config.restUrl +
				'post-search?q=' +
				encodeURIComponent( term ) +
				'&per_page=10',
			{
				headers: { 'X-WP-Nonce': config.nonce },
				signal: controller.signal,
			}
		)
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'Request failed' );
				}

				return response.json();
			} )
			.then( function ( results ) {
				controller = null;
				renderResults( Array.isArray( results ) ? results : [] );
			} )
			.catch( function ( error ) {
				if ( 'AbortError' !== error.name ) {
					controller = null;
					hide();
				}
			} );
	}

	function showLoading() {
		clearDropdown();

		const el = document.createElement( 'div' );
		el.className = 'pwredir-autocomplete__loading';
		el.textContent = config.i18n?.loading || 'Searching\u2026';
		dropdown.appendChild( el );

		show();
	}

	function renderResults( results ) {
		items = results;
		activeIndex = -1;

		clearDropdown();

		if ( ! results.length ) {
			const empty = document.createElement( 'div' );
			empty.className = 'pwredir-autocomplete__empty';
			empty.textContent =
				config.i18n?.noResults || 'No pages or posts found.';
			dropdown.appendChild( empty );
			show();
			return;
		}

		for ( let i = 0; i < results.length; i++ ) {
			dropdown.appendChild( createItem( results[ i ], i ) );
		}

		show();
	}

	function createItem( result, index ) {
		const item = document.createElement( 'div' );
		item.id = 'pwredir-autocomplete-option-' + index;
		item.className = 'pwredir-autocomplete__item';
		item.setAttribute( 'role', 'option' );
		item.setAttribute( 'aria-selected', 'false' );
		item.setAttribute( 'data-index', String( index ) );

		const info = document.createElement( 'div' );
		info.className = 'pwredir-autocomplete__item-info';

		const title = document.createElement( 'span' );
		title.className = 'pwredir-autocomplete__item-title';
		title.textContent = result.title;

		const url = document.createElement( 'span' );
		url.className = 'pwredir-autocomplete__item-url';
		url.textContent = result.url;

		info.appendChild( title );
		info.appendChild( url );

		const type = document.createElement( 'span' );
		type.className = 'pwredir-autocomplete__item-type';
		type.textContent = result.post_type_label;

		item.appendChild( info );
		item.appendChild( type );

		item.addEventListener( 'mousedown', function ( event ) {
			event.preventDefault();
			selectItem( index );
		} );

		return item;
	}

	function selectItem( index ) {
		input.value = items[ index ].url;
		input.focus();
		hide();

		// Trigger change event so WordPress detects the modification.
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function onKeydown( event ) {
		if ( dropdown.hidden || ! items.length ) {
			return;
		}

		const key = event.key;

		if ( 'ArrowDown' === key ) {
			event.preventDefault();
			setActive( activeIndex + 1 );
		} else if ( 'ArrowUp' === key ) {
			event.preventDefault();
			setActive( activeIndex - 1 );
		} else if ( 'Enter' === key && activeIndex >= 0 ) {
			event.preventDefault();
			selectItem( activeIndex );
		} else if ( 'Escape' === key ) {
			event.preventDefault();
			hide();
		}
	}

	function setActive( index ) {
		const nodes = dropdown.querySelectorAll(
			'.pwredir-autocomplete__item'
		);

		if ( ! nodes.length ) {
			return;
		}

		// Wrap around.
		if ( index < 0 ) {
			index = nodes.length - 1;
		} else if ( index >= nodes.length ) {
			index = 0;
		}

		// Remove previous active.
		for ( let i = 0; i < nodes.length; i++ ) {
			nodes[ i ].classList.remove( 'pwredir-autocomplete__item--active' );
			nodes[ i ].setAttribute( 'aria-selected', 'false' );
		}

		nodes[ index ].classList.add( 'pwredir-autocomplete__item--active' );
		nodes[ index ].setAttribute( 'aria-selected', 'true' );
		nodes[ index ].scrollIntoView( { block: 'nearest' } );
		input.setAttribute( 'aria-activedescendant', nodes[ index ].id );
		activeIndex = index;
	}

	function onOutsideClick( event ) {
		if ( ! dropdown.contains( event.target ) && event.target !== input ) {
			hide();
		}
	}

	function clearDropdown() {
		while ( dropdown.firstChild ) {
			dropdown.removeChild( dropdown.firstChild );
		}
	}

	function show() {
		dropdown.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
	}

	function hide() {
		dropdown.hidden = true;
		activeIndex = -1;
		input.setAttribute( 'aria-expanded', 'false' );
		input.removeAttribute( 'aria-activedescendant' );
	}

	document.addEventListener( 'DOMContentLoaded', init );
} )();
