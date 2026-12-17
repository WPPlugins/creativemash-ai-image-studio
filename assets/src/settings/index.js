/**
 * Settings screen: provider connections (connect, test, refresh models), tabs, size presets
 * and the site scan, location rules and the AI label preview.
 */
import apiFetch from '@wordpress/api-fetch';
import domReady from '@wordpress/dom-ready';
import { __ } from '@wordpress/i18n';

import {
	connectProvider,
	errorInfo,
	refreshModels,
	testProvider,
} from '../shared/api';
import { el, showNotice, withButton } from '../shared/dom';
import { initRules } from '../shared/rulesBuilder';
import { initToggles } from '../shared/toggle';

function rowMessage( row, ok, message ) {
	// The visible message area in this row (connect box when it's open, else the controls area).
	const areas = [ ...row.querySelectorAll( '[data-cmais-message]' ) ].filter(
		( area ) => ! area.parentElement.closest( '[hidden]' )
	);
	// The connect box's area comes first in the row, so it wins while the box is open.
	showNotice( areas[ 0 ], ok, message );
}

function setPill( row, ok, text ) {
	const pill = row.querySelector( '[data-cmais-status]' );
	if ( pill ) {
		pill.className = 'cmais-pill cmais-pill--' + ok;
		pill.textContent = text;
	}
}

/** Reload on the connections tab with this provider's row open. */
function reloadOpen( provider ) {
	const url = new URL( window.location.href );
	url.searchParams.set( 'tab', 'connections' );
	url.searchParams.set( 'open', provider );
	url.searchParams.delete( 'updated' );
	window.location.assign( url );
}

const post = ( path, data ) =>
	apiFetch( { path: `/cmais/v1/providers/${ path }`, method: 'POST', data } );

document.addEventListener( 'click', async ( e ) => {
	const btn = e.target.closest(
		'[data-cmais-test], [data-cmais-refresh], [data-cmais-connect], [data-cmais-disconnect], [data-cmais-replace]'
	);
	if ( ! btn ) {
		return;
	}
	e.preventDefault();
	const row = btn.closest( '[data-cmais-provider-row]' );
	const provider = row.dataset.cmaisProviderRow;

	if ( btn.dataset.cmaisReplace !== undefined ) {
		const box = row.querySelector( '[data-cmais-connect-box]' );
		box.hidden = ! box.hidden;
		if ( ! box.hidden ) {
			box.querySelector( '[data-cmais-key-input]' ).focus();
		}
		return;
	}

	if ( btn.dataset.cmaisDisconnect !== undefined ) {
		if (
			// eslint-disable-next-line no-alert
			! window.confirm(
				__(
					'Remove this API key? This AI provider stops working until a new key is added.',
					'creativemash-ai-image-studio'
				)
			)
		) {
			return;
		}
		await withButton( btn, async () => {
			try {
				await post( 'disconnect', { provider } );
				reloadOpen( provider );
			} catch ( err ) {
				rowMessage( row, false, errorInfo( err ).message );
			}
		} );
		return;
	}

	if ( btn.dataset.cmaisConnect !== undefined ) {
		const input = row.querySelector( '[data-cmais-key-input]' );
		if ( ! input.value.trim() ) {
			rowMessage(
				row,
				false,
				__( 'Paste an API key first.', 'creativemash-ai-image-studio' )
			);
			input.focus();
			return;
		}
		await withButton( btn, async () => {
			rowMessage(
				row,
				true,
				__( 'Checking…', 'creativemash-ai-image-studio' )
			);
			try {
				await connectProvider( provider, input.value.trim() );
				input.value = '';
				reloadOpen( provider );
			} catch ( err ) {
				rowMessage( row, false, errorInfo( err ).message );
			}
		} );
		return;
	}

	await withButton( btn, async () => {
		try {
			if ( btn.dataset.cmaisTest !== undefined ) {
				const res = await testProvider( provider );
				setPill(
					row,
					res.ok ? 'ok' : 'error',
					res.ok
						? __( 'Connected', 'creativemash-ai-image-studio' )
						: __( 'Problem', 'creativemash-ai-image-studio' )
				);
				rowMessage( row, res.ok, res.message );
			} else {
				await refreshModels( provider );
				reloadOpen( provider );
			}
		} catch ( err ) {
			rowMessage( row, false, errorInfo( err ).message );
		}
	} );
} );

