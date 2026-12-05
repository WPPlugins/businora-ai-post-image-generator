<?php
/**
 * License activation, deactivation, and validation.
 *
 * @package Businora\ImageGenerator\License
 */

namespace Businora\ImageGenerator\License;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License manager.
 *
 * Handles:
 *   - Activating a license key against Plugin B.
 *   - Deactivating the license (freeing a site slot).
 *   - Validating / refreshing the cached license status.
 *   - Returning current license data for the UI.
 *
 * The license key is stored AES-256 encrypted in wp_options.
 * It is decrypted only at the moment it is needed for an API call.
 */
class LicenseManager {

	/**
	 * Cache TTL for license status in seconds (60 seconds).
	 */
	const CACHE_TTL = 60;

	/**
	 * Option key for the license cache transient.
	 */
	const CACHE_OPTION = 'businora_license_cache';

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Activates a license key.
	 *
	 * Encrypts and stores the key, then requests a JWT token (which validates
	 * the license server-side as part of the token exchange).
	 *
	 * @param string $license_key The raw license key entered by the user.
	 *
	 * @return array|\WP_Error Activation data on success, WP_Error on failure.
	 */
	public function activate( string $license_key ): array|\WP_Error {
		$license_key = strtoupper( sanitize_text_field( $license_key ) );

		if ( '' === $license_key ) {
			return new \WP_Error(
				'EMPTY_LICENSE_KEY',
				__( 'Please enter a license key.', 'businora-ai-post-image-generator' )
			);
		}

		// Store encrypted before attempting activation (AuthManager reads from options).
		\Businora\ImageGenerator\Security\KeyEncryptor::save_key( '_license', $license_key );
		// Note: We use a special '_license' identifier, stored under 'businora_license_key'.
		// Re-implement save for license key specifically since it has its own option name.
		$encrypted = \Businora\ImageGenerator\Security\KeyEncryptor::encrypt( $license_key );
		update_option( 'businora_license_key', $encrypted, false );

		// Clear any cached token so AuthManager requests a fresh one.
		( new \Businora\ImageGenerator\API\AuthManager() )->clear_token();

		// Trigger token exchange — this validates the license on the server.
		$auth_manager = new \Businora\ImageGenerator\API\AuthManager();
		$token        = $auth_manager->get_token();

		if ( is_wp_error( $token ) ) {
			// Activation failed — clear stored key.
			delete_option( 'businora_license_key' );
			update_option( 'businora_license_status', 'inactive', false );

			return $token;
		}

		// Token exchange succeeded — license is valid.
		update_option( 'businora_license_status', 'active', false );

		// Refresh license cache.
		$this->refresh_cache();

		return [
			'status'  => get_option( 'businora_license_status' ),
			'plan'    => get_option( 'businora_license_plan', '' ),
			'message' => __( 'License activated successfully.', 'businora-ai-post-image-generator' ),
		];
	}

	/**
	 * Deactivates the license for this site.
	 *
	 * Calls Plugin B to free the site slot, then clears all local license data.
	 *
	 * @return array|\WP_Error Result data on success, WP_Error on failure.
	 */
	public function deactivate(): array|\WP_Error {
		$server_client = new \Businora\ImageGenerator\API\ServerClient();

		$result = $server_client->post(
			'/license/deactivate',
			[ 'site_url' => get_site_url() ]
		);

		// Clear local license data regardless of server response.
		$this->clear_local_data();

		if ( is_wp_error( $result ) ) {
			// Server call failed but local data is cleared.
			// Return a soft success — slot may still be held on the server
			// until the developer manually releases it.
			return [
				'status'  => 'inactive',
				'message' => __( 'License deactivated locally. Note: server communication failed — the license slot may still be held on the server.', 'businora-ai-post-image-generator' ),
			];
		}

		return [
			'status'            => 'inactive',
			'sites_remaining'   => (int) ( $result['data']['sites_remaining'] ?? 0 ),
			'message'           => __( 'License deactivated successfully.', 'businora-ai-post-image-generator' ),
		];
	}

	/**
	 * Returns the current license status, using cache when available.
	 *
	 * @param bool $force_refresh Whether to bypass cache and fetch fresh data.
	 *
	 * @return array{
	 *     status: string,
	 *     plan: string,
	 *     expires_at: string,
	 *     sites_used: int,
	 *     sites_allowed: int,
	 *     features: string[]
	 * }
	 */
	public function get_status( bool $force_refresh = false ): array {
		if ( ! $force_refresh ) {
			$cached = $this->get_cached_status();
			if ( null !== $cached ) {
				return $cached;
			}
		}

		return $this->refresh_cache();
	}

	/**
	 * Returns the license status stored in wp_options (no remote call).
	 *
	 * @return string 'active', 'inactive', or 'expired'.
	 */
	public function get_local_status(): string {
		return (string) get_option( 'businora_license_status', 'inactive' );
	}

