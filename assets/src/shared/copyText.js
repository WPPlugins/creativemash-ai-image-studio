/**
 * Copy text: the browser's clipboard if it allows it, else the older copy command (which works
 * where clipboard access is blocked, e.g. inside some frames).
 *
 * @param {string}      text   What to copy.
 * @param {HTMLElement} button The button clicked, for its document.
 * @return {Promise<boolean>} Whether it was copied.
 */
export async function copyText( text, button ) {
	const doc = button.ownerDocument;
	try {
		await doc.defaultView.navigator.clipboard.writeText( text );
		return true;
	} catch {
		const field = doc.createElement( 'textarea' );
		field.value = text;
		field.setAttribute( 'readonly', '' );
		field.style.position = 'fixed';
		field.style.left = '-9999px';
		doc.body.appendChild( field );
		field.select();
		let done = false;
		try {
			done = doc.execCommand( 'copy' );
		} catch {
			done = false;
		}
		field.remove();
		button.focus();
		return done;
	}
}
