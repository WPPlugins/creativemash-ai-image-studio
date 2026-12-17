<?php
/**
 * Activation / deactivation. Deactivation never deletes user data; see uninstall.php.
 *
 * @package AIImageStudio
 */

namespace CreativeMash\AIImageStudio;

use CreativeMash\AIImageStudio\Infrastructure\Database\Schema;
use CreativeMash\AIImageStudio\Services\CleanupService;
use CreativeMash\AIImageStudio\Services\TempAssetStore;
use CreativeMash\AIImageStudio\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Activation {

	public static function activate(): void {
		// Data saved under the old "ais" names is moved before anything is set up.
		Infrastructure\Database\LegacyNames::maybe_migrate();
		Schema::install();
		// Defaults only on a first install; reactivating keeps the roles an admin has set.
		if ( get_option( Capabilities::VERSION_OPTION ) ) {
			Capabilities::maybe_upgrade();
		} else {
			Capabilities::grant_defaults();
		}
		( new TempAssetStore() )->ensure_directory();
		CleanupService::schedule();
		// Invite the admin to scan for size presets (shown until they scan or dismiss).
		if ( ! get_option( \CreativeMash\AIImageStudio\Services\SizeScanner::DONE_OPTION ) ) {
			update_option( 'cmais_show_scan_notice', 1, false );
		}
	}

	public static function deactivate(): void {
		CleanupService::unschedule();
	}
}
