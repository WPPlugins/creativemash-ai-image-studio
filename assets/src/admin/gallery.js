/**
 * Images page, grid view: arrow keys move between images; Enter opens one in the lightbox.
 */
import { isTyping } from '../shared/dom';

export default function initGallery( list ) {
	const links = () => [ ...list.querySelectorAll( '.cmais-gallery__image' ) ];
	const columns = () =>
		list.ownerDocument.defaultView
			.getComputedStyle( list )
			.gridTemplateColumns.split( ' ' ).length || 1;
	const steps = {
		ArrowLeft: -1,
		ArrowRight: 1,
		ArrowUp: () => -columns(),
		ArrowDown: () => columns(),
	};

	document.addEventListener( 'keydown', ( e ) => {
		if (
			document.body.classList.contains( 'cmais-viewer-open' ) ||
			e.altKey ||
			e.ctrlKey ||
			e.metaKey ||
			isTyping( e.target ) ||
			! ( e.key in steps || 'Home' === e.key || 'End' === e.key )
		) {
			return;
		}
		const all = links();
		const active = list.ownerDocument.activeElement;
		const at = all.indexOf( active );
		// Nothing chosen yet: start at the first image.
		if ( at < 0 ) {
			if ( active === list.ownerDocument.body || ! active ) {
				e.preventDefault();
				all[ 0 ]?.focus();
			}
			return;
		}
		e.preventDefault();
		let to = at;
		if ( 'Home' === e.key ) {
			to = 0;
		} else if ( 'End' === e.key ) {
			to = all.length - 1;
		} else {
			const step = steps[ e.key ];
			to = at + ( typeof step === 'function' ? step() : step );
		}
		all[ Math.max( 0, Math.min( all.length - 1, to ) ) ].focus();
	} );
}

/** Grid "Select" mode: tick images, then "Delete selected". Esc leaves the mode. */
export function initSelectMode( list ) {
	const form = list.closest( 'form' );
	const bar = form?.querySelector( '[data-cmais-select-bar]' );
	if ( ! bar ) {
		return;
	}
	const toggle = bar.querySelector( '[data-cmais-select-mode]' );
	const remove = bar.querySelector( '[data-cmais-delete-selected]' );
	const count = bar.querySelector( '[data-cmais-selected-count]' );
	const labels = { off: toggle.textContent, on: toggle.dataset.cancel };
	const boxes = () => [ ...list.querySelectorAll( '.cmais-gallery__check' ) ];

	const refresh = () => {
		const ticked = boxes().filter( ( b ) => b.checked );
		boxes().forEach( ( b ) =>
			b
				.closest( '.cmais-gallery__item' )
				.classList.toggle( 'is-selected', b.checked )
		);
		remove.disabled = ! ticked.length;
		count.textContent = count.dataset.template.replace(
			'%d',
			ticked.length
		);
	};
	const setMode = ( on ) => {
		list.classList.toggle( 'is-selecting', on );
		toggle.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		toggle.textContent = on ? labels.on : labels.off;
		remove.hidden = ! on;
		count.hidden = ! on;
		if ( ! on ) {
			boxes().forEach( ( b ) => ( b.checked = false ) );
		}
		refresh();
	};

	toggle.addEventListener( 'click', () =>
		setMode( ! list.classList.contains( 'is-selecting' ) )
	);
	list.addEventListener( 'change', refresh );
	document.addEventListener( 'keydown', ( e ) => {
		if (
			'Escape' === e.key &&
			list.classList.contains( 'is-selecting' ) &&
			! document.body.classList.contains( 'cmais-viewer-open' )
		) {
			setMode( false );
		}
	} );
}
