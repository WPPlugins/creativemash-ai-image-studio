/**
 * Style Profile edit screen: reference image picker (native media frame), provider-aware model
 * list, and the Studio's microphone and icons.
 */
import { Icon } from '@wordpress/components';
import { createRoot, useEffect } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';
import { __ } from '@wordpress/i18n';

import { showNotice } from '../shared/dom';
import initPickers from './pickers';
import CopyButton from '../shared/CopyButton';
import { initRules } from '../shared/rulesBuilder';
import { describeStyle, errorInfo } from '../shared/api';
import { imagePicker, roleOptions } from '../shared/roles';
import useDictation from '../shared/useDictation';
import { voiceSupported } from '../shared/voice';
import MicButton from '../shared/MicButton';
import * as icons from '../shared/icons';
import './styles.scss';

const $ = window.jQuery;

function initReferences( box ) {
	const input = box.querySelector( '[data-cmais-refs-input]' );
	const list = box.querySelector( '[data-cmais-refs-list]' );
	let frame = null;

	const sync = () => {
		input.value = Array.from( list.querySelectorAll( '[data-id]' ) )
			.map( ( li ) => li.getAttribute( 'data-id' ) )
			.join( ',' );
	};

	const ROLES = roleOptions();

	const addItem = ( attachment ) => {
		if ( list.querySelector( `[data-id="${ attachment.id }"]` ) ) {
			return;
		}
		const li = document.createElement( 'li' );
		li.className = 'cmais-refs__item';
		li.setAttribute( 'data-id', String( attachment.id ) );
		li.setAttribute( 'data-role', 'style' );

		const thumb = document.createElement( 'span' );
		thumb.className = 'cmais-refs__thumb';
		const img = document.createElement( 'img' );
		img.src = attachment.sizes?.thumbnail?.url || attachment.url;
		img.alt = '';
		const remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'cmais-refs__remove button-link';
		remove.setAttribute(
			'aria-label',
			__( 'Remove reference', 'creativemash-ai-image-studio' )
		);
		remove.textContent = '×';
		thumb.append( img, remove );

		// Same fields as the server renders: what the image is, and a name for @Name in prompts.
		const role = document.createElement( 'select' );
		role.className = 'cmais-refs__role';
		role.name = `cmais[reference_meta][${ attachment.id }][role]`;
		role.setAttribute(
			'aria-label',
			__( 'Type', 'creativemash-ai-image-studio' )
		);
		ROLES.forEach( ( [ value, label ] ) => {
			const option = document.createElement( 'option' );
			option.value = value;
			option.textContent = label;
			role.appendChild( option );
		} );
		const name = document.createElement( 'input' );
		name.type = 'text';
		name.name = `cmais[reference_meta][${ attachment.id }][name]`;
		name.maxLength = 60;
		name.placeholder = __( 'Name', 'creativemash-ai-image-studio' );
		name.setAttribute(
			'aria-label',
			__( 'Name', 'creativemash-ai-image-studio' )
		);

		li.append( thumb, role, name );
		list.appendChild( li );
	};

	// Style images need no name, so the name field only shows for the other types.
	box.addEventListener( 'change', ( e ) => {
		if ( e.target.matches( '.cmais-refs__role' ) ) {
			e.target
				.closest( '[data-id]' )
				.setAttribute( 'data-role', e.target.value );
		}
	} );

	box.addEventListener( 'click', ( e ) => {
		if ( e.target.closest( '.cmais-refs__remove' ) ) {
			e.preventDefault();
			e.target.closest( '[data-id]' ).remove();
			sync();
			return;
		}
		if ( ! e.target.closest( '[data-cmais-refs-add]' ) ) {
			return;
		}
		e.preventDefault();
		if ( ! frame ) {
			frame = imagePicker();
			frame.on( 'select', () => {
				frame
					.state()
					.get( 'selection' )
					.each( ( model ) => addItem( model.toJSON() ) );
				sync();
			} );
		}
		frame.open();
	} );

	if ( $ && $.fn.sortable ) {
		// Drag by the picture, so the type and name fields stay usable.
		$( list ).sortable( {
			items: '> li',
			handle: '.cmais-refs__thumb',
			tolerance: 'pointer',
			update: sync,
		} );
	}
}

/** Show the width × height inputs only for "Custom size…", and Retina only where it applies. */
function initSizeChoice() {
	const select = document.querySelector( '[data-cmais-size-choice]' );
	const custom = document.querySelector( '[data-cmais-custom-size]' );
	if ( ! select || ! custom ) {
		return;
	}
	// Retina only applies to site and custom sizes, as in the Studio; presets are final sizes.
	const retina = document.querySelector( '[data-cmais-retina]' );
	const apply = () => {
		custom.hidden = select.value !== 'custom';
		if ( retina ) {
			retina.hidden = select.value.startsWith( 'preset:' );
		}
	};
	select.addEventListener( 'change', apply );
	apply();
}

