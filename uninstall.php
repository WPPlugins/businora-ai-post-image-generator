<?php
/**
 * Plugin uninstall handler.
 *
 * Fired when the plugin is deleted from the WordPress admin.
 * Removes ALL plugin data: custom tables, options, and post meta.
 *
 * @package Businora\ImageGenerator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
global $wpdb;

// ── Drop Custom Tables ────────────────────────────────────────────────────────

// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery

$businora_tables = [
	$wpdb->prefix . 'businora_history',
];

foreach ( $businora_tables as $businora_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$businora_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery

// ── Delete Plugin Options ─────────────────────────────────────────────────────

$businora_options = [
	'businora_version',
	'businora_license_key',
	'businora_license_status',
	'businora_license_plan',
	'businora_subscription_plan',
	'businora_license_expires_at',
	'businora_license_cache',
	'businora_jwt_token',
	'businora_jwt_expires_at',
	'businora_hmac_secret',
	'businora_user_name',
	'businora_user_email',
	'businora_usage_count',
	'businora_usage_limit',
	'businora_trial_used',
	'businora_managed_trial_eligible',
	'businora_server_url',
	'businora_entitlements',
	'businora_provider',
	'businora_api_key_openai',
	'businora_api_key_gemini',
	'businora_provider_model_openai',
	'businora_provider_model_gemini',
	'businora_openai_analysis_model',
	'businora_gemini_analysis_model',
	'businora_brand_style',
	'businora_brand_kit',
	'businora_brand_colors',
	'businora_brand_notes',
	'businora_brand_mood',
	'businora_brand_composition',
	'businora_brand_audience',
	'businora_featured_aspect_ratio',
	'businora_inline_aspect_ratio',
	'businora_inline_count',
	'businora_output_format',
	'businora_image_text_mode',
	'businora_last_sync_time',
	'businora_models_cache',
];

foreach ( $businora_options as $businora_option ) {
	delete_option( $businora_option );
}

delete_transient( 'businora_license_cache_ttl' );
delete_transient( 'businora_connect_success' );

/*
 * Direct queries are intentional here: uninstall must remove rows whose names are
 * dynamic (wildcard LIKE matches), which no WordPress API can enumerate, and the
 * results must never be cached because the data is being deleted permanently.
 * Every query is prepared and the object cache is flushed for the affected keys.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

// Remove dynamic provider model exclusions and per-post style cache entries.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'businora_banned_models_' ) . '%',
		$wpdb->esc_like( '_transient_businora_post_style_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_businora_post_style_' ) . '%',
		$wpdb->esc_like( '_transient_businora_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_businora_' ) . '%'
	)
);

// Catch-all for any plugin option not listed above (including options added in future
// versions). Options of the separate Businora Server plugin (businora_server_*) are kept.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s",
		$wpdb->esc_like( 'businora_' ) . '%',
		$wpdb->esc_like( 'businora_server_' ) . '%'
	)
);

// Drop cached option values so nothing deleted above is served from the object cache.
wp_cache_delete( 'alloptions', 'options' );
wp_cache_delete( 'notoptions', 'options' );

// ── Delete Post Meta ──────────────────────────────────────────────────────────

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_businora_' ) . '%'
	)
);

// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery

