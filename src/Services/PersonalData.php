<?php
/**
 * WordPress's privacy tools (Tools > Export / Erase Personal Data): a person's images and
 * activity in this plugin.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Services;

use CreativeMash\AIImageStudio\Infrastructure\Database\EventRepository;
use CreativeMash\AIImageStudio\Infrastructure\Database\GenerationRepository;

defined( 'ABSPATH' ) || exit;

final class PersonalData {

	private const ID = 'creativemash-ai-image-studio';

	private GenerationRepository $generations;
	private EventRepository $events;
	private LogThumbStore $thumbs;

	public function __construct( GenerationRepository $generations, EventRepository $events, LogThumbStore $thumbs ) {
		$this->generations = $generations;
		$this->events      = $events;
		$this->thumbs      = $thumbs;
	}

	public function hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	public function register_exporter( array $exporters ): array {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'AI Image Studio activity', 'creativemash-ai-image-studio' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	public function register_eraser( array $erasers ): array {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'AI Image Studio activity', 'creativemash-ai-image-studio' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/** The images a person made (when, with which AI, what they typed, what happened to it) and their activity. */
	public function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( ! $user ) {
			return array(
				'data' => $data,
				'done' => true,
			);
		}
		foreach ( $this->generations->for_user_export( $user->ID ) as $g ) {
			$input  = json_decode( (string) $g['request_json'], true )['input'] ?? array();
			$data[] = array(
				'group_id'    => self::ID . '-images',
				'group_label' => __( 'AI Image Studio images', 'creativemash-ai-image-studio' ),
				'item_id'     => 'cmais-image-' . $g['uuid'],
				'data'        => array(
					self::field( __( 'When', 'creativemash-ai-image-studio' ), $g['created_at'] ),
					self::field( __( 'AI provider', 'creativemash-ai-image-studio' ), (string) $g['provider'] ),
					self::field( __( 'Model', 'creativemash-ai-image-studio' ), (string) $g['model'] ),
					self::field( __( 'Status', 'creativemash-ai-image-studio' ), (string) $g['status'] ),
					self::field( __( 'Prompt', 'creativemash-ai-image-studio' ), (string) ( $input['direction'] ?? '' ) ),
					self::field( __( 'Things to avoid', 'creativemash-ai-image-studio' ), (string) ( $input['negative'] ?? '' ) ),
					self::field( __( 'Image', 'creativemash-ai-image-studio' ), $g['attachment_id'] ? (string) wp_get_attachment_url( (int) $g['attachment_id'] ) : '' ),
				),
			);
		}
		foreach ( $this->events->for_user( $user->ID ) as $e ) {
			$data[] = array(
				'group_id'    => self::ID,
				'group_label' => __( 'AI Image Studio activity', 'creativemash-ai-image-studio' ),
				'item_id'     => 'cmais-event-' . $e['id'],
				'data'        => array(
					self::field( __( 'When', 'creativemash-ai-image-studio' ), $e['created_at'] ),
					self::field( __( 'Action', 'creativemash-ai-image-studio' ), EventLog::labels()[ $e['action'] ] ?? $e['action'] ),
					self::field( __( 'AI provider', 'creativemash-ai-image-studio' ), (string) $e['provider'] ),
					self::field( __( 'Model', 'creativemash-ai-image-studio' ), (string) $e['model'] ),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/** Removes the person's activity and the link from their images to them. */
	public function erase( string $email ): array {
		$user    = get_user_by( 'email', $email );
		$removed = 0;
		if ( $user ) {
			$removed = $this->events->delete_for_user( $user->ID );
			$erased  = $this->generations->erase_user( $user->ID );
			foreach ( $erased['thumbs'] as $thumb ) {
				$this->thumbs->delete( $thumb );
			}
			$removed += $erased['count'];
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	private static function field( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}
}
