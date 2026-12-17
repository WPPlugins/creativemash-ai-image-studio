<?php
/**
 * Generation log table schema and migrations.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public const DB_VERSION        = '6';
	public const DB_VERSION_OPTION = 'cmais_db_version';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'cmais_generations';
	}

	/** Activity log: who did what, when. Never stores prompts or post text. */
	public static function events_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'cmais_events';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta is whitespace sensitive: two spaces after PRIMARY KEY, one field per line.
		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  client_request_id varchar(64) NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_post_id bigint(20) unsigned NULL,
  style_id bigint(20) unsigned NULL,
  backend varchar(32) NOT NULL DEFAULT 'direct',
  provider varchar(64) NOT NULL DEFAULT '',
  model varchar(191) NOT NULL DEFAULT '',
  operation varchar(32) NOT NULL DEFAULT 'generate',
  parent_generation_id bigint(20) unsigned NULL,
  batch_uuid char(36) NULL,
  status varchar(32) NOT NULL DEFAULT 'pending',
  width int(11) NULL,
  height int(11) NULL,
  mime_type varchar(64) NULL,
  temp_path text NULL,
  temp_token varchar(64) NULL,
  attachment_id bigint(20) unsigned NULL,
  provider_request_id varchar(191) NULL,
  prompt_hash char(64) NULL,
  request_json longtext NULL,
  error_code varchar(100) NULL,
  error_message text NULL,
  usage_json longtext NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  expires_at datetime NULL,
  hidden_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY user_client (user_id,client_request_id),
  KEY status_expires (status,expires_at),
  KEY source_post_id (source_post_id),
  KEY batch_uuid (batch_uuid),
  KEY created_at (created_at)
) {$charset};";

		dbDelta( $sql );

		$events = self::events_table();
		dbDelta(
			"CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(64) NOT NULL,
  object_type varchar(32) NULL,
  object_id bigint(20) unsigned NULL,
  provider varchar(64) NULL,
  model varchar(191) NULL,
  generation_uuid char(36) NULL,
  detail varchar(255) NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY user_action (user_id,action)
) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
			self::mark_deleted_images();
			\CreativeMash\AIImageStudio\Admin\StylePostType::retire_active_switch();
		}
	}

	/** Saved images whose Media Library item no longer exists are marked as deleted. */
	public static function mark_deleted_images(): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE %i g LEFT JOIN %i p ON p.ID = g.attachment_id SET g.status = %s WHERE g.status = %s AND g.attachment_id IS NOT NULL AND p.ID IS NULL',
				self::table(),
				$wpdb->posts,
				'deleted',
				'accepted'
			)
		);
	}

}
