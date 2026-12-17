import { useEffect, useRef, useState } from '@wordpress/element';

import { dictate } from './voice';

/**
 * Speech to text for a text box (Settings > Features > Voice input). Spoken words are added
 * after the text already there. Listening stops when the box goes away or is disabled.
 *
 * @param {Object}   options
 * @param {Function} options.getBase  Returns the text to add to.
 * @param {Function} options.onText   Called with the full text as words arrive.
 * @param {boolean}  options.disabled Stop listening while true (e.g. while generating).
 * @return {{listening: boolean, message: string, toggle: Function}} State and the mic's click handler.
 */
export default function useDictation( { getBase, onText, disabled = false } ) {
	const [ listening, setListening ] = useState( false );
	const [ message, setMessage ] = useState( '' );
	const stop = useRef( null );

	useEffect( () => () => stop.current?.(), [] );
	useEffect( () => {
		if ( disabled ) {
			stop.current?.();
		}
	}, [ disabled ] );

	const toggle = () => {
		if ( stop.current ) {
			stop.current();
			return;
		}
		setMessage( '' );
		setListening( true );
		stop.current = dictate( {
			base: getBase(),
			onText,
			onError: setMessage,
			onEnd: () => {
				stop.current = null;
				setListening( false );
			},
		} );
	};

	return { listening, message, toggle };
}
