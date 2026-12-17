/**
 * REST client. All provider calls happen server-side; the browser only talks to WordPress.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const NS = '/cmais/v1';

// Image generation can take a while; don't let the browser give up early.
const LONG = 5 * 60 * 1000;

function withTimeout( promise, ms ) {
	let timer;
	return Promise.race( [
		promise,
		new Promise( ( _, reject ) => {
			timer = setTimeout(
				() =>
					reject( {
						code: 'cmais_timeout',
						message: __(
							'This is taking a while. The image may still arrive; check the Images page shortly.',
							'creativemash-ai-image-studio'
						),
					} ),
				ms
			);
		} ),
	] ).finally( () => clearTimeout( timer ) );
}

export const getConfig = ( postId = 0 ) =>
	apiFetch( {
		path: `${ NS }/config${ postId ? `?post_id=${ Number( postId ) }` : '' }`,
	} );

export const getProgress = ( clientRequestId ) =>
	apiFetch( {
		path: `${ NS }/generations/progress?client_request_id=${ encodeURIComponent( clientRequestId ) }`,
	} );

export const altText = ( id ) =>
	apiFetch( {
		path: `${ NS }/generations/${ id }/alt-text`,
		method: 'POST',
	} );

export const describeStyle = ( referenceIds ) =>
	apiFetch( {
		path: `${ NS }/styles/describe`,
		method: 'POST',
		data: { reference_ids: referenceIds },
	} );

export const previewPrompt = ( data ) =>
	apiFetch( {
		path: `${ NS }/generations/preview-prompt`,
		method: 'POST',
		data,
	} );

/** The person's unsaved previews: for one post, or (0) the Studio. */
export const listPreviews = ( postId = 0 ) =>
	apiFetch( {
		path: `${ NS }/generations?post_id=${ Number( postId ) || 0 }`,
	} );

export const createGeneration = ( data ) =>
	withTimeout(
		apiFetch( { path: `${ NS }/generations`, method: 'POST', data } ),
		LONG
	);

export const regenerate = ( id, data = {} ) =>
	withTimeout(
		apiFetch( {
			path: `${ NS }/generations/${ id }/regenerate`,
			method: 'POST',
			data,
		} ),
		LONG
	);

export const refine = ( id, data ) =>
	withTimeout(
		apiFetch( {
			path: `${ NS }/generations/${ id }/refine`,
			method: 'POST',
			data,
		} ),
		LONG
	);

export const accept = ( id, data ) =>
	apiFetch( {
		path: `${ NS }/generations/${ id }/accept`,
		method: 'POST',
		data,
	} );

// `stopped`: it arrived after the person pressed Stop, so it's listed as Stopped.
export const discard = ( id, stopped = false ) =>
	apiFetch( {
		path: `${ NS }/generations/${ id }${ stopped ? '?stopped=1' : '' }`,
		method: 'DELETE',
	} );

export const connectProvider = ( provider, key ) =>
	apiFetch( {
		path: `${ NS }/providers/connect`,
		method: 'POST',
		data: { provider, key },
	} );

export const testProvider = ( provider ) =>
	apiFetch( {
		path: `${ NS }/providers/test`,
		method: 'POST',
		data: { provider },
	} );

export const refreshModels = ( provider ) =>
	apiFetch( {
		path: `${ NS }/models/refresh`,
		method: 'POST',
		data: { provider },
	} );

/** A unique ID per user action, so retries never generate twice. */
export function requestId() {
	if ( window.crypto?.randomUUID ) {
		return window.crypto.randomUUID();
	}
	return (
		'r' +
		Date.now().toString( 36 ) +
		Math.random().toString( 36 ).slice( 2, 12 )
	);
}

/** Normalise an apiFetch error into a message + code. */
export function errorInfo( error ) {
	return {
		message:
			error?.message ||
			__(
				'Something went wrong. Try again.',
				'creativemash-ai-image-studio'
			),
		code: error?.data?.cmais_code || error?.code || 'unknown',
		data: error?.data || {},
	};
}
