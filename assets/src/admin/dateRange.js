/**
 * Reports and Images filters: the date fields show only when "Custom dates…" is picked.
 */
export default function initDateRange() {
	document.addEventListener( 'change', ( e ) => {
		if ( ! e.target.matches?.( '[data-cmais-range]' ) ) {
			return;
		}
		const custom = document.querySelector( '[data-cmais-custom-range]' );
		if ( custom ) {
			custom.hidden = e.target.value !== 'custom';
		}
	} );
}
