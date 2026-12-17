/**
 * Show/hide buttons: [data-cmais-toggle] shows or hides the element named by its aria-controls,
 * e.g. "Change prices" in the model table or the ⓘ beside "Get your API key". A button with
 * data-label-open / data-label-closed changes its text to match (e.g. "Manage" / "Cancel").
 */
export function initToggles() {
	document.addEventListener( 'click', ( e ) => {
		const toggle = e.target.closest( '[data-cmais-toggle]' );
		const panel =
			toggle &&
			document.getElementById( toggle.getAttribute( 'aria-controls' ) );
		if ( ! panel ) {
			return;
		}
		const open = toggle.getAttribute( 'aria-expanded' ) !== 'true';
		toggle.setAttribute( 'aria-expanded', String( open ) );
		panel.hidden = ! open;
		const label = open
			? toggle.dataset.labelOpen
			: toggle.dataset.labelClosed;
		if ( label ) {
			toggle.textContent = label;
		}
		if ( open ) {
			panel.querySelector( 'input:not([readonly])' )?.focus();
		}
	} );
}
