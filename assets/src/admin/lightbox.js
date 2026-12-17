/**
 * Images page: open any image full screen, with its details, and move between images with the
 * arrows or the keyboard (← → to move, Esc to close). At either end of a page it carries on to
 * the next or previous page. Without JavaScript the thumbnails link to the full image.
 */
import { __, sprintf } from '@wordpress/i18n';

import { copyText } from '../shared/copyText';
import { el, isTyping } from '../shared/dom';

const TICK =
	'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 13L9 17L19 7"/></svg>';

/** Copy buttons beside the prompt: a tick for a moment once copied. */
document.addEventListener( 'click', async ( e ) => {
	const button = e.target.closest?.( '[data-cmais-copy-text]' );
	if ( ! button ) {
		return;
	}
	const text = button
		.closest( '.cmais-viewer__prompt' )
		.querySelector( '.cmais-viewer__text' ).textContent;
	if ( ! ( await copyText( text, button ) ) || button.dataset.copied ) {
		return;
	}
	const icon = button.innerHTML;
	const label = button.getAttribute( 'aria-label' );
	button.dataset.copied = '1';
	button.innerHTML = TICK;
	button.setAttribute(
		'aria-label',
		__( 'Copied', 'creativemash-ai-image-studio' )
	);
	setTimeout( () => {
		button.innerHTML = icon;
		button.setAttribute( 'aria-label', label );
		delete button.dataset.copied;
	}, 2000 );
} );

/** Delete forms ask once before sending. */
document.addEventListener( 'submit', ( e ) => {
	const form = e.target.closest?.( 'form[data-cmais-confirm]' );
	if ( ! form ) {
		return;
	}
	// Several images (list or grid): only when Delete is chosen and something is ticked.
	const bulk = form.querySelector( '[name="bulk"]' );
	if (
		bulk &&
		( bulk.value !== 'delete' ||
			! form.querySelector( 'input[name="ids[]"]:checked' ) )
	) {
		e.preventDefault();
		return;
	}
	// eslint-disable-next-line no-alert
	if ( ! window.confirm( form.dataset.cmaisConfirm ) ) {
		e.preventDefault();
	}
} );

/** "Select all" in the list. */
document.addEventListener( 'change', ( e ) => {
	if ( e.target.matches?.( '[data-cmais-check-all]' ) ) {
		e.target
			.closest( 'form' )
			.querySelectorAll( 'input[name="ids[]"]' )
			.forEach( ( box ) => {
				box.checked = e.target.checked;
			} );
	}
} );

