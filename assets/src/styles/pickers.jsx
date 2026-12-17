/**
 * Style screen › Image settings: the Studio's own Model, Size, Quality and Format menus.
 * They write the same form fields the page already saves (cmais[model_choice], cmais[size_choice]…),
 * replacing the plain dropdowns, which stay in the page as a fallback.
 */
import { RangeControl } from '@wordpress/components';
import { createRoot, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { getConfig } from '../shared/api';
import { usableProviders } from '../shared/capabilities';
import {
	FormatPicker,
	ModelPicker,
	QualityPicker,
	SizePicker,
	modelLabel,
} from '../shared/OutputPickers';

const LEVELS = [ 'low', 'medium', 'high', 'xhigh', 'max' ];

/** The style's saved values, read from the fallback fields. */
function readFields( root ) {
	const val = ( name ) =>
		root.querySelector( `[name="cmais[${ name }]"]` )?.value || '';
	return {
		modelChoice: val( 'model_choice' ),
		sizeChoice: val( 'size_choice' ),
		width: parseInt( val( 'target_width' ), 10 ) || 0,
		height: parseInt( val( 'target_height' ), 10 ) || 0,
		retina: !! root.querySelector( '[name="cmais[retina]"]' )?.checked,
		quality: val( 'quality' ),
		format: val( 'output_format' ),
		compression: parseInt( val( 'compression' ), 10 ) || 0,
	};
}

function Field( { label, children } ) {
	return (
		<div className="cmais-defaults__field">
			<span className="cmais-form__label">{ label }</span>
			{ children }
		</div>
	);
}

function StylePickers( { config, initial } ) {
	const [ values, setValues ] = useState( initial );
	const set = ( changes ) => setValues( ( v ) => ( { ...v, ...changes } ) );

	const [ provider, model ] = values.modelChoice
		? values.modelChoice.split( '::' )
		: [ '', '' ];
	const catalog = config.models?.[ provider ];
	const resolves = catalog?.auto.find(
		( a ) => a.value === ( model || 'auto' )
	)?.resolves;
	const descriptor = catalog?.models.find(
		( m ) => m.id === ( resolves || model )
	);
	let modelText = __( 'Default model', 'creativemash-ai-image-studio' );
	if ( values.modelChoice ) {
		modelText =
			catalog && ( descriptor || resolves )
				? modelLabel( config, provider, model, descriptor )
				: `${ model || provider } — ${ __(
						'not available',
						'creativemash-ai-image-studio'
					) }`;
	}

	const levels = values.quality === 'auto' ? [ 'auto', ...LEVELS ] : LEVELS;
	const lossy = [ 'jpeg', 'webp' ].includes( values.format );
	const output = {
		width: values.width,
		height: values.height,
		retina: values.retina,
		preset: values.sizeChoice.startsWith( 'preset:' )
			? values.sizeChoice.slice( 7 )
			: '',
	};

	return (
		<>
			<Field label={ __( 'Model', 'creativemash-ai-image-studio' ) }>
				<ModelPicker
					config={ config }
					providers={ usableProviders( config ) }
					provider={ provider }
					value={ model }
					label={ modelText }
					onPick={ ( p, m ) =>
						set( { modelChoice: `${ p }::${ m }` } )
					}
					first={ {
						label: __(
							'Default model',
							'creativemash-ai-image-studio'
						),
						info: __(
							'The one set in Settings',
							'creativemash-ai-image-studio'
						),
						selected: ! values.modelChoice,
						onPick: () => set( { modelChoice: '' } ),
					} }
				/>
				<input
					type="hidden"
					name="cmais[model_choice]"
					value={ values.modelChoice }
				/>
			</Field>

			<Field label={ __( 'Size', 'creativemash-ai-image-studio' ) }>
				<SizePicker
					config={ config }
					sizeChoice={ values.sizeChoice }
					output={ output }
					onChange={ ( key, changes ) =>
						set( {
							sizeChoice: key,
							...( 'width' in changes
								? { width: changes.width }
								: {} ),
							...( 'height' in changes
								? { height: changes.height }
								: {} ),
							...( 'retina' in changes
								? { retina: changes.retina }
								: {} ),
						} )
					}
				/>
				<input
					type="hidden"
					name="cmais[size_choice]"
					value={ values.sizeChoice }
				/>
				<input
					type="hidden"
					name="cmais[target_width]"
					value={ values.width || '' }
				/>
				<input
					type="hidden"
					name="cmais[target_height]"
					value={ values.height || '' }
				/>
				{ values.retina && (
					<input type="hidden" name="cmais[retina]" value="1" />
				) }
			</Field>

			<Field label={ __( 'Quality', 'creativemash-ai-image-studio' ) }>
				<QualityPicker
					config={ config }
					levels={ levels }
					value={ values.quality }
					onChange={ ( q ) => set( { quality: q } ) }
					width="grow"
				/>
				<input
					type="hidden"
					name="cmais[quality]"
					value={ values.quality }
				/>
			</Field>

			<Field label={ __( 'Format', 'creativemash-ai-image-studio' ) }>
				<FormatPicker
					value={ values.format }
					onChange={ ( f ) => set( { format: f } ) }
				/>
				<input
					type="hidden"
					name="cmais[output_format]"
					value={ values.format }
				/>
				{ lossy && (
					<div className="cmais-defaults__range">
						<RangeControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={
								values.format === 'webp'
									? __(
											'WebP quality',
											'creativemash-ai-image-studio'
										)
									: __(
											'JPEG quality',
											'creativemash-ai-image-studio'
										)
							}
							value={ values.compression || 82 }
							onChange={ ( v ) => set( { compression: v || 0 } ) }
							min={ 1 }
							max={ 100 }
							allowReset
							resetFallbackValue={ 82 }
						/>
						<input
							type="hidden"
							name="cmais[compression]"
							value={ values.compression || '' }
						/>
					</div>
				) }
			</Field>
		</>
	);
}

/** Swap the fallback dropdowns for the Studio's menus once the settings have loaded. */
export default async function initPickers() {
	const root = document.querySelector( '[data-cmais-style-pickers]' );
	if ( ! root ) {
		return;
	}
	let config;
	try {
		config = await getConfig();
	} catch {
		return; // Keep the plain dropdowns.
	}
	const initial = readFields( root );
	root.textContent = '';
	createRoot( root ).render(
		<StylePickers config={ config } initial={ initial } />
	);
}
