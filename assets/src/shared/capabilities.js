/**
 * Helpers that turn the model catalogue into UI decisions. The UI never hard-codes
 * provider details: everything comes from ModelCapabilities sent by the server.
 */

const AUTO_VALUES = [ 'auto', 'auto:quality', 'auto:fast' ];

export const isAuto = ( value ) => ! value || AUTO_VALUES.includes( value );

export function usableProviders( config ) {
	return ( config?.providers || [] ).filter( ( p ) => p.usable );
}

/** The provider a generation will use, mirroring the server's resolution order. */
export function effectiveProvider( config, style, override ) {
	if ( override ) {
		return override;
	}
	if ( style?.provider ) {
		return style.provider;
	}
	const usable = usableProviders( config );
	if (
		config?.defaultProvider &&
		usable.some( ( p ) => p.id === config.defaultProvider )
	) {
		return config.defaultProvider;
	}
	return usable[ 0 ]?.id || '';
}

function findModel( config, provider, id ) {
	return (
		( config?.models?.[ provider ]?.models || [] ).find(
			( m ) => m.id === id
		) || null
	);
}

/** Resolve a select value (auto option or model id) to a model descriptor. */
export function resolveModel( config, provider, value ) {
	const catalog = config?.models?.[ provider ];
	if ( ! catalog ) {
		return null;
	}
	if ( isAuto( value ) ) {
		const option = catalog.auto.find(
			( a ) => a.value === ( value || 'auto' )
		);
		return option ? findModel( config, provider, option.resolves ) : null;
	}
	return findModel( config, provider, value );
}

/**
 * Work out which model the form is effectively using and whether the style's saved model is gone.
 *
 * @return {{ value: string, descriptor: Object|null, unavailable: string, fallback: Object|null }} The model and why.
 */
export function effectiveModel( config, style, provider, override ) {
	if ( override ) {
		return {
			value: override,
			descriptor: resolveModel( config, provider, override ),
			unavailable: '',
			fallback: null,
		};
	}
	// Style's own model, then the site's recommended model, then Auto. Mirrors the server.
	let chosen = 'auto';
	let fromStyle = false;
	if (
		style?.model &&
		( style.provider === provider || isAuto( style.model ) )
	) {
		chosen = style.model;
		fromStyle = true;
	} else if ( provider === config?.defaultProvider && config?.defaultModel ) {
		chosen = config.defaultModel;
	}
	const descriptor = resolveModel( config, provider, chosen );
	if ( descriptor || isAuto( chosen ) ) {
		return { value: chosen, descriptor, unavailable: '', fallback: null };
	}
	// A style's model that has gone: the recommended model instead. Mirrors the server.
	const fallback = fromStyle
		? resolveModel( config, provider, 'auto' )
		: null;
	return {
		value: chosen,
		descriptor: fallback,
		unavailable: chosen,
		fallback,
	};
}

export const ratioValue = ( r ) => {
	const [ w, h ] = String( r ).split( ':' ).map( Number );
	return w && h ? w / h : 1;
};

/** Bring output settings into line with what the model supports. */
export function coerceOutput( output, caps ) {
	if ( ! caps ) {
		return output;
	}
	const next = { ...output };

	// Shape and size need no model support: the server makes the closest shape and trims it.
	if (
		next.quality &&
		! ( caps.supported_qualities || [] ).includes( next.quality )
	) {
		next.quality = '';
	}
	// Output format is converted on the server, so every model supports PNG, JPEG and WebP.
	return next;
}

export function outputFromStyle( style ) {
	return {
		aspect_ratio: style?.aspect_ratio || '16:9',
		quality: style?.quality || '',
		format: style?.output_format || '',
		width: style?.target_width || 0,
		height: style?.target_height || 0,
		compression: style?.compression || 0,
		retina: style ? style.retina !== false : true,
		preset: '',
	};
}

/** Closest supported aspect ratio to an exact width × height. */
export function closestRatio( width, height, ratios ) {
	const target = width / height;
	return [ ...( ratios || [ '1:1' ] ) ].sort(
		( a, b ) =>
			Math.abs( Math.log( ratioValue( a ) / target ) ) -
			Math.abs( Math.log( ratioValue( b ) / target ) )
	)[ 0 ];
}

/** Which Size option matches a style: 'preset:{id}', 'wp:{name}' or 'custom'. */
export function sizeChoiceForStyle( config, style ) {
	const presets = config?.sizePresets || [];
	if (
		style?.size_preset &&
		presets.some( ( p ) => p.id === style.size_preset )
	) {
		return `preset:${ style.size_preset }`;
	}
	const w = style?.target_width || 0;
	const h = style?.target_height || 0;
	if ( w && h ) {
		const match = ( config?.imageSizes || [] ).find(
			( o ) => o.width === w && o.height === h
		);
		return match ? match.key : 'custom';
	}
	// Only a shape is known: use its built-in preset if it still exists, else the first preset.
	const builtin = `ratio-${ ( style?.aspect_ratio || '16:9' ).replace( ':', 'x' ) }`;
	if ( presets.some( ( p ) => p.id === builtin ) ) {
		return `preset:${ builtin }`;
	}
	return presets[ 0 ] ? `preset:${ presets[ 0 ].id }` : 'custom';
}

/** Final saved size for an exact size, including the Retina 2× option. */
export function finalDims( output, max = 4096 ) {
	if ( ! output.retina ) {
		return [ output.width, output.height ];
	}
	const scale = Math.min( 2, max / Math.max( output.width, output.height ) );
	return [
		Math.round( output.width * scale ),
		Math.round( output.height * scale ),
	];
}

/** How many images one Generate can make: the Settings limit, within what the model allows. */
export function maxImageCount( config, caps ) {
	return config?.features?.options?.enabled && caps
		? Math.min(
				config.features.options.max,
				caps.max_images_per_request || 1
			)
		: 1;
}

/** The number of images to ask for, kept within maxImageCount(). */
export const imageCount = ( config, caps, wanted ) =>
	Math.max( 1, Math.min( wanted || 1, maxImageCount( config, caps ) ) );