// Enter in a key box connects, rather than submitting the whole settings form.
document.addEventListener( 'keydown', ( e ) => {
	const input = e.target.closest?.( '[data-cmais-key-input]' );
	if ( input && e.key === 'Enter' ) {
		e.preventDefault();
		input
			.closest( '[data-cmais-provider-row]' )
			.querySelector( '[data-cmais-connect]' )
			?.click();
	}
} );

// On/off switch saves straight away.
document.addEventListener( 'change', async ( e ) => {
	const toggle = e.target.closest?.( '[data-cmais-enabled]' );
	if ( ! toggle ) {
		return;
	}
	const row = toggle.closest( '[data-cmais-provider-row]' );
	toggle.disabled = true;
	try {
		await post( 'enabled', {
			provider: toggle.dataset.cmaisEnabled,
			enabled: toggle.checked,
		} );
		setPill(
			row,
			toggle.checked ? 'ok' : 'off',
			toggle.checked
				? __( 'Connected', 'creativemash-ai-image-studio' )
				: __( 'Connected, turned off', 'creativemash-ai-image-studio' )
		);
		rowMessage(
			row,
			true,
			toggle.checked
				? __( 'Turned on.', 'creativemash-ai-image-studio' )
				: __( 'Turned off.', 'creativemash-ai-image-studio' )
		);
	} catch ( err ) {
		toggle.checked = ! toggle.checked;
		rowMessage( row, false, errorInfo( err ).message );
	} finally {
		toggle.disabled = false;
	}
} );

/** Size presets: built-in heights follow the shape; rows can be added and deleted. */
document.addEventListener( 'input', ( e ) => {
	const input = e.target.closest?.( '[data-cmais-preset-width]' );
	const row = input?.closest( '[data-ratio]' );
	if ( ! row ) {
		return;
	}
	const [ a, b ] = row
		.getAttribute( 'data-ratio' )
		.split( ':' )
		.map( Number );
	const width = parseInt( input.value, 10 ) || 0;
	row.querySelector( '[data-cmais-preset-height]' ).textContent = width
		? String( Math.round( ( width * b ) / a ) )
		: '—';
} );

let presetIndex = 1000;
document.addEventListener( 'click', ( e ) => {
	if ( e.target.closest( '[data-cmais-preset-delete]' ) ) {
		e.preventDefault();
		e.target.closest( '[data-cmais-preset]' ).remove();
		return;
	}
	if ( e.target.closest( '[data-cmais-preset-add]' ) ) {
		e.preventDefault();
		const template = document.querySelector(
			'[data-cmais-preset-template]'
		);
		const body = document.querySelector( '[data-cmais-presets-body]' );
		const html = template.innerHTML.replace(
			/__INDEX__/g,
			String( presetIndex++ )
		);
		body.insertAdjacentHTML( 'beforeend', html );
		body.lastElementChild.querySelector( 'input[type="text"]' )?.focus();
		return;
	}
	const restore = e.target.closest( '[data-cmais-preset-restore]' );
	if ( restore ) {
		e.preventDefault();
		if (
			// eslint-disable-next-line no-alert
			window.confirm(
				__(
					'Restore the default sizes? Your custom sizes are kept, and the page is saved.',
					'creativemash-ai-image-studio'
				)
			)
		) {
			const form = restore.closest( 'form' );
			form.querySelector( '[data-cmais-preset-restore-flag]' ).value =
				'1';
			window.cmaisSettingsClean?.();
			form.submit();
		}
	}
} );

/** Append a custom preset row (same as "Add size", pre-filled). */
function addPresetRow( name, width, height ) {
	const template = document.querySelector( '[data-cmais-preset-template]' );
	const body = document.querySelector( '[data-cmais-presets-body]' );
	body.insertAdjacentHTML(
		'beforeend',
		template.innerHTML.replace( /__INDEX__/g, String( presetIndex++ ) )
	);
	const row = body.lastElementChild;
	row.querySelector( 'input[type="text"]' ).value = name;
	const numbers = row.querySelectorAll( 'input[type="number"]' );
	numbers[ 0 ].value = String( width );
	numbers[ 1 ].value = String( height );
}

