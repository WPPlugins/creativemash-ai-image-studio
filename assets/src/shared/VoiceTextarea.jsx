import { TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import useDictation from './useDictation';
import { voiceSupported } from './voice';
import MicButton from './MicButton';

/**
 * A TextareaControl with a microphone, so people can speak instead of typing
 * (Settings > Features > Voice input). Takes the same props as TextareaControl,
 * plus `voice` to show the microphone.
 */
export default function VoiceTextarea( {
	voice,
	value,
	onChange,
	disabled,
	...props
} ) {
	const canSpeak = !! voice && voiceSupported();
	const { listening, message, toggle } = useDictation( {
		getBase: () => value || '',
		onText: onChange,
		disabled,
	} );

	return (
		<div className={ `cmais-voice${ listening ? ' is-listening' : '' }` }>
			<div
				className={ `cmais-voice__field${ canSpeak ? ' has-mic' : '' }` }
			>
				<TextareaControl
					__nextHasNoMarginBottom
					{ ...props }
					value={ value }
					onChange={ onChange }
					disabled={ disabled }
					readOnly={ listening }
				/>
				{ canSpeak && (
					<span className="cmais-voice__corner cmais-voice__corner--float">
						{ listening && (
							<span className="cmais-voice__status" role="status">
								{ __(
									'Listening…',
									'creativemash-ai-image-studio'
								) }
							</span>
						) }
						<MicButton
							listening={ listening }
							onClick={ toggle }
							disabled={ disabled }
						/>
					</span>
				) }
			</div>
			{ message && (
				<p className="cmais-form__hint cmais-voice__error" role="alert">
					{ message }
				</p>
			) }
		</div>
	);
}
