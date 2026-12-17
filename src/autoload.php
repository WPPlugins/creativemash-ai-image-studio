<?php
/**
 * PSR-4 autoloader for the AIImageStudio namespace.
 *
 * Kept dependency-free so the plugin runs without `composer install`.
 *
 * @package AIImageStudio
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'CreativeMash\\AIImageStudio\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
