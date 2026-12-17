import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { copyText } from './copyText';
import { check, copy } from './icons';

/**
 * A small copy icon for the corner of a text box; it shows a tick for a moment once copied.
 *
 * @param {Object}          props
 * @param {string|Function} props.text      The text, or a function returning it at click time.
 * @param {string}          props.className Extra class for placement.
 */
export default function CopyButton( { text, className = '' } ) {
	const [ copied, setCopied ] = useState( false );
	const timer = useRef( null );
	useEffect( () => () => clearTimeout( timer.current ), [] );

	const onClick = async ( e ) => {
		const value = typeof text === 'function' ? text() : text || '';
		if ( await copyText( value, e.currentTarget ) ) {
			setCopied( true );
			clearTimeout( timer.current );
			timer.current = setTimeout( () => setCopied( false ), 2000 );
		}
	};

	return (
		<Button
			className={ `cmais-copy ${ className }` }
			icon={ copied ? check : copy }
			iconSize={ 16 }
			label={
				copied
					? __( 'Copied', 'creativemash-ai-image-studio' )
					: __( 'Copy', 'creativemash-ai-image-studio' )
			}
			onClick={ onClick }
		/>
	);
}
