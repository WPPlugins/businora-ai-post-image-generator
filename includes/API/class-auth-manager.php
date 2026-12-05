<?php
/**
 * JWT token lifecycle management for Plugin B communication.
 *
 * @package Businora\ImageGenerator\API
 */

namespace Businora\ImageGenerator\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auth manager.
 *
 * Handles requesting, caching, and refreshing short-lived JWT tokens from
 * Plugin B's /auth/token endpoint.
 *
 * JWT tokens are cached in wp_options and reused until 60 seconds before
 * their expiry — at which point a fresh token is automatically requested.
 *
 * The license key is stored encrypted; it is decrypted only when needed for
 * the token exchange request and is never written anywhere in plaintext.
 */
class AuthManager {

	/**
	 * Number of seconds before JWT expiry to proactively refresh.
	 */
	const REFRESH_BUFFER_SECONDS = 60;

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Returns a valid JWT token, requesting or refreshing as needed.
	 *
	 * @return string|\WP_Error The JWT string, or WP_Error if unavailable.
	 */
	public function get_token(): string|\WP_Error {
		// Return cached token if it is still fresh.
		$cached_token   = (string) get_option( 'businora_jwt_token', '' );
		$cached_expires = (int) get_option( 'businora_jwt_expires_at', 0 );

		$signing_secret = (string) get_option( 'businora_hmac_secret', '' );
		if ( '' !== $cached_token && '' !== $signing_secret && $cached_expires > ( time() + self::REFRESH_BUFFER_SECONDS ) ) {
			return $cached_token;
		}

		// Request a fresh token from Plugin B.
		return $this->request_token();
	}

	/**
	 * Returns the SHA-256 hash of the license key for use in request headers.
	 *
	 * The header value is the hash, not the plaintext key.
	 *
	 * @return string SHA-256 hash of the decrypted license key, or empty string if unset.
	 */
	public function get_license_key_hash(): string {
		$license_key = $this->get_plaintext_license_key();

		if ( '' === $license_key ) {
			return '';
		}

		return hash( 'sha256', $license_key );
	}

	/**
	 * Clears the cached JWT token and forces re-authentication on the next request.
	 *
	 * Called on license deactivation.
	 */
	public function clear_token(): void {
		delete_option( 'businora_jwt_token' );
		delete_option( 'businora_jwt_expires_at' );
	}

	// ── Private Helpers ───────────────────────────────────────────────────────

	/**
	 * Requests a new JWT token from Plugin B's /auth/token endpoint.
	 *
	 * On success, caches the token and its expiry in wp_options and returns
	 * the token string.
	 *
	 * @return string|\WP_Error
	 */
	private function request_token(): string|\WP_Error {
		$license_key = $this->get_plaintext_license_key();

		if ( '' === $license_key ) {
			return new \WP_Error(
				'LICENSE_KEY_MISSING',
				__( 'License key is not set. Please activate your license in Settings.', 'businora-ai-post-image-generator' )
			);
		}

		$server_url = \Businora\ImageGenerator\API\ServerClient::get_server_url();

		if ( is_wp_error( $server_url ) ) {
			return $server_url;
		}

		$url = trailingslashit( $server_url ) . 'wp-json/businora-server/' . BUSINORA_API_VERSION . '/auth/token';

		$body = wp_json_encode( [
			'license_key'    => $license_key,
			'site_url'       => get_site_url(),
			'plugin_version' => BUSINORA_VERSION,
		] );

		$response = wp_remote_post( $url, [
			'headers'   => [
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			],
			'body'      => $body,
			'timeout'   => 20,
			'sslverify' => true,
		] );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'SERVER_UNREACHABLE',
				__( 'Could not reach the Businora Server server.', 'businora-ai-post-image-generator' ),
				[ 'original' => $response->get_error_message() ]
			);
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$decoded   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'INVALID_RESPONSE',
				__( 'The server returned an unexpected response during authentication.', 'businora-ai-post-image-generator' )
			);
		}

		if ( $http_code !== 200 || empty( $decoded['success'] ) ) {
			$code    = $decoded['code']    ?? 'AUTH_ERROR';
			$message = $decoded['message'] ?? __( 'Authentication failed.', 'businora-ai-post-image-generator' );

			return new \WP_Error( $code, $message, [ 'http' => $http_code ] );
		}

		$data = $decoded['data'] ?? [];
		$jwt  = (string) ( $data['token']      ?? '' );
		$exp  = (int)    ( $data['expires_at']  ?? 0 );

		if ( '' === $jwt || 0 === $exp ) {
			return new \WP_Error(
				'INVALID_TOKEN_RESPONSE',
				__( 'The server returned an invalid token response.', 'businora-ai-post-image-generator' )
			);
		}

		// Cache the token.
		update_option( 'businora_jwt_token', $jwt, false );
		update_option( 'businora_jwt_expires_at', $exp, false );

		// Cache license status and plan from the token response.
		if ( ! empty( $data['license_status'] ) ) {
			update_option( 'businora_license_status', sanitize_text_field( $data['license_status'] ), false );
		}
		if ( ! empty( $data['subscription_plan'] ) ) {
			// BUG 4 fix: use businora_subscription_plan (not businora_license_plan) for consistency with login/sync.
			$subscription_plan = sanitize_text_field( $data['subscription_plan'] );
			update_option( 'businora_subscription_plan', $subscription_plan, false );
			if ( 'free' === strtolower( $subscription_plan ) ) {
				delete_option( 'businora_license_expires_at' );
			}
		}
		if ( array_key_exists( 'managed_trial_eligible', $data ) ) {
			update_option( 'businora_managed_trial_eligible', ! empty( $data['managed_trial_eligible'] ) ? '1' : '0', false );
		}

		// Store HMAC secret if provided (used for request signing & key re-encryption).
		if ( ! empty( $data['hmac_secret'] ) ) {
			update_option( 'businora_hmac_secret', sanitize_text_field( $data['hmac_secret'] ), false );
		}

		// Store subscriber profile details if returned (when activated via license key).
		if ( ! empty( $data['name'] ) ) {
			update_option( 'businora_user_name', sanitize_text_field( $data['name'] ), false );
		}
		if ( ! empty( $data['email'] ) ) {
			update_option( 'businora_user_email', sanitize_email( $data['email'] ), false );
		}

		return $jwt;
	}

	/**
	 * Returns the plaintext license key by decrypting the stored encrypted value.
	 *
	 * @return string Plaintext license key, or empty string if not set.
	 */
	private function get_plaintext_license_key(): string {
		$stored = (string) get_option( 'businora_license_key', '' );

		if ( '' === $stored ) {
			return '';
		}

		return \Businora\ImageGenerator\Security\KeyEncryptor::decrypt( $stored );
	}
}