	/**
	 * Returns true if the license is currently active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return 'active' === $this->get_local_status();
	}

	// ── Private Helpers ───────────────────────────────────────────────────────

	/**
	 * Fetches fresh license status from Plugin B and stores it in cache.
	 *
	 * @return array License status data.
	 */
	public function refresh_cache(): array {
		$server_client = new \Businora\ImageGenerator\API\ServerClient();
		$result        = $server_client->get( '/license/validate' );

		if ( is_wp_error( $result ) ) {
			// Remote call failed — return local status.
			return $this->build_fallback_status();
		}

		$data = $result['data'] ?? [];

		$status = [
			'status'        => sanitize_text_field( $data['license_status']   ?? 'inactive' ),
			'plan'          => sanitize_text_field( $data['subscription_plan'] ?? '' ),
			'expires_at'    => sanitize_text_field( $data['expires_at']        ?? '' ),
			'sites_used'    => absint( $data['sites_used']                     ?? 0 ),
			'sites_allowed' => absint( $data['sites_allowed']                  ?? 0 ),
			'features'      => array_map( 'sanitize_key', (array) ( $data['features'] ?? [] ) ),
			'cached_at'     => time(),
		];
		if ( 'free' === strtolower( $status['plan'] ) ) {
			$status['expires_at'] = 'Lifetime';
		}

		// Update local status options.
		update_option( 'businora_license_status',    $status['status'], false );
		update_option( 'businora_license_plan',      $status['plan'],   false );
		update_option( 'businora_subscription_plan', $status['plan'],   false );
		if ( 'free' === strtolower( $status['plan'] ) ) {
			delete_option( 'businora_license_expires_at' );
		} else {
			update_option( 'businora_license_expires_at', $status['expires_at'], false );
		}

		// Store cache.
		update_option( self::CACHE_OPTION, $status, false );
		set_transient( 'businora_license_cache_ttl', 1, self::CACHE_TTL );

		return $status;
	}

	/**
	 * Returns cached license status if it is still valid.
	 *
	 * @return array|null Cache data, or null if expired/missing.
	 */
	private function get_cached_status(): ?array {
		// Check if transient (TTL marker) is still alive.
		if ( false === get_transient( 'businora_license_cache_ttl' ) ) {
			return null;
		}

		$cached = get_option( self::CACHE_OPTION );
		if ( ! is_array( $cached ) ) {
			return null;
		}

		// Ensure cached status and plan match latest local options.
		$current_status = (string) get_option( 'businora_license_status', '' );
		$current_plan   = (string) get_option( 'businora_license_plan', get_option( 'businora_subscription_plan', '' ) );

		if ( ( ! empty( $current_status ) && strtolower( (string) ( $cached['status'] ?? '' ) ) !== strtolower( $current_status ) ) ||
			 ( ! empty( $current_plan ) && strtolower( (string) ( $cached['plan'] ?? '' ) ) !== strtolower( $current_plan ) ) ) {
			delete_transient( 'businora_license_cache_ttl' );
			delete_option( self::CACHE_OPTION );
			return null;
		}

		return $cached;
	}

	/**
	 * Builds a fallback status from local options when the server is unreachable.
	 *
	 * @return array
	 */
	private function build_fallback_status(): array {
		$plan          = (string) get_option( 'businora_license_plan', get_option( 'businora_subscription_plan', 'free' ) );
		$sites_allowed = ( 'pro' === strtolower( $plan ) ) ? 5 : 1;
		if ( 'free' === strtolower( $plan ) ) {
			$expires_str = 'Lifetime (Unlimited images with your own API key)';
		} else {
			$expires_ts  = get_option( 'businora_jwt_expires_at' );
			$expires_str = $expires_ts ? gmdate( 'Y-m-d', (int) $expires_ts ) . ' (Unlimited images)' : 'Lifetime (Unlimited images)';
		}

		return [
			'status'        => $this->get_local_status(),
			'plan'          => $plan,
			'expires_at'    => $expires_str,
			'sites_used'    => 1,
			'sites_allowed' => $sites_allowed,
			'features'      => [],
			'cached_at'     => 0,
		];
	}

	/**
	 * Clears all local license data from wp_options.
	 */
	private function clear_local_data(): void {
		delete_option( 'businora_license_key' );
		delete_option( 'businora_license_status' );
		delete_option( 'businora_license_plan' );
		delete_option( 'businora_subscription_plan' );
		delete_option( 'businora_managed_trial_eligible' );
		delete_option( 'businora_license_cache' );
		delete_option( 'businora_hmac_secret' );
		delete_option( 'businora_last_sync_time' );
		delete_transient( 'businora_license_cache_ttl' );

		( new \Businora\ImageGenerator\API\AuthManager() )->clear_token();
	}
}
