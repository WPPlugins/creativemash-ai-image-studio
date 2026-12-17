/**
 * Small helpers for the PHP-rendered admin screens (Settings, Setup, Styles, Images).
 */
import { __ } from '@wordpress/i18n';

/** Create an element with properties and children. */
export function el( tag, props = {}, children = [] ) {
	const node = Object.assign( document.createElement( tag ), props );
	node.append( ...children );
	return node;
}

/** Whether a key press is going into a form field rather than a page shortcut. */
export const isTyping = ( target ) =>
	!! target?.closest?.( 'input, select, textarea, [contenteditable]' );

/**
 * Fill and show a WordPress inline notice (`.notice.inline` with one child for the text).
 *
 * @param {HTMLElement} notice The notice element.
 * @param {boolean}     ok     Success or error.
 * @param {string}      text   The message.
 */
export function showNotice( notice, ok, text ) {
	if ( ! notice ) {
		return;
	}
	notice.className =
		'notice inline ' + ( ok ? 'notice-success' : 'notice-error' );
	notice.firstElementChild.textContent = text;
	notice.hidden = false;
}

/** Disable a button and show "Working…" while an async task runs. */
export async function withButton( button, task ) {
	const label = button.textContent;
	button.disabled = true;
	button.textContent = __( 'Working…', 'creativemash-ai-image-studio' );
	try {
		await task();
	} finally {
		button.disabled = false;
		button.textContent = label;
	}
}
