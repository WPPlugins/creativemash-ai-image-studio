import { Button, Dropdown, Icon } from '@wordpress/components';

import { navArrowDown } from './icons';

/**
 * A pill button showing the current choice, which opens a menu. The one look for every
 * choice in the panel: style, model, size, quality and format.
 *
 * @param {Object}   props
 * @param {Object}   props.icon      Icon shown before the value.
 * @param {number}   props.iconSize  Icon size in pixels.
 * @param {string}   props.value     The current choice, as shown on the pill.
 * @param {string}   props.label     Accessible name, e.g. "Style".
 * @param {string}   props.width     'grow' (fill the row) or 'fit' (as wide as its text).
 * @param {Function} props.children  Menu content; receives { onClose }.
 * @param {string}   props.placement Where the menu opens.
 * @param {boolean}  props.disabled  Whether the pill can be used.
 */
export default function PillMenu( {
	icon,
	iconSize = 18,
	value,
	label,
	width = 'grow',
	children,
	placement = 'bottom-start',
	disabled,
} ) {
	return (
		<Dropdown
			className={ `cmais-pill-wrap cmais-pill-wrap--${ width }` }
			popoverProps={ { placement, offset: 4 } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Button
					className="cmais-pill"
					onClick={ onToggle }
					aria-expanded={ isOpen }
					aria-haspopup="true"
					disabled={ disabled }
					label={ `${ label }: ${ value }` }
					showTooltip={ false }
				>
					<span
						className="cmais-pill__icon"
						style={ { width: iconSize, height: iconSize } }
					>
						<Icon icon={ icon } size={ iconSize } />
					</span>
					<span className="cmais-pill__value">{ value }</span>
					<span className="cmais-pill__chevron">
						<Icon icon={ navArrowDown } size={ 16 } />
					</span>
				</Button>
			) }
			renderContent={ ( props ) => (
				<div className="cmais-menu">{ children( props ) }</div>
			) }
		/>
	);
}