/** Show the quality setting only for JPEG and WebP, labelled for the chosen format. */
function initQualityChoice() {
	const format = document.getElementById( 'cmais_output_format' );
	const row = document.querySelector( '[data-cmais-lossy-only]' );
	if ( ! format || ! row ) {
		return;
	}
	const label = row.querySelector( '[data-cmais-compression-label]' );
	const apply = () => {
		row.hidden = ! [ 'jpeg', 'webp' ].includes( format.value );
		label.textContent =
			format.value === 'webp'
				? __( 'WebP quality', 'creativemash-ai-image-studio' )
				: __( 'JPEG quality', 'creativemash-ai-image-studio' );
	};
	format.addEventListener( 'change', apply );
	apply();

	// The line under Quality says what the chosen level means.
	const quality = document.getElementById( 'cmais_quality' );
	const hint = document.querySelector( '[data-cmais-quality-hint]' );
	if ( quality && hint ) {
		const hints = JSON.parse( hint.dataset.hints || '{}' );
		quality.addEventListener( 'change', () => {
			hint.textContent = hints[ quality.value ] || '';
		} );
	}
}

/** "Draft from my reference images": an AI text model writes the style prompt and avoid list. */
function initDescribe() {
	const button = document.querySelector( '[data-cmais-describe-style]' );
	if ( ! button ) {
		return;
	}
	const message = document.querySelector( '[data-cmais-describe-message]' );
	const say = ( ok, text ) => showNotice( message, ok, text );
	button.addEventListener( 'click', async () => {
		const ids = (
			document.querySelector( '[data-cmais-refs-input]' )?.value || ''
		)
			.split( ',' )
			.map( Number )
			.filter( Boolean );
		if ( ! ids.length ) {
			say(
				false,
				__(
					'Add some reference images first.',
					'creativemash-ai-image-studio'
				)
			);
			return;
		}
		const prompt = document.getElementById( 'cmais_master_prompt' );
		const avoid = document.getElementById( 'cmais_avoid_prompt' );
		if (
			( prompt.value.trim() || avoid.value.trim() ) &&
			// eslint-disable-next-line no-alert
			! window.confirm(
				__(
					'Replace the current prompt and avoid list?',
					'creativemash-ai-image-studio'
				)
			)
		) {
			return;
		}
		const text = button.querySelector( '[data-cmais-describe-label]' );
		const label = text.textContent;
		button.disabled = true;
		text.textContent = __(
			'Looking at your images…',
			'creativemash-ai-image-studio'
		);
		try {
			const res = await describeStyle( ids );
			prompt.value = res.style_prompt;
			if ( res.avoid ) {
				avoid.value = res.avoid;
			}
			say(
				true,
				__(
					'Draft added. Review it, then select Update.',
					'creativemash-ai-image-studio'
				)
			);
		} catch ( err ) {
			say( false, errorInfo( err ).message );
		} finally {
			button.disabled = false;
			text.textContent = label;
		}
	} );
}

/**
 * The Studio's microphone in the corner of a text box: "Listening…" and moving bars while on.
 *
 * @param {Object}      props
 * @param {HTMLElement} props.textarea The text box it fills.
 */
function VoiceCorner( { textarea } ) {
	const wrap = textarea.closest( '.cmais-prompt' );
	const { listening, message, toggle } = useDictation( {
		getBase: () => textarea.value,
		onText: ( text ) => {
			textarea.value = text;
		},
	} );

	useEffect( () => {
		wrap?.classList.toggle( 'is-listening', listening );
		textarea.readOnly = listening;
	}, [ listening, wrap, textarea ] );

	return (
		<>
			{ listening && (
				<span className="cmais-voice__status" role="status">
					{ __( 'Listening…', 'creativemash-ai-image-studio' ) }
				</span>
			) }
			{ message && (
				<span
					className="cmais-voice__status cmais-voice__error"
					role="alert"
				>
					{ message }
				</span>
			) }
			<MicButton listening={ listening } onClick={ toggle } />
		</>
	);
}

/** Voice input (Settings > Features): a microphone in each text box that allows it. */
function initVoice() {
	if ( ! voiceSupported() ) {
		return;
	}
	document.querySelectorAll( '[data-cmais-mic]' ).forEach( ( corner ) => {
		const textarea = corner
			.closest( '.cmais-prompt__box' )
			?.querySelector( 'textarea' );
		if ( textarea ) {
			createRoot( corner ).render(
				<VoiceCorner textarea={ textarea } />
			);
		}
	} );
}

/** The Studio's line icons, wherever the page asks for one by name. */
function initIcons() {
	document.querySelectorAll( '[data-cmais-icon]' ).forEach( ( el ) => {
		const name = el.getAttribute( 'data-cmais-icon' );
		const icon = icons[ name ];
		if ( icon ) {
			// Same sizes as the Studio's pills: the chevron and frame are drawn smaller.
			const size = [ 'navArrowDown', 'frame' ].includes( name ) ? 16 : 18;
			createRoot( el ).render( <Icon icon={ icon } size={ size } /> );
		}
	} );
}

domReady( () => {
	initIcons();
	initDescribe();
	initVoice();
	document.querySelectorAll( '[data-cmais-refs]' ).forEach( initReferences );
	initSizeChoice();
	initQualityChoice();
	initRules();
	initPickers();
	// A copy icon in the corner of the long text boxes.
	document.querySelectorAll( '[data-cmais-copy]' ).forEach( ( slot ) => {
		const field = document.getElementById( slot.dataset.cmaisCopy );
		if ( field ) {
			createRoot( slot ).render(
				<CopyButton text={ () => field.value } />
			);
		}
	} );
} );
