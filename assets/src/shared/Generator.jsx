import { ExternalLink, Notice, Spinner } from '@wordpress/components';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import * as api from './api';
import {
	coerceOutput,
	effectiveModel,
	effectiveProvider,
	imageCount,
	outputFromStyle,
	sizeChoiceForStyle,
	usableProviders,
} from './capabilities';
import GeneratorForm from './GeneratorForm';
import Results from './Results';
import { styleForContext } from './locationRules';

function initialState( config, context, reuse = null ) {
	// "Use again" from the Images page: that image's prompt, style and AI.
	const reused =
		reuse && config.styles.find( ( s ) => s.id === reuse.styleId );
	if ( reuse ) {
		return {
			...stateForStyle(
				config,
				reused ||
					config.styles.find(
						( s ) => s.id === config.defaultStyleId
					) ||
					config.styles[ 0 ] ||
					null,
				reuse
			),
			styleTouched: true,
		};
	}
	// A style whose own rules match this post, else the site default, else the first style.
	const ctxStyle = context ? styleForContext( config, context ) : null;
	const style =
		config.styles.find( ( s ) => s.id === ctxStyle ) ||
		config.styles.find( ( s ) => s.id === config.defaultStyleId ) ||
		config.styles[ 0 ] ||
		null;
	// This person's last AI choice, if they changed it before.
	return stateForStyle( config, style, config.userChoice || {} );
}

function stateForStyle( config, style, keep = {} ) {
	const sizeChoice = sizeChoiceForStyle( config, style );
	const output = outputFromStyle( style );
	if ( sizeChoice.startsWith( 'preset:' ) ) {
		output.preset = sizeChoice.slice( 7 );
		output.width = 0;
		output.height = 0;
	} else if ( sizeChoice === 'custom' && ! output.width ) {
		output.width = 1200;
		output.height = 675;
	}
	return {
		styleId: style?.id || 0,
		provider: keep.provider || '',
		model: keep.model || '',
		usePostContent: style ? !! style.use_post_content : true,
		direction: keep.direction || '',
		negative: keep.negative || '',
		output,
		sizeChoice,
		referenceIds: null,
		// The person's own images ({ id, thumb, title, role, name }); kept when the style changes.
		ownImages: keep.ownImages || [],
		count: keep.count || 1,
		promptOverride: null,
	};
}

/**
 * The full generation workflow, shared by the block editor, Classic Editor and Studio.
 *
 * @param {Object}   props
 * @param {string}   props.mode       'post' or 'studio'.
 * @param {Function} props.getSource  Returns the current (unsaved) editor content. Post mode only.
 * @param {Function} props.onAccepted Called with the server result after saving.
 * @param {Object}   props.reuse      Studio only: an earlier image's prompt, style and AI to start from.
 */
// Survives the panel unmounting (e.g. switching the sidebar between Post and Block tabs).
const memory = {};

