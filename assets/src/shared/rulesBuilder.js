/**
 * ACF-style location rules builder (vanilla JS, used on PHP-rendered admin screens).
 * Groups are OR'd; rules inside a group are AND'd. State lives in a hidden JSON input.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import { el } from './dom';

function select( options, value, label ) {
	const s = el( 'select', { 'aria-label': label } );
	s.setAttribute( 'aria-label', label );
	options.forEach( ( o ) =>
		s.append(
			el( 'option', {
				value: o.value,
				textContent: o.label,
				selected: o.value === value,
			} )
		)
	);
	return s;
}

/**
 * Pick one post or page by typing part of its title. Shows the chosen title; the rule keeps the ID.
 *
 * @param {Object}   rule    The rule being edited.
 * @param {string}   subtype Post type to search.
 * @param {Function} onPick  Called with the chosen ID.
 */
function searchPicker( rule, subtype, onPick ) {
	const input = el( 'input', {
		type: 'search',
		className: 'regular-text',
		placeholder: __( 'Search…', 'creativemash-ai-image-studio' ),
	} );
	input.setAttribute(
		'aria-label',
		__( 'Value', 'creativemash-ai-image-studio' )
	);
	input.setAttribute( 'autocomplete', 'off' );
	const list = el( 'ul', {
		className: 'cmais-rules__results',
		hidden: true,
	} );
	list.setAttribute( 'role', 'listbox' );
	const wrap = el( 'span', { className: 'cmais-rules__search' }, [
		input,
		list,
	] );
	const find = ( args ) =>
		apiFetch( {
			path: addQueryArgs( '/wp/v2/search', {
				type: 'post',
				subtype,
				per_page: 20,
				_fields: 'id,title',
				...args,
			} ),
		} );

	// Show the saved item's title.
	if ( rule.value ) {
		find( { include: rule.value } )
			.then( ( items ) => {
				input.value = items[ 0 ]?.title || `#${ rule.value }`;
			} )
			.catch( () => {
				input.value = `#${ rule.value }`;
			} );
	}

	let timer = 0;
	let asked = 0;
	input.addEventListener( 'input', () => {
		window.clearTimeout( timer );
		const term = input.value.trim();
		if ( term.length < 2 ) {
			list.hidden = true;
			return;
		}
		timer = window.setTimeout( () => {
			const ask = ++asked;
			find( { search: term } )
				.then( ( items ) => {
					if ( ask !== asked ) {
						return;
					}
					list.textContent = '';
					if ( ! items.length ) {
						list.append(
							el( 'li', {
								className: 'description',
								textContent: __(
									'Nothing found.',
									'creativemash-ai-image-studio'
								),
							} )
						);
					}
					items.forEach( ( item ) => {
						const choose = el( 'button', {
							type: 'button',
							className: 'button-link',
							textContent: item.title || `#${ item.id }`,
						} );
						choose.setAttribute( 'role', 'option' );
						choose.addEventListener( 'click', () => {
							input.value = item.title || `#${ item.id }`;
							list.hidden = true;
							onPick( String( item.id ) );
						} );
						list.append( el( 'li', {}, [ choose ] ) );
					} );
					list.hidden = false;
				} )
				.catch( () => {
					list.hidden = true;
				} );
		}, 250 );
	} );
	input.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Escape' ) {
			list.hidden = true;
		}
	} );
	return wrap;
}

