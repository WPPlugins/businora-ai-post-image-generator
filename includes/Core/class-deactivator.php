<?php
/**
 * Fired during plugin deactivation.
 *
 * @package Businora\ImageGenerator\Core
 */

namespace Businora\ImageGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin deactivator.
 *
 * Data and tables are preserved on deactivation. Full data cleanup happens
 * only when the plugin is deleted through uninstall.php.
 */
class Deactivator {

	/**
	 * Plugin deactivation handler.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
