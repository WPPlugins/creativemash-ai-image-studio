<?php
/**
 * One row of the generation log: a candidate, an accepted image or a failure.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Generation;

defined( 'ABSPATH' ) || exit;

final class GenerationRecord {

	public const STATUS_PENDING    = 'pending';
	public const STATUS_PROCESSING = 'processing';
	public const STATUS_CANDIDATE  = 'candidate';
	public const STATUS_ACCEPTED   = 'accepted';
	public const STATUS_DISCARDED  = 'discarded';
	/** Discarded because the person pressed Stop before it arrived. */
	public const STATUS_STOPPED    = 'stopped';
	public const STATUS_FAILED     = 'failed';
	public const STATUS_EXPIRED    = 'expired';
	public const STATUS_SUPERSEDED = 'superseded';
	/** Was saved, then deleted from the Media Library. */
	public const STATUS_DELETED    = 'deleted';

	public const OP_GENERATE   = 'generate';
	public const OP_REFINE     = 'refine';
	public const OP_REGENERATE = 'regenerate';

	public ?int $id                     = null;
	public string $uuid                 = '';
	public ?string $client_request_id   = null;
	public int $user_id                 = 0;
	public ?int $source_post_id         = null;
	public ?int $style_id               = null;
	public string $backend              = 'direct';
	public string $provider             = '';
	public string $model                = '';
	public string $operation            = self::OP_GENERATE;
	public ?int $parent_generation_id   = null;
	/** Shared by the options returned from one request. */
	public ?string $batch_uuid          = null;
	public string $status               = self::STATUS_PENDING;
	public ?int $width                  = null;
	public ?int $height                 = null;
	public ?string $mime_type           = null;
	public ?string $temp_path           = null;
	public ?string $temp_token          = null;
	public ?int $attachment_id          = null;
	public ?string $provider_request_id = null;
	public ?string $prompt_hash         = null;
	public array $request               = array();
	public ?string $error_code          = null;
	public ?string $error_message       = null;
	public array $usage                 = array();
	public string $created_at           = '';
	public string $updated_at           = '';
	public ?string $expires_at          = null;

	public static function from_row( array $row ): self {
		$r                       = new self();
		$r->id                   = (int) $row['id'];
		$r->uuid                 = (string) $row['uuid'];
		$r->client_request_id    = $row['client_request_id'] ?? null;
		$r->user_id              = (int) $row['user_id'];
		$r->source_post_id       = isset( $row['source_post_id'] ) ? (int) $row['source_post_id'] : null;
		$r->style_id             = isset( $row['style_id'] ) ? (int) $row['style_id'] : null;
		$r->backend              = (string) $row['backend'];
		$r->provider             = (string) $row['provider'];
		$r->model                = (string) $row['model'];
		$r->operation            = (string) $row['operation'];
		$r->parent_generation_id = isset( $row['parent_generation_id'] ) ? (int) $row['parent_generation_id'] : null;
		$r->batch_uuid           = $row['batch_uuid'] ?? null;
		$r->status               = (string) $row['status'];
		$r->width                = isset( $row['width'] ) ? (int) $row['width'] : null;
		$r->height               = isset( $row['height'] ) ? (int) $row['height'] : null;
		$r->mime_type            = $row['mime_type'] ?? null;
		$r->temp_path            = $row['temp_path'] ?? null;
		$r->temp_token           = $row['temp_token'] ?? null;
		$r->attachment_id        = isset( $row['attachment_id'] ) ? (int) $row['attachment_id'] : null;
		$r->provider_request_id  = $row['provider_request_id'] ?? null;
		$r->prompt_hash          = $row['prompt_hash'] ?? null;
		$r->request              = self::decode( $row['request_json'] ?? null );
		$r->error_code           = $row['error_code'] ?? null;
		$r->error_message        = $row['error_message'] ?? null;
		$r->usage                = self::decode( $row['usage_json'] ?? null );
		$r->created_at           = (string) $row['created_at'];
		$r->updated_at           = (string) $row['updated_at'];
		$r->expires_at           = $row['expires_at'] ?? null;
		return $r;
	}

	public function to_row(): array {
		return array(
			'uuid'                 => $this->uuid,
			'client_request_id'    => $this->client_request_id,
			'user_id'              => $this->user_id,
			'source_post_id'       => $this->source_post_id,
			'style_id'             => $this->style_id,
			'backend'              => $this->backend,
			'provider'             => $this->provider,
			'model'                => $this->model,
			'operation'            => $this->operation,
			'parent_generation_id' => $this->parent_generation_id,
			'batch_uuid'           => $this->batch_uuid,
			'status'               => $this->status,
			'width'                => $this->width,
			'height'               => $this->height,
			'mime_type'            => $this->mime_type,
			'temp_path'            => $this->temp_path,
			'temp_token'           => $this->temp_token,
			'attachment_id'        => $this->attachment_id,
			'provider_request_id'  => $this->provider_request_id,
			'prompt_hash'          => $this->prompt_hash,
			'request_json'         => $this->request ? wp_json_encode( $this->request ) : null,
			'error_code'           => $this->error_code,
			'error_message'        => $this->error_message,
			'usage_json'           => $this->usage ? wp_json_encode( $this->usage ) : null,
			'created_at'           => $this->created_at,
			'updated_at'           => $this->updated_at,
			'expires_at'           => $this->expires_at,
		);
	}

	public function is_candidate(): bool {
		return self::STATUS_CANDIDATE === $this->status;
	}

	private static function decode( ?string $json ): array {
		if ( null === $json || '' === $json ) {
			return array();
		}
		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : array();
	}
}