function mount( root, options ) {
	const input = root.querySelector( '[data-cmais-rules-value]' );
	let groups = [];
	try {
		groups = JSON.parse( input.value || '[]' ) || [];
	} catch {
		groups = [];
	}

	const params = Object.entries( options.params ).map(
		( [ value, label ] ) => ( { value, label } )
	);
	const firstParam = params[ 0 ]?.value || 'post_type';
	const search = options.search || {};
	const newRule = () => ( {
		param: firstParam,
		operator: '==',
		value: options.values[ firstParam ]?.[ 0 ]?.value || '',
	} );

	const ui = el( 'div' );
	root.append( ui );

	const save = () => {
		input.value = JSON.stringify( groups.filter( ( g ) => g.length ) );
	};

	const render = () => {
		ui.textContent = '';
		if ( ! groups.length ) {
			ui.append(
				el( 'p', {
					className: 'description',
					textContent: root.dataset.empty,
				} )
			);
		}
		groups.forEach( ( group, gi ) => {
			if ( gi > 0 ) {
				ui.append(
					el( 'p', {}, [
						el( 'strong', {
							textContent: __(
								'or',
								'creativemash-ai-image-studio'
							),
						} ),
					] )
				);
			}
			// WordPress core box: .postbox with .inside.
			const inside = el( 'div', { className: 'inside' } );
			const box = el( 'div', { className: 'postbox' }, [ inside ] );
			group.forEach( ( rule, ri ) => {
				const values = options.values[ rule.param ] || [];
				const paramSel = select(
					params,
					rule.param,
					__( 'Condition', 'creativemash-ai-image-studio' )
				);
				const opSel = select(
					[
						{
							value: '==',
							label: __( 'is', 'creativemash-ai-image-studio' ),
						},
						{
							value: '!=',
							label: __(
								'is not',
								'creativemash-ai-image-studio'
							),
						},
					],
					rule.operator,
					__( 'Comparison', 'creativemash-ai-image-studio' )
				);
				let valSel;
				if ( search[ rule.param ] ) {
					valSel = searchPicker(
						rule,
						search[ rule.param ],
						( id ) => {
							rule.value = id;
							save();
						}
					);
				} else {
					valSel = values.length
						? select(
								values,
								rule.value,
								__( 'Value', 'creativemash-ai-image-studio' )
							)
						: el( 'em', {
								textContent: __(
									'No options available',
									'creativemash-ai-image-studio'
								),
							} );
				}

				paramSel.addEventListener( 'change', () => {
					rule.param = paramSel.value;
					rule.value =
						options.values[ rule.param ]?.[ 0 ]?.value || '';
					save();
					render();
				} );
				opSel.addEventListener( 'change', () => {
					rule.operator = opSel.value;
					save();
				} );
				if ( valSel.tagName === 'SELECT' ) {
					valSel.addEventListener( 'change', () => {
						rule.value = valSel.value;
						save();
					} );
					// A stored value that no longer exists falls back to the first choice.
					if ( ! values.some( ( v ) => v.value === rule.value ) ) {
						rule.value = values[ 0 ].value;
					}
				}

				const andBtn = el( 'button', {
					type: 'button',
					className: 'button',
					textContent: __( 'and', 'creativemash-ai-image-studio' ),
				} );
				andBtn.addEventListener( 'click', () => {
					group.splice( ri + 1, 0, newRule() );
					save();
					render();
				} );
				const removeBtn = el( 'button', {
					type: 'button',
					className: 'button-link button-link-delete',
					textContent: __( 'Remove', 'creativemash-ai-image-studio' ),
				} );
				removeBtn.addEventListener( 'click', () => {
					group.splice( ri, 1 );
					if ( ! group.length ) {
						groups.splice( gi, 1 );
					}
					save();
					render();
				} );

				inside.append(
					el( 'p', {}, [
						paramSel,
						' ',
						opSel,
						' ',
						valSel,
						' ',
						andBtn,
						' ',
						removeBtn,
					] )
				);
			} );
			ui.append( box );
		} );

		const addGroup = el( 'button', {
			type: 'button',
			className: 'button',
			textContent: groups.length
				? __( 'Add rule group', 'creativemash-ai-image-studio' )
				: __( 'Add rule', 'creativemash-ai-image-studio' ),
		} );
		addGroup.addEventListener( 'click', () => {
			groups.push( [ newRule() ] );
			save();
			render();
		} );
		ui.append( el( 'p', {}, [ addGroup ] ) );
		save();
	};

	render();
}

export function initRules() {
	const data = document.getElementById( 'cmais-rules-options' );
	if ( ! data ) {
		return;
	}
	const options = JSON.parse( data.textContent );
	document
		.querySelectorAll( '[data-cmais-rules]' )
		.forEach( ( root ) => mount( root, options ) );
}
