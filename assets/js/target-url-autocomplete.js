/**
 * Redirect edit-screen behavior: target URL autocomplete, HTTP status
 * description sync, and simplified post status options.
 *
 * @package
 */
( () => {
	'use strict';

	let input = null;
	let dropdown = null;
	let liveRegion = null;
	let debounceId = 0;
	let activeIndex = -1;
	let items = [];
	let controller = null;

	const getConfig = () => window.pwredirAutocomplete || {};
	const el = ( tag, className, text = '' ) => {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	};

	const abortPending = () => {
		controller?.abort();
		controller = null;
	};

	const announce = ( message ) => {
		if ( liveRegion ) {
			liveRegion.textContent = message;
		}
	};

	const show = () => {
		dropdown.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
	};

	const hide = () => {
		if ( ! dropdown || ! input ) {
			return;
		}
		dropdown.hidden = true;
		activeIndex = -1;
		input.setAttribute( 'aria-expanded', 'false' );
		input.removeAttribute( 'aria-activedescendant' );
	};

	const renderStatus = ( className, message ) => {
		const node = el( 'div', className, message );
		node.setAttribute( 'role', 'presentation' );
		dropdown.replaceChildren( node );
		announce( message );
		show();
	};

	const createItem = ( result, index ) => {
		const item = el( 'div', 'pwredir-autocomplete__item' );
		item.id = `pwredir-autocomplete-option-${ index }`;
		item.setAttribute( 'role', 'option' );
		item.setAttribute( 'aria-selected', 'false' );
		item.dataset.index = String( index );

		const info = el( 'div', 'pwredir-autocomplete__item-info' );
		info.append(
			el( 'span', 'pwredir-autocomplete__item-title', result.title ),
			el( 'span', 'pwredir-autocomplete__item-url', result.url )
		);
		item.append(
			info,
			el(
				'span',
				'pwredir-autocomplete__item-type',
				result.post_type_label
			)
		);
		return item;
	};

	const renderResults = ( results ) => {
		items = results;
		activeIndex = -1;

		if ( ! results.length ) {
			renderStatus(
				'pwredir-autocomplete__empty',
				getConfig().i18n?.noResults || 'No pages or posts found.'
			);
			return;
		}

		dropdown.replaceChildren( ...results.map( createItem ) );
		announce( '' );
		show();
	};

	const selectItem = ( index ) => {
		const selected = items[ index ];
		if ( ! selected ) {
			return;
		}
		input.value = selected.url;
		input.focus();
		hide();
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	};

	const setActive = ( index ) => {
		const nodes = dropdown.querySelectorAll(
			'.pwredir-autocomplete__item'
		);
		if ( ! nodes.length ) {
			return;
		}

		const next = ( index + nodes.length ) % nodes.length;
		nodes.forEach( ( node, i ) => {
			const isActive = i === next;
			node.classList.toggle(
				'pwredir-autocomplete__item--active',
				isActive
			);
			node.setAttribute( 'aria-selected', String( isActive ) );
		} );
		nodes[ next ].scrollIntoView( { block: 'nearest' } );
		input.setAttribute( 'aria-activedescendant', nodes[ next ].id );
		activeIndex = next;
	};

	const search = async ( term ) => {
		const config = getConfig();
		abortPending();
		const requestController = new AbortController();
		controller = requestController;
		renderStatus(
			'pwredir-autocomplete__loading',
			config.i18n?.loading || 'Searching\u2026'
		);

		try {
			const response = await fetch(
				`${ config.restUrl }post-search?q=${ encodeURIComponent( term ) }&per_page=10`,
				{
					headers: { 'X-WP-Nonce': config.nonce },
					signal: requestController.signal,
				}
			);
			if ( controller !== requestController ) {
				return;
			}
			if ( ! response.ok ) {
				throw new Error( 'Request failed' );
			}
			const results = await response.json();
			if ( controller !== requestController ) {
				return;
			}
			controller = null;
			renderResults( Array.isArray( results ) ? results : [] );
		} catch ( error ) {
			if ( controller !== requestController ) {
				return;
			}
			controller = null;
			if ( 'AbortError' !== error.name ) {
				hide();
			}
		}
	};

	const onInput = () => {
		const term = input.value.trim();
		clearTimeout( debounceId );
		if ( term.length < 2 ) {
			abortPending();
			items = [];
			hide();
			return;
		}
		debounceId = setTimeout( () => search( term ), 300 );
	};

	const onKeydown = ( event ) => {
		if ( dropdown.hidden || ! items.length ) {
			return;
		}

		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			setActive( activeIndex + ( 'ArrowDown' === event.key ? 1 : -1 ) );
		} else if ( 'Enter' === event.key && activeIndex >= 0 ) {
			event.preventDefault();
			selectItem( activeIndex );
		} else if ( 'Escape' === event.key ) {
			event.preventDefault();
			hide();
		}
	};

	const initEditControls = () => {
		const codeSelect = document.getElementById( 'pwredir-http-code' );
		const codeDesc = document.getElementById(
			'pwredir-http-code-description'
		);
		codeSelect?.addEventListener( 'change', () => {
			if ( codeDesc ) {
				codeDesc.textContent =
					codeSelect.selectedOptions[ 0 ]?.dataset.description || '';
			}
		} );

		const { reviewStatus, reviewLabel } = getConfig();
		const statusSelect = document.getElementById( 'post_status' );
		if ( statusSelect && reviewStatus ) {
			statusSelect.querySelector( 'option[value="pending"]' )?.remove();
			const label = reviewLabel || reviewStatus;
			let option = statusSelect.querySelector(
				`option[value="${ reviewStatus }"]`
			);
			if ( ! option ) {
				option = el( 'option', '', label );
				option.value = reviewStatus;
				statusSelect.append( option );
			}

			const hidden = document.getElementById( 'hidden_post_status' );
			const isReview =
				( hidden ? hidden.value : statusSelect.value ) === reviewStatus;
			if ( isReview ) {
				option.selected = true;
				statusSelect.value = reviewStatus;
				const display = document.getElementById(
					'post-status-display'
				);
				if ( display ) {
					display.textContent = label;
				}
			}
		}

		const visibility = document.querySelector( '.edit-visibility' );
		if ( visibility ) {
			visibility.style.display = 'none';
		}
	};

	const init = () => {
		clearTimeout( debounceId );
		abortPending();
		items = [];
		activeIndex = -1;
		initEditControls();

		input = document.getElementById( 'pwredir-target-url' );
		if ( ! input ) {
			dropdown = null;
			liveRegion = null;
			return;
		}

		dropdown = el( 'div', 'pwredir-autocomplete' );
		dropdown.id = 'pwredir-autocomplete-listbox';
		dropdown.setAttribute( 'role', 'listbox' );
		dropdown.setAttribute(
			'aria-label',
			getConfig().i18n?.listboxLabel || 'Target URL suggestions'
		);
		dropdown.hidden = true;

		liveRegion = el( 'div', 'screen-reader-text' );
		liveRegion.setAttribute( 'role', 'status' );
		liveRegion.setAttribute( 'aria-live', 'polite' );
		liveRegion.setAttribute( 'aria-atomic', 'true' );

		input.after( dropdown, liveRegion );
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-controls', dropdown.id );
		input.setAttribute( 'aria-expanded', 'false' );

		dropdown.addEventListener( 'mousedown', ( event ) => {
			event.preventDefault();
			const option = event.target.closest(
				'.pwredir-autocomplete__item'
			);
			if ( option ) {
				selectItem( Number( option.dataset.index ) );
			}
		} );

		input.addEventListener( 'input', onInput );
		input.addEventListener( 'keydown', onKeydown );
		input.addEventListener( 'blur', () => {
			clearTimeout( debounceId );
			abortPending();
			hide();
		} );
		input.addEventListener( 'focus', () => {
			if ( items.length > 0 && input.value.trim().length >= 2 ) {
				show();
			}
		} );
	};

	document.addEventListener( 'click', ( event ) => {
		if (
			dropdown &&
			input &&
			! dropdown.contains( event.target ) &&
			event.target !== input
		) {
			hide();
		}
	} );

	document.addEventListener( 'DOMContentLoaded', init );
} )();
