<?php
/**
 * HTTP client for all outbound requests to Plugin B (Businora Server).
 *
 * @package Businora\ImageGenerator\API
 */

namespace Businora\ImageGenerator\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server client.
 *
 * Wraps WordPress's wp_remote_post() / wp_remote_get() with:
 *   - Automatic JWT authentication via AuthManager.
 *   - HMAC-SHA256 request signing via RequestSigner.
 *   - Structured error normalisation.
 *   - SSL verification always enabled.
 *
 * All methods return a normalised array on success or WP_Error on failure.
 */
class ServerClient {

	/**
	 * Request timeout in seconds.
	 */
	const TIMEOUT = 180;

	/**
	 * Auth manager instance.
	 *
	 * @var AuthManager
	 */
	private AuthManager $auth_manager;

	/**
	 * Request signer instance.
	 *
	 * @var RequestSigner
	 */
	private RequestSigner $request_signer;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->auth_manager   = new AuthManager();
		$this->request_signer = new RequestSigner();
	}

	// ── Public API ────────────────────────────────────────────────────────────

	/**
	 * Makes an authenticated POST request to Plugin B.
	 *
	 * @param string $endpoint Endpoint path, e.g. '/images/featured'.
	 * @param array  $body     Request body data (will be JSON-encoded).
	 *
	 * @return array|WP_Error Decoded response data array, or WP_Error on failure.
	 */
	public function post( string $endpoint, array $body = [] ): array|\WP_Error {
		return $this->request( 'POST', $endpoint, $body );
	}

	/**
	 * Makes an authenticated GET request to Plugin B.
	 *
	 * @param string $endpoint Endpoint path.
	 * @param array  $params   Query parameters.
	 *
	 * @return array|\WP_Error Decoded response data array, or WP_Error on failure.
	 */
	public function get( string $endpoint, array $params = [] ): array|\WP_Error {
		if ( ! empty( $params ) ) {
			$endpoint .= '?' . http_build_query( $params );
		}

		return $this->request( 'GET', $endpoint, [] );
	}

	/**
	 * Fetches verified active AI models from Plugin B (Server).
	 *
	 * @return array|\WP_Error Decoded models payload or WP_Error on failure.
	 */
	public function get_verified_models(): array|\WP_Error {
		return $this->get( '/models' );
	}

	/**
	 * Queues an image generation job on Plugin B (Server) asynchronously.
	 *
	 * @param array $payload Generation parameters.
	 *
	 * @return array|\WP_Error Decoded response payload or WP_Error on failure.
	 */
	public function queue_image_job( array $payload ): array|\WP_Error {
		return $this->post( '/images/generate-async', $payload );
	}

	/**
	 * Polls status of a queued image generation job on Plugin B (Server).
	 *
	 * @param int $job_id The job ID to check.
	 *
	 * @return array|\WP_Error Decoded status payload or WP_Error on failure.
	 */
	public function check_job_status( int $job_id ): array|\WP_Error {
		return $this->get( '/images/job-status', [ 'job_id' => $job_id ] );
	}

	/**
	 * Makes an HTTP request to Plugin B.
	 *
	 * @param string $method        HTTP method: 'GET' or 'POST'.
	 * @param string $endpoint      Endpoint path (without base URL).
	 * @param array  $body          Request body for POST requests.
	 * @param bool   $authenticated Whether the request requires authentication headers.
	 *
	 * @return array|\WP_Error
	 */
	public function request( string $method, string $endpoint, array $body = [], bool $authenticated = true ): array|\WP_Error {
		$server_url = self::get_server_url();

		if ( is_wp_error( $server_url ) ) {
			return $server_url;
		}

		$url = trailingslashit( $server_url ) . 'wp-json/businora-server/' . BUSINORA_API_VERSION . $endpoint;
		if ( 'GET' === $method ) {
			$url = add_query_arg( 't', time(), $url );
		}

		$body_json  = ( 'POST' === $method && ! empty( $body ) ) ? wp_json_encode( $body ) : '';
		$request_id = wp_generate_uuid4();
		$timestamp  = (string) time();

		$headers = [
			'X-Request-ID' => $request_id,
			'X-Timestamp'  => $timestamp,
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		];

		if ( $authenticated ) {
			// Obtain or refresh JWT token.
			$token = $this->auth_manager->get_token();

			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$signature = $this->request_signer->sign( $request_id, $timestamp, $body_json );

			$headers['Authorization']    = 'Bearer ' . $token;
			$headers['X-License-Key']    = $this->auth_manager->get_license_key_hash();
			$headers['X-HMAC-Signature'] = $signature;
		}

		$args = [
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => self::TIMEOUT,
			'sslverify'   => true,
			'data_format' => 'body',
		];

		if ( 'POST' === $method && '' !== $body_json ) {
			$args['body'] = $body_json;
		}

		$response = wp_remote_request( $url, $args );

		return $this->parse_response( $response );
	}

	// ── Private Helpers ───────────────────────────────────────────────────────

	/**
	 * Parses and normalises a wp_remote_* response.
	 *
	 * @param array|\WP_Error $response The raw WordPress HTTP response.
	 *
	 * @return array|\WP_Error Decoded data array, or normalised WP_Error.
	 */
	private function parse_response( array|\WP_Error $response ): array|\WP_Error {
		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'SERVER_UNREACHABLE',
				__( 'Could not reach the Businora Server server. Please check your server URL and internet connection.', 'businora-ai-post-image-generator' ),
				[ 'http' => 0, 'original' => $response->get_error_message() ]
			);
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body  = wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $raw_body, true );

		// Confirm valid JSON.
		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'INVALID_RESPONSE',
				__( 'The server returned an unexpected response. Please try again later.', 'businora-ai-post-image-generator' ),
				[ 'http' => $http_code, 'body' => substr( $raw_body, 0, 200 ) ]
			);
		}

		// Success response.
		if ( $http_code >= 200 && $http_code < 300 && ! empty( $decoded['success'] ) ) {
			// Auto sync user usage metrics if returned by any response.
			if ( ! empty( $decoded['data']['user_usage'] ) ) {
				$usage = $decoded['data']['user_usage'];
				if ( isset( $usage['usage_count'] ) ) {
					update_option( 'businora_usage_count', (int) $usage['usage_count'], false );
				}
				if ( isset( $usage['usage_limit'] ) ) {
					update_option( 'businora_usage_limit', (int) $usage['usage_limit'], false );
				}
			}
			return $decoded;
		}

		// Structured error from Plugin B.
		$code    = $decoded['code']    ?? 'SERVER_ERROR';
		$message = $decoded['message'] ?? __( 'An unknown server error occurred.', 'businora-ai-post-image-generator' );

		// ── Automatic Response Handling for Disconnected Domain or Suspended License ──
		if ( 401 === $http_code || in_array( $code, [ 'TOKEN_REVOKED', 'UNAUTHORIZED', 'INVALID_TOKEN', 'TOKEN_EXPIRED' ], true ) ) {
			// Domain disconnected or token revoked — clear credentials to return user to logged-out state.
			delete_option( 'businora_user_name' );
			delete_option( 'businora_user_email' );
			delete_option( 'businora_jwt_token' );
			delete_option( 'businora_jwt_expires_at' );
			delete_option( 'businora_license_key' );
			delete_option( 'businora_license_expires_at' );
			delete_option( 'businora_trial_used' );
			delete_option( 'businora_managed_trial_eligible' );
			delete_option( 'businora_entitlements' );
			delete_option( 'businora_hmac_secret' );
			delete_option( 'businora_license_cache' );
			delete_transient( 'businora_license_cache_ttl' );

			update_option( 'businora_subscription_plan', 'free', false );
			update_option( 'businora_license_plan', 'free', false );
			update_option( 'businora_usage_limit', 0, false );
			update_option( 'businora_license_status', 'inactive', false );
		}

		return new \WP_Error(
			$code,
			$message,
			[ 'http' => $http_code, 'details' => $decoded['details'] ?? [] ]
		);
	}

	/**
	 * Returns the Plugin B server base URL.
	 *
	 * @return string|\WP_Error
	 */
	public static function get_server_url(): string|\WP_Error {
		if ( defined( 'BUSINORA_SERVER_URL' ) ) {
			return (string) BUSINORA_SERVER_URL;
		}

		$db_url = (string) get_option( 'businora_server_url', '' );
		if ( '' !== $db_url ) {
			return $db_url;
		}

		// If the Server Plugin is active on the same WordPress installation, use the local site URL.
		if ( class_exists( 'Businora\Server\Core\Plugin' ) ) {
			return site_url();
		}

		// Default hardcoded production API server URL.
		return 'https://businora.com/';
	}
}
