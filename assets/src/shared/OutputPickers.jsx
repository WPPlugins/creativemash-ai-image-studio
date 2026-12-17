/**
 * The Model, Size, Quality and Format menus, shared by the Studio, the post panel and the
 * style screen, so they look and behave the same everywhere.
 */
import {
	CheckboxControl,
	MenuGroup,
	MenuItem,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import PillMenu from './PillMenu';
import { closestRatio, finalDims, isAuto, ratioValue } from './capabilities';
import { check, cpu, frame, hdDisplay, mediaImage } from './icons';

export const FORMAT_LABELS = { png: 'PNG', jpeg: 'JPEG', webp: 'WebP' };

/** One menu row, ticked when chosen, with an optional grey note underneath. */
export function choice( key, selected, text, onPick, info ) {
	return (
		<MenuItem
			key={ key }
			role="menuitemradio"
			isSelected={ selected }
			icon={ selected ? check : undefined }
			iconPosition="right"
			onClick={ onPick }
		>
			<span className="cmais-menu__text">
				<span>{ text }</span>
				{ info && <small>{ info }</small> }
			</span>
		</MenuItem>
	);
}

function modelNotes( m ) {
	const notes = [];
	if ( m.badges?.includes( 'recommended' ) ) {
		notes.push( __( 'Recommended', 'creativemash-ai-image-studio' ) );
	}
	if ( m.badges?.includes( 'fast' ) ) {
		notes.push( __( 'Fast', 'creativemash-ai-image-studio' ) );
	}
	if ( ! m.verified ) {
		notes.push( __( 'Not yet tested', 'creativemash-ai-image-studio' ) );
	}
	if ( m.shutdown_date ) {
		// translators: %s: date
		const retiring = __( 'Retiring %s', 'creativemash-ai-image-studio' );
		notes.push( sprintf( retiring, m.shutdown_date ) );
	}
	return notes.join( ' · ' ) || undefined;
}

/** "Auto · GPT Image" or the model's own name, for the pill. */
export function modelLabel( config, provider, value, descriptor ) {
	const auto = isAuto( value )
		? config.models?.[ provider ]?.auto.find(
				( a ) => a.value === ( value || 'auto' )
			)
		: null;
	if ( auto ) {
		// "Auto · Recommended" is long for a pill: keep the first part.
		const name = auto.label.split( ' · ' )[ 0 ];
		return descriptor ? `${ name } · ${ descriptor.label }` : name;
	}
	return (
		descriptor?.label ||
		value ||
		__( 'Model', 'creativemash-ai-image-studio' )
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.config    Generator config (models per provider).
 * @param {Array}    props.providers Connected providers: { id, label }.
 * @param {string}   props.provider  Chosen provider.
 * @param {string}   props.value     Chosen model or Auto option.
 * @param {string}   props.label     Text on the pill.
 * @param {Function} props.onPick    Called with ( provider, model ).
 * @param {Object}   props.first     Optional first choice: { label, info, selected, onPick }.
 * @param {string}   props.placement Where the menu opens.
 * @param {boolean}  props.disabled  Whether it can be used.
 */
export function ModelPicker( {
	config,
	providers,
	provider,
	value,
	label,
	onPick,
	first,
	placement,
	disabled,
} ) {
	return (
		<PillMenu
			icon={ cpu }
			label={ __( 'Model', 'creativemash-ai-image-studio' ) }
			value={ label }
			placement={ placement }
			disabled={ disabled }
		>
			{ ( { onClose } ) => (
				<>
					{ first && (
						<MenuGroup>
							{ choice(
								'first',
								first.selected,
								first.label,
								() => {
									first.onPick();
									onClose();
								},
								first.info
							) }
						</MenuGroup>
					) }
					{ providers
						.filter( ( p ) => config.models?.[ p.id ] )
						.map( ( p ) => {
							const cat = config.models[ p.id ];
							const pick = ( model ) => () => {
								onPick( p.id, model );
								onClose();
							};
							const current = ( model ) =>
								provider === p.id &&
								( value || 'auto' ) === model;
							const name = ( id ) =>
								cat.models.find( ( m ) => m.id === id )
									?.label || id;
							return (
								<MenuGroup key={ p.id } label={ p.label }>
									{ cat.auto.map( ( a ) => {
										// "Auto · Best quality" → "Auto · <model>", with "Best quality" as the note.
										const [ head, ...rest ] =
											a.label.split( ' · ' );
										return choice(
											a.value,
											current( a.value ),
											`${ head } · ${ name( a.resolves ) }`,
											pick( a.value ),
											rest.join( ' · ' ) || undefined
										);
									} ) }
									{ cat.models.map( ( m ) =>
										choice(
											m.id,
											current( m.id ),
											m.label,
											pick( m.id ),
											modelNotes( m )
										)
									) }
								</MenuGroup>
							);
						} ) }
				</>
			) }
		</PillMenu>
	);
}

/**
 * The size, from one of the site's image sizes, a preset from Settings or a custom size.
 * sizeChoice is 'wp:{name}', 'preset:{id}' or 'custom'; output holds width, height, retina.
 *
 * @param {Object}   props
 * @param {Object}   props.config     Generator config (imageSizes, sizePresets, sizeLimits).
 * @param {string}   props.sizeChoice The chosen option.
 * @param {Object}   props.output     { width, height, retina, preset }.
 * @param {Object}   props.caps       The model's capabilities, for the "trimmed to" note.
 * @param {Function} props.onChange   Called with ( sizeChoice, outputChanges ).
 * @param {boolean}  props.disabled   Whether it can be used.
 */
export function SizePicker( {
	config,
	sizeChoice,
	output,
	caps,
	onChange,
	disabled,
} ) {
	const imageSizes = config.imageSizes || [];
	const presets = config.sizePresets || [];
	const activePreset = sizeChoice.startsWith( 'preset:' )
		? presets.find( ( p ) => `preset:${ p.id }` === sizeChoice )
		: null;
	const siteSize = imageSizes.find( ( o ) => o.key === sizeChoice );
	const exactSize = output.width > 0 && output.height > 0;
	const retinaApplies =
		sizeChoice === 'custom' || sizeChoice.startsWith( 'wp:' );

	const choose = ( key ) => {
		const site = imageSizes.find( ( o ) => o.key === key );
		if ( key.startsWith( 'preset:' ) ) {
			onChange( key, { preset: key.slice( 7 ), width: 0, height: 0 } );
		} else if ( site ) {
			onChange( key, {
				preset: '',
				width: site.width,
				height: site.height,
			} );
		} else if ( key === 'custom' ) {
			onChange( key, {
				preset: '',
				width: output.width || 1200,
				height: output.height || 675,
			} );
		}
	};
	const setDims = ( w, h ) =>
		onChange( sizeChoice, {
			width: Math.max( 0, parseInt( w, 10 ) || 0 ),
			height: Math.max( 0, parseInt( h, 10 ) || 0 ),
		} );

	// Final pixels: presets as set, site/custom sizes with 2× when ticked.
	let [ fw, fh ] = [ 0, 0 ];
	if ( activePreset ) {
		[ fw, fh ] = [ activePreset.width, activePreset.height ];
	} else if ( exactSize ) {
		[ fw, fh ] = finalDims( output, config.sizeLimits?.max );
	}

	let label = __( 'Size', 'creativemash-ai-image-studio' );
	if ( activePreset ) {
		label = activePreset.name;
	} else if ( siteSize ) {
		label = siteSize.label;
	} else if ( exactSize ) {
		label = `${ output.width }×${ output.height }`;
	}

	// Only worth saying when the image will be cropped to fit the chosen size.
	let hint = '';
	if ( caps && fw && fh ) {
		const shape = closestRatio( fw, fh, caps.supported_aspect_ratios );
		if (
			Math.abs( Math.log( ratioValue( shape ) / ( fw / fh ) ) ) >= 0.01
		) {
			hint = sprintf(
				/* translators: 1: aspect ratio, 2: width, 3: height */
				__(
					'Made in %1$s and trimmed to %2$d×%3$d.',
					'creativemash-ai-image-studio'
				),
				shape,
				fw,
				fh
			);
		}
	}

	return (
		<PillMenu
			icon={ frame }
			iconSize={ 16 }
			label={ __( 'Size', 'creativemash-ai-image-studio' ) }
			value={ label }
			disabled={ disabled }
		>
			{ ( { onClose } ) => (
				<>
					{ imageSizes.length > 0 && (
						<MenuGroup
							label={ __(
								"Your site's image sizes",
								'creativemash-ai-image-studio'
							) }
						>
							{ imageSizes.map( ( o ) =>
								choice(
									o.key,
									sizeChoice === o.key,
									o.label,
									() => {
										choose( o.key );
										onClose();
									}
								)
							) }
						</MenuGroup>
					) }
					{ presets.length > 0 && (
						<MenuGroup
							label={ __(
								'Presets',
								'creativemash-ai-image-studio'
							) }
						>
							{ presets.map( ( pr ) =>
								choice(
									pr.id,
									sizeChoice === `preset:${ pr.id }`,
									pr.label,
									() => {
										choose( `preset:${ pr.id }` );
										onClose();
									}
								)
							) }
						</MenuGroup>
					) }
					<MenuGroup
						label={ __( 'Other', 'creativemash-ai-image-studio' ) }
					>
						{ choice(
							'custom',
							sizeChoice === 'custom',
							__(
								'Custom size…',
								'creativemash-ai-image-studio'
							),
							() => choose( 'custom' )
						) }
						{ sizeChoice === 'custom' && (
							<div className="cmais-menu__dims cmais-form__dims">
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									type="number"
									min={ config.sizeLimits?.min }
									max={ config.sizeLimits?.max }
									label={ __(
										'Width (px)',
										'creativemash-ai-image-studio'
									) }
									value={ output.width || '' }
									onChange={ ( v ) =>
										setDims( v, output.height )
									}
								/>
								<span aria-hidden="true">×</span>
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									type="number"
									min={ config.sizeLimits?.min }
									max={ config.sizeLimits?.max }
									label={ __(
										'Height (px)',
										'creativemash-ai-image-studio'
									) }
									value={ output.height || '' }
									onChange={ ( v ) =>
										setDims( output.width, v )
									}
								/>
							</div>
						) }
					</MenuGroup>
					{ ( retinaApplies || hint ) && (
						<div className="cmais-menu__foot">
							{ retinaApplies && (
								<CheckboxControl
									__nextHasNoMarginBottom
									label={ __(
										'High-resolution screens (2×)',
										'creativemash-ai-image-studio'
									) }
									checked={ !! output.retina }
									onChange={ ( v ) =>
										onChange( sizeChoice, { retina: v } )
									}
								/>
							) }
							{ hint && (
								<p className="cmais-form__hint">{ hint }</p>
							) }
						</div>
					) }
				</>
			) }
		</PillMenu>
	);
}

/**
 * Quality, with a plain hint for each level. No setting ('') means the AI decides: Auto.
 *
 * @param {Object}   props
 * @param {Object}   props.config   Generator config (qualityLabels, qualityHints).
 * @param {string[]} props.levels   The levels to offer.
 * @param {string}   props.value    The chosen level, or ''.
 * @param {Function} props.onChange Called with the new level ('' for Auto when 'auto' isn't offered).
 * @param {Object}   props.footer   Shown under the levels.
 * @param {string}   props.width    'grow' or 'fit'.
 * @param {boolean}  props.disabled Whether it can be used.
 */
export function QualityPicker( {
	config,
	levels,
	value,
	onChange,
	footer,
	width = 'fit',
	disabled,
} ) {
	const current = value || 'auto';
	const name = ( q ) => config.qualityLabels?.[ q ] || q;
	return (
		<PillMenu
			icon={ hdDisplay }
			label={ __( 'Quality', 'creativemash-ai-image-studio' ) }
			value={ `${ __( 'Quality', 'creativemash-ai-image-studio' ) }: ${ name( current ) }` }
			width={ width }
			placement="bottom-end"
			disabled={ disabled }
		>
			{ ( { onClose } ) => (
				<div>
					<MenuGroup
						label={ __(
							'Quality',
							'creativemash-ai-image-studio'
						) }
					>
						{ ! levels.includes( 'auto' ) &&
							choice(
								'auto',
								current === 'auto',
								name( 'auto' ),
								() => {
									onChange( '' );
									onClose();
								},
								config.qualityHints?.auto
							) }
						{ levels.map( ( q ) =>
							choice(
								q,
								current === q,
								name( q ),
								() => {
									onChange( q );
									onClose();
								},
								config.qualityHints?.[ q ]
							)
						) }
					</MenuGroup>
					{ footer }
				</div>
			) }
		</PillMenu>
	);
}

/**
 * @param {Object}   props
 * @param {string}   props.value    '', 'jpeg', 'png' or 'webp'.
 * @param {Function} props.onChange Called with the new format.
 * @param {boolean}  props.disabled Whether it can be used.
 */
export function FormatPicker( { value, onChange, disabled } ) {
	const label = value
		? FORMAT_LABELS[ value ]
		: __( 'Original', 'creativemash-ai-image-studio' );
	return (
		<PillMenu
			icon={ mediaImage }
			label={ __( 'Format', 'creativemash-ai-image-studio' ) }
			value={ `${ __( 'Format', 'creativemash-ai-image-studio' ) }: ${ label }` }
			disabled={ disabled }
		>
			{ ( { onClose } ) => (
				<MenuGroup
					label={ __( 'Format', 'creativemash-ai-image-studio' ) }
				>
					{ [
						[
							'',
							__( 'Original', 'creativemash-ai-image-studio' ),
						],
						...[ 'jpeg', 'png', 'webp' ].map( ( f ) => [
							f,
							FORMAT_LABELS[ f ],
						] ),
					].map( ( [ f, text ] ) =>
						choice( f || 'original', value === f, text, () => {
							onChange( f );
							onClose();
						} )
					) }
				</MenuGroup>
			) }
		</PillMenu>
	);
}