/** "Scan my site": suggest sizes from the theme and the featured images in use. */
document.addEventListener( 'click', async ( e ) => {
	const run = e.target.closest( '[data-cmais-scan-run]' );

	if ( run ) {
		e.preventDefault();
		const box = document.querySelector( '[data-cmais-scan-results]' );
		await withButton( run, async () => {
			try {
				const { suggestions } = await apiFetch( {
					path: '/cmais/v1/presets/scan',
					method: 'POST',
				} );
				box.textContent = '';
				box.hidden = false;
				const note = run.parentElement.querySelector( '.description' );
				if ( note ) {
					note.textContent = __(
						'Scanned just now.',
						'creativemash-ai-image-studio'
					);
				}
				if ( ! suggestions.length ) {
					box.append(
						el( 'p', {
							textContent: __(
								'No sizes found.',
								'creativemash-ai-image-studio'
							),
						} )
					);
					return;
				}
				const list = el( 'ul' );
				suggestions.forEach( ( s, i ) => {
					const box2 = el( 'input', {
						type: 'checkbox',
						id: `cmais-scan-${ i }`,
						checked: ! s.exists && s.source === 'featured',
						disabled: s.exists,
					} );
					box2.dataset.name = s.name;
					box2.dataset.width = s.width;
					box2.dataset.height = s.height;
					const label = el(
						'label',
						{ htmlFor: `cmais-scan-${ i }` },
						[
							el( 'strong', {
								textContent: `${ s.name } — ${ s.width }×${ s.height }`,
							} ),
							el( 'span', {
								className: 'description',
								textContent: ` ${ s.detail }${ s.exists ? ` · ${ __( 'already added', 'creativemash-ai-image-studio' ) }` : '' }`,
							} ),
						]
					);
					list.append( el( 'li', {}, [ box2, ' ', label ] ) );
				} );
				box.append(
					el( 'p', {
						textContent: __(
							'Choose sizes to add:',
							'creativemash-ai-image-studio'
						),
					} ),
					list,
					el( 'p', {}, [
						el( 'button', {
							type: 'button',
							className: 'button button-primary',
							textContent: __(
								'Add selected',
								'creativemash-ai-image-studio'
							),
						} ),
					] )
				);
				box.querySelector( '.button-primary' ).setAttribute(
					'data-cmais-scan-add',
					''
				);
			} catch ( err ) {
				box.hidden = false;
				box.textContent = errorInfo( err ).message;
			}
		} );
		return;
	}

	const add = e.target.closest( '[data-cmais-scan-add]' );
	if ( add ) {
		e.preventDefault();
		const box = document.querySelector( '[data-cmais-scan-results]' );
		const picked = [
			...box.querySelectorAll(
				'input[type="checkbox"]:checked:not(:disabled)'
			),
		];
		picked.forEach( ( c ) =>
			addPresetRow( c.dataset.name, c.dataset.width, c.dataset.height )
		);
		box.textContent = '';
		// WordPress core inline notice.
		box.append(
			el(
				'div',
				{
					className:
						'notice inline ' +
						( picked.length ? 'notice-success' : 'notice-warning' ),
				},
				[
					el( 'p', {
						textContent: picked.length
							? __(
									'Added. Click Save Changes to keep them.',
									'creativemash-ai-image-studio'
								)
							: __(
									'Nothing selected.',
									'creativemash-ai-image-studio'
								),
					} ),
				]
			)
		);
	}
} );

/** Arriving from the "Scan my site" notice (?scan=1): show the scan card and run it. */
function initAutoScan() {
	const url = new URL( window.location.href );
	const run = document.querySelector( '[data-cmais-scan-run]' );
	if ( url.searchParams.get( 'scan' ) !== '1' || ! run ) {
		return;
	}
	// Don't rescan on reload.
	url.searchParams.delete( 'scan' );
	window.history.replaceState( null, '', url );
	run.closest( '[data-cmais-scan]' ).scrollIntoView( { block: 'start' } );
	run.click();
}

initToggles();

/* ------------------------------------------------------------------
 * Tabs: one form, panels shown/hidden; the URL and the hidden field remember the tab.
 * ------------------------------------------------------------------ */
