import { Button, Modal } from '@wordpress/components';
import {
	createPortal,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import Generator from './Generator';
import { expand } from './icons';

/**
 * The post editor's generator, with a button to open it in a big window laid out like the
 * Studio. There is only ever one generator: it moves between the sidebar and the window, so
 * nothing resets, even while an image is being made.
 *
 * @param {Object} props Passed on to <Generator mode="post">.
 */
export default function ExpandableGenerator( props ) {
	const [ wide, setWide ] = useState( false );
	const host = useMemo( () => document.createElement( 'div' ), [] );
	const inline = useRef( null );
	const windowed = useRef( null );

	// Put the generator where it should be shown.
	useLayoutEffect( () => {
		const target = wide ? windowed.current : inline.current;
		if ( target && host.parentNode !== target ) {
			target.appendChild( host );
		}
	}, [ wide, host ] );

	const title = __( 'AI Featured Image', 'creativemash-ai-image-studio' );

	return (
		<>
			<div className="cmais-expand">
				{ /* Sits on the same line as the first heading (Setup). */ }
				<Button
					className="cmais-expand__button"
					icon={ expand }
					iconSize={ 18 }
					size="small"
					label={ __(
						'Open in a bigger window',
						'creativemash-ai-image-studio'
					) }
					onClick={ () => setWide( true ) }
				/>
				<div ref={ inline } />
			</div>
			{ wide && (
				<Modal
					title={ title }
					onRequestClose={ () => setWide( false ) }
					size="fill"
					className="cmais-wide-modal"
				>
					<div ref={ windowed } />
				</Modal>
			) }
			{ createPortal(
				<Generator mode="post" { ...props } wide={ wide } />,
				host
			) }
		</>
	);
}
