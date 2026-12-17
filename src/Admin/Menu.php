<?php
/**
 * Top-level "AI Image Studio" menu: Studio, Images, Styles, Reports, Settings.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio\Admin;

use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Menu {

	public const SLUG = 'cmais-studio';

	private StudioPage $studio;
	private SettingsPage $settings;
	private ReportsPage $reports;
	private ?SetupPage $setup;

	public function __construct( StudioPage $studio, SettingsPage $settings, ReportsPage $reports, ?SetupPage $setup = null ) {
		$this->studio   = $studio;
		$this->settings = $settings;
		$this->reports  = $reports;
		$this->setup    = $setup;
	}

	public function hooks(): void {
		// Priority 9 so Studio comes before the Styles item WordPress adds for the post type.
		add_action( 'admin_menu', array( $this, 'register_top' ), 9 );
		add_action( 'admin_menu', array( $this, 'register_rest' ), 11 );
	}

	public function register_top(): void {
		add_menu_page(
			__( 'AI Image Studio', 'creativemash-ai-image-studio' ),
			__( 'AI Image Studio', 'creativemash-ai-image-studio' ),
			Capabilities::GENERATE,
			self::SLUG,
			array( $this->studio, 'render' ),
			'dashicons-format-image'
		);
		$hook = add_submenu_page(
			self::SLUG,
			__( 'AI Image Studio', 'creativemash-ai-image-studio' ),
			__( 'Studio', 'creativemash-ai-image-studio' ),
			Capabilities::GENERATE,
			self::SLUG,
			array( $this->studio, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this->studio, 'load' ) );
		}
		// Images: everything generated, for anyone who can see reports (own or everyone's).
		if ( Capabilities::can_view_reports() ) {
			add_submenu_page(
				self::SLUG,
				__( 'Images', 'creativemash-ai-image-studio' ),
				__( 'Images', 'creativemash-ai-image-studio' ),
				'read',
				ReportsPage::IMAGES_SLUG,
				array( $this->reports, 'render_images_page' )
			);
		}
	}

	public function register_rest(): void {
		// Reports: anyone with "View own reports" or "View all reports".
		if ( Capabilities::can_view_reports() ) {
			add_submenu_page(
				self::SLUG,
				__( 'AI Image Studio Reports', 'creativemash-ai-image-studio' ),
				__( 'Reports', 'creativemash-ai-image-studio' ),
				'read',
				ReportsPage::SLUG,
				array( $this->reports, 'render' )
			);
		}
		$hook = add_submenu_page(
			self::SLUG,
			__( 'AI Image Studio Settings', 'creativemash-ai-image-studio' ),
			__( 'Settings', 'creativemash-ai-image-studio' ),
			// Administrators, plus roles given "Change settings" (who see fewer tabs).
			Capabilities::can_change_settings() ? 'read' : Capabilities::MANAGE_SETTINGS,
			'cmais-settings',
			array( $this->settings, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this->settings, 'load' ) );
		}

		// Setup: reached from activation and "Set up" links, not the menu.
		if ( $this->setup ) {
			$hook = add_submenu_page(
				self::SLUG,
				__( 'Set up AI Image Studio', 'creativemash-ai-image-studio' ),
				__( 'Set up', 'creativemash-ai-image-studio' ),
				Capabilities::MANAGE_SETTINGS,
				SetupPage::SLUG,
				array( $this->setup, 'render' )
			);
			if ( $hook ) {
				add_action( 'load-' . $hook, array( $this->setup, 'load' ) );
			}
			// Removed only once the page has been allowed and titled, so it still opens.
			add_action( 'admin_head', static fn() => remove_submenu_page( self::SLUG, SetupPage::SLUG ) );
		}
	}
}
