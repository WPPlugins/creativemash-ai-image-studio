import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { microphone } from './icons';

const BARS = 4;

/**
 * How loud the microphone is right now, as BARS values from 0 to 1, while `active`.
 * Uses the browser's audio analyser; returns null when the level can't be read
 * (no permission or no support), and the bars then bob on their own.
 *
 * @param {boolean} active Whether to listen.
 */
function useMicLevels( active ) {
	const [ levels, setLevels ] = useState( null );

	useEffect( () => {
		if (
			! active ||
			! window.navigator.mediaDevices?.getUserMedia ||
			! ( window.AudioContext || window.webkitAudioContext )
		) {
			setLevels( null );
			return undefined;
		}
		let stream = null;
		let ctx = null;
		let frame = 0;
		let stopped = false;

		window.navigator.mediaDevices
			.getUserMedia( { audio: true } )
			.then( ( s ) => {
				if ( stopped ) {
					s.getTracks().forEach( ( t ) => t.stop() );
					return;
				}
				stream = s;
				ctx = new (
					window.AudioContext || window.webkitAudioContext
				)();
				const analyser = ctx.createAnalyser();
				analyser.fftSize = 256;
				analyser.smoothingTimeConstant = 0.6;
				ctx.createMediaStreamSource( stream ).connect( analyser );
				const data = new Uint8Array( analyser.frequencyBinCount );
				// Voice sits in the lower part of the spectrum: split it into BARS bands.
				const band = Math.floor( data.length / 2 / BARS );
				const tick = () => {
					analyser.getByteFrequencyData( data );
					const next = [];
					for ( let b = 0; b < BARS; b++ ) {
						let sum = 0;
						for ( let i = b * band; i < ( b + 1 ) * band; i++ ) {
							sum += data[ i ];
						}
						next.push( Math.min( 1, sum / band / 160 ) );
					}
					setLevels( next );
					frame = window.requestAnimationFrame( tick );
				};
				tick();
			} )
			.catch( () => setLevels( null ) );

		return () => {
			stopped = true;
			window.cancelAnimationFrame( frame );
			stream?.getTracks().forEach( ( t ) => t.stop() );
			ctx?.close().catch( () => {} );
			setLevels( null );
		};
	}, [ active ] );

	return levels;
}

/**
 * The microphone button. While listening it turns blue and shows small bars that move
 * with the speaker's voice, like a voice note.
 *
 * @param {Object}   props
 * @param {boolean}  props.listening Whether speech is being taken in.
 * @param {Function} props.onClick   Start or stop listening.
 * @param {boolean}  props.disabled  Whether the button can be used.
 */
export default function MicButton( { listening, onClick, disabled } ) {
	const levels = useMicLevels( listening );
	const stillRef = useRef( [ 0.35, 0.6, 0.45, 0.3 ] );

	return (
		<Button
			className={ `cmais-mic${ listening ? ' is-listening' : '' }${ listening && ! levels ? ' is-idle-bars' : '' }` }
			icon={ listening ? undefined : microphone }
			iconSize={ 18 }
			size="small"
			label={
				listening
					? __( 'Stop listening', 'creativemash-ai-image-studio' )
					: __( 'Dictate', 'creativemash-ai-image-studio' )
			}
			aria-pressed={ listening }
			onClick={ onClick }
			disabled={ disabled }
		>
			{ listening && (
				<span className="cmais-mic__bars" aria-hidden="true">
					{ ( levels || stillRef.current ).map( ( v, i ) => (
						// Never fully flat, so the bars read as "listening" even in silence.
						<span
							key={ i }
							style={ {
								height: `${ Math.round( 20 + v * 80 ) }%`,
							} }
						/>
					) ) }
				</span>
			) }
		</Button>
	);
}
