<?php
/**
 * Reports and Images: how names, money, dates and statuses are shown.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin\Reports;

use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Providers\ProviderManager;
use CreativeMash\AIImageStudio\Services\ModelCatalogService;
use CreativeMash\AIImageStudio\Support\ErrorCodes;

defined( 'ABSPATH' ) || exit;

final class Format {
	private ProviderManager $providers;
	private ModelCatalogService $catalog;
	private bool $show_costs;

	public function __construct( ProviderManager $providers, ModelCatalogService $catalog, bool $show_costs = false ) {
		$this->show_costs = $show_costs;
		$this->providers = $providers;
		$this->catalog   = $catalog;
	}

	public function provider_label( string $id ): string {
		return $this->providers->has( $id ) ? $this->providers->get( $id )->get_label() : $id;
	}

	/** Friendly model name, falling back to the ID. */
	public function model_label( string $provider, string $model ): string {
		if ( '' === $model || ! $this->providers->has( $provider ) ) {
			return $model;
		}
		$found = $this->catalog->find( $provider, $model );
		return $found ? $found->label : $model;
	}

	public function money( float $value ): string {
		return '$' . number_format_i18n( $value, 2 );
	}

	public function percent( float $value ): string {
		return number_format_i18n( $value * 100, 0 ) . '%';
	}

	/** Whether estimated costs are shown (Settings › AI connections › Costs). */
	public function shows_costs(): bool {
		return $this->show_costs;
	}

	/** One image's estimated cost. Every figure is an estimate, never the bill. */
	public function record_cost( GenerationRecord $r ): string {
		if ( ! isset( $r->usage['cost'] ) && ! isset( $r->usage['est_cost'] ) ) {
			return '—';
		}
		$cost = (float) ( $r->usage['cost'] ?? $r->usage['est_cost'] ) + (float) ( $r->usage['alt_cost'] ?? 0 );
		/* translators: %s: amount, e.g. $0.085 */
		return sprintf( __( 'Est. %s', 'creativemash-ai-image-studio' ), '$' . number_format_i18n( $cost, 3 ) );
	}

	/** The "estimates only, not your bill" line, shown wherever money appears. */
	public function render_estimate_notice(): void {
		printf( '<p class="description cmais-estimate-note">%s</p>', esc_html( \CreativeMash\AIImageStudio\Admin\Settings\ConnectionsTab::estimate_notice() ) );
	}

	public function created( GenerationRecord $r ): string {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $r->created_at . ' UTC' ) );
	}

	public function person( GenerationRecord $r ): string {
		$user = get_userdata( $r->user_id );
		return $user ? $user->display_name : __( 'Removed user', 'creativemash-ai-image-studio' );
	}

	/** Linked post title, '#ID', or "Studio". */
	public function post_cell( GenerationRecord $r ): string {
		$post = $r->source_post_id ? get_post( $r->source_post_id ) : null;
		if ( $post && current_user_can( 'edit_post', $post->ID ) ) {
			return sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $post->ID ) ), esc_html( get_the_title( $post ) ?: __( '(no title)', 'creativemash-ai-image-studio' ) ) );
		}
		return $r->source_post_id ? esc_html( '#' . $r->source_post_id ) : esc_html__( 'Studio', 'creativemash-ai-image-studio' );
	}

	public function style_name( GenerationRecord $r ): string {
		$style = $r->style_id ? get_post( $r->style_id ) : null;
		return $style ? $style->post_title : '—';
	}

	/**
	 * The statuses people filter and read by: one "Not saved" for the several ways a preview can
	 * end without being saved. Key => [ label, the stored statuses it covers ].
	 */
	public function status_groups(): array {
		return array(
			'candidate' => array( __( 'Preview', 'creativemash-ai-image-studio' ), array( GenerationRecord::STATUS_CANDIDATE ) ),
			'accepted'  => array( __( 'Saved', 'creativemash-ai-image-studio' ), array( GenerationRecord::STATUS_ACCEPTED ) ),
			'not_saved' => array( __( 'Not saved', 'creativemash-ai-image-studio' ), array( GenerationRecord::STATUS_DISCARDED, GenerationRecord::STATUS_SUPERSEDED, GenerationRecord::STATUS_EXPIRED ) ),
			'stopped'   => array( __( 'Stopped', 'creativemash-ai-image-studio' ), array( GenerationRecord::STATUS_STOPPED ) ),
			'deleted'   => array( __( 'Deleted from Media Library', 'creativemash-ai-image-studio' ), array( GenerationRecord::STATUS_DELETED ) ),
			'failed'    => array( __( 'Failed', 'creativemash-ai-image-studio' ), array( GenerationRecord::STATUS_FAILED ) ),
		);
	}

	/** The group label for a stored status. */
	public function status_group_label( string $status ): string {
		foreach ( $this->status_groups() as $group ) {
			if ( in_array( $status, $group[1], true ) ) {
				return $group[0];
			}
		}
		return $this->status_labels()[ $status ] ?? $status;
	}

	/** The exact status, for the details: how a preview ended, or why it failed. */
	public function status_labels(): array {
		return array(
			GenerationRecord::STATUS_CANDIDATE  => __( 'Preview', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_ACCEPTED   => __( 'Saved', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_DELETED    => __( 'Deleted', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_DISCARDED  => __( 'Discarded', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_STOPPED    => __( 'Stopped', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_SUPERSEDED => __( 'Replaced', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_EXPIRED    => __( 'Expired', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_FAILED     => __( 'Failed', 'creativemash-ai-image-studio' ),
			GenerationRecord::STATUS_PROCESSING => __( 'In progress', 'creativemash-ai-image-studio' ),
		);
	}

	public function status_text( GenerationRecord $r ): string {
		$text = $this->status_group_label( $r->status );
		if ( GenerationRecord::STATUS_FAILED === $r->status && $r->error_code ) {
			$text .= ' — ' . self::failure_label( $r->error_code );
		} elseif ( in_array( $r->status, $this->status_groups()['not_saved'][1], true ) ) {
			$text .= ' — ' . ( $this->status_labels()[ $r->status ] ?? $r->status );
		}
		return $text;
	}

	public static function failure_label( string $code ): string {
		$labels = array(
			ErrorCodes::RATE_LIMITED         => __( 'Too many requests (rate limit)', 'creativemash-ai-image-studio' ),
			ErrorCodes::QUOTA_EXCEEDED       => __( 'Out of credit or quota', 'creativemash-ai-image-studio' ),
			ErrorCodes::MODERATION_BLOCKED   => __( 'Blocked by safety filter', 'creativemash-ai-image-studio' ),
			ErrorCodes::TIMEOUT              => __( 'Took too long', 'creativemash-ai-image-studio' ),
			ErrorCodes::INVALID_CREDENTIALS  => __( 'API key rejected', 'creativemash-ai-image-studio' ),
			ErrorCodes::MODEL_UNAVAILABLE    => __( 'Model unavailable', 'creativemash-ai-image-studio' ),
			ErrorCodes::PROVIDER_UNAVAILABLE => __( 'AI provider down', 'creativemash-ai-image-studio' ),
			ErrorCodes::NETWORK_ERROR        => __( 'Network problem', 'creativemash-ai-image-studio' ),
			ErrorCodes::UNSUPPORTED_SETTING  => __( 'Setting not supported', 'creativemash-ai-image-studio' ),
			ErrorCodes::INVALID_PROVIDER_RESP => __( 'Unusable image returned', 'creativemash-ai-image-studio' ),
			ErrorCodes::TOO_MANY_REFERENCES  => __( 'Too many reference images', 'creativemash-ai-image-studio' ),
		);
		return $labels[ $code ] ?? ucfirst( str_replace( '_', ' ', $code ) );
	}
}
