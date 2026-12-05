<?php
/**
 * AJAX handlers for license activation and deactivation.
 *
 * @package Businora\ImageGenerator\AJAX
 */

namespace Businora\ImageGenerator\AJAX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX License handler.
 *
 * Registers and handles:
 *   - wp_ajax_businora_license_activate
 *   - wp_ajax_businora_license_deactivate
 *   - wp_ajax_businora_license_validate
 */
class AjaxLicense {

	/**
	 * Registers all AJAX action hooks.
	 */
	public function register(): void {
		add_action( 'wp_ajax_businora_license_activate',   [ $this, 'handle_activate' ] );
		add_action( 'wp_ajax_businora_license_deactivate', [ $this, 'handle_deactivate' ] );
		add_action( 'wp_ajax_businora_license_validate',   [ $this, 'handle_validate' ] );
	}

	// ── Handlers ──────────────────────────────────────────────────────────────

	/**
	 * Handles license activation.
	 *
	 * Required POST params: nonce, license_key, server_url
	 */
	public function handle_activate(): void {
		// 1. Verify nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		\Businora\ImageGenerator\Security\NonceManager::verify(
			'license_activate',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		// 2. Check capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to perform this action.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		// 3. Activate license.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$license_key = sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) );
		$manager     = new \Businora\ImageGenerator\License\LicenseManager();
		$result      = $manager->activate( $license_key );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				[
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				],
				400
			);
		}

		wp_send_json_success( $result );
	}

	/**
	 * Handles license deactivation.
	 *
	 * Required POST params: nonce
	 */
	public function handle_deactivate(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		\Businora\ImageGenerator\Security\NonceManager::verify(
			'license_deactivate',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to perform this action.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		$manager = new \Businora\ImageGenerator\License\LicenseManager();
		$result  = $manager->deactivate();

		wp_send_json_success( $result );
	}

	/**
	 * Handles license status refresh (used to update the UI status badge).
	 *
	 * Required POST params: nonce
	 */
	public function handle_validate(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		\Businora\ImageGenerator\Security\NonceManager::verify(
			'license_validate',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) )
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'INSUFFICIENT_PERMISSIONS',
					'message' => __( 'You do not have permission to perform this action.', 'businora-ai-post-image-generator' ),
				],
				403
			);
		}

		$manager = new \Businora\ImageGenerator\License\LicenseManager();
		$status  = $manager->get_status( true ); // Force refresh.

		wp_send_json_success( $status );
	}
}
