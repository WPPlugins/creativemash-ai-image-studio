import {
	Button,
	DropdownMenu,
	ExternalLink,
	MenuGroup,
	MenuItem,
	Modal,
	Notice,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import VoiceTextarea from './VoiceTextarea';
import { formatCost } from './format';
import { download, moreHoriz, xmark } from './icons';

/** "Model · 1024×1024 · est. $0.04" for a candidate (the cost only when estimates are on). */
function Meta( { candidate } ) {
	return (
		<p className="cmais-result__meta">
			<span>{ candidate.model_label }</span>
			<span>
				{ candidate.width || 0 }×{ candidate.height || 0 }
			</span>
			{ candidate.cost !== null && candidate.cost !== undefined && (
				<span
					title={ __(
						'Estimated cost, not your bill',
						'creativemash-ai-image-studio'
					) }
				>
					{ sprintf(
						/* translators: %s: estimated cost, e.g. $0.04 */
						__( 'est. %s', 'creativemash-ai-image-studio' ),
						formatCost( candidate.cost )
					) }
				</span>
			) }
		</p>
	);
}

/**
 * One unsaved image: a clean card (image, save, refine, more) that opens a larger view
 * with the alt text and every action.
 */
export default function ResultCard( {
	candidate,
	mode,
	busy,
	busyLabel,
	live,
	suggestedAlt,
	canSuggestAlt,
	onSuggestAlt,
	voice,
	onAccept,
	onRefine,
	onRegenerate,
	onDiscard,
	disabled,
} ) {
	const [ open, setOpen ] = useState( false );
	const [ confirming, setConfirming ] = useState( false );
	const [ refining, setRefining ] = useState( false );
	const [ instruction, setInstruction ] = useState( '' );
	const [ alt, setAlt ] = useState( '' );
	const [ altTouched, setAltTouched ] = useState( false );

	// Fill in automatic alt text (Settings > Features) unless the editor has typed their own.
	useEffect( () => {
		if ( suggestedAlt && ! altTouched ) {
			setAlt( suggestedAlt );
		}
	}, [ suggestedAlt, altTouched ] );

	const isPost = mode === 'post';
	const off = disabled || busy;
	const src = busy && live?.url ? live.url : candidate.image_url;

	const submitRefine = () => {
		if ( instruction.trim() ) {
			onRefine( instruction.trim() ).then( ( ok ) => {
				if ( ok ) {
					setInstruction( '' );
					setRefining( false );
				}
			} );
		}
	};

	const accept = ( setFeatured ) => {
		setOpen( false );
		onAccept( { set_featured: setFeatured, alt } );
	};

	const primary = isPost ? (
		<Button
			variant="secondary"
			className="cmais-result__main"
			onClick={ () => accept( true ) }
			disabled={ off }
			__next40pxDefaultSize
		>
			{ __( 'Set featured image', 'creativemash-ai-image-studio' ) }
		</Button>
	) : (
		<Button
			variant="secondary"
			className="cmais-result__main"
			onClick={ () => accept( false ) }
			disabled={ off }
			__next40pxDefaultSize
		>
			{ __( 'Save to Media Library', 'creativemash-ai-image-studio' ) }
		</Button>
	);

	const refineButton = (
		<Button
			variant="secondary"
			onClick={ () => setRefining( ! refining ) }
			disabled={ off || ! candidate.can_refine }
			aria-expanded={ refining }
			label={
				candidate.can_refine
					? undefined
					: __(
							"This model can't refine images",
							'creativemash-ai-image-studio'
						)
			}
			showTooltip={ ! candidate.can_refine }
			__next40pxDefaultSize
		>
			{ __( 'Refine', 'creativemash-ai-image-studio' ) }
		</Button>
	);

	const refineBox = refining && (
		<div className="cmais-result__refine">
			<VoiceTextarea
				voice={ voice }
				label={ __(
					'What should change?',
					'creativemash-ai-image-studio'
				) }
				placeholder={ __(
					'e.g. Make the figures smaller and add more space on the left.',
					'creativemash-ai-image-studio'
				) }
				value={ instruction }
				onChange={ setInstruction }
				rows={ 3 }
				disabled={ off }
			/>
			<Button
				variant="primary"
				onClick={ submitRefine }
				disabled={ off || ! instruction.trim() }
				__next40pxDefaultSize
			>
				{ __( 'Refine', 'creativemash-ai-image-studio' ) }
			</Button>
		</div>
	);

	return (
		<article
			className={ `cmais-result${ busy ? ' is-busy' : '' }` }
			aria-busy={ busy }
		>
			<div className="cmais-result__frame">
				<button
					type="button"
					className="cmais-result__open"
					onClick={ () => setOpen( true ) }
					disabled={ busy }
					aria-label={ __(
						'View larger',
						'creativemash-ai-image-studio'
					) }
				>
					<img
						src={ src }
						alt=""
						width={ candidate.width || undefined }
						height={ candidate.height || undefined }
					/>
				</button>
				{ ! busy && (
					<Button
						className="cmais-result__remove"
						icon={ xmark }
						iconSize={ 18 }
						size="small"
						label={ __(
							'Discard',
							'creativemash-ai-image-studio'
						) }
						onClick={ () => setConfirming( true ) }
						disabled={ off }
					/>
				) }
				{ confirming && (
					<Modal
						title={ __(
							'Discard this preview?',
							'creativemash-ai-image-studio'
						) }
						onRequestClose={ () => setConfirming( false ) }
						size="small"
					>
						<p>
							{ isPost
								? __(
										"It's removed from this post. It's still listed on the Images page.",
										'creativemash-ai-image-studio'
									)
								: __(
										"It's removed from the Studio. It's still listed on the Images page.",
										'creativemash-ai-image-studio'
									) }
						</p>
						<div className="cmais-confirm__actions">
							<Button
								variant="tertiary"
								onClick={ () => setConfirming( false ) }
								__next40pxDefaultSize
							>
								{ __(
									'Cancel',
									'creativemash-ai-image-studio'
								) }
							</Button>
							<Button
								variant="primary"
								isDestructive
								onClick={ () => {
									setConfirming( false );
									onDiscard();
								} }
								__next40pxDefaultSize
							>
								{ __(
									'Discard',
									'creativemash-ai-image-studio'
								) }
							</Button>
						</div>
					</Modal>
				) }
				{ busy && (
					<div className="cmais-result__overlay">
						<Spinner />
						{ live?.url
							? sprintf(
									/* translators: 1: step, 2: total */
									__(
										'Preview %1$d of %2$d',
										'creativemash-ai-image-studio'
									),
									live.step,
									live.total
								)
							: busyLabel }
					</div>
				) }
			</div>

			<Meta candidate={ candidate } />

			{ ( candidate.warnings || [] ).map( ( w ) => (
				<Notice key={ w } status="warning" isDismissible={ false }>
					{ w }
				</Notice>
			) ) }

			<div className="cmais-result__actions">
				{ primary }
				{ refineButton }
				<DropdownMenu
					icon={ moreHoriz }
					label={ __(
						'More actions',
						'creativemash-ai-image-studio'
					) }
					toggleProps={ {
						disabled: off,
						__next40pxDefaultSize: true,
					} }
					popoverProps={ { placement: 'bottom-end' } }
				>
					{ ( { onClose } ) => (
						<MenuGroup>
							{ isPost && (
								<MenuItem
									onClick={ () => {
										onClose();
										accept( false );
									} }
								>
									{ __(
										'Save to Media Library',
										'creativemash-ai-image-studio'
									) }
								</MenuItem>
							) }
							<MenuItem
								onClick={ () => {
									onClose();
									onRegenerate();
								} }
							>
								{ __(
									'Regenerate',
									'creativemash-ai-image-studio'
								) }
							</MenuItem>
							<MenuItem
								isDestructive
								onClick={ () => {
									onClose();
									onDiscard();
								} }
							>
								{ __(
									'Discard',
									'creativemash-ai-image-studio'
								) }
							</MenuItem>
						</MenuGroup>
					) }
				</DropdownMenu>
			</div>

			{ ! open && refineBox }

			{ open && (
				<Modal
					title={ __( 'Preview', 'creativemash-ai-image-studio' ) }
					onRequestClose={ () => setOpen( false ) }
					size="large"
					className="cmais-lightbox"
				>
					<div className="cmais-lightbox__body">
						<div
							className={ `cmais-lightbox__image${ busy ? ' is-busy' : '' }` }
						>
							<img src={ src } alt={ alt || '' } />
							{ busy && (
								<div className="cmais-result__overlay">
									<Spinner /> { busyLabel }
								</div>
							) }
						</div>
						<div className="cmais-lightbox__side">
							<Meta candidate={ candidate } />
							<div className="cmais-result__alt">
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									label={ __(
										'Alt text',
										'creativemash-ai-image-studio'
									) }
									value={ alt }
									onChange={ ( v ) => {
										setAlt( v );
										setAltTouched( true );
									} }
									disabled={ off }
								/>
								{ canSuggestAlt && (
									<Button
										variant="tertiary"
										size="compact"
										onClick={ onSuggestAlt }
										disabled={ off }
									>
										{ __(
											'Write with AI',
											'creativemash-ai-image-studio'
										) }
									</Button>
								) }
							</div>
							<div className="cmais-lightbox__actions">
								{ primary }
								{ isPost && (
									<Button
										variant="secondary"
										onClick={ () => accept( false ) }
										disabled={ off }
										__next40pxDefaultSize
									>
										{ __(
											'Save to Media Library',
											'creativemash-ai-image-studio'
										) }
									</Button>
								) }
								{ refineButton }
								<Button
									variant="secondary"
									onClick={ onRegenerate }
									disabled={ off }
									__next40pxDefaultSize
								>
									{ __(
										'Regenerate',
										'creativemash-ai-image-studio'
									) }
								</Button>
								<Button
									variant="tertiary"
									href={ candidate.image_url }
									download
									icon={ download }
									disabled={ off }
									__next40pxDefaultSize
								>
									{ __(
										'Download',
										'creativemash-ai-image-studio'
									) }
								</Button>
								<Button
									variant="tertiary"
									isDestructive
									onClick={ () => {
										setOpen( false );
										onDiscard();
									} }
									disabled={ off }
									__next40pxDefaultSize
								>
									{ __(
										'Discard',
										'creativemash-ai-image-studio'
									) }
								</Button>
							</div>
							{ refineBox }
						</div>
					</div>
				</Modal>
			) }
		</article>
	);
}

/** A request that is still running: the provider's rough preview, or a spinner. */
export function PendingCard( { live, label } ) {
	return (
		<article
			className="cmais-result cmais-result--pending"
			aria-busy="true"
		>
			<div className="cmais-result__frame">
				{ live?.url && <img src={ live.url } alt="" /> }
				<div className="cmais-result__pending" role="status">
					<Spinner />
					{ live?.url
						? sprintf(
								/* translators: 1: step, 2: total */
								__(
									'Preview %1$d of %2$d',
									'creativemash-ai-image-studio'
								),
								live.step,
								live.total
							)
						: label }
				</div>
			</div>
		</article>
	);
}

/** An image saved to the Media Library earlier in this session. */
export function SavedCard( { item, onRemove } ) {
	const [ open, setOpen ] = useState( false );
	const a = item.attachment;
	const label = item.featured_set
		? __( 'Saved as featured image', 'creativemash-ai-image-studio' )
		: __( 'Saved', 'creativemash-ai-image-studio' );
	return (
		<article className="cmais-result cmais-result--saved">
			<div className="cmais-result__frame">
				<button
					type="button"
					className="cmais-result__open"
					onClick={ () => setOpen( true ) }
					aria-label={ __(
						'View larger',
						'creativemash-ai-image-studio'
					) }
				>
					<img src={ a.thumbnail || a.url } alt="" />
				</button>
				{ /* Only hides it here: the image stays in the Media Library. */ }
				<Button
					className="cmais-result__remove"
					icon={ xmark }
					iconSize={ 18 }
					size="small"
					label={ __(
						'Remove from list',
						'creativemash-ai-image-studio'
					) }
					onClick={ onRemove }
				/>
			</div>
			<p className="cmais-result__meta">
				<span className="cmais-badge">{ label }</span>
				{ item.model_label && <span>{ item.model_label }</span> }
				{ item.width > 0 && (
					<span>
						{ item.width }×{ item.height }
					</span>
				) }
			</p>
			{ open && (
				<Modal
					title={ label }
					onRequestClose={ () => setOpen( false ) }
					size="large"
					className="cmais-lightbox"
				>
					<div className="cmais-lightbox__body">
						<div className="cmais-lightbox__image">
							<img src={ a.url } alt="" />
						</div>
						<div className="cmais-lightbox__side">
							<ExternalLink href={ a.edit_url }>
								{ __(
									'View in Media Library',
									'creativemash-ai-image-studio'
								) }
							</ExternalLink>
						</div>
					</div>
				</Modal>
			) }
		</article>
	);
}
