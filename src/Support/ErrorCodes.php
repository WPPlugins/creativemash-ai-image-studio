<?php
/**
 * Normalised error categories shared by every provider and service.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

final class ErrorCodes {

	public const INVALID_CREDENTIALS     = 'invalid_credentials';
	public const PROVIDER_UNAVAILABLE    = 'provider_unavailable';
	public const PROVIDER_NOT_CONFIGURED = 'provider_not_configured';
	public const MODEL_UNAVAILABLE       = 'model_unavailable';
	public const QUOTA_EXCEEDED          = 'quota_exceeded';
	public const RATE_LIMITED            = 'rate_limited';
	public const MODERATION_BLOCKED      = 'moderation_blocked';
	public const INVALID_REFERENCE_IMAGE = 'invalid_reference_image';
	public const TOO_MANY_REFERENCES     = 'too_many_references';
	public const UNSUPPORTED_SETTING     = 'unsupported_setting';
	public const REQUEST_TOO_LARGE       = 'request_too_large';
	public const TIMEOUT                 = 'timeout';
	public const NETWORK_ERROR           = 'network_error';
	public const INVALID_PROVIDER_RESP   = 'invalid_provider_response';
	public const STORAGE_ERROR           = 'storage_error';
	public const MEDIA_COMMIT_ERROR      = 'media_commit_error';
	public const NO_DIRECTION            = 'no_direction';
	public const INVALID_REQUEST         = 'invalid_request';
	public const NOT_FOUND               = 'not_found';
	public const FORBIDDEN               = 'forbidden';
	public const CANDIDATE_EXPIRED       = 'candidate_expired';
	public const BUSY                    = 'busy';
	public const LIMIT_REACHED           = 'limit_reached';
	public const UNKNOWN                 = 'unknown';

	/**
	 * Default user-facing message for a code. Messages say what to do next.
	 *
	 * @param string $code     Error code.
	 * @param string $provider Optional provider label for context.
	 */
	public static function message( string $code, string $provider = '' ): string {
		$who = '' !== $provider ? $provider : __( 'The AI provider', 'creativemash-ai-image-studio' );

		switch ( $code ) {
			case self::INVALID_CREDENTIALS:
				/* translators: %s: provider name */
				return sprintf( __( '%s rejected the API key. Check it in AI Image Studio → Settings.', 'creativemash-ai-image-studio' ), $who );
			case self::PROVIDER_NOT_CONFIGURED:
				return __( 'No AI provider is connected. Add an API key in AI Image Studio → Settings.', 'creativemash-ai-image-studio' );
			case self::PROVIDER_UNAVAILABLE:
				/* translators: %s: provider name */
				return sprintf( __( "%s isn't responding. Try again shortly.", 'creativemash-ai-image-studio' ), $who );
			case self::MODEL_UNAVAILABLE:
				return __( 'This model is no longer available. Choose Auto or refresh the model list.', 'creativemash-ai-image-studio' );
			case self::QUOTA_EXCEEDED:
				/* translators: %s: provider name */
				return sprintf( __( 'Your %s account is out of credit. Check billing with the AI provider.', 'creativemash-ai-image-studio' ), $who );
			case self::RATE_LIMITED:
				/* translators: %s: provider name */
				return sprintf( __( '%s is rate limiting requests. Try again in a moment.', 'creativemash-ai-image-studio' ), $who );
			case self::MODERATION_BLOCKED:
				return __( "Blocked by the AI provider's safety filter. Try a different prompt.", 'creativemash-ai-image-studio' );
			case self::INVALID_REFERENCE_IMAGE:
				return __( "A reference image couldn't be used. Check the style's images.", 'creativemash-ai-image-studio' );
			case self::TOO_MANY_REFERENCES:
				return __( 'This model accepts fewer reference images than this style has. Deselect some or choose another model.', 'creativemash-ai-image-studio' );
			case self::UNSUPPORTED_SETTING:
				return __( "This model doesn't support one of these settings.", 'creativemash-ai-image-studio' );
			case self::REQUEST_TOO_LARGE:
				return __( 'The request was too large. Use fewer or smaller reference images.', 'creativemash-ai-image-studio' );
			case self::TIMEOUT:
				/* translators: %s: provider name */
				return sprintf( __( '%s took too long. Try again or choose a faster model.', 'creativemash-ai-image-studio' ), $who );
			case self::NETWORK_ERROR:
				return __( "WordPress couldn't reach the AI provider. Check the server's internet connection.", 'creativemash-ai-image-studio' );
			case self::INVALID_PROVIDER_RESP:
				/* translators: %s: provider name */
				return sprintf( __( "%s didn't return a usable image. Try again.", 'creativemash-ai-image-studio' ), $who );
			case self::STORAGE_ERROR:
				return __( "The image couldn't be stored. Check the uploads folder is writable.", 'creativemash-ai-image-studio' );
			case self::MEDIA_COMMIT_ERROR:
				return __( "The image couldn't be added to the Media Library.", 'creativemash-ai-image-studio' );
			case self::NO_DIRECTION:
				return __( 'Write a prompt or turn on "Use post content".', 'creativemash-ai-image-studio' );
			case self::NOT_FOUND:
				return __( 'That image no longer exists.', 'creativemash-ai-image-studio' );
			case self::FORBIDDEN:
				return __( "You don't have permission to do that.", 'creativemash-ai-image-studio' );
			case self::CANDIDATE_EXPIRED:
				return __( 'This preview has expired.', 'creativemash-ai-image-studio' );
			case self::BUSY:
				return __( 'An image is already generating.', 'creativemash-ai-image-studio' );
			case self::LIMIT_REACHED:
				return __( 'You\'ve reached the image limit set in Settings.', 'creativemash-ai-image-studio' );
			case self::INVALID_REQUEST:
				return __( "The request wasn't valid.", 'creativemash-ai-image-studio' );
			default:
				return __( 'Generation failed. Try again.', 'creativemash-ai-image-studio' );
		}
	}

	/**
	 * HTTP status used when a code is returned over REST.
	 */
	public static function http_status( string $code ): int {
		switch ( $code ) {
			case self::NO_DIRECTION:
			case self::INVALID_REQUEST:
			case self::UNSUPPORTED_SETTING:
			case self::TOO_MANY_REFERENCES:
			case self::INVALID_REFERENCE_IMAGE:
			case self::MODEL_UNAVAILABLE:
			case self::PROVIDER_NOT_CONFIGURED:
			case self::INVALID_CREDENTIALS:
				return 400;
			case self::FORBIDDEN:
				return 403;
			case self::NOT_FOUND:
				return 404;
			case self::CANDIDATE_EXPIRED:
				return 410;
			case self::BUSY:
				return 409;
			case self::REQUEST_TOO_LARGE:
				return 413;
			case self::MODERATION_BLOCKED:
				return 422;
			case self::RATE_LIMITED:
			case self::QUOTA_EXCEEDED:
			case self::LIMIT_REACHED:
				return 429;
			case self::TIMEOUT:
				return 504;
			default:
				return 502;
		}
	}
}
