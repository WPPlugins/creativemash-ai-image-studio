<?php
/**
 * Normalised metadata about one provider model.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Domain\Models;

defined( 'ABSPATH' ) || exit;

final class ModelDescriptor {

	public const STATUS_STABLE       = 'stable';
	public const STATUS_PREVIEW      = 'preview';
	public const STATUS_EXPERIMENTAL = 'experimental';
	public const STATUS_DEPRECATED   = 'deprecated';
	public const STATUS_DISCOVERED   = 'discovered';
	public const STATUS_SNAPSHOT     = 'snapshot';

	public string $provider = '';
	public string $id       = '';
	public string $label    = '';
	public string $status   = self::STATUS_STABLE;
	/** @var string[] recommended, quality, fast, cheap, latest, premium */
	public array $badges          = array();
	public ?string $shutdown_date = null;
	public string $description    = '';
	/** True when capabilities come from a bundled (or curated) descriptor rather than guesswork. */
	public bool $verified = true;
	/** True/false from live discovery; null when discovery has not run or failed. */
	public ?bool $available = null;
	public ModelCapabilities $capabilities;
	/** Published token prices, USD per 1M tokens: text_in, image_in, image_out, text_out. */
	public array $pricing = array();

	public function __construct() {
		$this->capabilities = new ModelCapabilities();
	}

	public static function from_array( string $provider, array $data ): self {
		$d                = new self();
		$d->provider      = $provider;
		$d->id            = (string) $data['id'];
		$d->label         = (string) ( $data['label'] ?? $data['id'] );
		$d->status        = (string) ( $data['status'] ?? self::STATUS_STABLE );
		$d->badges        = array_values( (array) ( $data['badges'] ?? array() ) );
		$d->shutdown_date = $data['shutdown_date'] ?? null;
		$d->description   = (string) ( $data['description'] ?? '' );
		$d->verified      = (bool) ( $data['verified'] ?? true );
		$d->available     = isset( $data['available'] ) ? (bool) $data['available'] : null;
		$d->capabilities  = ModelCapabilities::from_array( (array) ( $data['capabilities'] ?? array() ) );
		$d->pricing       = (array) ( $data['pricing'] ?? array() );
		return $d;
	}

	public function to_array(): array {
		return array(
			'provider'      => $this->provider,
			'id'            => $this->id,
			'label'         => $this->label,
			'status'        => $this->status,
			'badges'        => $this->badges,
			'shutdown_date' => $this->shutdown_date,
			'description'   => $this->description,
			'verified'      => $this->verified,
			'available'     => $this->available,
			'capabilities'  => $this->capabilities->to_array(),
			'pricing'       => $this->pricing,
		);
	}

	public function is_shut_down(): bool {
		return null !== $this->shutdown_date && strtotime( $this->shutdown_date . ' 23:59:59 UTC' ) < time();
	}

	public function is_deprecated(): bool {
		return self::STATUS_DEPRECATED === $this->status || null !== $this->shutdown_date;
	}

	public function has_badge( string $badge ): bool {
		return in_array( $badge, $this->badges, true );
	}
}
