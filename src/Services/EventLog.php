<?php
/**
 * Activity log: listens to plugin actions and records who did what.
 *
 * Records actions only — never API keys, prompts or post text. Other code logs through
 * do_action( 'cmais_log_event', $action, $data ) so it never depends on this class.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Admin\StylePostType;
use CreativeMash\AIImageStudio\Domain\Generation\GenerationRecord;
use CreativeMash\AIImageStudio\Infrastructure\Database\EventRepository;

defined( 'ABSPATH' ) || exit;

final class EventLog {

	private EventRepository $repo;

	public function __construct( EventRepository $repo ) {
		$this->repo = $repo;
	}

	/** Every action the log knows, with a readable label. */
	public static function labels(): array {
		return array(
			'generated'             => __( 'Generated an image', 'creativemash-ai-image-studio' ),
			'refined'               => __( 'Refined an image', 'creativemash-ai-image-studio' ),
			'regenerated'           => __( 'Regenerated an image', 'creativemash-ai-image-studio' ),
			'failed'                => __( 'Generation failed', 'creativemash-ai-image-studio' ),
			'saved'                 => __( 'Saved to Media Library', 'creativemash-ai-image-studio' ),
			'set_featured'          => __( 'Set as featured image', 'creativemash-ai-image-studio' ),
			'discarded'             => __( 'Discarded a preview', 'creativemash-ai-image-studio' ),
			'deleted'               => __( 'Deleted from Media Library', 'creativemash-ai-image-studio' ),
			'images_removed'        => __( 'Deleted images from the Images page', 'creativemash-ai-image-studio' ),
			'provider_connected'    => __( 'Connected an AI provider', 'creativemash-ai-image-studio' ),
			'provider_key_replaced' => __( 'Replaced an API key', 'creativemash-ai-image-studio' ),
			'provider_disconnected' => __( 'Disconnected an AI provider', 'creativemash-ai-image-studio' ),
			'provider_enabled'      => __( 'Turned on an AI provider', 'creativemash-ai-image-studio' ),
			'provider_disabled'     => __( 'Turned off an AI provider', 'creativemash-ai-image-studio' ),
			'models_refreshed'      => __( 'Refreshed the model list', 'creativemash-ai-image-studio' ),
			'style_created'         => __( 'Created a style', 'creativemash-ai-image-studio' ),
			'style_updated'         => __( 'Edited a style', 'creativemash-ai-image-studio' ),
			'style_deleted'         => __( 'Deleted a style', 'creativemash-ai-image-studio' ),
			'styles_exported'       => __( 'Exported styles', 'creativemash-ai-image-studio' ),
			'settings_saved'        => __( 'Saved settings', 'creativemash-ai-image-studio' ),
			'roles_changed'         => __( 'Changed role access', 'creativemash-ai-image-studio' ),
			'presets_changed'       => __( 'Changed size presets', 'creativemash-ai-image-studio' ),
			'size_scan'             => __( 'Scanned the site for sizes', 'creativemash-ai-image-studio' ),
			'alt_text_written'      => __( 'Generated alt text', 'creativemash-ai-image-studio' ),
			'style_described'       => __( 'Drafted a style from reference images', 'creativemash-ai-image-studio' ),
		);
	}

	public function hooks(): void {
		add_action( 'cmais_log_event', array( $this, 'log' ), 10, 2 );
		add_action( 'cmais_generation_completed', array( $this, 'on_completed' ) );
		add_action( 'cmais_generation_failed', array( $this, 'on_failed' ) );
		add_action( 'cmais_generation_accepted', array( $this, 'on_accepted' ), 10, 3 );
		add_action( 'cmais_generation_discarded', array( $this, 'on_discarded' ) );
		add_action( 'cmais_generation_deleted', array( $this, 'on_deleted' ), 10, 2 );
		add_action( 'save_post_' . StylePostType::POST_TYPE, array( $this, 'on_style_saved' ), 20, 3 );
		add_action( 'before_delete_post', array( $this, 'on_style_deleted' ) );
		add_action( 'wp_trash_post', array( $this, 'on_style_deleted' ) );
	}

	/**
	 * @param string $action One of labels() keys (others are stored as-is).
	 * @param array  $data   user_id, object_type, object_id, provider, model, generation_uuid, detail.
	 */
	public function log( string $action, array $data = array() ): void {
		$data['action']  = $action;
		$data['user_id'] = $data['user_id'] ?? get_current_user_id();
		$this->repo->insert( $data );
	}

	private function from_record( GenerationRecord $record, array $extra = array() ): array {
		return array_merge(
			array(
				'user_id'         => $record->user_id,
				'object_type'     => $record->source_post_id ? 'post' : 'studio',
				'object_id'       => $record->source_post_id,
				'provider'        => $record->provider,
				'model'           => $record->model,
				'generation_uuid' => $record->uuid,
			),
			$extra
		);
	}

	public function on_completed( GenerationRecord $record ): void {
		$map = array(
			GenerationRecord::OP_GENERATE   => 'generated',
			GenerationRecord::OP_REFINE     => 'refined',
			GenerationRecord::OP_REGENERATE => 'regenerated',
		);
		$size = $record->width . '×' . $record->height;
		switch ( $record->operation ) {
			case GenerationRecord::OP_REFINE:
				/* translators: %s: what the person asked to change */
				$detail = sprintf( __( 'Asked for: "%s"', 'creativemash-ai-image-studio' ), mb_substr( (string) ( $record->request['change'] ?? '' ), 0, 180 ) );
				break;
			case GenerationRecord::OP_REGENERATE:
				/* translators: %s: image size */
				$detail = sprintf( __( 'New version of an earlier image (%s)', 'creativemash-ai-image-studio' ), $size );
				break;
			default:
				$detail = $size;
		}
		$this->log( $map[ $record->operation ] ?? 'generated', $this->from_record( $record, array( 'detail' => $detail ) ) );
	}

	public function on_failed( GenerationRecord $record ): void {
		$this->log( 'failed', $this->from_record( $record, array( 'detail' => (string) $record->error_code ) ) );
	}

	public function on_accepted( int $attachment_id, GenerationRecord $record, bool $set_featured ): void {
		$this->log(
			$set_featured ? 'set_featured' : 'saved',
			$this->from_record(
				$record,
				array(
					'user_id' => get_current_user_id(),
					'detail'  => '#' . $attachment_id,
				)
			)
		);
	}

	public function on_discarded( GenerationRecord $record ): void {
		$this->log( 'discarded', $this->from_record( $record, array( 'user_id' => get_current_user_id() ) ) );
	}

	public function on_deleted( GenerationRecord $record, int $attachment_id ): void {
		$title = get_the_title( $attachment_id );
		$this->log(
			'deleted',
			$this->from_record(
				$record,
				array(
					'user_id' => get_current_user_id(),
					'detail'  => '#' . $attachment_id . ( '' !== $title ? ' ' . mb_substr( $title, 0, 120 ) : '' ),
				)
			)
		);
	}

	public function on_style_saved( int $post_id, \WP_Post $post, bool $update ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status || 'trash' === $post->post_status ) {
			return;
		}
		// One entry per save (the style screen saves twice: post, then revision snapshot).
		static $seen = array();
		if ( isset( $seen[ $post_id ] ) ) {
			return;
		}
		$seen[ $post_id ] = true;
		$created          = $post->post_date_gmt === $post->post_modified_gmt || ! $update;
		$this->log(
			$created ? 'style_created' : 'style_updated',
			array(
				'object_type' => 'style',
				'object_id'   => $post_id,
				'detail'      => mb_substr( $post->post_title, 0, 120 ),
			)
		);
	}

	public function on_style_deleted( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post || StylePostType::POST_TYPE !== $post->post_type ) {
			return;
		}
		static $seen = array();
		if ( isset( $seen[ $post_id ] ) ) {
			return;
		}
		$seen[ $post_id ] = true;
		$this->log(
			'style_deleted',
			array(
				'object_type' => 'style',
				'object_id'   => $post_id,
				'detail'      => mb_substr( $post->post_title, 0, 120 ),
			)
		);
	}
}
