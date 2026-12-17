import {
	Button,
	Icon,
	Modal,
	Notice,
	RadioControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { ROLE_ICONS, mediaImage, plus, xmark } from './icons';
import { imagePicker, roleLabel } from './roles';

const thumbOf = ( r ) =>
	r.thumb ? (
		<img src={ r.thumb } alt="" />
	) : (
		<span className="cmais-refs__missing" aria-hidden="true">
			?
		</span>
	);

/**
 * The images sent with a request: the style's own images (tick to use), its named characters
 * and logos (click to use), and the person's own images (Settings > Features).
 */
export default function References( {
	references,
	selectedRefs,
	onToggle,
	locked,
	ownOn,
	ownImages,
	onOwnImages,
	maxRefs,
	softRefs,
	busy,
} ) {
	// Images picked from the Media Library, waiting to be told what they are.
	const [ pending, setPending ] = useState( [] );

	const styleRefs = references.filter(
		( r ) => ! r.role || r.role === 'style'
	);
	const namedRefs = references.filter(
		( r ) => r.role && r.role !== 'style'
	);
	const styleOn = styleRefs.filter( ( r ) =>
		selectedRefs.includes( r.id )
	).length;
	const used = selectedRefs.length + ownImages.length;
	const tooMany = used > maxRefs;

	const pick = () => {
		const frame = imagePicker();
		frame.on( 'select', () => {
			const have = new Set( ownImages.map( ( i ) => i.id ) );
			const picked = frame
				.state()
				.get( 'selection' )
				.toJSON()
				.filter( ( a ) => ! have.has( a.id ) )
				.map( ( a ) => ( {
					id: a.id,
					title: a.title || a.filename || '',
					thumb:
						a.sizes?.thumbnail?.url ||
						a.sizes?.medium?.url ||
						a.url,
				} ) );
			// Ask what the images are once the click that chose them has finished; a dialog
			// opened during that click would take it for a click outside itself and close.
			if ( picked.length ) {
				window.setTimeout( () => setPending( picked ), 0 );
			}
		} );
		frame.open();
	};

	return (
		<fieldset className="cmais-refs">
			<legend className="cmais-refs__head">
				<span>
					{ __( 'References', 'creativemash-ai-image-studio' ) }
				</span>
				{ used > 0 && (
					<span className="cmais-refs__count">
						{ /* The model's limit only matters when it's close. */ }
						{ maxRefs > 0 && used >= maxRefs - 2
							? sprintf(
									/* translators: 1: images in use, 2: the model's limit */ __(
										'%1$d in use · max %2$d',
										'creativemash-ai-image-studio'
									),
									used,
									maxRefs
								)
							: sprintf(
									/* translators: %d: images in use */ __(
										'%d in use',
										'creativemash-ai-image-studio'
									),
									used
								) }
					</span>
				) }
			</legend>

			{ styleRefs.length > 0 && (
				<div className="cmais-refs__group">
					<span className="cmais-refs__label">
						{ locked
							? __(
									'Style images',
									'creativemash-ai-image-studio'
								)
							: sprintf(
									/* translators: 1: in use, 2: total */
									__(
										'Style images · %1$d of %2$d in use',
										'creativemash-ai-image-studio'
									),
									styleOn,
									styleRefs.length
								) }
					</span>
					<div className="cmais-refs__row">
						{ styleRefs.map( ( r ) => {
							const on = selectedRefs.includes( r.id );
							if ( locked ) {
								return (
									<span
										key={ r.id }
										className="cmais-refs__thumb is-locked"
										title={ r.title }
									>
										{ thumbOf( r ) }
									</span>
								);
							}
							return (
								<label
									key={ r.id }
									htmlFor={ `cmais-ref-${ r.id }` }
									className={ `cmais-refs__thumb${ on ? '' : ' is-off' }` }
									title={ r.title }
								>
									{ thumbOf( r ) }
									<input
										id={ `cmais-ref-${ r.id }` }
										type="checkbox"
										checked={ on }
										onChange={ ( e ) =>
											onToggle( r.id, e.target.checked )
										}
										disabled={ busy }
										aria-label={ r.title || `#${ r.id }` }
									/>
								</label>
							);
						} ) }
					</div>
				</div>
			) }

			{ ( namedRefs.length > 0 || ownOn ) && (
				<div className="cmais-tiles">
					{ namedRefs.map( ( r ) => {
						const on = selectedRefs.includes( r.id );
						const name = r.name || r.title || `#${ r.id }`;
						const label = (
							<span className="cmais-tile__label">
								<Icon
									icon={ ROLE_ICONS[ r.role ] || mediaImage }
									size={ 14 }
								/>
								<span className="cmais-tile__name">
									{ name }
								</span>
							</span>
						);
						if ( locked ) {
							return (
								<div
									key={ r.id }
									className="cmais-tile is-locked"
									title={ `${ roleLabel( r.role ) }: ${ name }` }
								>
									<span className="cmais-tile__img">
										{ thumbOf( r ) }
									</span>
									{ label }
								</div>
							);
						}
						// A tick like the style images, so it's clear the image can be switched off.
						return (
							<label
								key={ r.id }
								htmlFor={ `cmais-ref-${ r.id }` }
								className={ `cmais-tile${ on ? '' : ' is-off' }` }
								title={ `${ roleLabel( r.role ) }: ${ name }` }
							>
								<span className="cmais-tile__img">
									{ thumbOf( r ) }
								</span>
								{ label }
								<input
									id={ `cmais-ref-${ r.id }` }
									className="cmais-tile__check"
									type="checkbox"
									checked={ on }
									onChange={ ( e ) =>
										onToggle( r.id, e.target.checked )
									}
									disabled={ busy }
									aria-label={ name }
								/>
							</label>
						);
					} ) }
					{ ownImages.map( ( img ) => {
						const name = img.name || img.title || `#${ img.id }`;
						return (
							<div
								key={ img.id }
								className="cmais-tile cmais-tile--own"
								title={ `${ roleLabel( img.role ) }: ${ name }` }
							>
								<span className="cmais-tile__img">
									<img src={ img.thumb } alt="" />
								</span>
								<span className="cmais-tile__label">
									<Icon
										icon={
											ROLE_ICONS[ img.role ] || mediaImage
										}
										size={ 14 }
									/>
									<span className="cmais-tile__name">
										{ name }
									</span>
								</span>
								<Button
									className="cmais-tile__remove"
									icon={ xmark }
									size="small"
									label={ sprintf(
										/* translators: %s: image name */ __(
											'Remove %s',
											'creativemash-ai-image-studio'
										),
										name
									) }
									onClick={ () =>
										onOwnImages(
											ownImages.filter(
												( i ) => i.id !== img.id
											)
										)
									}
									disabled={ busy }
								/>
							</div>
						);
					} ) }
					{ ownOn && (
						<button
							type="button"
							className="cmais-tile cmais-tile--add"
							onClick={ pick }
							disabled={ busy }
						>
							<Icon icon={ plus } size={ 20 } />
							<span>
								{ __( 'Add', 'creativemash-ai-image-studio' ) }
							</span>
						</button>
					) }
				</div>
			) }

			{ tooMany && (
				<Notice status="error" isDismissible={ false }>
					{ maxRefs === 0
						? __(
								"This model can't use reference images.",
								'creativemash-ai-image-studio'
							)
						: sprintf(
								/* translators: %d: number of images */
								_n(
									'This model accepts %d image. Deselect or remove some, or choose another model.',
									'This model accepts up to %d images. Deselect or remove some, or choose another model.',
									maxRefs,
									'creativemash-ai-image-studio'
								),
								maxRefs
							) }
				</Notice>
			) }
			{ ! tooMany && softRefs && styleOn > softRefs && (
				<p className="cmais-form__hint">
					{ sprintf(
						/* translators: %d: number of images */
						__(
							'This model works best with up to %d style images.',
							'creativemash-ai-image-studio'
						),
						softRefs
					) }
				</p>
			) }

			{ pending.length > 0 && (
				<OwnImageDialog
					key={ pending[ 0 ].id }
					attachment={ pending[ 0 ] }
					onAdd={ ( img ) => {
						onOwnImages( [ ...ownImages, img ] );
						setPending( ( list ) => list.slice( 1 ) );
					} }
					onCancel={ () => setPending( ( list ) => list.slice( 1 ) ) }
				/>
			) }
		</fieldset>
	);
}

/** After picking an image: what is it, and what should it be called? */
function OwnImageDialog( { attachment, onAdd, onCancel } ) {
	const [ role, setRole ] = useState( 'include' );
	// A short title makes a good name; a long one (often alt text) would be awkward after "@".
	const [ name, setName ] = useState(
		( attachment.title || '' ).length <= 24 ? attachment.title || '' : ''
	);
	const trimmed = name.trim();

	return (
		<Modal
			title={ __(
				'What is this image?',
				'creativemash-ai-image-studio'
			) }
			onRequestClose={ onCancel }
			size="small"
			className="cmais-own-dialog"
		>
			<div className="cmais-own-dialog__body">
				<img
					className="cmais-own-dialog__thumb"
					src={ attachment.thumb }
					alt=""
				/>
				<RadioControl
					label={ __( 'Type', 'creativemash-ai-image-studio' ) }
					hideLabelFromVision
					selected={ role }
					onChange={ setRole }
					options={ [
						{
							value: 'character',
							label: __(
								'Character — keep this person the same',
								'creativemash-ai-image-studio'
							),
						},
						{
							value: 'logo',
							label: __(
								'Logo — shown exactly as it is',
								'creativemash-ai-image-studio'
							),
						},
						{
							value: 'include',
							label: __(
								'Object — a product, place or thing',
								'creativemash-ai-image-studio'
							),
						},
						{
							value: 'style',
							label: __(
								'Style — copy the look only',
								'creativemash-ai-image-studio'
							),
						},
						{
							value: 'style_guide',
							label: __(
								'Style guide — rules to follow',
								'creativemash-ai-image-studio'
							),
						},
					] }
				/>
				{ role !== 'style' && (
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Name', 'creativemash-ai-image-studio' ) }
						value={ name }
						onChange={ setName }
						maxLength={ 60 }
						placeholder={ __(
							'e.g. Main logo',
							'creativemash-ai-image-studio'
						) }
						help={
							trimmed
								? sprintf(
										/* translators: %s: name */ __(
											'Type @%s in the prompt to use it.',
											'creativemash-ai-image-studio'
										),
										trimmed
									)
								: undefined
						}
					/>
				) }
				<div className="cmais-own-dialog__actions">
					<Button variant="tertiary" onClick={ onCancel }>
						{ __( 'Cancel', 'creativemash-ai-image-studio' ) }
					</Button>
					<Button
						variant="primary"
						onClick={ () =>
							onAdd( {
								...attachment,
								role,
								name: role === 'style' ? '' : trimmed,
							} )
						}
					>
						{ __( 'Add', 'creativemash-ai-image-studio' ) }
					</Button>
				</div>
			</div>
		</Modal>
	);
}
