<?php
/**
 * Brand Kit administration settings class.
 *
 * @package Businora\ImageGenerator\Admin
 */

namespace Businora\ImageGenerator\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Businora\ImageGenerator\Security\NonceManager;

/**
 * Class BrandKit
 *
 * Manages the local editor cache for the server-owned Brand Kit profile.
 */
class BrandKit {

	/**
	 * Registers Brand Kit AJAX actions.
	 */
	public function register(): void {
		add_action( 'wp_ajax_businora_brand_kit_save', [ $this, 'handle_save' ] );
	}

	/**
	 * Handles AJAX request to update Brand Kit selections.
	 */
	public function handle_save(): void {
		// 1. Verify Nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		NonceManager::verify(
			'brand_kit_save',
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		// 2. Check capability (only administrators can edit configurations).
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to perform this action.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// 3. Retrieve and sanitize inputs.
		$style           = isset( $_POST['brand_style'] ) ? sanitize_text_field( wp_unslash( $_POST['brand_style'] ) ) : 'photorealistic';
		$primary_color   = isset( $_POST['primary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['primary_color'] ) ) : '';
		$secondary_color = isset( $_POST['secondary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['secondary_color'] ) ) : '';
		$brand_notes     = isset( $_POST['brand_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['brand_notes'] ) ) : '';

		$image_text_mode  = isset( $_POST['image_text_mode'] ) ? sanitize_key( wp_unslash( $_POST['image_text_mode'] ) ) : 'both_image';

		// Modifiers.
		$mood            = isset( $_POST['brand_mood'] ) ? sanitize_key( wp_unslash( $_POST['brand_mood'] ) ) : 'default';
		$composition     = isset( $_POST['brand_composition'] ) ? sanitize_key( wp_unslash( $_POST['brand_composition'] ) ) : 'default';
		$audience        = isset( $_POST['brand_audience'] ) ? sanitize_text_field( wp_unslash( $_POST['brand_audience'] ) ) : '';

		// Image aspect ratios.
		$feat_ratio      = isset( $_POST['featured_aspect_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['featured_aspect_ratio'] ) ) : '16:9';
		$inline_ratio    = isset( $_POST['inline_aspect_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['inline_aspect_ratio'] ) ) : '16:9';
		$format          = isset( $_POST['output_format'] ) ? sanitize_key( wp_unslash( $_POST['output_format'] ) ) : 'webp';
		$inline_count    = isset( $_POST['inline_count'] ) ? absint( $_POST['inline_count'] ) : 2;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Truncate notes to maximum length bounds of 200 characters.
		if ( mb_strlen( $brand_notes ) > 200 ) {
			$brand_notes = mb_substr( $brand_notes, 0, 200 );
		}

		if ( $inline_count < 0 || $inline_count > 5 ) {
			$inline_count = 2;
		}


		// Validate selections.
		$valid_styles = [ 'photorealistic', 'illustrated', 'minimalist', 'abstract', 'cinematic' ];
		if ( ! in_array( $style, $valid_styles, true ) ) {
			$style = 'photorealistic';
		}

		if ( ! in_array( $image_text_mode, [ 'both_text', 'both_image', 'featured_text', 'inline_text' ], true ) ) {
			$image_text_mode = 'both_image';
		}

		if ( ! in_array( $mood, [ 'default', 'warm', 'cool', 'vibrant', 'pastel', 'dark' ], true ) ) {
			$mood = 'default';
		}
		if ( ! in_array( $composition, [ 'default', 'close-up', 'macro', 'wide-angle', 'flat-lay', 'isometric' ], true ) ) {
			$composition = 'default';
		}

		if ( ! in_array( $feat_ratio, [ '16:9', '4:3', '1:1', '3:4', '9:16' ], true ) ) {
			$feat_ratio = '16:9';
		}
		if ( ! in_array( $inline_ratio, [ '16:9', '4:3', '1:1', '3:4', '9:16' ], true ) ) {
			$inline_ratio = '16:9';
		}
		if ( ! in_array( $format, [ 'webp', 'jpg', 'png' ], true ) ) {
			$format = 'webp';
		}

		$settings = [
			'style'            => $style,
			'primary_color'    => $primary_color,
			'secondary_color'  => $secondary_color,
			'notes'            => $brand_notes,
			'image_text_mode'  => $image_text_mode,
			'mood'             => $mood,
			'composition'      => $composition,
			'audience'         => $audience,
			'featured_ratio'   => $feat_ratio,
			'inline_ratio'     => $inline_ratio,
			'format'           => $format,
			'inline_count'     => $inline_count,
		];

		/*
		 * The Businora server owns Brand Kit settings. Local options are updated
		 * only after a successful server response so they remain a display cache,
		 * not a competing source of truth.
		 */
		$server_settings = $settings;
		if ( ! empty( get_option( 'businora_jwt_token', '' ) ) ) {
			$client   = new \Businora\ImageGenerator\API\ServerClient();
			$response = $client->post( '/account/brand-profile', [ 'settings' => $settings ] );
			if ( is_wp_error( $response ) ) {
				$error_data = $response->get_error_data();
				$status     = is_array( $error_data ) ? (int) ( $error_data['http'] ?? 500 ) : 500;
				wp_send_json_error(
					[
						'code'    => $response->get_error_code(),
						'message' => $response->get_error_message(),
					],
					$status
				);
			}

			$server_settings = $response['data']['profile']['settings'] ?? $settings;
		}

		self::apply_profile_cache( is_array( $server_settings ) ? $server_settings : $settings );

		// Purge cached post representation family transients so new settings take effect immediately.
		self::purge_style_transients();

		wp_send_json_success(
			[
				'message' => __( 'Brand Kit settings saved successfully.', 'businora-ai-post-image-generator' ),
			]
		);
	}

	/**
	 * Synchronizes the server-owned profile into the local rendering cache.
	 *
	 * For existing sites with no remote profile yet, the current local Brand Kit
	 * is migrated once. A temporary connection problem leaves the local cache
	 * untouched, preserving the existing editor experience.
	 *
	 * @return void
	 */
	public static function sync_from_server(): void {
		if ( empty( get_option( 'businora_jwt_token', '' ) ) ) {
			return;
		}

		$client   = new \Businora\ImageGenerator\API\ServerClient();
		$response = $client->get( '/account/brand-profile' );
		if ( ! is_wp_error( $response ) ) {
			$settings = $response['data']['profile']['settings'] ?? [];
			if ( is_array( $settings ) ) {
				self::apply_profile_cache( $settings );
			}
			return;
		}

		if ( 'BRAND_PROFILE_NOT_FOUND' !== $response->get_error_code() ) {
			return;
		}

		$settings = self::get_local_profile_cache();
		$created  = $client->post( '/account/brand-profile', [ 'settings' => $settings ] );
		if ( ! is_wp_error( $created ) && is_array( $created['data']['profile']['settings'] ?? null ) ) {
			self::apply_profile_cache( $created['data']['profile']['settings'] );
		}
	}

	/**
	 * Returns the legacy local settings as a one-time migration payload.
	 *
	 * @return array
	 */
	private static function get_local_profile_cache(): array {
		$colors = get_option( 'businora_brand_colors', [] );
		$colors = is_array( $colors ) ? $colors : [];

		return [
			'style'            => (string) get_option( 'businora_brand_style', 'photorealistic' ),
			'primary_color'    => (string) ( $colors[0] ?? '' ),
			'secondary_color'  => (string) ( $colors[1] ?? '' ),
			'notes'            => (string) get_option( 'businora_brand_notes', '' ),
			'image_text_mode'  => (string) get_option( 'businora_image_text_mode', 'both_image' ),
			'mood'             => (string) get_option( 'businora_brand_mood', 'default' ),
			'composition'      => (string) get_option( 'businora_brand_composition', 'default' ),
			'audience'         => (string) get_option( 'businora_brand_audience', '' ),
			'featured_ratio'   => (string) get_option( 'businora_featured_aspect_ratio', '16:9' ),
			'inline_ratio'     => (string) get_option( 'businora_inline_aspect_ratio', '16:9' ),
			'format'           => (string) get_option( 'businora_output_format', 'webp' ),
			'inline_count'     => (int) get_option( 'businora_inline_count', 2 ),
		];
	}

	/**
	 * Updates the local display cache from a validated server profile.
	 *
	 * @param array $settings Validated Brand Kit settings.
	 * @return void
	 */
	private static function apply_profile_cache( array $settings ): void {
		update_option( 'businora_brand_style', (string) ( $settings['style'] ?? 'photorealistic' ), false );
		update_option( 'businora_brand_colors', [ (string) ( $settings['primary_color'] ?? '' ), (string) ( $settings['secondary_color'] ?? '' ) ], false );
		update_option( 'businora_brand_notes', (string) ( $settings['notes'] ?? '' ), false );
		update_option( 'businora_image_text_mode', (string) ( $settings['image_text_mode'] ?? 'both_image' ), false );
		update_option( 'businora_brand_mood', (string) ( $settings['mood'] ?? 'default' ), false );
		update_option( 'businora_brand_composition', (string) ( $settings['composition'] ?? 'default' ), false );
		update_option( 'businora_brand_audience', (string) ( $settings['audience'] ?? '' ), false );
		update_option( 'businora_featured_aspect_ratio', (string) ( $settings['featured_ratio'] ?? '16:9' ), false );
		update_option( 'businora_inline_aspect_ratio', (string) ( $settings['inline_ratio'] ?? '16:9' ), false );
		update_option( 'businora_output_format', (string) ( $settings['format'] ?? 'webp' ), false );
		update_option( 'businora_inline_count', (int) ( $settings['inline_count'] ?? 2 ), false );
		update_option( 'businora_brand_kit', $settings, false );
	}

	/**
	 * Purges all cached post style transients.
	 *
	 * @return void
	 */
	public static function purge_style_transients(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_businora_post_style_%' OR option_name LIKE '_transient_timeout_businora_post_style_%'"
		);
	}
}
