import { __ } from '@wordpress/i18n';

/**
 * What a reference image is for (mirrors StyleProfile::ROLES). "style" copies the look,
 * "style_guide" is a sheet of rules; the rest are things to put in the picture.
 *
 * @return {Array<[string, string]>} [ role, label ] pairs, in menu order.
 */
export const roleOptions = () => [
	[ 'style', __( 'Style', 'creativemash-ai-image-studio' ) ],
	[ 'style_guide', __( 'Style guide', 'creativemash-ai-image-studio' ) ],
	[ 'character', __( 'Character', 'creativemash-ai-image-studio' ) ],
	[ 'logo', __( 'Logo', 'creativemash-ai-image-studio' ) ],
	[ 'include', __( 'Object', 'creativemash-ai-image-studio' ) ],
];

export const roleLabel = ( role ) =>
	Object.fromEntries( roleOptions() )[ role ] || role;

/** The Media Library window for picking reference images. */
export const imagePicker = () =>
	window.wp.media( {
		title: __( 'Upload or choose images', 'creativemash-ai-image-studio' ),
		button: { text: __( 'Add', 'creativemash-ai-image-studio' ) },
		library: { type: 'image' },
		multiple: 'add',
	} );
