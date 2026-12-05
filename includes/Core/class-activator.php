<?php
/**
 * Fired during plugin activation.
 *
 * @package Businora\ImageGenerator\Core
 */

namespace Businora\ImageGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the plugin history table and its default options.
 */
class Activator {

	/**
	 * Runs activation tasks. This is safe to run more than once.
	 */
	public static function activate(): void {
		self::create_tables();
		self::set_default_options();
		self::maybe_upgrade();
		flush_rewrite_rules();
	}

	/**
	 * Creates the permanent generation-history table.
	 */
	private static function create_tables(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$history_table = $wpdb->prefix . 'businora_history';
		$history_sql   = "CREATE TABLE {$history_table} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id         BIGINT UNSIGNED NOT NULL,
			image_type      VARCHAR(20)     NOT NULL,
			heading         TEXT            DEFAULT NULL,
			heading_level   VARCHAR(3)      DEFAULT NULL,
			heading_index   TINYINT         DEFAULT NULL,
			attachment_id   BIGINT UNSIGNED DEFAULT NULL,
			image_url       TEXT            DEFAULT NULL,
			provider        VARCHAR(50)     NOT NULL,
			model           VARCHAR(100)    DEFAULT NULL,
			generation_id   VARCHAR(200)    DEFAULT NULL,
			status          VARCHAR(20)     NOT NULL,
			error_code      VARCHAR(100)    DEFAULT NULL,
			error_message   TEXT            DEFAULT NULL,
			width           SMALLINT        DEFAULT NULL,
			height          SMALLINT        DEFAULT NULL,
			format          VARCHAR(10)     DEFAULT NULL,
			created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY post_id    (post_id),
			KEY image_type (image_type),
			KEY status     (status),
			KEY created_at (created_at)
		) ENGINE=InnoDB {$charset_collate};";

		dbDelta( $history_sql );
	}

	/**
	 * Adds defaults without overwriting previously stored settings.
	 */
	private static function set_default_options(): void {
		add_option( 'businora_version', BUSINORA_VERSION );
		add_option( 'businora_license_status', 'inactive' );
		add_option( 'businora_license_plan', '' );
		add_option( 'businora_provider', 'openai' );
		add_option( 'businora_provider_model_openai', 'dall-e-3' );
		add_option( 'businora_provider_model_gemini', 'imagen-3.0-generate-002' );
		add_option( 'businora_brand_style', 'photorealistic' );
		add_option( 'businora_brand_colors', [] );
		add_option( 'businora_brand_notes', '' );
		add_option( 'businora_brand_mood', 'default' );
		add_option( 'businora_brand_composition', 'default' );
		add_option( 'businora_brand_audience', '' );
		add_option( 'businora_inline_count', 2 );
		add_option( 'businora_featured_aspect_ratio', '16:9' );
		add_option( 'businora_inline_aspect_ratio', '16:9' );
		add_option( 'businora_output_format', 'webp' );
		add_option( 'businora_server_url', '' );
		add_option( 'businora_entitlements', [] );
	}

	/**
	 * Runs pending version migrations before recording the installed version.
	 */
	private static function maybe_upgrade(): void {
		$installed_version = get_option( 'businora_version', '0.0.0' );

		if ( version_compare( $installed_version, BUSINORA_VERSION, '<' ) ) {
			update_option( 'businora_version', BUSINORA_VERSION );
		}
	}
}
