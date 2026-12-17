/**
 * Setup, step 1: pick a service, paste a key, Connect. A working key moves on to step 2.
 */
import { __ } from '@wordpress/i18n';

import { connectProvider, errorInfo } from '../shared/api';
import { showNotice } from '../shared/dom';
import { initToggles } from '../shared/toggle';

initToggles();

const message = ( panel, ok, text ) =>
	showNotice( panel.querySelector( '[data-cmais-setup-message]' ), ok, text );

document.addEventListener( 'change', ( e ) => {
	const radio = e.target.closest?.( '[data-cmais-setup-provider]' );
	if ( ! radio ) {
		return;
	}
	document
		.querySelectorAll( '[data-cmais-setup-panel]' )
		.forEach( ( panel ) => {
			panel.hidden = panel.dataset.cmaisSetupPanel !== radio.value;
		} );
	document
		.querySelector(
			`[data-cmais-setup-panel="${ radio.value }"] [data-cmais-setup-key]`
		)
		?.focus();
} );

async function connect( button ) {
	const panel = button.closest( '[data-cmais-setup-panel]' );
	const input = panel.querySelector( '[data-cmais-setup-key]' );
	const key = input.value.trim();
	if ( ! key ) {
		message(
			panel,
			false,
			__( 'Paste an API key first.', 'creativemash-ai-image-studio' )
		);
		input.focus();
		return;
	}
	const label = button.textContent;
	button.disabled = true;
	button.textContent = __( 'Checking…', 'creativemash-ai-image-studio' );
	try {
		await connectProvider( button.dataset.cmaisSetupConnect, key );
		input.value = '';
		window.location.assign( window.cmaisConfig.next );
	} catch ( err ) {
		message( panel, false, errorInfo( err ).message );
		button.disabled = false;
		button.textContent = label;
	}
}

document.addEventListener( 'click', ( e ) => {
	const button = e.target.closest( '[data-cmais-setup-connect]' );
	if ( button ) {
		e.preventDefault();
		connect( button );
	}
} );

document.addEventListener( 'keydown', ( e ) => {
	const input = e.target.closest?.( '[data-cmais-setup-key]' );
	if ( input && e.key === 'Enter' ) {
		e.preventDefault();
		input
			.closest( '[data-cmais-setup-panel]' )
			.querySelector( '[data-cmais-setup-connect]' )
			?.click();
	}
} );
