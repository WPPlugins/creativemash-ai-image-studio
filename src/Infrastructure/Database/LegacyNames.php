<?php
/**
 * One-time move of data saved under the plugin's old "ais" names to the current "cmais" ones.
 *
 * Versions before 1.0.0 stored everything with an "ais" prefix. WordPress.org asks for a longer,
 * unique prefix, so on sites that still have old data this runs once, before anything else, and
 * renames it in place: tables, settings, permissions, style posts, image and style data and
 * per-person screen settings. Only the exact names below are touched, never anything else that
 * happens to start with "ais_". Old temporary data is left to expire on its own.
 *
 * @package CreativeMash\AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

final class LegacyNames {

	public const DONE_OPTION = 'cmais_legacy_names_moved';

	/** Tables, without the site's table prefix. */
	private const TABLES = array( 'ais_generations', 'ais_events' );

	/** Settings and other stored values (API keys included). */
	private const OPTIONS = array(
		'ais_settings',
		'ais_db_version',
		'ais_caps_version',
		'ais_setup_done',
		'ais_size_presets',
		'ais_size_scan_done',
		'ais_show_scan_notice',
		'ais_builtin_styles',
		'ais_provider_status',
		'ais_style_box_layout',
		'ais_secret_key_openai',
		'ais_secret_key_google',
		'ais_model_cache_openai',
		'ais_model_cache_google',
		'ais_model_cache_wordpress',
	);

	/** Data saved on styles and on generated images. */
	private const POST_META = array(
		'_ais_description',
		'_ais_master_prompt',
		'_ais_avoid_prompt',
		'_ais_reference_ids',
		'_ais_reference_meta',
		'_ais_provider',
		'_ais_model',
		'_ais_aspect_ratio',
		'_ais_quality',
		'_ais_output_format',
		'_ais_size_preset',
		'_ais_target_width',
		'_ais_target_height',
		'_ais_compression',
		'_ais_retina',
		'_ais_use_post_content',
		'_ais_lock_refs',
		'_ais_lock_own',
		'_ais_location_rules',
		'_ais_active',
		'_ais_builtin_file',
		'_ais_generated',
		'_ais_style_id',
		'_ais_generation_id',
		'_ais_source_post_id',
		'_ais_generated_at',
		'_ais_prompt_hash',
		'_ais_badge_stamped',
	);

	/** Per-person choices, and WordPress's own screen settings for the style screen. */
	private const USER_META = array(
		'ais_ai_choice',
		'ais_images_view',
		'closedpostboxes_ais_style',
		'metaboxhidden_ais_style',
		'meta-box-order_ais_style',
		'screen_layout_ais_style',
		'edit_ais_style_per_page',
		'manageedit-ais_stylecolumnshidden',
	);

	private const CAPABILITIES = array(
		'ais_generate',
		'ais_manage_styles',
		'ais_view_own_reports',
		'ais_manage_all_generations',
		'ais_change_settings',
	);

	private const CRON_HOOKS = array( 'ais_cleanup', 'ais_refresh_models' );

	/** Cheap check on every load; does the work only once, and only where old data exists. */
	public static function maybe_migrate(): void {
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}
		if ( self::has_old_data() ) {
			self::migrate();
		}
		update_option( self::DONE_OPTION, 1, true );
	}

	private static function has_old_data(): bool {
		global $wpdb;
		return array() !== self::old_options() || self::table_exists( $wpdb->prefix . self::TABLES[0] );
	}

	public static function migrate(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time rename of this plugin's own data.

		// Tables.
		foreach ( self::TABLES as $name ) {
			$old = $wpdb->prefix . $name;
			$new = $wpdb->prefix . self::new_name( $name );
			if ( self::table_exists( $old ) && ! self::table_exists( $new ) ) {
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) );
			}
		}

		// Settings and other options, keeping their autoload setting.
		foreach ( self::old_options() as $row ) {
			$new = self::new_name( $row->option_name );
			if ( false === get_option( $new ) ) {
				$autoload = in_array( $row->autoload, array( 'yes', 'on', 'auto-on' ), true );
				update_option( $new, get_option( $row->option_name ), $autoload );
			}
			delete_option( $row->option_name );
		}

		// Style posts, and the data saved on styles and images.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET post_type = %s WHERE post_type = %s', $wpdb->posts, 'cmais_style', 'ais_style' ) );
		foreach ( self::POST_META as $key ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => self::new_name( $key ) ), array( 'meta_key' => $key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}

		// Per-person choices and screen settings.
		foreach ( self::USER_META as $key ) {
			$wpdb->update( $wpdb->usermeta, array( 'meta_key' => self::new_name( $key ) ), array( 'meta_key' => $key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}

		// phpcs:enable

		// Permissions on roles, and any given to one person directly.
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::CAPABILITIES as $cap ) {
				if ( isset( $role->capabilities[ $cap ] ) ) {
					$role->add_cap( self::new_name( $cap ), (bool) $role->capabilities[ $cap ] );
					$role->remove_cap( $cap );
				}
			}
		}
		foreach ( self::CAPABILITIES as $cap ) {
			$users = get_users(
				array(
					'meta_key'     => $wpdb->get_blog_prefix() . 'capabilities', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'   => '"' . $cap . '"', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'meta_compare' => 'LIKE',
					'fields'       => 'all',
				)
			);
			foreach ( $users as $user ) {
				if ( isset( $user->caps[ $cap ] ) ) {
					$user->add_cap( self::new_name( $cap ), (bool) $user->caps[ $cap ] );
					$user->remove_cap( $cap );
				}
			}
		}

		// Scheduled tasks under the old names; the new ones are set up as usual.
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		wp_cache_flush();
	}

	/** "ais_x" → "cmais_x", "_ais_x" → "_cmais_x", "closedpostboxes_ais_style" → "closedpostboxes_cmais_style". */
	private static function new_name( string $old ): string {
		return (string) preg_replace( '/(^|_|-)ais_/', '$1cmais_', $old, 1 );
	}

	/** The listed old options that exist on this site, with their autoload setting. */
	private static function old_options(): array {
		global $wpdb;
		$in = implode( ', ', array_fill( 0, count( self::OPTIONS ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is only "%s" placeholders, one per listed name.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, autoload FROM %i WHERE option_name IN ($in)", array_merge( array( $wpdb->options ), self::OPTIONS ) ) );
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
