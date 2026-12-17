<?php
/**
 * Uninstall: removes plugin settings, secrets, the log tables, temp files and Style Profiles.
 *
 * Media Library images (generated or reference) are never deleted.
 *
 * @package AIImageStudio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Wrapped in functions so nothing leaks into the global scope. The clean-up runs once per site on a network.
( static function () {
$clean_site = static function () {
	global $wpdb;

	// Options, secrets and transients.
	$options = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'cmais_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( '_transient_cmais_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_cmais_' ) . '%'
		)
	);

	// Per-person choices (remembered AI, Images view).
	delete_metadata( 'user', 0, 'cmais_ai_choice', '', true );
	delete_metadata( 'user', 0, 'cmais_images_view', '', true );

	// Style Profiles, binned and unsaved ones too (references stay in the Media Library).
	// Before the tables go, so nothing that runs on delete looks for them.
	$styles = get_posts(
		array(
			'post_type'   => 'cmais_style',
			'post_status' => array( 'any', 'trash', 'auto-draft' ),
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	foreach ( $styles as $style_id ) {
		wp_delete_post( (int) $style_id, true );
	}

	// Log tables.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cmais_generations' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cmais_events' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange

	// Temp candidates and history thumbnails (saved images stay in the Media Library).
	$uploads = wp_upload_dir( null, false );
	foreach ( array( 'ai-image-studio-temp', 'ai-image-studio-log' ) as $dir_name ) {
		$dir = trailingslashit( $uploads['basedir'] ) . $dir_name;
		if ( ! is_dir( $dir ) ) {
			continue;
		}
		foreach ( (array) glob( $dir . '/{,.}*', GLOB_BRACE ) as $file ) {
			if ( is_file( (string) $file ) ) {
				wp_delete_file( (string) $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	// Capabilities and scheduled events.
	foreach ( wp_roles()->role_objects as $role ) {
		foreach ( array( 'cmais_generate', 'cmais_manage_styles', 'cmais_view_own_reports', 'cmais_manage_all_generations', 'cmais_change_settings' ) as $cap ) {
			$role->remove_cap( $cap );
		}
	}
	wp_clear_scheduled_hook( 'cmais_cleanup' );
	wp_clear_scheduled_hook( 'cmais_refresh_models' );
};

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
		switch_to_blog( (int) $site_id );
		$clean_site();
		restore_current_blog();
	}
} else {
	$clean_site();
}

// Site transients (older versions cached their update check here): network-wide on multisite, in the options table otherwise.
global $wpdb;
if ( is_multisite() ) {
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s OR meta_key LIKE %s', $wpdb->sitemeta, $wpdb->esc_like( '_site_transient_cmais_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_cmais_' ) . '%' )
	);
} else {
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_site_transient_cmais_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_cmais_' ) . '%' )
	);
}
} )();