export default function initLightbox( root ) {
	const items = [ ...root.querySelectorAll( 'template[data-cmais-item]' ) ];
	if ( ! items.length ) {
		return;
	}
	const offset = Number( root.dataset.offset || 0 );
	const total = Number( root.dataset.total || items.length );
	const prevPage = root.dataset.prevPage || '';
	const nextPage = root.dataset.nextPage || '';

	const img = el( 'img', { className: 'cmais-viewer__img', alt: '' } );
	// Shown instead when there's no picture: never made, or its copy is gone.
	const empty = el( 'p', { className: 'cmais-viewer__empty', hidden: true } );
	const details = el( 'div', { className: 'cmais-viewer__details' } );
	const position = el( 'p', { className: 'cmais-viewer__position' } );
	position.setAttribute( 'aria-live', 'polite' );
	const button = ( className, label, text ) => {
		const b = el( 'button', { type: 'button', className } );
		b.setAttribute( 'aria-label', label );
		b.innerHTML = text;
		return b;
	};
	const close = button(
		'cmais-viewer__close',
		__( 'Close', 'creativemash-ai-image-studio' ),
		'&times;'
	);
	const prev = button(
		'cmais-viewer__arrow cmais-viewer__arrow--prev',
		__( 'Previous image', 'creativemash-ai-image-studio' ),
		'&#8249;'
	);
	const next = button(
		'cmais-viewer__arrow cmais-viewer__arrow--next',
		__( 'Next image', 'creativemash-ai-image-studio' ),
		'&#8250;'
	);
	const stage = el( 'div', { className: 'cmais-viewer__stage' }, [
		img,
		empty,
		prev,
		next,
		close,
	] );
	const side = el( 'div', { className: 'cmais-viewer__side' }, [
		position,
		details,
	] );
	const box = el( 'div', { className: 'cmais-viewer', hidden: true }, [
		stage,
		side,
	] );
	box.setAttribute( 'role', 'dialog' );
	box.setAttribute( 'aria-modal', 'true' );
	box.setAttribute(
		'aria-label',
		__( 'Image', 'creativemash-ai-image-studio' )
	);
	document.body.append( box );

	let index = -1;
	let opener = null;

	const show = ( to ) => {
		if ( to < 0 ) {
			if ( prevPage ) {
				window.location.href = prevPage;
			}
			return;
		}
		if ( to >= items.length ) {
			if ( nextPage ) {
				window.location.href = nextPage;
			}
			return;
		}
		index = to;
		const item = items[ index ];
		img.src = item.dataset.src || '';
		img.alt = item.dataset.alt || '';
		img.hidden = ! item.dataset.src;
		empty.hidden = !! item.dataset.src;
		empty.textContent = item.dataset.empty || '';
		details.textContent = '';
		details.append( item.content.cloneNode( true ) );
		position.textContent = sprintf(
			/* translators: 1: position, 2: total */
			__( '%1$d of %2$d', 'creativemash-ai-image-studio' ),
			offset + index + 1,
			total
		);
		prev.disabled = index === 0 && ! prevPage;
		next.disabled = index === items.length - 1 && ! nextPage;
	};

	const open = ( to, from ) => {
		opener = from || root.ownerDocument.activeElement;
		box.hidden = false;
		document.body.classList.add( 'cmais-viewer-open' );
		show( to );
		close.focus();
	};

	const shut = () => {
		box.hidden = true;
		document.body.classList.remove( 'cmais-viewer-open' );
		opener?.focus?.();
	};

	root.addEventListener( 'click', ( e ) => {
		const link = e.target.closest( '[data-cmais-open]' );
		if ( ! link ) {
			return;
		}
		e.preventDefault();
		// Grid in "Select" mode: a click ticks the image instead of opening it.
		if ( link.closest( '.cmais-gallery.is-selecting' ) ) {
			const tick = link.parentElement.querySelector(
				'.cmais-gallery__check'
			);
			tick.checked = ! tick.checked;
			tick.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			return;
		}
		open( Number( link.dataset.cmaisOpen ), link );
	} );
	close.addEventListener( 'click', shut );
	prev.addEventListener( 'click', () => show( index - 1 ) );
	next.addEventListener( 'click', () => show( index + 1 ) );
	// A click on the dark area around the image closes it.
	stage.addEventListener( 'click', ( e ) => {
		if ( e.target === stage ) {
			shut();
		}
	} );

	document.addEventListener( 'keydown', ( e ) => {
		if (
			box.hidden ||
			e.altKey ||
			e.ctrlKey ||
			e.metaKey ||
			isTyping( e.target )
		) {
			return;
		}
		if ( 'Escape' === e.key ) {
			e.preventDefault();
			shut();
		} else if ( 'ArrowLeft' === e.key || 'ArrowRight' === e.key ) {
			e.preventDefault();
			show( index + ( 'ArrowRight' === e.key ? 1 : -1 ) );
		} else if ( 'Tab' === e.key ) {
			// Keep focus inside the lightbox.
			const focusable = [
				...box.querySelectorAll( 'button:not([disabled]), a[href]' ),
			];
			const first = focusable[ 0 ];
			const last = focusable[ focusable.length - 1 ];
			const active = box.ownerDocument.activeElement;
			if ( e.shiftKey && active === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && active === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	} );

	// Arriving from the next or previous page: open on the first or last image.
	const url = new URL( window.location.href );
	const start = url.searchParams.get( 'open' );
	if ( start ) {
		url.searchParams.delete( 'open' );
		window.history.replaceState( null, '', url );
		open( 'last' === start ? items.length - 1 : 0, null );
	}
}