function initTabs() {
	const tabs = [ ...document.querySelectorAll( '[data-cmais-tab]' ) ];
	if ( ! tabs.length ) {
		return;
	}
	const field = document.querySelector( '[data-cmais-active-tab]' );
	const show = ( id, focus = false ) => {
		tabs.forEach( ( tab ) => {
			const on = tab.dataset.cmaisTab === id;
			tab.classList.toggle( 'nav-tab-active', on );
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			document.getElementById(
				`cmais-panel-${ tab.dataset.cmaisTab }`
			).hidden = ! on;
			if ( on && focus ) {
				tab.focus();
			}
		} );
		if ( field ) {
			field.value = id;
		}
		const url = new URL( window.location.href );
		url.searchParams.set( 'tab', id );
		url.searchParams.delete( 'updated' );
		window.history.replaceState( null, '', url );
	};

	document.addEventListener( 'click', ( e ) => {
		const link = e.target.closest(
			'[data-cmais-tab], [data-cmais-tab-link]'
		);
		if ( ! link ) {
			return;
		}
		e.preventDefault();
		show( link.dataset.cmaisTab || link.dataset.cmaisTabLink, true );
	} );

	// Arrow keys move between tabs (standard tablist behaviour).
	document
		.querySelector( '[data-cmais-tabs]' )
		.addEventListener( 'keydown', ( e ) => {
			const i = tabs.indexOf( e.target.ownerDocument.activeElement );
			if ( i < 0 ) {
				return;
			}
			let next = null;
			if ( e.key === 'ArrowRight' ) {
				next = tabs[ ( i + 1 ) % tabs.length ];
			} else if ( e.key === 'ArrowLeft' ) {
				next = tabs[ ( i - 1 + tabs.length ) % tabs.length ];
			} else if ( e.key === 'Home' ) {
				next = tabs[ 0 ];
			} else if ( e.key === 'End' ) {
				next = tabs[ tabs.length - 1 ];
			}
			if ( next ) {
				e.preventDefault();
				show( next.dataset.cmaisTab, true );
			}
		} );
}

/* Unsaved changes: show it in the save bar and warn before leaving. */
function initDirty() {
	const form = document.querySelector( '[data-cmais-settings-form]' );
	if ( ! form ) {
		return;
	}
	const flag = document.querySelector( '[data-cmais-dirty]' );
	let dirty = false;
	const mark = () => {
		dirty = true;
		if ( flag ) {
			flag.hidden = false;
		}
	};
	// Only real form fields count (provider buttons and switches save instantly).
	const markField = ( e ) => {
		if ( e.target.name ) {
			mark();
		}
	};
	form.addEventListener( 'input', markField );
	form.addEventListener( 'change', markField );
	// Adding/deleting preset or rule rows changes the form without an input event.
	form.addEventListener( 'click', ( e ) => {
		if (
			e.target.closest(
				'[data-cmais-preset-add], [data-cmais-preset-delete], .cmais-rules button, [data-cmais-scan-add]'
			)
		) {
			mark();
		}
	} );
	form.addEventListener( 'submit', () => {
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
	// The restore button submits programmatically.
	window.cmaisSettingsClean = () => {
		dirty = false;
	};
}

/** AI label: show the badge options only when it's on, and keep the preview in step. */
function initBadge() {
	const box = document.querySelector( '[data-cmais-badge]' );
	if ( ! box ) {
		return;
	}
	const on = box.querySelector( '[data-cmais-badge-on]' );
	const options = box.querySelector( '[data-cmais-badge-options]' );
	const preview = box.querySelector( '[data-cmais-badge-preview]' );
	const position = box.querySelector( '[data-cmais-badge-position]' );
	const size = box.querySelector( '[data-cmais-badge-size]' );
	const colour = box.querySelector( '[data-cmais-badge-colour]' );
	const apply = () => {
		options.hidden = ! on.checked;
		const [ v, h ] = position.value.split( '-' );
		preview.style.top = v === 'top' ? '2.5%' : '';
		preview.style.bottom = v === 'bottom' ? '2.5%' : '';
		preview.style.left = h === 'left' ? '2.5%' : '';
		preview.style.right = h === 'right' ? '2.5%' : '';
		preview.style.width = `${ size.selectedOptions[ 0 ].dataset.width }%`;
		preview.src = preview.dataset[ colour.value ];
	};
	box.addEventListener( 'change', apply );
	apply();
}

domReady( () => {
	initRules();
	initAutoScan();
	initTabs();
	initDirty();
	initBadge();
} );