export default function Generator( {
	mode,
	getSource,
	onAccepted,
	postId = 0,
	context = null,
	wide = false,
	reuse = null,
} ) {
	const kept = memory[ mode ] || {};
	const [ config, setConfig ] = useState( kept.config || null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ state, setState ] = useState( kept.state || null );
	// The current, unsaved options. Several can come back from one request.
	const [ candidates, setCandidates ] = useState( kept.candidates || [] );
	// Images saved to the Media Library this session, newest first.
	const [ savedList, setSavedList ] = useState( kept.savedList || [] );
	const [ live, setLive ] = useState( null );
	const [ altText, setAltText ] = useState( {} );
	const [ saved, setSaved ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	// The option being refined, so only its card shows as busy.
	const [ busyId, setBusyId ] = useState( null );
	// Whether the running action is an AI request that Stop applies to.
	const [ stoppable, setStoppable ] = useState( false );
	// Counts runs, so Stop can make a late answer stale.
	const runNo = useRef( 0 );
	// Stops the live-preview polling of the current run.
	const watchStop = useRef( null );
	const [ error, setError ] = useState( null );
	// Where results appear, so a new one can be scrolled into view in the narrow sidebar.
	const resultsRef = useRef( null );
	const mounted = useRef( true );

	useEffect( () => {
		memory[ mode ] = { config, state, candidates, savedList };
	}, [ mode, config, state, candidates, savedList ] );

	// Automatic alt text (Settings > Features): for the first option, and on request for the rest.
	const altRequested = useRef( {} );
	const requestAlt = useCallback( ( id ) => {
		if ( ! id || altRequested.current[ id ] ) {
			return;
		}
		altRequested.current[ id ] = true;
		api.altText( id )
			.then(
				( res ) =>
					mounted.current &&
					res.alt &&
					setAltText( ( prev ) => ( { ...prev, [ id ]: res.alt } ) )
			)
			.catch( () => {
				altRequested.current[ id ] = false;
			} );
	}, [] );
	// A fresh generation in the sidebar: bring its card into view if it's below the fold.
	const freshRun = !! busy && ! busyId;
	useEffect( () => {
		if ( mode !== 'post' || ! freshRun ) {
			return undefined;
		}
		// Wait for the "generating" card to be drawn, then bring it into view.
		const timer = window.setTimeout(
			() => resultsRef.current?.scrollIntoView( { block: 'nearest' } ),
			100
		);
		return () => window.clearTimeout( timer );
	}, [ mode, freshRun ] );

	const firstId = candidates[ 0 ]?.id;
	useEffect( () => {
		if ( config?.features?.alt_text?.enabled && firstId ) {
			requestAlt( firstId );
		}
	}, [ firstId, config, requestAlt ] );

	/**
	 * Add a new result (one image, or a set of options) to the top. Earlier previews stay
	 * underneath until they are saved, discarded or expire.
	 */
	const showResult = ( result ) => {
		const list = result.options?.length ? result.options : [ result ];
		setCandidates( ( current ) => [
			...list,
			...current.filter( ( c ) => ! list.some( ( n ) => n.id === c.id ) ),
		] );
		return list;
	};

	/** Remove one option from view (after saving or discarding it). */
	const dropCandidate = ( id ) => {
		setCandidates( ( list ) => list.filter( ( c ) => c.id !== id ) );
	};

	useEffect( () => {
		mounted.current = true;
		if ( kept.config ) {
			return () => {
				mounted.current = false;
			};
		}
		api.getConfig( postId )
			.then( ( c ) => {
				if ( mounted.current ) {
					setConfig( c );
					setState(
						initialState( c, context || c.postContext, reuse )
					);
				}
			} )
			.catch(
				( e ) =>
					mounted.current &&
					setLoadError( api.errorInfo( e ).message )
			);
		// Unsaved previews from before the page was reloaded come back, newest first.
		api.listPreviews( postId )
			.then( ( items ) => {
				if (
					mounted.current &&
					Array.isArray( items ) &&
					items.length
				) {
					setCandidates( ( current ) => [
						...current,
						...items.filter(
							( i ) => ! current.some( ( c ) => c.id === i.id )
						),
					] );
				}
			} )
			.catch( () => {} );
		return () => {
			mounted.current = false;
		};
		// Load once when the panel opens; later post changes are followed by the effect below.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const style = useMemo(
		() => config?.styles.find( ( s ) => s.id === state?.styleId ) || null,
		[ config, state?.styleId ]
	);
	const provider =
		config && state
			? effectiveProvider( config, style, state.provider )
			: '';
	const model = useMemo(
		() =>
			config && state
				? effectiveModel( config, style, provider, state.model )
				: {
						value: '',
						descriptor: null,
						unavailable: '',
						fallback: null,
					},
		// Only the chosen model matters here, not every change to the form.
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[ config, style, provider, state?.model ]
	);
	const caps = model.descriptor?.capabilities;

	// Keep output settings within what the chosen model supports.
	useEffect( () => {
		if ( ! state || ! caps ) {
			return;
		}
		const next = coerceOutput( state.output, caps );
		if ( JSON.stringify( next ) !== JSON.stringify( state.output ) ) {
			setState( ( s ) => ( { ...s, output: next } ) );
		}
	}, [ caps, state ] );

	// Live: if the post's terms/template change and nobody picked a style yet, follow the rules.
	const contextKey = JSON.stringify( context );
	useEffect( () => {
		if ( ! config || ! state || ! context || state.styleTouched ) {
			return;
		}
		const id = styleForContext( config, context ) ?? config.defaultStyleId;
		const next = config.styles.find( ( s ) => s.id === id );
		if ( next && next.id !== state.styleId ) {
			setState( ( s ) => ( {
				...stateForStyle( config, next, s ),
				styleTouched: false,
			} ) );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ contextKey, config ] );

	const update = useCallback(
		( patch, styleChanged = false ) => {
			setState( ( s ) => {
				if ( styleChanged ) {
					const nextStyle =
						config.styles.find( ( x ) => x.id === patch.styleId ) ||
						null;
					return {
						...stateForStyle( config, nextStyle, {
							direction: s.direction,
							negative: s.negative,
							provider: s.provider,
							model: s.model,
							ownImages: s.ownImages,
							count: s.count,
						} ),
						styleTouched: true,
					};
				}
				return { ...s, ...patch };
			} );
		},
		[ config ]
	);

	const buildPayload = useCallback( () => {
		const payload = {
			client_request_id: api.requestId(),
			// The model may make fewer at once than were picked for the last one.
			count: imageCount( config, caps, state.count ),
			style_id: state.styleId,
			provider: state.provider,
			model: state.model,
			use_post_content: mode === 'post' && state.usePostContent,
			// The prompt counts as direction whenever there is one.
			use_direction:
				mode === 'post' ? state.direction.trim() !== '' : true,
			direction: state.direction,
			negative: state.negative,
			source: mode === 'post' && getSource ? getSource() : {},
			output: state.output,
			prompt_override: state.promptOverride || '',
		};
		if ( state.referenceIds !== null ) {
			payload.reference_ids = state.referenceIds;
		}
		const ownStyle = config?.styles?.find(
			( s ) => s.id === state.styleId
		);
		if (
			config?.features?.own_images?.enabled &&
			! ownStyle?.lock_own &&
			state.ownImages?.length
		) {
			payload.own_images = state.ownImages.map(
				( { id, role, name } ) => ( { id, role, name } )
			);
		}
		return payload;
	}, [ state, mode, getSource, config, caps ] );

	/**
	 * While a request runs, poll for the provider's in-progress previews (Settings > Features).
	 * The run stops it when it ends, or Stop does.
	 */
	const watchProgress = ( clientId ) => {
		if (
			! config?.features?.live_preview?.enabled ||
			! caps?.max_partial_images
		) {
			return;
		}
		let stopped = false;
		let timer;
		const tick = async () => {
			if ( stopped ) {
				return;
			}
			try {
				const p = await api.getProgress( clientId );
				if ( ! stopped && mounted.current && p.step > 0 ) {
					setLive( p );
				}
			} catch {
				// Previews are a nice-to-have; ignore polling errors.
			}
			if ( ! stopped ) {
				timer = setTimeout( tick, 1500 );
			}
		};
		timer = setTimeout( tick, 1500 );
		const stop = () => {
			if ( stopped ) {
				return;
			}
			stopped = true;
			clearTimeout( timer );
			setLive( null );
		};
		watchStop.current = stop;
	};

	/**
	 * Run one action. `fn` gets `current()`, false once the person pressed Stop
	 * (or started something else), so a late answer can be thrown away.
	 */
	const run = async ( label, fn, id = null, canStop = false ) => {
		const no = ++runNo.current;
		const current = () => mounted.current && no === runNo.current;
		setBusy( label );
		setBusyId( id );
		setStoppable( canStop );
		setError( null );
		try {
			return await fn( current );
		} catch ( e ) {
			if ( current() ) {
				setError( api.errorInfo( e ) );
			}
			return null;
		} finally {
			if ( no === runNo.current ) {
				watchStop.current?.();
			}
			if ( current() ) {
				setBusy( '' );
				setBusyId( null );
				setStoppable( false );
			}
		}
	};

	/** Stop waiting. The AI can't be stopped, so its images are discarded when they arrive. */
	const stopRun = () => {
		runNo.current++;
		watchStop.current?.();
		setBusy( '' );
		setBusyId( null );
		setStoppable( false );
	};

	/** Throw away images that came back after Stop. */
	const discardLate = ( list, keepId = null ) =>
		list
			.filter( ( c ) => c?.id && c.id !== keepId )
			.forEach( ( c ) => api.discard( c.id, true ).catch( () => {} ) );

	const generate = () =>
		run(
			__( 'Generating…', 'creativemash-ai-image-studio' ),
			async ( current ) => {
				const payload = buildPayload();
				watchProgress( payload.client_request_id );
				const result = await api.createGeneration( payload );
				if ( ! current() ) {
					discardLate(
						result.options?.length ? result.options : [ result ]
					);
					return;
				}
				showResult( result );
				setSaved( null );
			},
			null,
			true
		);

	const regenerate = ( candidate ) =>
		run(
			__( 'Generating a new version…', 'creativemash-ai-image-studio' ),
			async ( current ) => {
				const clientId = api.requestId();
				watchProgress( clientId );
				const result = await api.regenerate( candidate.id, {
					client_request_id: clientId,
					source: mode === 'post' && getSource ? getSource() : {},
				} );
				// The new version (or versions) takes the place of this image only.
				const fresh = result.options?.length
					? result.options
					: [ result ];
				if ( ! current() ) {
					discardLate( fresh, candidate.id );
					return;
				}
				setCandidates( ( list ) =>
					list.flatMap( ( c ) =>
						c.id === candidate.id ? fresh : [ c ]
					)
				);
				api.discard( candidate.id ).catch( () => {} );
			},
			candidate.id,
			true
		);

	const refine = ( candidate, instruction ) =>
		run(
			__( 'Applying your change…', 'creativemash-ai-image-studio' ),
			async ( current ) => {
				const clientId = api.requestId();
				watchProgress( clientId );
				const result = await api.refine( candidate.id, {
					instruction,
					client_request_id: clientId,
					source: mode === 'post' && getSource ? getSource() : {},
				} );
				if ( ! current() ) {
					discardLate( [ result ], candidate.id );
					return false;
				}
				// The refined image takes the place of the option it came from.
				setCandidates( ( list ) =>
					list.map( ( c ) => ( c.id === candidate.id ? result : c ) )
				);
				return true;
			},
			candidate.id,
			true
		).then( Boolean );

	const acceptCandidate = ( candidate, options ) =>
		run(
			__(
				'Saving to the Media Library…',
				'creativemash-ai-image-studio'
			),
			async () => {
				const result = await api.accept( candidate.id, options );
				setSaved( result );
				if ( result.attachment ) {
					setSavedList( ( list ) => [
						{ ...result, at: Date.now() },
						...list,
					] );
				}
				dropCandidate( candidate.id );
				if ( onAccepted ) {
					onAccepted( result );
				}
			},
			candidate.id
		);

	const discardCandidate = ( candidate ) =>
		run(
			__( 'Discarding…', 'creativemash-ai-image-studio' ),
			async () => {
				await api.discard( candidate.id );
				dropCandidate( candidate.id );
			},
			candidate.id
		);

	if ( loadError ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ loadError }
			</Notice>
		);
	}
	if ( ! config || ! state ) {
		return (
			<div className="cmais-loading">
				<Spinner /> { __( 'Loading…', 'creativemash-ai-image-studio' ) }
			</div>
		);
	}

	if ( ! usableProviders( config ).length ) {
		return (
			<div className="cmais-generator cmais-generator--empty">
				<p>
					{ __(
						'No AI provider is connected.',
						'creativemash-ai-image-studio'
					) }
				</p>
				{ config.canManageSettings ? (
					<ExternalLink href={ config.setupUrl }>
						{ __(
							'Connect OpenAI or Google',
							'creativemash-ai-image-studio'
						) }
					</ExternalLink>
				) : (
					<p>
						{ __(
							'Ask an administrator to connect one.',
							'creativemash-ai-image-studio'
						) }
					</p>
				) }
			</div>
		);
	}

	const errorNotice = error && (
		<Notice status="error" onRemove={ () => setError( null ) }>
			{ error.message }
			{ error.data?.detail && (
				<span className="cmais-error-detail">
					{ ' ' }
					{ error.data.detail }
				</span>
			) }
			{ [ 'provider_not_configured', 'invalid_credentials' ].includes(
				error.code
			) &&
				config.canManageSettings && (
					<>
						{ ' ' }
						<ExternalLink href={ config.settingsUrl }>
							{ __(
								'Open Settings',
								'creativemash-ai-image-studio'
							) }
						</ExternalLink>
					</>
				) }
		</Notice>
	);

	const results = (
		<Results
			mode={ mode }
			candidates={ candidates }
			savedList={ savedList }
			busy={ busy }
			busyId={ busyId }
			busyLabel={ busy }
			live={ live }
			altText={ altText }
			voice={ !! config.features?.voice?.enabled }
			features={ config.features }
			onAccept={ acceptCandidate }
			onRefine={ refine }
			onDiscard={ discardCandidate }
			onRegenerate={ regenerate }
			onSuggestAlt={ requestAlt }
			imagesUrl={ mode === 'studio' ? config.imagesUrl : '' }
			onRemoveSaved={ ( at ) =>
				setSavedList( ( list ) => list.filter( ( i ) => i.at !== at ) )
			}
			saved={ saved }
			onDismissSaved={ () => setSaved( null ) }
		/>
	);

	const panel = (
		<div className="cmais-generator__panel">
			<GeneratorForm
				config={ config }
				mode={ mode }
				state={ state }
				update={ update }
				style={ style }
				provider={ provider }
				model={ model }
				busy={ !! busy }
				onGenerate={ generate }
				onStop={ stoppable ? stopRun : null }
				buildPayload={ buildPayload }
				wide={ wide }
			/>
		</div>
	);

	if ( mode === 'post' && wide ) {
		// The big window: the Studio's layout, still working on this post.
		return (
			<div className="cmais-generator cmais-generator--studio cmais-generator--wide">
				{ errorNotice && (
					<div className="cmais-generator__notice">
						{ errorNotice }
					</div>
				) }
				{ panel }
				{ results }
			</div>
		);
	}

	if ( mode === 'post' ) {
		// The same order as the Studio: settings, the Generate button, then the images right
		// under it, so a new image appears where the person clicked.
		return (
			<div className="cmais-generator cmais-generator--post">
				{ errorNotice }
				{ panel }
				<div ref={ resultsRef }>{ results }</div>
			</div>
		);
	}

	return (
		<div className="cmais-generator cmais-generator--studio">
			{ errorNotice && (
				<div className="cmais-generator__notice">{ errorNotice }</div>
			) }
			{ panel }
			{ results }
		</div>
	);
}
