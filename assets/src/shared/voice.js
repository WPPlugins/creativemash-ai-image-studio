/**
 * Voice input with the browser's own speech recognition (free, no AI provider involved).
 * Chrome, Edge and Safari support it; elsewhere the microphone simply isn't shown.
 */
import { __ } from '@wordpress/i18n';

const Recognition =
	typeof window !== 'undefined'
		? window.SpeechRecognition || window.webkitSpeechRecognition
		: null;

/** Whether this browser can turn speech into text here (needs https or localhost). */
export const voiceSupported = () =>
	!! Recognition && window.isSecureContext !== false;

/** A plain-language message for a recognition error, or '' when there is nothing to say. */
function voiceError( code ) {
	switch ( code ) {
		case 'aborted':
			return '';
		case 'not-allowed':
		case 'service-not-allowed':
			return __(
				"Microphone access is blocked. Allow it in your browser's address bar.",
				'creativemash-ai-image-studio'
			);
		case 'no-speech':
			return __( 'No speech detected.', 'creativemash-ai-image-studio' );
		case 'audio-capture':
			return __(
				'No microphone was found.',
				'creativemash-ai-image-studio'
			);
		case 'network':
			return __(
				'Speech service unavailable.',
				'creativemash-ai-image-studio'
			);
		default:
			return __( 'Voice input stopped.', 'creativemash-ai-image-studio' );
	}
}

/**
 * Start listening. As words are recognised, onText receives the starting text plus everything
 * heard so far, so the field fills in live. Returns a function that stops listening.
 *
 * @param {Object}   args
 * @param {string}   args.base    Text already in the field.
 * @param {Function} args.onText  Called with the field's new value.
 * @param {Function} args.onEnd   Called once listening has stopped, for any reason.
 * @param {Function} args.onError Called with a message to show the user.
 */
export function dictate( { base, onText, onEnd, onError } ) {
	const rec = new Recognition();
	rec.lang =
		document.documentElement.lang || window.navigator.language || 'en-US';
	rec.continuous = true;
	rec.interimResults = true;

	const start = base || '';
	const gap = start && ! /\s$/.test( start ) ? ' ' : '';

	rec.onresult = ( event ) => {
		let heard = '';
		for ( let i = 0; i < event.results.length; i++ ) {
			heard += ' ' + event.results[ i ][ 0 ].transcript;
		}
		heard = heard.replace( /\s+/g, ' ' ).trim();
		if ( heard && ! start.trim() ) {
			heard = heard.charAt( 0 ).toUpperCase() + heard.slice( 1 );
		}
		onText( heard ? start + gap + heard : start );
	};
	rec.onerror = ( event ) => {
		const message = voiceError( event.error );
		if ( message && onError ) {
			onError( message );
		}
	};
	rec.onend = () => onEnd && onEnd();

	try {
		rec.start();
	} catch {
		if ( onError ) {
			onError( voiceError( 'start' ) );
		}
		if ( onEnd ) {
			onEnd();
		}
	}
	return () => rec.stop();
}
