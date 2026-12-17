<?php
/**
 * Capability names, defaults per role, and helpers.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Support;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	/** Use the AI panel in posts and the Studio. */
	public const GENERATE = 'cmais_generate';

	/** Manage Style Profiles. */
	public const MANAGE_STYLES = 'cmais_manage_styles';

	/** See your own numbers, images and activity in Reports. */
	public const VIEW_OWN_REPORTS = 'cmais_view_own_reports';

	/** See everyone's reports and activity, and act on other people's previews. */
	public const MANAGE_ALL_GENERATIONS = 'cmais_manage_all_generations';

	/** Change the everyday settings (Where it appears, Features, Sizes). */
	public const CHANGE_SETTINGS = 'cmais_change_settings';

	/** API keys, prices, access and data settings: administrators only, never assignable. */
	public const MANAGE_SETTINGS = 'manage_options';

	/** Bump when default grants change so existing sites get them once. */
	public const VERSION        = 4;
	public const VERSION_OPTION = 'cmais_caps_version';

	/** Capabilities shown in the Settings role table, with labels. */
	public static function assignable(): array {
		return array(
			self::GENERATE               => __( 'Generate images', 'creativemash-ai-image-studio' ),
			self::MANAGE_STYLES          => __( 'Manage styles', 'creativemash-ai-image-studio' ),
			self::VIEW_OWN_REPORTS       => __( 'View own reports', 'creativemash-ai-image-studio' ),
			self::MANAGE_ALL_GENERATIONS => __( "View all reports", 'creativemash-ai-image-studio' ),
			self::CHANGE_SETTINGS        => __( 'Change settings', 'creativemash-ai-image-studio' ),
		);
	}

	/** Defaults: administrators get everything; editors and authors can make images. */
	public static function grant_defaults(): void {
		$defaults = array(
			'administrator' => array_keys( self::assignable() ),
			'editor'        => array( self::GENERATE, self::VIEW_OWN_REPORTS ),
			'author'        => array( self::GENERATE, self::VIEW_OWN_REPORTS ),
		);
		foreach ( $defaults as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/** Apply new default grants once on existing sites. */
	public static function maybe_upgrade(): void {
		$version = (int) get_option( self::VERSION_OPTION, 0 );
		if ( $version >= self::VERSION ) {
			return;
		}
		if ( $version < 2 ) {
			self::grant_defaults();
			return;
		}
		// v3 added "View own reports": give it to roles that can already make images,
		// without touching any choices an admin has made.
		if ( $version < 3 ) {
			foreach ( wp_roles()->role_objects as $name => $role ) {
				if ( 'administrator' === $name || $role->has_cap( self::GENERATE ) ) {
					$role->add_cap( self::VIEW_OWN_REPORTS );
				}
			}
		}
		// v4 added "Change settings": administrators only until an admin gives it to others.
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CHANGE_SETTINGS );
		}
		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Set which roles have which capabilities. Administrators always keep everything.
	 *
	 * @param array $matrix role => [ cap => bool ].
	 */
	public static function save_matrix( array $matrix ): void {
		foreach ( wp_roles()->role_objects as $name => $role ) {
			foreach ( array_keys( self::assignable() ) as $cap ) {
				if ( 'administrator' === $name || ! empty( $matrix[ $name ][ $cap ] ) ) {
					$role->add_cap( $cap );
				} else {
					$role->remove_cap( $cap );
				}
			}
		}
	}

	/** Can open Settings: administrators, and roles given "Change settings". */
	public static function can_change_settings(): bool {
		return current_user_can( self::MANAGE_SETTINGS ) || current_user_can( self::CHANGE_SETTINGS );
	}

	/** Can open Reports at all (own or everyone's). */
	public static function can_view_reports(): bool {
		return current_user_can( self::VIEW_OWN_REPORTS ) || current_user_can( self::MANAGE_ALL_GENERATIONS );
	}

	/** Base requirement for generating anything. */
	public static function can_generate(): bool {
		return current_user_can( self::GENERATE ) && current_user_can( 'edit_posts' );
	}
}
