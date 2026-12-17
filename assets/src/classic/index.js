/**
 * Classic Editor: "Generate with AI" button in the Featured Image metabox opens the shared generator.
 *
 * Reads the live title, TinyMCE (or textarea) content and excerpt, so unsaved edits are used.
 */
import {
	createRoot,
	useState,
	useCallback,
	useEffect,
} from '@wordpress/element';
import { Button, Modal } from '@wordpress/components';
import domReady from '@wordpress/dom-ready';
import { __ } from '@wordpress/i18n';

import Generator from '../shared/Generator';
import { expand } from '../shared/icons';
import '../shared/generator.scss';

function editorContent() {
	const tiny = window.tinymce?.get?.( 'content' );
	// TinyMCE is active when the Visual tab is showing.
	if ( tiny && ! tiny.isHidden() ) {
		return tiny.getContent();
	}
	const textarea = document.getElementById( 'content' );
	return textarea ? textarea.value : '';
}

function currentSource() {
	return {
		post_id: Number( document.getElementById( 'post_ID' )?.value || 0 ),
		title: document.getElementById( 'title' )?.value || '',
		excerpt: document.getElementById( 'excerpt' )?.value || '',
		content: editorContent(),
	};
}

let openModal = () => {};

// Event delegation survives core re-rendering the metabox after a thumbnail change.
document.addEventListener( 'click', ( e ) => {
	if ( e.target.closest?.( '[data-cmais-classic-open]' ) ) {
		e.preventDefault();
		openModal();
	}
} );

function ClassicApp() {
	const [ open, setOpen ] = useState( false );
	// Bigger window, laid out like the Studio.
	const [ wide, setWide ] = useState( false );

	useEffect( () => {
		openModal = () => setOpen( true );
	}, [] );

	const onAccepted = useCallback( ( result ) => {
		if ( result.featured_set && result.attachment?.id ) {
			// Refresh the core metabox so the new image shows straight away.
			if ( window.wp?.media?.featuredImage ) {
				window.wp.media.featuredImage.set( result.attachment.id );
			}
			setOpen( false );
			setWide( false );
		}
	}, [] );

	if ( ! open ) {
		return null;
	}
	return (
		<Modal
			title={ __( 'AI Featured Image', 'creativemash-ai-image-studio' ) }
			onRequestClose={ () => {
				setOpen( false );
				setWide( false );
			} }
			className={ `cmais-classic-modal${ wide ? ' cmais-wide-modal' : '' }` }
			size={ wide ? 'fill' : 'medium' }
			headerActions={
				// Once bigger, × is enough: closing returns it to the normal size next time.
				! wide && (
					<Button
						icon={ expand }
						iconSize={ 18 }
						size="small"
						label={ __(
							'Bigger window',
							'creativemash-ai-image-studio'
						) }
						onClick={ () => setWide( true ) }
					/>
				)
			}
		>
			<Generator
				mode="post"
				getSource={ currentSource }
				onAccepted={ onAccepted }
				postId={ currentSource().post_id }
				wide={ wide }
			/>
		</Modal>
	);
}

function mount() {
	const host = document.createElement( 'div' );
	host.id = 'cmais-classic-root';
	document.body.appendChild( host );
	createRoot( host ).render( <ClassicApp /> );
}

domReady( mount );
