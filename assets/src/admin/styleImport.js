/**
 * Styles list: an "Import" button beside "Add Style". It opens the file picker for the hidden
 * upload form (StyleTransfer::import_button) and sends the ZIP as soon as one is picked.
 */
import { __ } from '@wordpress/i18n';

export default function initStyleImport( form ) {
	const addNew = document.querySelector( '.wrap .page-title-action' );
	const input = form.querySelector( 'input[type="file"]' );
	if ( ! addNew || ! input ) {
		return;
	}
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'page-title-action';
	button.textContent = __( 'Import', 'creativemash-ai-image-studio' );
	addNew.after( button );

	button.addEventListener( 'click', () => input.click() );
	input.addEventListener( 'change', () => {
		if ( input.files.length ) {
			button.disabled = true;
			button.textContent = __(
				'Importing…',
				'creativemash-ai-image-studio'
			);
			form.submit();
		}
	} );
}
