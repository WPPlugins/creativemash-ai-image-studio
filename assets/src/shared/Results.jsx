import { ExternalLink, Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import ResultCard, { PendingCard, SavedCard } from './ResultCard';

/**
 * Everything generated so far: the current options (unsaved) and images saved this session.
 * Beside the panel in the Studio, under it on narrow screens and in the editor sidebar.
 */
export default function Results( {
	mode,
	candidates,
	savedList,
	busy,
	busyId,
	busyLabel,
	live,
	altText,
	voice,
	features,
	onAccept,
	onRefine,
	onRegenerate,
	onDiscard,
	onSuggestAlt,
	saved,
	onDismissSaved,
	onRemoveSaved,
	imagesUrl,
} ) {
	const isPost = mode === 'post';
	// A fresh generation is running (work on one image marks its own card instead).
	const pending = !! busy && ! busyId;

	if ( ! candidates.length && ! savedList.length && ! pending && ! saved ) {
		return isPost ? null : (
			<section
				className="cmais-results"
				aria-label={ __( 'Results', 'creativemash-ai-image-studio' ) }
			>
				<p className="cmais-results__empty">
					{ __(
						'Your images will appear here.',
						'creativemash-ai-image-studio'
					) }
				</p>
				{ imagesUrl && (
					<p className="cmais-results__more">
						<a href={ imagesUrl }>
							{ __(
								'See all images',
								'creativemash-ai-image-studio'
							) }
						</a>
					</p>
				) }
			</section>
		);
	}

	return (
		<section
			className="cmais-results"
			aria-label={ __( 'Results', 'creativemash-ai-image-studio' ) }
		>
			{ saved && isPost && (
				<Notice status="success" onRemove={ onDismissSaved }>
					{ saved.featured_set
						? __(
								'Saved and set as the featured image.',
								'creativemash-ai-image-studio'
							)
						: __(
								'Saved to the Media Library.',
								'creativemash-ai-image-studio'
							) }{ ' ' }
					{ saved.attachment?.edit_url && (
						<ExternalLink href={ saved.attachment.edit_url }>
							{ __(
								'View image',
								'creativemash-ai-image-studio'
							) }
						</ExternalLink>
					) }
				</Notice>
			) }

			{ ( candidates.length > 0 || pending ) && (
				<div className="cmais-results__grid">
					{ pending && (
						<PendingCard live={ live } label={ busyLabel } />
					) }
					{ candidates.map( ( c ) => (
						<ResultCard
							key={ c.id }
							candidate={ c }
							mode={ mode }
							busy={ busyId === c.id }
							busyLabel={ busyLabel }
							live={ busyId === c.id ? live : null }
							suggestedAlt={ altText[ c.id ] }
							canSuggestAlt={
								!! features?.alt_text?.enabled &&
								! altText[ c.id ]
							}
							onSuggestAlt={ () => onSuggestAlt( c.id ) }
							voice={ voice }
							onAccept={ ( options ) => onAccept( c, options ) }
							onRefine={ ( instruction ) =>
								onRefine( c, instruction )
							}
							onRegenerate={ () => onRegenerate( c ) }
							onDiscard={ () => onDiscard( c ) }
							disabled={ !! busy }
						/>
					) ) }
				</div>
			) }

			{ savedList.length > 0 && (
				<div className="cmais-results__grid cmais-results__grid--saved">
					{ savedList.map( ( item ) => (
						<SavedCard
							key={ item.at }
							item={ item }
							onRemove={ () => onRemoveSaved( item.at ) }
						/>
					) ) }
				</div>
			) }

			{ imagesUrl && (
				<p className="cmais-results__more">
					<a href={ imagesUrl }>
						{ __(
							'See all images',
							'creativemash-ai-image-studio'
						) }
					</a>
				</p>
			) }
		</section>
	);
}
