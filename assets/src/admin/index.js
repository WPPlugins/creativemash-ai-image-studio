/**
 * Styles for the PHP-rendered admin screens (Settings, Reports, Images, Styles), and the
 * scripts for Images (lightbox, grid), the Reports date range and Import on the Styles list.
 */
import domReady from '@wordpress/dom-ready';

import './admin.scss';
import initLightbox from './lightbox';
import initGallery, { initSelectMode } from './gallery';
import initDateRange from './dateRange';
import initStyleImport from './styleImport';

domReady( () => {
	document
		.querySelectorAll( '[data-cmais-lightbox-root]' )
		.forEach( initLightbox );
	document.querySelectorAll( '[data-cmais-gallery]' ).forEach( ( list ) => {
		initGallery( list );
		initSelectMode( list );
	} );
	document
		.querySelectorAll( '[data-cmais-style-import]' )
		.forEach( initStyleImport );
	initDateRange();
} );
