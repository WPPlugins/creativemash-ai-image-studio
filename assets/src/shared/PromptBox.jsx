import { Popover } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { roleLabel } from './roles';
import useDictation from './useDictation';
import { voiceSupported } from './voice';
import MicButton from './MicButton';

let counter = 0;

const NAV_KEYS = [ 'ArrowDown', 'ArrowUp', 'Enter', 'Tab', 'Escape' ];

/**
 * The prompt: a text box with a microphone (Settings > Features > Voice input) and @ names.
 * Typing "@" lists the named images; picking one writes "@Name" into the text.
 *
 * @param {Object}   props
 * @param {string}   props.label       Field label.
 * @param {string}   props.value       The text.
 * @param {Function} props.onChange    Called with the new text.
 * @param {string}   props.placeholder Shown while empty.
 * @param {number}   props.rows        Height in lines.
 * @param {boolean}  props.disabled    Whether it can be edited.
 * @param {boolean}  props.voice       Show the microphone.
 * @param {Array}    props.mentions    Named images: { id, name, role, thumb, fromStyle }.
 * @param {Function} props.onMention   Called with the image that was picked.
 * @param {Object}   props.footer      Controls shown under the text, inside the box.
 */
export default function PromptBox( {
	label,
	value,
	onChange,
	placeholder,
	rows = 4,
	disabled,
	voice,
	mentions = [],
	onMention,
	footer,
} ) {
	const [ id ] = useState( () => `cmais-prompt-${ ++counter }` );
	const textarea = useRef( null );
	// The open @ list: where the "@" is, what matches, and which row is highlighted.
	const [ menu, setMenu ] = useState( null );
	const canSpeak = !! voice && voiceSupported();

	const {
		listening,
		message,
		toggle: toggleVoice,
	} = useDictation( {
		getBase: () => value || '',
		onText: onChange,
		disabled,
	} );

	const close = () => setMenu( null );

	/** Open the list when the caret follows "@" and the start of a name. */
	const detect = ( el ) => {
		if ( ! mentions.length || ! el ) {
			return close();
		}
		const pos = el.selectionStart;
		const match = /(^|[\s(,.;:])@([^@\n]{0,40})$/.exec(
			el.value.slice( 0, pos )
		);
		if ( ! match ) {
			return close();
		}
		const query = match[ 2 ].toLowerCase();
		const items = mentions.filter( ( m ) =>
			m.name.toLowerCase().includes( query )
		);
		if ( ! items.length ) {
			return close();
		}
		setMenu( ( prev ) => ( {
			start: pos - match[ 2 ].length - 1,
			items,
			index:
				prev && prev.items.length === items.length
					? Math.min( prev.index, items.length - 1 )
					: 0,
		} ) );
	};

	const insert = ( item ) => {
		const el = textarea.current;
		const end = el ? el.selectionStart : value.length;
		const text = `@${ item.name } `;
		onChange( value.slice( 0, menu.start ) + text + value.slice( end ) );
		close();
		onMention?.( item );
		const caret = menu.start + text.length;
		window.requestAnimationFrame( () => {
			el?.focus();
			el?.setSelectionRange( caret, caret );
		} );
	};

	const onKeyDown = ( e ) => {
		if ( ! menu ) {
			return;
		}
		if ( e.key === 'ArrowDown' ) {
			e.preventDefault();
			setMenu( ( m ) => ( {
				...m,
				index: ( m.index + 1 ) % m.items.length,
			} ) );
		} else if ( e.key === 'ArrowUp' ) {
			e.preventDefault();
			setMenu( ( m ) => ( {
				...m,
				index: ( m.index - 1 + m.items.length ) % m.items.length,
			} ) );
		} else if ( e.key === 'Enter' || e.key === 'Tab' ) {
			e.preventDefault();
			insert( menu.items[ menu.index ] );
		} else if ( e.key === 'Escape' ) {
			e.preventDefault();
			close();
		}
	};

	return (
		<div
			className={ `cmais-prompt cmais-voice${ listening ? ' is-listening' : '' }` }
		>
			<label htmlFor={ id } className="cmais-form__label">
				{ label }
			</label>
			<div
				className={ `cmais-prompt__box${ disabled ? ' is-disabled' : '' }` }
				title={
					disabled
						? __(
								"Can't edit until the image is generated.",
								'creativemash-ai-image-studio'
							)
						: undefined
				}
			>
				<textarea
					id={ id }
					ref={ textarea }
					className="cmais-prompt__textarea"
					rows={ rows }
					value={ value }
					placeholder={ placeholder }
					disabled={ disabled }
					readOnly={ listening }
					onChange={ ( e ) => {
						onChange( e.target.value );
						detect( e.target );
					} }
					onKeyDown={ onKeyDown }
					onKeyUp={ ( e ) => {
						if ( ! NAV_KEYS.includes( e.key ) ) {
							detect( e.target );
						}
					} }
					onClick={ ( e ) => detect( e.target ) }
					onBlur={ () => window.setTimeout( close, 150 ) }
					aria-autocomplete={ mentions.length ? 'list' : undefined }
				/>
				{ ( footer || canSpeak ) && (
					<div className="cmais-prompt__foot">
						{ footer }
						{ canSpeak && (
							<span className="cmais-voice__corner">
								{ listening && (
									<span
										className="cmais-voice__status"
										role="status"
									>
										{ __(
											'Listening…',
											'creativemash-ai-image-studio'
										) }
									</span>
								) }
								<MicButton
									listening={ listening }
									onClick={ toggleVoice }
									disabled={ disabled }
								/>
							</span>
						) }
					</div>
				) }
			</div>
			{ message && (
				<p className="cmais-form__hint cmais-voice__error" role="alert">
					{ message }
				</p>
			) }
			{ menu && textarea.current && (
				<Popover
					anchor={ textarea.current }
					placement="bottom-start"
					offset={ 4 }
					focusOnMount={ false }
					onClose={ close }
					className="cmais-mentions"
				>
					<div
						role="listbox"
						aria-label={ __(
							'Images',
							'creativemash-ai-image-studio'
						) }
					>
						{ menu.items.map( ( item, i ) => (
							<button
								key={ `${ item.fromStyle ? 's' : 'o' }${ item.id }` }
								type="button"
								role="option"
								aria-selected={ i === menu.index }
								className={ `cmais-mentions__item${ i === menu.index ? ' is-active' : '' }` }
								onMouseDown={ ( e ) => {
									// Keep focus in the text box while inserting.
									e.preventDefault();
									insert( item );
								} }
							>
								{ item.thumb ? (
									<img src={ item.thumb } alt="" />
								) : (
									<span className="cmais-mentions__blank" />
								) }
								<span>
									<strong>{ item.name }</strong>
									<small>{ roleLabel( item.role ) }</small>
								</span>
							</button>
						) ) }
					</div>
				</Popover>
			) }
		</div>
	);
}
