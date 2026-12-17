import {
	Button,
	ExternalLink,
	Icon,
	MenuGroup,
	Notice,
	RangeControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	FormatPicker,
	ModelPicker,
	QualityPicker,
	SizePicker,
	choice,
	modelLabel,
} from './OutputPickers';
import PillMenu from './PillMenu';
import CopyButton from './CopyButton';
import PromptBox from './PromptBox';
import References from './References';
import { previewPrompt, errorInfo } from './api';
import { imageCount, maxImageCount, usableProviders } from './capabilities';
import { formatCost } from './format';
import {
	editPencil,
	eye,
	minus,
	navArrowDown,
	navArrowUp,
	palette,
	plus,
} from './icons';

/**
 * Controlled generation form. All state lives in <Generator>.
 */
export default function GeneratorForm( {
	config,
	mode,
	state,
	update,
	style,
	provider,
	model,
	busy,
	onGenerate,
	onStop = null,
	buildPayload,
	wide = false,
} ) {
	const caps = model.descriptor?.capabilities;
	const [ promptPreview, setPromptPreview ] = useState( null );
	const [ previewError, setPreviewError ] = useState( '' );
	const [ showMore, setShowMore ] = useState( false );
	const [ editingPrompt, setEditingPrompt ] = useState( false );

	const isPost = mode === 'post';
	// The narrow sidebar stacks rows; the Studio and the big window don't.
	const narrow = isPost && ! wide;
	const usable = usableProviders( config );
	const voice = !! config.features?.voice?.enabled;
	const references = style?.references || [];
	// Locked by Settings > Features or by the style: every image is used and can't be switched off.
	const refsLocked =
		! config.features?.choose_refs?.enabled || !! style?.lock_refs;
	const selectedRefs = refsLocked
		? references.map( ( r ) => r.id )
		: ( state.referenceIds ?? references.map( ( r ) => r.id ) );
	const maxRefs = caps ? caps.max_reference_images : references.length;
	const softRefs = caps?.max_style_reference_images;
	// Settings > Features, unless the style doesn't allow people's own images.
	const ownOn =
		!! config.features?.own_images?.enabled &&
		! style?.lock_own &&
		!! window.wp?.media;
	const ownImages = ownOn ? state.ownImages || [] : [];

	const hasDirection = state.direction.trim() !== '';
	// A style alone is enough: with no text it makes a free abstract image.
	const hasSource = isPost
		? state.usePostContent || hasDirection || !! style
		: hasDirection || !! style;
	const tooManyRefs = selectedRefs.length + ownImages.length > maxRefs;
	const canGenerate =
		! busy &&
		hasSource &&
		! tooManyRefs &&
		( model.descriptor || model.unavailable === '' ) &&
		!! provider;

	const setOutput = ( key, value ) =>
		update( { output: { ...state.output, [ key ]: value } } );

	const lossy = [ 'jpeg', 'webp' ].includes( state.output.format );

	// Quality, only what the model offers. The 1K/2K/4K tier follows from the size on the server.
	const qualities = caps?.supported_qualities || [];
	const showQuality = qualities.length > 0;
	// Several options at once (Settings > Features), within what the model allows.
	const maxCount = maxImageCount( config, caps );
	const count = imageCount( config, caps, state.count );
	// Estimated price per image, only while estimated costs are on (Settings › AI connections).
	const estimate = model.descriptor?.estimate;
	const hasEstimate = !! config.showCosts && typeof estimate === 'number';

	const toggleRef = ( id, on ) => {
		const next = on
			? [ ...selectedRefs, id ]
			: selectedRefs.filter( ( x ) => x !== id );
		// Keep style order, since earlier references can carry more weight.
		update( {
			referenceIds: references
				.map( ( r ) => r.id )
				.filter( ( x ) => next.includes( x ) ),
		} );
	};

	// Named images people can point at with @Name.
	const mentions = [
		...references
			.filter( ( r ) => r.role && r.role !== 'style' )
			.map( ( r ) => ( {
				id: r.id,
				name: r.name || r.title,
				role: r.role,
				thumb: r.thumb,
				fromStyle: true,
			} ) ),
		...ownImages
			.filter( ( i ) => i.role !== 'style' )
			.map( ( i ) => ( {
				id: i.id,
				name: i.name || i.title,
				role: i.role,
				thumb: i.thumb,
				fromStyle: false,
			} ) ),
	].filter( ( m ) => m.name );

	const onMention = ( m ) => {
		if ( m.fromStyle && ! refsLocked && ! selectedRefs.includes( m.id ) ) {
			toggleRef( m.id, true );
		}
	};

	let placeholder = style
		? __(
				'Describe the image, or leave empty for a random one.',
				'creativemash-ai-image-studio'
			)
		: __( 'Describe the image.', 'creativemash-ai-image-studio' );
	if ( isPost ) {
		placeholder = __(
			'Optional, e.g. focus on the people, not the office.',
			'creativemash-ai-image-studio'
		);
	}
	if ( mentions.length ) {
		placeholder +=
			' ' +
			__( 'Type @ to use an image.', 'creativemash-ai-image-studio' );
	}

	const loadPrompt = async () => {
		setPreviewError( '' );
		try {
			const res = await previewPrompt( buildPayload() );
			setPromptPreview( res.prompt );
		} catch ( e ) {
			setPreviewError( errorInfo( e ).message );
		}
	};

	const modelPillLabel = modelLabel(
		config,
		provider,
		model.value,
		model.descriptor
	);

	const styleThumb = ( s ) =>
		( s.references || [] ).find(
			( r ) => ( ! r.role || r.role === 'style' ) && r.thumb
		)?.thumb;
	return (
		<div className="cmais-form">
			<section
				className="cmais-group"
				aria-label={ __(
					'Style and model',
					'creativemash-ai-image-studio'
				) }
			>
				<h3 className="cmais-group__label">
					{ __( 'Style and model', 'creativemash-ai-image-studio' ) }
				</h3>
				<div
					className={ `cmais-row${ narrow ? ' cmais-row--stack' : '' }` }
				>
					<PillMenu
						icon={ palette }
						label={ __( 'Style', 'creativemash-ai-image-studio' ) }
						value={
							style?.name ||
							__( 'No style', 'creativemash-ai-image-studio' )
						}
						disabled={ busy }
					>
						{ ( { onClose } ) => (
							<MenuGroup
								label={ __(
									'Style',
									'creativemash-ai-image-studio'
								) }
							>
								{ config.styles.map( ( s ) =>
									choice(
										s.id,
										s.id === state.styleId,
										<span className="cmais-menu__thumbrow">
											{ styleThumb( s ) ? (
												<img
													src={ styleThumb( s ) }
													alt=""
												/>
											) : (
												<span className="cmais-menu__blank" />
											) }
											<span className="cmais-menu__text">
												<span>{ s.name }</span>
												{ s.description && (
													<small>
														{ s.description }
													</small>
												) }
											</span>
										</span>,
										() => {
											update( { styleId: s.id }, true );
											onClose();
										}
									)
								) }
								{ choice(
									'none',
									! state.styleId,
									<span className="cmais-menu__thumbrow">
										<span className="cmais-menu__blank" />
										<span className="cmais-menu__text">
											<span>
												{ __(
													'No style',
													'creativemash-ai-image-studio'
												) }
											</span>
											<small>
												{ __(
													'Only your prompt',
													'creativemash-ai-image-studio'
												) }
											</small>
										</span>
									</span>,
									() => {
										update( { styleId: 0 }, true );
										onClose();
									}
								) }
							</MenuGroup>
						) }
					</PillMenu>
					<ModelPicker
						config={ config }
						providers={ usable }
						provider={ provider }
						value={ model.value }
						label={ modelPillLabel }
						onPick={ ( p, m ) =>
							update( { provider: p, model: m } )
						}
						placement={ narrow ? 'bottom-start' : 'bottom-end' }
						disabled={ busy }
					/>
				</div>
				{ style?.description && (
					<p className="cmais-form__hint">{ style.description }</p>
				) }
				{ ! config.styles.length && config.canManageStyles && (
					<p className="cmais-form__hint">
						<ExternalLink href={ config.newStyleUrl }>
							{ __(
								'Create your first style',
								'creativemash-ai-image-studio'
							) }
						</ExternalLink>
					</p>
				) }
				{ !! provider &&
					! usable.some( ( p ) => p.id === provider ) && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								"This style's AI provider isn't connected.",
								'creativemash-ai-image-studio'
							) }
						</Notice>
					) }
				{ ( state.provider || state.model ) && (
					<p className="cmais-form__hint">
						{ __(
							'Remembered from last time.',
							'creativemash-ai-image-studio'
						) }{ ' ' }
						<Button
							variant="link"
							onClick={ () =>
								update( { provider: '', model: '' } )
							}
							disabled={ busy }
						>
							{ __( 'Use Auto', 'creativemash-ai-image-studio' ) }
						</Button>
					</p>
				) }
				{ model.unavailable && (
					<Notice status="warning" isDismissible={ false }>
						{ model.fallback
							? sprintf(
									/* translators: 1: model id, 2: model used instead */
									__(
										'%1$s is no longer available, so %2$s will be used.',
										'creativemash-ai-image-studio'
									),
									model.unavailable,
									model.fallback.label
								)
							: sprintf(
									/* translators: %s: model id */
									__(
										'%s is no longer available.',
										'creativemash-ai-image-studio'
									),
									model.unavailable
								) }{ ' ' }
						{ ! model.fallback && (
							<Button
								variant="link"
								onClick={ () => update( { model: 'auto' } ) }
							>
								{ __(
									'Use Auto',
									'creativemash-ai-image-studio'
								) }
							</Button>
						) }
					</Notice>
				) }
				{ provider === 'wordpress' && model.descriptor?.description && (
					// WordPress AI can do less than a key connected here: say what, plainly.
					<p className="cmais-form__hint">
						{ sprintf(
							/* translators: %s: what this connection can do, e.g. "Only 1 reference image…" */
							__(
								'Via WordPress AI: %s',
								'creativemash-ai-image-studio'
							),
							model.descriptor.description
						) }
					</p>
				) }
				{ model.descriptor && ! model.descriptor.verified && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Not yet tested with this plugin.',
							'creativemash-ai-image-studio'
						) }
					</Notice>
				) }
			</section>

			{ ( references.length > 0 || ownOn ) && (
				<References
					references={ references }
					selectedRefs={ selectedRefs }
					onToggle={ toggleRef }
					locked={ refsLocked }
					ownOn={ ownOn }
					ownImages={ ownImages }
					onOwnImages={ ( list ) => update( { ownImages: list } ) }
					maxRefs={ maxRefs }
					softRefs={ softRefs }
					busy={ busy }
				/>
			) }

			<section className="cmais-group">
				<PromptBox
					label={ __( 'Prompt', 'creativemash-ai-image-studio' ) }
					value={ state.direction }
					onChange={ ( v ) => update( { direction: v } ) }
					placeholder={ placeholder }
					rows={ narrow ? 3 : 4 }
					disabled={ busy }
					voice={ voice }
					mentions={ mentions }
					onMention={ onMention }
					footer={
						isPost ? (
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Use post content',
									'creativemash-ai-image-studio'
								) }
								checked={ state.usePostContent }
								onChange={ ( v ) =>
									update( { usePostContent: v } )
								}
								disabled={ busy }
							/>
						) : null
					}
				/>
				{ ! hasSource && isPost && (
					<p className="cmais-form__hint">
						{ __(
							'Write a prompt or turn on "Use post content".',
							'creativemash-ai-image-studio'
						) }
					</p>
				) }
			</section>

			<section
				className="cmais-group"
				aria-label={ __( 'Output', 'creativemash-ai-image-studio' ) }
			>
				<h3 className="cmais-group__label">
					{ __( 'Output', 'creativemash-ai-image-studio' ) }
				</h3>
				<div className="cmais-row cmais-row--wrap">
					{ maxCount > 1 && (
						<div
							className="cmais-stepper"
							role="group"
							aria-label={ __(
								'How many images',
								'creativemash-ai-image-studio'
							) }
						>
							<Button
								icon={ minus }
								iconSize={ 16 }
								label={ __(
									'Fewer',
									'creativemash-ai-image-studio'
								) }
								onClick={ () => update( { count: count - 1 } ) }
								disabled={ busy || count <= 1 }
							/>
							<span aria-live="polite">{ count }</span>
							<Button
								icon={ plus }
								iconSize={ 16 }
								label={ __(
									'More',
									'creativemash-ai-image-studio'
								) }
								onClick={ () => update( { count: count + 1 } ) }
								disabled={ busy || count >= maxCount }
							/>
						</div>
					) }

					{ caps && (
						<SizePicker
							config={ config }
							sizeChoice={ state.sizeChoice }
							output={ state.output }
							caps={ caps }
							onChange={ ( key, changes ) =>
								update( {
									sizeChoice: key,
									output: { ...state.output, ...changes },
								} )
							}
							disabled={ busy }
						/>
					) }

					{ caps && showQuality && (
						<QualityPicker
							config={ config }
							levels={ qualities }
							value={ state.output.quality }
							onChange={ ( q ) => setOutput( 'quality', q ) }
							footer={
								hasEstimate && (
									<p className="cmais-menu__foot cmais-form__hint">
										{ sprintf(
											/* translators: %s: estimated cost, e.g. $0.04 */ __(
												'Est. %s per image (not your bill)',
												'creativemash-ai-image-studio'
											),
											formatCost( estimate )
										) }
									</p>
								)
							}
							disabled={ busy }
						/>
					) }
				</div>

				<Button
					variant="link"
					className="cmais-more-toggle"
					onClick={ () => setShowMore( ! showMore ) }
					aria-expanded={ showMore }
				>
					{ showMore
						? __( 'Fewer options', 'creativemash-ai-image-studio' )
						: __( 'More options', 'creativemash-ai-image-studio' ) }
					<Icon
						icon={ showMore ? navArrowUp : navArrowDown }
						size={ 16 }
					/>
				</Button>

				{ showMore && (
					<div className="cmais-more">
						<PromptBox
							label={ __(
								'Things to avoid',
								'creativemash-ai-image-studio'
							) }
							value={ state.negative }
							onChange={ ( v ) => update( { negative: v } ) }
							rows={ narrow ? 3 : 4 }
							disabled={ busy }
							voice={ voice }
						/>
						{ caps && (
							<div
								className={ `cmais-row${ narrow ? ' cmais-row--stack' : '' }` }
							>
								<FormatPicker
									value={ state.output.format }
									onChange={ ( f ) =>
										setOutput( 'format', f )
									}
									disabled={ busy }
								/>
							</div>
						) }
						{ lossy && (
							<RangeControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={
									state.output.format === 'webp'
										? __(
												'WebP quality',
												'creativemash-ai-image-studio'
											)
										: __(
												'JPEG quality',
												'creativemash-ai-image-studio'
											)
								}
								value={ state.output.compression || 82 }
								onChange={ ( v ) =>
									setOutput( 'compression', v || 0 )
								}
								min={ 1 }
								max={ 100 }
								allowReset
								resetFallbackValue={ 82 }
								disabled={ busy }
							/>
						) }
						<div>
							<Button
								className="cmais-soft-button"
								icon={ eye }
								iconSize={ 18 }
								onClick={ loadPrompt }
								disabled={ busy || ! hasSource }
							>
								{ __(
									'Preview final prompt',
									'creativemash-ai-image-studio'
								) }
							</Button>
						</div>
						{ previewError && (
							<Notice status="error" isDismissible={ false }>
								{ previewError }
							</Notice>
						) }
						{ promptPreview !== null && (
							<div className="cmais-final">
								<div className="cmais-final__head">
									<span>
										{ editingPrompt
											? __(
													'Final prompt (edited)',
													'creativemash-ai-image-studio'
												)
											: __(
													'Final prompt',
													'creativemash-ai-image-studio'
												) }
									</span>
									{ editingPrompt && (
										<Button
											variant="link"
											onClick={ () => {
												update( {
													promptOverride: null,
												} );
												setEditingPrompt( false );
											} }
										>
											{ __(
												'Reset',
												'creativemash-ai-image-studio'
											) }
										</Button>
									) }
								</div>
								<div
									className={ `cmais-final__box${ editingPrompt ? ' is-editing' : '' }` }
								>
									<textarea
										className="cmais-final__text"
										aria-label={ __(
											'Final prompt',
											'creativemash-ai-image-studio'
										) }
										value={
											state.promptOverride ??
											promptPreview
										}
										readOnly={ ! editingPrompt }
										onChange={ ( e ) =>
											update( {
												promptOverride: e.target.value,
											} )
										}
										rows={ 9 }
									/>
									<span className="cmais-final__tools">
										<CopyButton
											text={
												state.promptOverride ??
												promptPreview
											}
										/>
										{ ! editingPrompt && (
											<Button
												className="cmais-final__edit"
												icon={ editPencil }
												iconSize={ 16 }
												label={ __(
													'Edit prompt',
													'creativemash-ai-image-studio'
												) }
												onClick={ () => {
													update( {
														promptOverride:
															state.promptOverride ??
															promptPreview,
													} );
													setEditingPrompt( true );
												} }
											/>
										) }
									</span>
								</div>
								{ editingPrompt && (
									<p className="cmais-form__hint">
										{ __(
											'Used for this image only.',
											'creativemash-ai-image-studio'
										) }
									</p>
								) }
							</div>
						) }
					</div>
				) }
			</section>

			<div className="cmais-generate-row">
				<Button
					variant="primary"
					className="cmais-generate"
					onClick={ onGenerate }
					disabled={ ! canGenerate }
					isBusy={ busy }
					__next40pxDefaultSize
				>
					<span>
						{ busy &&
							__(
								'Generating…',
								'creativemash-ai-image-studio'
							) }
						{ ! busy &&
							count === 1 &&
							__(
								'Generate image',
								'creativemash-ai-image-studio'
							) }
						{ ! busy &&
							count > 1 &&
							sprintf(
								/* translators: %d: number of images */ __(
									'Generate %d images',
									'creativemash-ai-image-studio'
								),
								count
							) }
					</span>
					{ hasEstimate && ! busy && (
						<span
							className="cmais-generate__cost"
							title={ __(
								'Estimated cost, not your bill',
								'creativemash-ai-image-studio'
							) }
						>
							{ sprintf(
								/* translators: %s: estimated cost, e.g. $0.04 */ __(
									'Est. %s',
									'creativemash-ai-image-studio'
								),
								formatCost( estimate * count )
							) }
						</span>
					) }
				</Button>
				{ onStop && (
					<Button
						variant="secondary"
						className="cmais-stop"
						onClick={ onStop }
						title={ __(
							'Stops waiting. The AI may still charge for this image.',
							'creativemash-ai-image-studio'
						) }
						__next40pxDefaultSize
					>
						{ __( 'Stop', 'creativemash-ai-image-studio' ) }
					</Button>
				) }
			</div>
		</div>
	);
}
