/**
 * Standalone AI Image Studio (no post context). Results sit beside the panel.
 */
import { createRoot } from '@wordpress/element';

import Generator from '../shared/Generator';
import '../shared/generator.scss';

const root = document.getElementById( 'cmais-studio-root' );
if ( root ) {
	// "Use again" from the Images page fills the form once; a reload starts fresh.
	const reuse = window.cmaisConfig?.reuse || null;
	if ( reuse ) {
		const url = new URL( window.location.href );
		url.searchParams.delete( 'reuse' );
		window.history.replaceState( null, '', url );
	}
	createRoot( root ).render( <Generator mode="studio" reuse={ reuse } /> );
}
