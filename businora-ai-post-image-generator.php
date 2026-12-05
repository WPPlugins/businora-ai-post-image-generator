<?php
/**
 * Plugin Name:       Businora - AI Post Image Generator
 * Description:       Generate AI-powered featured and inline images for blog posts using your own provider API key or an eligible Businora managed plan.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Businora
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       businora-ai-post-image-generator
 * Domain Path:       /languages
 *
 * @package Businora\ImageGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Minimum requirement checks ────────────────────────────────────────────────

/**
 * Displays an admin notice when the PHP version requirement is not met.
 */
function businora_php_version_notice(): void {
	echo '<div class="notice notice-error"><p>';
	printf(
		/* translators: 1: Current PHP version, 2: Required PHP version */
		esc_html__( 'Businora - AI Post Image Generator requires PHP %2$s or higher. Your server is running PHP %1$s. Please upgrade PHP or contact your host.', 'businora-ai-post-image-generator' ),
		esc_html( PHP_VERSION ),
		'8.0'
	);
	echo '</p></div>';
}

/**
 * Displays an admin notice when the WordPress version requirement is not met.
 */
function businora_wp_version_notice(): void {
	global $wp_version;
	echo '<div class="notice notice-error"><p>';
	printf(
		/* translators: 1: Current WordPress version, 2: Required WordPress version */
		esc_html__( 'Businora - AI Post Image Generator requires WordPress %2$s or higher. Your site is running WordPress %1$s. Please update WordPress.', 'businora-ai-post-image-generator' ),
		esc_html( $wp_version ),
		'6.0'
	);
	echo '</p></div>';
}

if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	add_action( 'admin_notices', 'businora_php_version_notice' );
	return;
}

global $wp_version;
if ( version_compare( $wp_version, '6.0', '<' ) ) {
	add_action( 'admin_notices', 'businora_wp_version_notice' );
	return;
}

// ── Constants ─────────────────────────────────────────────────────────────────

define( 'BUSINORA_VERSION',     '1.0.0' );
define( 'BUSINORA_PLUGIN_FILE', __FILE__ );
define( 'BUSINORA_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'BUSINORA_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'BUSINORA_API_VERSION', 'v1' );

// ── Autoloader ────────────────────────────────────────────────────────────────

/**
 * PSR-4-style autoloader for the Businora\ImageGenerator namespace.
 *
 * Maps:
 *   Businora\ImageGenerator\Core\Plugin        → includes/Core/class-plugin.php
 *   Businora\ImageGenerator\Admin\Admin        → includes/Admin/class-admin.php
 *   Businora\ImageGenerator\API\ServerClient  → includes/API/class-server-client.php
 *
 * @param string $class Fully-qualified class name.
 */
function businora_autoloader( string $class ): void {
	$prefix   = 'Businora\ImageGenerator\\';
	$base_dir = BUSINORA_PLUGIN_DIR . 'includes/';

	if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
		return;
	}

	$relative_class = substr( $class, strlen( $prefix ) );

	// Convert namespace separators to directory separators.
	// Convert class name from PascalCase to class-kebab-case filename.
	$parts     = explode( '\\', $relative_class );
	$class_name = array_pop( $parts );

	// Convert PascalCase to kebab-case: MyClassName → class-my-class-name.php
	$file_name = 'class-' . strtolower( preg_replace( '/([A-Z])/', '-$1', lcfirst( $class_name ) ) ) . '.php';

	$sub_dir = implode( '/', $parts );
	$file    = $base_dir . ( $sub_dir ? $sub_dir . '/' : '' ) . $file_name;

	if ( file_exists( $file ) ) {
		require_once $file;
	}
}

spl_autoload_register( 'businora_autoloader' );

// ── Activation / Deactivation / Uninstall Hooks ───────────────────────────────

register_activation_hook(
	__FILE__,
	static function (): void {
		Businora\ImageGenerator\Core\Activator::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		Businora\ImageGenerator\Core\Deactivator::deactivate();
	}
);

// ── Bootstrap ─────────────────────────────────────────────────────────────────

/**
 * Returns the single instance of the plugin and starts it.
 *
 * @return Businora\ImageGenerator\Core\Plugin
 */
function businora(): Businora\ImageGenerator\Core\Plugin {
	return Businora\ImageGenerator\Core\Plugin::get_instance();
}

add_action( 'plugins_loaded', 'businora' );
