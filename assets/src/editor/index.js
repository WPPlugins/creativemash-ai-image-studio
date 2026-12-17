/**
 * Block editor: "AI Featured Image" document sidebar panel.
 *
 * Reads the current, unsaved editor state from the core editor store (never the DOM).
 */
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { select, useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import ExpandableGenerator from '../shared/ExpandableGenerator';
import { matchesRules } from '../shared/locationRules';
import '../shared/generator.scss';

function currentSource() {
	const editor = select( editorStore );
	return {
		post_id: editor.getCurrentPostId(),
		title: editor.getEditedPostAttribute( 'title' ) || '',
		excerpt: editor.getEditedPostAttribute( 'excerpt' ) || '',
		// Serialised blocks including edits that have not been saved yet.
		content: editor.getEditedPostContent() || '',
	};
}

const settings = window.cmaisConfig || {};

function AIFeaturedImagePanel() {
	const { editPost } = useDispatch( editorStore );

	// Live post context for location rules: type, template, parent and terms (incl. unsaved).
	const raw = useSelect( ( sel ) => {
		const e = sel( editorStore );
		const terms = {};
		Object.entries( settings.taxonomyRest || {} ).forEach(
			( [ tax, attr ] ) => {
				const value = e.getEditedPostAttribute( attr );
				if ( Array.isArray( value ) ) {
					terms[ tax ] = value;
				}
			}
		);
		return JSON.stringify( {
			id: e.getCurrentPostId(),
			post_type: e.getCurrentPostType(),
			page_template: e.getEditedPostAttribute( 'template' ) || '',
			parent: e.getEditedPostAttribute( 'parent' ) || 0,
			terms,
		} );
	}, [] );
	const context = useMemo( () => JSON.parse( raw ), [ raw ] );
	const postId = useSelect(
		( sel ) => sel( editorStore ).getCurrentPostId(),
		[]
	);

	const onAccepted = useCallback(
		( result ) => {
			if ( result.featured_set && result.attachment?.id ) {
				// Updates the Featured Image panel immediately, without a reload.
				editPost( { featured_media: result.attachment.id } );
			}
		},
		[ editPost ]
	);

	if ( ! matchesRules( settings.locationRules, context ) ) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="cmais-featured-image"
			title={ __( 'AI Featured Image', 'creativemash-ai-image-studio' ) }
			className="cmais-panel"
		>
			<ExpandableGenerator
				getSource={ currentSource }
				onAccepted={ onAccepted }
				postId={ postId }
				context={ context }
			/>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'cmais-featured-image', {
	render: AIFeaturedImagePanel,
	icon: null,
} );
